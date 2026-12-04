<?php

use App\Http\Controllers\Admin\ShopController as AdminShopController;
use App\Http\Controllers\Customer\OrderController as CustomerOrderController;
use App\Http\Controllers\PublicCatalog\CatalogController;
use App\Http\Controllers\Seller\OrderController as SellerOrderController;
use App\Http\Controllers\Seller\ShopController as SellerShopController;
use Illuminate\Support\Facades\Route;

Route::get('catalog', [CatalogController::class, 'index']);

Route::middleware(['auth', 'verified'])->group(function (): void {
    Route::get('orders', [CustomerOrderController::class, 'index']);
    Route::post('orders', [CustomerOrderController::class, 'store']);
    Route::prefix('seller')->group(function (): void {
        Route::get('orders', [SellerOrderController::class, 'index']);
        Route::patch('orders/{order}/status', [SellerOrderController::class, 'update'])->whereNumber('order');
        Route::get('shop', [SellerShopController::class, 'show']);
        Route::put('shop', [SellerShopController::class, 'update']);
        Route::post('menu', [SellerShopController::class, 'createItem']);
        Route::patch('menu/{item}', [SellerShopController::class, 'updateItem'])->whereNumber('item');
    });

    Route::prefix('admin')->middleware('can:review-tabo-shops')->group(function (): void {
        Route::get('shops', [AdminShopController::class, 'index']);
        Route::patch('shops/{shop}/status', [AdminShopController::class, 'review'])->whereNumber('shop');
    });
});
