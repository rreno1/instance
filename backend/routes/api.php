<?php

use App\Http\Controllers\PublicCatalog\CatalogController;
use App\Services\AccountSettings;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

Route::prefix('v1/catalog')->middleware('throttle:120,1,tabo-catalog')->group(function (): void {
    Route::get('/', [CatalogController::class, 'index']);
    Route::get('cart', [CatalogController::class, 'cart']);
});

Route::prefix('v1')->middleware(['web', 'throttle:120,1'])->group(function (): void {
    Route::get('csrf-token', function () {
        return response()->json(['token' => csrf_token()])->header('Cache-Control', 'no-store');
    });
    Route::get('session', function (Request $request) {
        return response()->json(['user' => AccountSettings::sessionUser($request->user())])
            ->header('Cache-Control', 'no-store');
    });

    require __DIR__.'/accounts.php';
    require __DIR__.'/commerce.php';
    require __DIR__.'/store-applications.php';
});
