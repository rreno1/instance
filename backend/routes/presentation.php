<?php

use App\Http\Middleware\EnsureCustomerOnboarded;
use App\Http\Middleware\EnsureStoreWorkspace;
use App\Services\AccountSettings;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

$frontend = resource_path('legacy-web');
$customer = ['auth', 'verified:login', EnsureCustomerOnboarded::class];
$store = ['auth', 'verified:login', EnsureStoreWorkspace::class];
$admin = ['auth', 'verified:login', 'can:review-tabo-shops'];
$pages = [
    '/' => ['index.php', 'home', []],
    '/cart' => ['customer/cart.php', 'cart', []],
    '/orders' => ['customer/orders.php', 'orders', $customer],
    '/onboarding' => ['customer/onboarding.php', 'customer.onboarding', ['auth', 'verified:login']],
    '/messages' => ['messages.php', 'messages', ['auth', 'verified:login']],
    '/seller/orders' => ['seller/orders.php', 'seller.orders', $store],
    '/seller/shop' => ['seller/shop.php', 'seller.shop', $store],
    '/seller/reviews' => ['seller/reviews.php', 'seller.reviews', $store],
    '/store/register' => ['store/register.php', 'store.register', []],
    '/store/application' => ['store/application.php', 'store.application', ['auth', 'verified:login']],
    '/store/onboarding' => ['store/onboarding.php', 'store.onboarding', ['auth', 'verified:login']],
    '/admin' => ['admin/index.php', 'admin', $admin],
    '/admin/stores' => ['admin/stores.php', 'admin.stores', $admin],
    '/admin/users' => ['admin/users.php', 'admin.users', $admin],
    '/admin/audit' => ['admin/audit.php', 'admin.audit', $admin],
    '/auth/login' => ['auth/login.php', 'login', []],
    '/auth/register' => ['auth/register.php', 'register', []],
    '/auth/forgot-password' => ['auth/forgot-password.php', 'password.request', []],
    '/auth/reset-password' => ['auth/reset-password.php', 'password.reset', []],
];

foreach ($pages as $url => [$template, $name, $middleware]) {
    Route::get($url, function (Request $request) use ($frontend, $template, $name) {
        $taboNonce = base64_encode(random_bytes(24));
        $taboAuthMailReady = AccountSettings::mailReady();
        $taboSession = AccountSettings::sessionUser($request->user());

        if ($name === 'home' && ($taboSession['role'] ?? null) === 'customer' &&
            $taboSession['email_verified'] && ! $taboSession['onboarding_complete']) {
            return redirect()->route('customer.onboarding');
        }
        if ($name === 'customer.onboarding') {
            abort_unless(($taboSession['role'] ?? null) === 'customer', 403);
        }
        if (in_array($name, ['store.application', 'store.onboarding'], true)) {
            abort_unless(($taboSession['role'] ?? null) === 'store', 403);
            if ($name === 'store.onboarding' && $taboSession['store_status'] !== 'approved') {
                return redirect()->route('store.application');
            }
        }
        if ($name === 'messages') {
            abort_if(($taboSession['role'] ?? null) === 'admin', 403);
        }

        ob_start();
        require $frontend.'/'.$template;

        return response(ob_get_clean())->withHeaders([
            'Content-Type' => 'text/html; charset=UTF-8',
            'Cache-Control' => 'private, no-store',
            'Content-Security-Policy' => "default-src 'self'; script-src 'nonce-{$taboNonce}'; style-src 'self'; img-src 'self'; object-src 'none'; base-uri 'self'; form-action 'self'; frame-ancestors 'none'",
            'X-Content-Type-Options' => 'nosniff',
            'Referrer-Policy' => 'no-referrer',
        ]);
    })->name($name)->middleware($middleware);
}

foreach (['tabo.css', 'tailwind-build.css', 'demo-food.webp'] as $asset) {
    Route::get('/assets/'.$asset, function (Request $request) use ($frontend, $asset) {
        $file = $frontend.'/assets/'.$asset;
        abort_unless(is_file($file), 404);

        $response = response()->file($file, [
            'Content-Type' => $asset === 'demo-food.webp' ? 'image/webp' : 'text/css; charset=UTF-8',
            'Cache-Control' => 'public, max-age=300',
            'X-Content-Type-Options' => 'nosniff',
        ]);
        $response->setAutoEtag();
        $response->isNotModified($request);

        return $response;
    })->withoutMiddleware('web');
}
