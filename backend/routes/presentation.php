<?php

use App\Http\Controllers\Auth\GoogleController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

Route::get('/auth/google', [GoogleController::class, 'redirect'])->middleware('throttle:10,1');
Route::get('/auth/google/callback', [GoogleController::class, 'callback'])->middleware('throttle:10,1');
Route::post('/auth/logout', [GoogleController::class, 'logout']);

Route::get('/api/v1/csrf-token', function () {
    return response()->json(['token' => csrf_token()])->header('Cache-Control', 'no-store');
});
Route::get('/api/v1/session', function (Request $request) {
    $user = $request->user();

    return response()->json(['user' => $user ? [
        'id' => $user->id,
        'name' => $user->name,
        'is_admin' => (bool) $user->is_admin,
    ] : null])->header('Cache-Control', 'no-store');
});

$frontend = base_path('../frontend');
$pages = ['/' => 'index.php', '/orders' => 'customer/orders.php', '/seller/orders' => 'seller/orders.php', '/seller/shop' => 'seller/shop.php', '/admin' => 'admin/index.php'];
foreach ($pages as $url => $template) {
    if (! is_file($frontend.'/'.$template)) {
        continue;
    }

    Route::get($url, function () use ($frontend, $template) {
        $taboNonce = base64_encode(random_bytes(24));
        ob_start();
        require $frontend.'/'.$template;

        return response(ob_get_clean())->withHeaders([
            'Content-Type' => 'text/html; charset=UTF-8',
            'Cache-Control' => 'private, no-store',
            'Content-Security-Policy' => "default-src 'self'; script-src 'nonce-{$taboNonce}'; style-src 'self'; img-src 'self' https: data:; object-src 'none'; base-uri 'self'; form-action 'self'; frame-ancestors 'none'",
            'X-Content-Type-Options' => 'nosniff',
            'Referrer-Policy' => 'strict-origin-when-cross-origin',
        ]);
    });
}

foreach (['tabo.css', 'tailwind-build.css'] as $asset) {
    Route::get('/assets/'.$asset, function () use ($frontend, $asset) {
        $file = $frontend.'/assets/'.$asset;
        abort_unless(is_file($file), 404);

        return response()->file($file, ['Content-Type' => 'text/css; charset=UTF-8']);
    });
}
