<?php

use App\Http\Controllers\Admin\OperationsController;
use App\Http\Controllers\Admin\StoreApplicationController as AdminStoreApplicationController;
use App\Http\Controllers\Auth\AuthenticatedSessionController;
use App\Http\Controllers\Auth\EmailVerificationController;
use App\Http\Controllers\Auth\PasswordResetController;
use App\Http\Controllers\Auth\RegisteredUserController;
use App\Http\Controllers\Commerce\OrderMessagingController;
use App\Http\Controllers\Commerce\WalletPaymentController;
use App\Http\Controllers\Customer\CustomerProfileController;
use App\Http\Controllers\Customer\OrderController as CustomerOrderController;
use App\Http\Controllers\PublicCatalog\CatalogController;
use App\Http\Controllers\Seller\OrderController as SellerOrderController;
use App\Http\Controllers\Seller\ShopController as SellerShopController;
use App\Http\Controllers\Seller\StoreApplicationController as SellerStoreApplicationController;
use App\Http\Controllers\Seller\StoreReviewController;
use App\Http\Middleware\EnsureCustomerOnboarded;
use App\Http\Middleware\EnsureStoreWorkspace;
use App\Services\AccountSettings;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

// Public landing and technical account link handoffs, not browser workspaces.
$landing = static function (?string $handoff = null) {
    return response()->view('landing', ['handoff' => $handoff])
        ->header('Cache-Control', $handoff ? 'no-store' : 'public, max-age=300')
        ->header('Content-Security-Policy', "default-src 'none'; style-src 'self'; base-uri 'none'; form-action 'none'; frame-ancestors 'none'")
        ->header('X-Content-Type-Options', 'nosniff')
        ->header('Referrer-Policy', 'no-referrer');
};
Route::get('/', fn () => $landing())->name('home');
Route::get('/landing', fn () => redirect('/', 301));
Route::get('/auth/reset-password', fn () => $landing('reset'));
Route::get('/store/register', fn () => $landing('invite'));

Route::prefix('api/v1/catalog')->middleware('throttle:120,1,tabo-catalog')->group(function (): void {
    Route::get('/', [CatalogController::class, 'index']);
    Route::get('cart', [CatalogController::class, 'cart']);
});

Route::prefix('api/v1')->middleware('throttle:120,1')->group(function (): void {
    Route::get('session', function (Request $request) {
        return response()->json(['user' => AccountSettings::sessionUser($request->user())])
            ->header('Cache-Control', 'no-store');
    });

    Route::prefix('auth')->group(function (): void {
        Route::post('register', [RegisteredUserController::class, 'store'])->middleware('throttle:5,1,register');
        Route::post('login', [AuthenticatedSessionController::class, 'store'])->middleware('throttle:tabo-login');
        Route::post('forgot-password', [PasswordResetController::class, 'store'])->middleware('throttle:tabo-recovery');
        Route::post('reset-password', [PasswordResetController::class, 'update'])->middleware('throttle:5,1,reset');

        Route::post('verify-email', [EmailVerificationController::class, 'update'])->middleware('throttle:10,1,verify');
        Route::post('resend-verification', [EmailVerificationController::class, 'store'])->middleware('throttle:5,1,resend');
        Route::post('logout', [AuthenticatedSessionController::class, 'destroy'])->middleware('auth');
    });

    Route::middleware(['auth', \App\Http\Middleware\EnsureVerifiedEmail::class])->group(function (): void {
        Route::get('customer/profile', [CustomerProfileController::class, 'show']);
        Route::put('customer/profile', [CustomerProfileController::class, 'update']);

        Route::middleware(EnsureCustomerOnboarded::class)->group(function (): void {
            Route::get('orders', [CustomerOrderController::class, 'index']);
            Route::post('orders', [CustomerOrderController::class, 'store']);
            Route::get('orders/{order}/payment-qr', [WalletPaymentController::class, 'image'])->whereNumber('order');
            Route::post('orders/{order}/payment-report', [WalletPaymentController::class, 'report'])->middleware('throttle:12,1,wallet-report')->whereNumber('order');
            Route::post('orders/{order}/review', [StoreReviewController::class, 'store'])->whereNumber('order');
        });

        Route::get('messages', [OrderMessagingController::class, 'index']);
        Route::get('orders/{order}/messages', [OrderMessagingController::class, 'show'])->whereNumber('order');
        Route::post('orders/{order}/messages', [OrderMessagingController::class, 'store'])->middleware('throttle:30,1,message-send')->whereNumber('order');
        Route::post('orders/{order}/messages/read', [OrderMessagingController::class, 'read'])->whereNumber('order');

        Route::prefix('seller')->middleware(EnsureStoreWorkspace::class)->group(function (): void {
            Route::get('orders', [SellerOrderController::class, 'index']);
            Route::patch('orders/{order}/payment', [WalletPaymentController::class, 'decide'])->whereNumber('order');
            Route::post('shop/wallet-qr', [WalletPaymentController::class, 'configure'])->middleware('throttle:6,1,wallet-upload');
            Route::get('shop/wallet-qr', [WalletPaymentController::class, 'preview']);
            Route::patch('orders/{order}/status', [SellerOrderController::class, 'update'])->whereNumber('order');
            Route::get('shop', [SellerShopController::class, 'show']);
            Route::put('shop', [SellerShopController::class, 'update']);
            Route::post('menu', [SellerShopController::class, 'createItem']);
            Route::patch('menu/{item}', [SellerShopController::class, 'updateItem'])->whereNumber('item');
            Route::get('reviews', [StoreReviewController::class, 'index']);
        });

        Route::prefix('admin')->middleware('can:review-tabo-shops')->group(function (): void {
            Route::get('dashboard', [OperationsController::class, 'dashboard']);
            Route::get('users', [OperationsController::class, 'users']);
            Route::get('audit', [OperationsController::class, 'audit']);
        });
    });

    Route::post('store-registration', [SellerStoreApplicationController::class, 'register'])
        ->middleware('throttle:8,1,store-register');
    Route::get('store-images/{shop}/{kind}', [SellerStoreApplicationController::class, 'image'])
        ->whereNumber('shop')->whereIn('kind', ['profile', 'cover']);

    Route::middleware(['auth', \App\Http\Middleware\EnsureVerifiedEmail::class])->group(function (): void {
        Route::get('store/application', [SellerStoreApplicationController::class, 'show']);
        Route::post('store/onboarding', [SellerStoreApplicationController::class, 'onboard'])
            ->middleware('throttle:10,1');

        Route::prefix('admin')->middleware('can:review-tabo-shops')->group(function (): void {
            Route::post('store-invitations', [AdminStoreApplicationController::class, 'invite']);
            Route::get('store-applications', [AdminStoreApplicationController::class, 'index']);
            Route::get('store-applications/{shop}/document', [AdminStoreApplicationController::class, 'document'])->whereNumber('shop');
            Route::patch('store-applications/{shop}/status', [AdminStoreApplicationController::class, 'status'])->whereNumber('shop');
        });
    });
});
