<?php

namespace Tests\Feature;

use App\Models\CustomerProfile;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

final class OrderConversationsTest extends TestCase
{
    use RefreshDatabase;

    public function test_participants_have_private_threads_and_independent_read_counts(): void
    {
        [$buyer, $seller, $order, $shop] = $this->purchase();
        $path = "/api/v1/orders/{$order}/messages";
        $this->actingAs($this->customer())->getJson($path)->assertNotFound();
        $this->getJson('/api/v1/messages')->assertJsonCount(0, 'threads');
        $admin = User::factory()->create();
        $admin->forceFill(['is_admin' => true])->save();
        $this->actingAs($admin)->getJson($path)->assertForbidden();
        $first = $this->actingAs($buyer)->postJson($path, ['body' => 'Where is pickup?'])->assertCreated()->json('message.id');
        $second = $this->postJson($path, ['body' => 'I am arriving shortly.'])->assertCreated()->json('message.id');
        $this->getJson('/api/v1/messages')->assertJsonPath('threads.0.unread_count', 0);
        $this->actingAs($seller)->getJson('/api/v1/messages')->assertJsonPath('threads.0.unread_count', 2);
        $this->getJson($path)->assertJsonPath('messages.0.mine', false)->assertJsonMissingPath('messages.0.sender_id');
        $this->postJson($path.'/read', ['through_id' => $first])->assertOk()->assertJsonPath('unread_count', 1);
        $this->postJson($path.'/read', ['through_id' => $second])->assertOk()->assertJsonPath('unread_count', 0);
        $this->postJson($path, ['body' => 'Pickup counter.'])->assertCreated();
        $this->actingAs($buyer)->getJson($path)->assertJsonPath('unread_count', 1);
        DB::table('shops')->where('id', $shop)->update(['status' => 'suspended']);
        $this->getJson($path)->assertOk()->assertJsonPath('can_send', false);
        $this->postJson($path, ['body' => 'Is the shop open?'])->assertConflict();
    }

    public function test_a_completed_order_has_one_buyer_review_visible_to_the_store(): void
    {
        [$buyer, $seller, $order] = $this->purchase();
        $path = "/api/v1/orders/{$order}/review";
        $this->actingAs($buyer)->postJson($path, ['rating' => 5])->assertConflict();
        DB::table('orders')->where('id', $order)->update(['status' => 'completed']);
        $this->actingAs($this->customer())->postJson($path, ['rating' => 5])->assertNotFound();
        $this->actingAs($buyer)->postJson($path, ['rating' => 5, 'comment' => 'Accurate pickup time'])->assertCreated();
        $this->postJson($path, ['rating' => 4])->assertConflict();
        $this->getJson('/api/v1/seller/reviews')->assertForbidden();
        $this->actingAs($seller)->getJson('/api/v1/seller/reviews')->assertJsonCount(1, 'reviews')
            ->assertJsonPath('reviews.0.rating', 5)->assertJsonMissingPath('reviews.0.buyer_id');
    }

    private function customer(): User
    {
        $buyer = User::factory()->create();
        CustomerProfile::create(['customer_id' => $buyer->id, 'name' => 'Buyer', 'phone' => '09123456789', 'payment_preference' => 'cash']);

        return $buyer;
    }

    private function purchase(): array
    {
        $buyer = $this->customer();
        $seller = User::factory()->create();
        $seller->forceFill(['role' => 'store'])->save();
        $shop = DB::table('shops')->insertGetId(['owner_id' => $seller->id, 'name' => 'Test Store', 'status' => 'approved', 'onboarded_at' => now()]);
        $order = DB::table('orders')->insertGetId([
            'buyer_id' => $buyer->id, 'shop_id' => $shop, 'request_id' => (string) Str::uuid(),
            'request_hash' => str_repeat('0', 64), 'shop_name' => 'Test Store', 'method' => 'pickup',
            'subtotal_cents' => 5000, 'delivery_fee_cents' => 0, 'total_cents' => 5000, 'phone' => '00000000000',
        ]);

        return [$buyer, $seller, $order, $shop];
    }
}
