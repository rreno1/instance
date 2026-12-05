<?php

use App\Http\Controllers\Admin\OperationsController;
use App\Http\Controllers\Commerce\OrderMessagingController;
use App\Http\Controllers\Commerce\WalletPaymentController;
use App\Http\Controllers\Customer\CustomerProfileController;
use App\Http\Controllers\Customer\OrderController as CustomerOrderController;
use App\Http\Controllers\PublicCatalog\CatalogController;
use App\Http\Controllers\Seller\OrderController as SellerOrderController;
use App\Http\Controllers\Seller\ShopController as SellerShopController;
use App\Http\Controllers\Seller\StoreReviewController;
use App\Http\Middleware\EnsureCustomerOnboarded;
use App\Http\Middleware\EnsureStoreWorkspace;
use Illuminate\Support\Facades\Route;

Route::get('catalog', [CatalogController::class, 'index']);

Route::middleware(['auth', 'verified'])->group(function (): void {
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
