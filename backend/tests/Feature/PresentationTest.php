<?php

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

test('the public landing page replaces operational browser pages', function () {
    $page = $this->get('/')->assertOk()->assertSee('Your local favorites.')->assertHeader('X-Content-Type-Options', 'nosniff');
    expect($page->headers->get('Content-Security-Policy'))->toContain("frame-ancestors 'none'");
    expect($page->headers->has('Set-Cookie'))->toBeFalse();
    $this->get('/landing')->assertRedirect('/');
    foreach (['/cart', '/orders', '/admin', '/seller/shop', '/auth/login', '/auth/register', '/onboarding'] as $path) {
        $this->get($path)->assertNotFound();
    }
    foreach (['/auth/reset-password', '/store/register'] as $path) {
        $this->get($path)->assertOk()->assertSee('Keep the complete link private.');
    }
});

test('the api preserves verified email and onboarding gates', function () {
    $this->getJson('/api/v1/session')->assertExactJson(['user' => null]);
    $this->getJson('/api/v1/orders')->assertUnauthorized();
    $this->actingAs(User::factory()->unverified()->create())->getJson('/api/v1/orders')->assertForbidden();
    $this->actingAs(User::factory()->create())->getJson('/api/v1/orders')->assertForbidden();
    $this->getJson('/api/v1/admin/dashboard')->assertForbidden();
    $this->getJson('/api/v1/csrf-token')->assertNotFound();
});
