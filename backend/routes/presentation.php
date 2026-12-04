<?php

use App\Services\AccountSettings;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

$frontend = base_path('../frontend');
$pages = [
    '/' => ['index.php', 'home', []],
    '/orders' => ['customer/orders.php', 'orders', ['auth', 'verified']],
    '/seller/orders' => ['seller/orders.php', 'seller.orders', ['auth', 'verified']],
    '/seller/shop' => ['seller/shop.php', 'seller.shop', ['auth', 'verified']],
    '/admin' => ['admin/index.php', 'admin', ['auth', 'verified', 'can:review-tabo-shops']],
    '/auth/login' => ['auth/login.php', 'login', []],
    '/auth/register' => ['auth/register.php', 'register', []],
    '/auth/verify-email' => ['auth/verify-email.php', 'verification.notice', ['auth']],
    '/auth/forgot-password' => ['auth/forgot-password.php', 'password.request', []],
    '/auth/reset-password' => ['auth/reset-password.php', 'password.reset', []],
];

foreach ($pages as $url => [$template, $name, $middleware]) {
    Route::get($url, function (Request $request) use ($frontend, $template) {
        $taboNonce = base64_encode(random_bytes(24));
        $taboAuthMailReady = AccountSettings::mailReady();
        $taboSession = AccountSettings::sessionUser($request->user());

        ob_start();
        require $frontend.'/'.$template;

        return response(ob_get_clean())->withHeaders([
            'Content-Type' => 'text/html; charset=UTF-8',
            'Cache-Control' => 'private, no-store',
            'Content-Security-Policy' => "default-src 'self'; script-src 'nonce-{$taboNonce}'; style-src 'self'; img-src 'self' https: data:; object-src 'none'; base-uri 'self'; form-action 'self'; frame-ancestors 'none'",
            'X-Content-Type-Options' => 'nosniff',
            'Referrer-Policy' => 'no-referrer',
        ]);
    })->name($name)->middleware($middleware);
}

foreach (['tabo.css', 'tailwind-build.css'] as $asset) {
    Route::get('/assets/'.$asset, function () use ($frontend, $asset) {
        $file = $frontend.'/assets/'.$asset;
        abort_unless(is_file($file), 404);

        return response()->file($file, ['Content-Type' => 'text/css; charset=UTF-8']);
    });
}
