<?php

use App\Http\Controllers\Admin\StoreApplicationController as AdminStoreApplicationController;
use App\Http\Controllers\Seller\StoreApplicationController as SellerStoreApplicationController;
use Illuminate\Support\Facades\Route;

Route::post('store-registration', [SellerStoreApplicationController::class, 'register'])
    ->middleware(['guest', 'throttle:8,1,store-register']);
Route::get('store-images/{shop}/{kind}', [SellerStoreApplicationController::class, 'image'])
    ->whereNumber('shop')->whereIn('kind', ['profile', 'cover']);

Route::middleware(['auth', 'verified'])->group(function (): void {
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
