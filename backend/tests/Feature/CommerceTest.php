<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

final class CommerceTest extends TestCase
{
    use RefreshDatabase;

    public function test_shop_approval_then_order_uses_menu_prices_and_supports_an_identical_retry(): void
    {
        $seller = User::factory()->create();
        $buyer = User::factory()->create();
        $admin = User::factory()->create();
        DB::table('users')->where('id', $admin->id)->update(['is_admin' => true]);
        $admin->refresh();

        $details = ['name' => 'Example Kitchen', 'offers_pickup' => true, 'offers_delivery' => true,
            'delivery_fee_cents' => 6000, 'is_open' => true];
        $shop = $this->actingAs($seller)->putJson('/api/v1/seller/shop', $details)
            ->assertCreated()->assertJsonPath('shop.status', 'pending')->json('shop.id');
        $item = $this->postJson('/api/v1/seller/menu', [
            'name' => 'Rice', 'price_cents' => 12500, 'is_available' => true,
        ])->assertCreated()->json('item.id');
        $this->getJson('/api/v1/catalog')->assertJsonCount(0, 'shops');
        $this->actingAs($admin)->patchJson("/api/v1/admin/shops/{$shop}/status", ['status' => 'approved'])->assertOk();
        $this->actingAs($seller)->putJson('/api/v1/seller/shop', $details)->assertOk();
        $this->getJson('/api/v1/catalog')->assertJsonPath('shops.0.items.0.id', $item);

        $request = ['shop_id' => $shop, 'method' => 'delivery', 'items' => [['id' => $item, 'quantity' => 2]],
            'phone' => '09123456789', 'delivery_address' => '1 Example Street', 'note' => 'At the gate',
            'request_id' => (string) Str::uuid()];
        $order = $this->actingAs($buyer)->postJson('/api/v1/orders', $request)
            ->assertCreated()->assertJsonPath('total_cents', 31000)->json('id');
        $this->postJson('/api/v1/orders', $request)->assertOk()->assertJsonPath('id', $order);
        $this->assertDatabaseCount('orders', 1);
        $this->getJson('/api/v1/orders')->assertJsonMissingPath('orders.0.phone');

        $this->actingAs($seller)->getJson('/api/v1/seller/orders')
            ->assertJsonPath('orders.0.delivery_address', '1 Example Street')
            ->assertJsonPath('orders.0.phone', '09123456789')
            ->assertJsonPath('orders.0.next_statuses', ['accepted', 'rejected']);
        foreach (['accepted', 'preparing', 'out_for_delivery', 'completed'] as $status) {
            $this->patchJson("/api/v1/seller/orders/{$order}/status", ['status' => $status])
                ->assertOk()->assertJsonPath('status', $status);
        }
        $this->actingAs($buyer)->getJson('/api/v1/orders')->assertJsonPath('orders.0.status', 'completed');
    }
}
