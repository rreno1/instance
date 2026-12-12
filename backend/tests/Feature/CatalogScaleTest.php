<?php

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

uses(RefreshDatabase::class);

function makeScaleShop(string $name, array $attributes = []): int
{
    return DB::table('shops')->insertGetId($attributes + [
        'owner_id' => User::factory()->create()->id,
        'name' => $name,
        'status' => 'approved',
        'is_open' => true,
        'onboarded_at' => now(),
        'wallet_qr_path' => 'private/shop/never-in-response.png',
    ]);
}

test('catalog limits products rather than stores and uses a stable exclusive cursor', function () {
    $shop = makeScaleShop('Large Shop');
    $hidden = makeScaleShop('Suspended Shop', ['status' => 'suspended']);

    for ($i = 1; $i <= 72; $i++) {
        DB::table('menu_items')->insert([
            'shop_id' => $i % 16 === 0 ? $hidden : $shop,
            'name' => "Item {$i}",
            'description' => $i === 72 ? 'Broth 25% less salt' : null,
            'price_cents' => $i * 100,
            'is_available' => $i % 17 !== 0,
        ]);
    }

    $ids = [];
    $cursor = 0;
    do {
        $r = $this->getJson('/api/v1/catalog?after='.$cursor)->assertOk();
        expect($r->headers->get('Cache-Control'))->toContain('public');
        expect($r->headers->has('Set-Cookie'))->toBeFalse();
        $r->assertJsonMissingPath('shops.0.wallet_qr_path');
        $page = collect($r->json('shops'))->flatMap(fn ($shop) => array_column($shop['items'], 'id'))->all();
        expect(count($page))->toBeLessThanOrEqual(30);
        $ids = [...$ids, ...$page];
        $cursor = $r->json('next_after');
    } while ($cursor !== null);

    expect($ids)->toBe(array_values(array_filter(range(1, 72), fn ($id) => $id % 16 !== 0 && $id % 17 !== 0)));
    $this->getJson('/api/v1/catalog?'.http_build_query(['q' => 'large 25%']))
        ->assertOk()->assertJsonPath('shops.0.items.0.name', 'Item 72')->assertJsonCount(1, 'shops.0.items');
    $this->getJson('/api/v1/catalog?mode=delivery')->assertOk()->assertJsonPath('shops', []);
    $this->getJson('/api/v1/catalog?after=-1')->assertUnprocessable();
});

test('cart catalog fetches only requested available items in a single public store', function () {
    $shop = makeScaleShop('Buyer Store');
    $other = makeScaleShop('Other Store');
    $closed = makeScaleShop('Closed Store', ['is_open' => false]);
    foreach ([[$shop, true], [$shop, false], [$other, true], [$closed, true]] as $i => [$id, $available]) {
        DB::table('menu_items')->insert([
            'shop_id' => $id, 'name' => 'Cart Item '.$i, 'price_cents' => 12500,
            'is_available' => $available,
        ]);
    }

    $path = '/api/v1/catalog/cart?'.http_build_query(['shop_id' => $shop, 'items' => [1, 2, 3, 4]]);
    $r = $this->getJson($path)->assertOk()->assertJsonCount(1, 'shops.0.items')
        ->assertJsonPath('shops.0.items.0.id', 1)->assertJsonPath('shops.0.items.0.price_cents', 12500);
    expect($r->headers->get('Cache-Control'))->toContain('no-store');
    $this->getJson('/api/v1/catalog/cart?'.http_build_query(['shop_id' => $closed, 'items' => [4]]))
        ->assertOk()->assertJsonPath('shops', []);
    $this->getJson('/api/v1/catalog/cart?'.http_build_query(['shop_id' => $shop, 'items' => range(1, 26)]))
        ->assertUnprocessable();
});

test('admin exact-email search preserves the gate and finds a single case-insensitive address', function () {
    User::factory()->create(['email' => 'buyer-00001@example.test']);
    User::factory()->create(['email' => 'buyer-00001-other@example.test']);
    $admin = User::factory()->create();
    $admin->forceFill(['is_admin' => true])->save();
    $path = '/api/v1/admin/users?'.http_build_query(['q' => 'BUYER-00001@example.test']);
    $this->getJson($path)->assertUnauthorized();
    $this->actingAs($admin)->getJson($path)->assertOk()->assertJsonPath('total', 1)
        ->assertJsonPath('data.0.email', 'buyer-00001@example.test');
});

test('seller work queue keeps older wallet reports visible without returning unbounded history', function () {
    $seller = User::factory()->create()->forceFill(['role' => 'store']);
    $seller->save();
    $buyer = User::factory()->create();
    $shop = makeScaleShop('Busy Store', ['owner_id' => $seller->id]);
    foreach (range(1, 105) as $i) {
        DB::table('orders')->insert([
            'id' => $i,
            'buyer_id' => $buyer->id,
            'shop_id' => $shop,
            'request_id' => (string) \Illuminate\Support\Str::uuid(),
            'request_hash' => str_repeat('0', 64),
            'shop_name' => 'Busy Store',
            'method' => 'pickup',
            'phone' => '00000000000',
            'status' => $i <= 2 ? 'accepted' : 'placed',
            'payment_preference' => $i <= 2 ? 'e_wallet' : 'cash',
            'wallet_payment_status' => $i <= 2 ? 'reported' : null,
            'subtotal_cents' => 5000,
            'delivery_fee_cents' => 0,
            'total_cents' => 5000,
        ]);
    }
    $this->actingAs($seller)->getJson('/api/v1/seller/orders')->assertOk()
        ->assertJsonCount(100, 'orders')->assertJsonPath('orders.0.id', 1)
        ->assertJsonPath('orders.1.id', 2)->assertJsonPath('orders.2.id', 3)
        ->assertJsonPath('orders.99.id', 100);
});


test('store-first catalog paginates stores and a selected store has its own complete menu', function () {
    $one = makeScaleShop('First Kitchen');
    $two = makeScaleShop('Second Kitchen');
    $closed = makeScaleShop('Closed Kitchen', ['is_open' => false]);
    foreach (range(1, 35) as $i) {
        DB::table('menu_items')->insert(['shop_id' => $one, 'name' => 'Rice '.$i, 'price_cents' => 9900, 'is_available' => true]);
    }
    foreach ([$two, $closed] as $shop) {
        DB::table('menu_items')->insert(['shop_id' => $shop, 'name' => 'Coffee', 'price_cents' => 6500, 'is_available' => true]);
    }
    $this->getJson('/api/v1/catalog?view=stores')->assertOk()->assertJsonCount(2, 'shops')
        ->assertJsonPath('shops.0.id', $one)->assertJsonPath('shops.0.items', [])
        ->assertJsonMissingPath('shops.0.wallet_qr_path')->assertJsonPath('shops.1.id', $two);
    $this->getJson('/api/v1/catalog?view=stores&q=coffee')->assertOk()
        ->assertJsonCount(1, 'shops')->assertJsonPath('shops.0.id', $two);
    $r = $this->getJson('/api/v1/catalog?shop_id='.$one)->assertOk()->assertJsonCount(30, 'shops.0.items');
    $this->getJson('/api/v1/catalog?shop_id='.$one.'&after='.$r->json('next_after'))->assertOk()
        ->assertJsonCount(5, 'shops.0.items')->assertJsonPath('next_after', null);
    $this->getJson('/api/v1/catalog?shop_id='.$closed)->assertOk()->assertJsonPath('shops', []);
});
