<?php

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

test('catalog and role pages use the nonce-bearing Tabo frontend', function () {
    foreach (['/', '/cart', '/auth/login', '/auth/register', '/auth/forgot-password', '/auth/reset-password'] as $path) {
        $page = $this->get($path);
        $page->assertOk();
        expect($page->headers->get('Content-Security-Policy'))->toContain("frame-ancestors 'none'");
        expect($page->getContent())->toContain('nonce=');
    }
});

test('sessions expose only presentation fields and token responses are not cached', function () {
    $this->getJson('/api/v1/session')->assertOk()->assertExactJson(['user' => null]);

    $user = User::factory()->create(['name' => 'Synthetic customer']);
    $this->actingAs($user)->getJson('/api/v1/session')->assertOk()->assertExactJson([
        'user' => ['id' => $user->id, 'name' => 'Synthetic customer', 'email' => $user->email, 'is_admin' => false, 'email_verified' => true, 'role' => 'customer', 'onboarding_complete' => false, 'store_status' => null],
    ]);
    $token = $this->getJson('/api/v1/csrf-token')->assertOk()->assertJsonStructure(['token']);
    expect($token->headers->get('Cache-Control'))->toContain('no-store');

    $this->postJson('/api/v1/auth/logout')->assertOk();
    $this->assertGuest();
});

test('buyer, seller and admin stay behind the session and role gates', function () {
    $this->get('/orders')->assertRedirect('/auth/login');
    $unverified = User::factory()->unverified()->create();
    $this->actingAs($unverified)->getJson('/api/v1/orders')->assertForbidden();
    $verified = User::factory()->create();
    $this->actingAs($verified)->get('/orders')->assertRedirect('/onboarding');
    $this->get('/admin')->assertForbidden();
    $this->get('/auth/google')->assertNotFound();
});


test('checkout lives on the cart page rather than in the storefront summary', function () {
    $this->get('/')->assertOk()
        ->assertSee('id="cart-area"', false)
        ->assertSee('href="/cart"', false)
        ->assertDontSee('id="checkout"', false)
        ->assertDontSee('id="mobile-cart"', false);
    $this->get('/cart')->assertOk()
        ->assertSee('id="checkout"', false)
        ->assertSee('id="order-review"', false)
        ->assertSee('href="/auth/login?next=cart"', false);
});

test('landing preview is public and separate from operational screens', function () {
    $page = $this->get('/landing');
    $page->assertOk()->assertHeader('X-Content-Type-Options', 'nosniff');
    expect($page->headers->get('Content-Security-Policy'))->toContain("default-src 'none'");
    expect($page->baseResponse->getFile()->getContent())->toContain('id="headline"')->not->toContain('id="checkout"');
    $this->get('/landing-assets/landing.css')->assertOk()->assertHeader('Content-Type', 'text/css; charset=UTF-8');
});
