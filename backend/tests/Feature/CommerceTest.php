<?php

namespace Tests\Feature;

use App\Models\CustomerProfile;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

final class CommerceTest extends TestCase
{
    use RefreshDatabase;

    public function test_outstanding_orders_are_not_hidden_by_newer_completed_history(): void
    {
        $seller = User::factory()->create();
        $seller->forceFill(['role' => 'store'])->save();
        $buyer = User::factory()->create();
        CustomerProfile::create(['customer_id' => $buyer->id, 'name' => 'Buyer', 'phone' => '09123456789', 'payment_preference' => 'cash']);
        $shop = DB::table('shops')->insertGetId([
            'owner_id' => $seller->id, 'name' => 'Example Kitchen', 'status' => 'approved',
            'offers_pickup' => true, 'onboarded_at' => now(), 'is_open' => true,
        ]);
        $base = [
            'buyer_id' => $buyer->id, 'shop_id' => $shop, 'shop_name' => 'Example Kitchen',
            'request_hash' => str_repeat('0', 64), 'method' => 'pickup', 'phone' => '09123456789',
            'subtotal_cents' => 100, 'delivery_fee_cents' => 0, 'total_cents' => 100,
            'payment_preference' => 'cash',
        ];
        $active = DB::table('orders')->insertGetId($base + ['request_id' => (string) Str::uuid(), 'status' => 'placed']);
        $history = [];
        for ($i = 0; $i < 105; $i++) {
            $history[] = $base + ['request_id' => (string) Str::uuid(), 'status' => 'completed'];
        }
        DB::table('orders')->insert($history);

        $this->actingAs($buyer)->getJson('/api/v1/orders')->assertOk()
            ->assertJsonCount(100, 'orders')->assertJsonPath('orders.0.id', $active);
        $this->actingAs($seller)->getJson('/api/v1/seller/orders')->assertOk()
            ->assertJsonCount(100, 'orders')->assertJsonPath('orders.0.id', $active);
    }

    public function test_active_store_orders_use_server_prices_and_preference_and_can_be_retried(): void
    {
        $seller = User::factory()->create();
        $seller->forceFill(['role' => 'store'])->save();
        $buyer = User::factory()->create();
        CustomerProfile::create(['customer_id' => $buyer->id, 'name' => 'Buyer', 'phone' => '09123456789', 'payment_preference' => 'e_wallet']);
        $shop = DB::table('shops')->insertGetId([
            'owner_id' => $seller->id, 'name' => 'Example Kitchen', 'status' => 'approved',
            'offers_pickup' => true, 'offers_delivery' => true, 'delivery_fee_cents' => 6000,
            'pickup_address' => '1 Test Lane', 'onboarded_at' => now(), 'is_open' => true,
        ]);
        $details = ['name' => 'Example Kitchen', 'offers_pickup' => true, 'offers_delivery' => true,
            'delivery_fee_cents' => 6000, 'is_open' => true];
        $this->actingAs($buyer)->putJson('/api/v1/seller/shop', $details)->assertForbidden();
        $this->actingAs($seller)->putJson('/api/v1/seller/shop', $details)->assertOk();
        $item = $this->postJson('/api/v1/seller/menu', [
            'name' => 'Rice', 'price_cents' => 12500, 'is_available' => true,
        ])->assertCreated()->json('item.id');
        $this->getJson('/api/v1/seller/shop?include_menu=0')->assertOk()->assertJsonCount(0, 'items')->assertJsonPath('shop.id', $shop)->assertJsonMissingPath('shop.cover_image_path');
        $this->getJson('/api/v1/seller/shop')->assertOk()->assertJsonPath('items.0.id', $item);
        $this->patchJson('/api/v1/seller/menu/'.$item, ['is_available' => false])->assertOk()
            ->assertJsonPath('item.name', 'Rice')->assertJsonPath('item.price_cents', 12500);
        $this->patchJson('/api/v1/seller/menu/'.$item, ['is_available' => true])->assertOk();
        $this->patchJson('/api/v1/seller/shop', ['is_open' => false])->assertOk();
        $this->assertDatabaseHas('shops', ['id' => $shop, 'name' => 'Example Kitchen', 'delivery_fee_cents' => 6000, 'is_open' => false]);
        $this->patchJson('/api/v1/seller/shop', ['is_open' => true])->assertOk();
        $this->getJson('/api/v1/catalog')->assertJsonPath('shops.0.items.0.id', $item);
        $request = ['shop_id' => $shop, 'method' => 'delivery', 'items' => [['id' => $item, 'quantity' => 2]],
            'phone' => '09123456789', 'delivery_address' => '1 Example Street', 'note' => 'At the gate',
            'request_id' => (string) Str::uuid()];
        $this->actingAs($buyer)->postJson('/api/v1/orders', $request + ['expected_total_cents' => 30000])
            ->assertUnprocessable()->assertJsonValidationErrors('expected_total_cents');
        $this->assertDatabaseCount('orders', 0);
        $request['expected_total_cents'] = 31000;
        $closed = (string) Str::uuid();
        $this->postJson('/api/v1/orders/resolve-request', ['request_id' => $closed])
            ->assertOk()->assertJsonPath('resolution', 'closed');
        $this->postJson('/api/v1/orders/resolve-request', ['request_id' => $closed])
            ->assertOk()->assertJsonPath('resolution', 'closed');
        $this->postJson('/api/v1/orders', array_replace($request, ['request_id' => $closed]))
            ->assertConflict();
        $this->assertDatabaseCount('orders', 0);
        $otherBuyer = User::factory()->create();
        CustomerProfile::create(['customer_id' => $otherBuyer->id, 'name' => 'Other', 'phone' => '09123456789', 'payment_preference' => 'cash']);
        $this->actingAs($otherBuyer)->postJson('/api/v1/orders/resolve-request', ['request_id' => $request['request_id']])->assertOk()->assertJsonPath('resolution', 'closed');
        $this->actingAs($buyer);
        $order = $this->actingAs($buyer)->postJson('/api/v1/orders', $request)
            ->assertCreated()->assertJsonPath('total_cents', 31000)->json('id');
        $this->postJson('/api/v1/orders', $request)->assertOk()->assertJsonPath('id', $order);
        $this->postJson('/api/v1/orders', array_replace($request, ['expected_total_cents' => 30000]))->assertConflict();
        $this->postJson('/api/v1/orders/resolve-request', ['request_id' => $request['request_id']])
            ->assertOk()->assertJsonPath('resolution', 'placed')->assertJsonPath('order.id', $order);
        $this->assertDatabaseCount('orders', 1);
        $this->getJson('/api/v1/orders')->assertJsonMissingPath('orders.0.phone')
            ->assertJsonPath('orders.0.delivery_address', '1 Example Street')
            ->assertJsonPath('orders.0.payment_preference', 'cash');

        $this->actingAs($seller)->getJson('/api/v1/seller/orders')
            ->assertJsonPath('orders.0.delivery_address', '1 Example Street')
            ->assertJsonPath('orders.0.phone', '09123456789')
            ->assertJsonPath('orders.0.next_statuses', ['accepted', 'rejected']);
        foreach (['accepted', 'preparing', 'out_for_delivery', 'completed'] as $status) {
            $this->patchJson("/api/v1/seller/orders/{$order}/status", ['status' => $status])
                ->assertOk()->assertJsonPath('status', $status);
            $this->patchJson("/api/v1/seller/orders/{$order}/status", ['status' => $status])
                ->assertOk()->assertJsonPath('status', $status);
        }
        $this->actingAs($buyer)->getJson('/api/v1/orders')->assertJsonPath('orders.0.status', 'completed')->assertJsonPath('orders.0.can_review', true);
        DB::table('shops')->where('id', $shop)->update(['status' => 'suspended']);
        $this->getJson('/api/v1/orders')->assertJsonPath('orders.0.can_review', false);
        $this->postJson('/api/v1/orders/'.$order.'/review', ['rating' => 5])->assertConflict();
    }
}
