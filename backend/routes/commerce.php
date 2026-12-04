<?php

use App\Http\Controllers\Api\V1\CommerceController;
use App\Http\Controllers\Api\V1\ShopController;
use Illuminate\Support\Facades\Route;

Route::prefix('api/v1')->group(function (): void {
    Route::get('catalog', [CommerceController::class, 'catalog']);
    Route::middleware('auth')->group(function (): void {
        Route::get('orders', [CommerceController::class, 'buyerOrders']);
        Route::post('orders', [CommerceController::class, 'placeOrder']);
        Route::get('seller/orders', [CommerceController::class, 'sellerOrders']);
        Route::patch('seller/orders/{order}/status', [CommerceController::class, 'changeStatus'])->whereNumber('order');
        Route::get('seller/shop', [ShopController::class, 'sellerShop']);
        Route::put('seller/shop', [ShopController::class, 'saveShop']);
        Route::post('seller/menu', [ShopController::class, 'createItem']);
        Route::patch('seller/menu/{item}', [ShopController::class, 'updateItem'])->whereNumber('item');
        Route::get('admin/shops', [ShopController::class, 'adminShops']);
        Route::patch('admin/shops/{shop}/status', [ShopController::class, 'review'])->whereNumber('shop');
    });
});
