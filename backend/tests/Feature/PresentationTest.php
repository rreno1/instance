<?php

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

test('catalog and role pages use the nonce-bearing Tabo frontend', function () {
    foreach (['/', '/orders', '/seller/orders', '/seller/shop', '/admin'] as $path) {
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
        'user' => ['id' => $user->id, 'name' => 'Synthetic customer', 'is_admin' => false],
    ]);
    $token = $this->getJson('/api/v1/csrf-token')->assertOk()->assertJsonStructure(['token']);
    expect($token->headers->get('Cache-Control'))->toContain('no-store');

    $this->post('/auth/logout')->assertRedirect('/');
    $this->assertGuest();
});

test('Google OAuth is off without provider credentials', function () {
    config(['services.google.client_id' => null, 'services.google.client_secret' => null]);
    $this->get('/auth/google')->assertServiceUnavailable();
});
