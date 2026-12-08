<?php

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

Route::get('/landing', function () {
    return response()->file(base_path('../frontend/index.html'), [
        'Content-Type' => 'text/html; charset=UTF-8',
        'Cache-Control' => 'public, max-age=300',
        'Content-Security-Policy' => "default-src 'none'; style-src 'self'; base-uri 'none'; form-action 'none'; frame-ancestors 'none'",
        'X-Content-Type-Options' => 'nosniff',
        'Referrer-Policy' => 'no-referrer',
    ]);
})->name('landing')->withoutMiddleware('web');

Route::get('/landing-assets/landing.css', function (Request $request) {
    $response = response()->file(base_path('../frontend/assets/landing.css'), [
        'Content-Type' => 'text/css; charset=UTF-8',
        'Cache-Control' => 'public, max-age=300',
        'X-Content-Type-Options' => 'nosniff',
    ]);
    $response->setAutoEtag();
    $response->isNotModified($request);

    return $response;
})->withoutMiddleware('web');
