<?php

namespace Tests\Feature;

use App\Models\CustomerProfile;
use App\Models\User;
use App\Http\Controllers\Commerce\WalletPaymentController;
use chillerlan\QRCode\QRCode;
use chillerlan\QRCode\QROptions;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

final class WalletPaymentTest extends TestCase
{
    use RefreshDatabase;

    public function test_only_owning_store_can_confirm_after_customer_reports(): void
    {
        Storage::fake('local');
        $seller = User::factory()->create(['role' => 'store']);
        $unrelatedStore = User::factory()->create(['role' => 'store']);
        $buyer = User::factory()->create();
        $otherBuyer = User::factory()->create();
        $this->profile($buyer);
        $this->profile($otherBuyer);
        $shop = $this->shop($seller);
        $this->shop($unrelatedStore);

        $this->actingAs($seller)->post('/api/v1/seller/shop/wallet-qr', [
            'wallet_qr' => $this->qr('540550.00'), 'wallet_owner_confirmed' => '1',
        ], ['Accept' => 'application/json'])->assertUnprocessable()->assertJsonValidationErrors('wallet_qr');
        $this->post('/api/v1/seller/shop/wallet-qr', [
            'wallet_qr' => $this->qr(), 'wallet_owner_confirmed' => '1',
        ], ['Accept' => 'application/json'])->assertOk()->assertJsonPath('has_wallet_qr', true);
        $this->get('/api/v1/seller/shop/wallet-qr')->assertOk()->assertHeader('Content-Type', 'image/png');

        $item = DB::table('menu_items')->insertGetId(['shop_id' => $shop, 'name' => 'Rice', 'price_cents' => 5000, 'is_available' => true]);
        $this->getJson('/api/v1/catalog')->assertJsonPath('shops.0.supports_wallet', true)->assertJsonMissingPath('shops.0.wallet_qr_path');
        $request = ['shop_id' => $shop, 'method' => 'pickup', 'items' => [['id' => $item, 'quantity' => 2]],
            'phone' => '09123456789', 'request_id' => (string) Str::uuid(), 'payment_method' => 'e_wallet'];
        $order = $this->actingAs($buyer)->postJson('/api/v1/orders', $request + ['wallet_payment_status' => 'paid'])
            ->assertCreated()->assertJsonPath('wallet_payment_status', 'unpaid')->assertJsonPath('total_cents', 10000)->json('id');
        $originalQr = DB::table('orders')->where('id', $order)->value('wallet_qr_path');
        $pay = "/api/v1/orders/{$order}/payment-report";
        $qr = "/api/v1/orders/{$order}/payment-qr";
        $decision = "/api/v1/seller/orders/{$order}/payment";
        $status = "/api/v1/seller/orders/{$order}/status";

        $this->get($qr)->assertNotFound();
        $this->postJson($pay, ['reference' => 'ABC123'])->assertConflict();
        $this->patchJson($decision, ['confirmed' => true, 'version' => 1])->assertForbidden();
        $this->actingAs($seller)->patchJson($status, ['status' => 'accepted'])->assertOk();
        $this->patchJson($status, ['status' => 'preparing'])->assertConflict();

        $this->post('/api/v1/seller/shop/wallet-qr', [
            'wallet_qr' => $this->qr('', 'TEST SHOP NEW'), 'wallet_owner_confirmed' => '1',
        ], ['Accept' => 'application/json'])->assertOk();
        $this->assertNotSame($originalQr, DB::table('shops')->where('id', $shop)->value('wallet_qr_path'));
        Storage::disk('local')->assertExists($originalQr);
        $this->actingAs($otherBuyer)->get($qr)->assertNotFound();
        $this->postJson($pay, ['reference' => 'ABC123'])->assertNotFound();
        $this->actingAs($buyer)->get($qr)->assertOk()->assertHeader('Content-Type', 'image/png');
        $this->postJson($pay, ['reference' => 'abc123'])->assertNoContent();
        $this->postJson($pay, ['reference' => 'ABC123'])->assertNoContent();
        $this->get($qr)->assertNotFound();
        $this->getJson('/api/v1/orders')->assertJsonPath('orders.0.wallet_payment_status', 'reported');
        $this->actingAs($unrelatedStore)->patchJson($decision, ['confirmed' => true, 'version' => 1])->assertNotFound();
        $this->actingAs($seller)->getJson('/api/v1/messages')->assertJsonPath('threads.0.unread_count', 1);
        $this->patchJson($decision, ['confirmed' => false, 'version' => 1])->assertNoContent();
        $this->patchJson($decision, ['confirmed' => false, 'version' => 1])->assertNoContent();
        $this->assertDatabaseHas('orders', ['id' => $order, 'wallet_payment_status' => 'not_found', 'wallet_reference' => null]);
        $this->actingAs($buyer)->postJson($pay, ['reference' => 'ABC123'])->assertNoContent();
        $this->actingAs($seller)->patchJson($decision, ['confirmed' => true, 'version' => 1])->assertConflict();
        $this->patchJson($decision, ['confirmed' => true, 'version' => 2])->assertNoContent();
        $this->patchJson($decision, ['confirmed' => true, 'version' => 2])->assertNoContent();
        $this->assertDatabaseCount('order_messages', 4);
        $this->patchJson($status, ['status' => 'preparing'])->assertOk();
        $this->actingAs($buyer)->getJson('/api/v1/orders')->assertJsonPath('orders.0.wallet_payment_status', 'paid');

        $request['request_id'] = (string) Str::uuid();
        $second = $this->actingAs($otherBuyer)->postJson('/api/v1/orders', $request)->assertCreated()->json('id');
        $this->actingAs($seller)->patchJson("/api/v1/seller/orders/{$second}/status", ['status' => 'accepted'])->assertOk();
        $this->actingAs($otherBuyer)->postJson("/api/v1/orders/{$second}/payment-report", ['reference' => 'ABC-123'])
            ->assertUnprocessable()->assertJsonValidationErrors('reference');

        $request['request_id'] = (string) Str::uuid();
        $request['payment_method'] = 'cash';
        $cash = $this->actingAs($buyer)->postJson('/api/v1/orders', $request)->assertCreated()->assertJsonPath('wallet_payment_status', null)->json('id');
        $this->postJson("/api/v1/orders/{$cash}/payment-report", ['reference' => 'CASH123'])->assertConflict();
    }

    public function test_store_can_upload_qr_during_onboarding_only_with_owner_attestation(): void
    {
        Storage::fake('local');
        $seller = User::factory()->create(['role' => 'store']);
        $shop = $this->shop($seller);
        DB::table('shops')->where('id', $shop)->update(['onboarded_at' => null, 'is_open' => false]);
        $form = fn () => [
            'name' => 'Example Kitchen', 'description' => 'Test store', 'contact_phone' => '09123456789',
            'offers_pickup' => '1', 'pickup_address' => '1 Test Lane', 'offers_delivery' => '0',
            'profile_image' => UploadedFile::fake()->image('profile.jpg'),
            'cover_image' => UploadedFile::fake()->image('cover.jpg'),
            'wallet_qr' => $this->qr(),
        ];
        $api = '/api/v1/store/onboarding';
        $this->actingAs($seller)->post($api, $form(), ['Accept' => 'application/json'])
            ->assertUnprocessable()->assertJsonValidationErrors('wallet_owner_confirmed');
        $this->post($api, $form() + ['wallet_owner_confirmed' => '1'], ['Accept' => 'application/json'])
            ->assertOk()->assertJsonMissingPath('shop.wallet_qr_path');
        $this->get('/api/v1/seller/shop/wallet-qr')->assertOk()->assertHeader('Content-Type', 'image/png');
    }

    private function profile(User $buyer): void
    {
        CustomerProfile::create(['customer_id' => $buyer->id, 'name' => 'Test Buyer', 'phone' => '09123456789', 'payment_preference' => 'e_wallet']);
    }

    private function shop(User $seller): int
    {
        return DB::table('shops')->insertGetId([
            'owner_id' => $seller->id, 'name' => 'Example Kitchen', 'status' => 'approved',
            'offers_pickup' => true, 'pickup_address' => '1 Test Lane', 'onboarded_at' => now(), 'is_open' => true,
        ]);
    }

    private function qr(string $amount = '', string $name = 'TEST SHOP'): UploadedFile
    {
        $payload = '00020101021126210017ph.test.synthetic5303608'.$amount.'5802PH59'.sprintf('%02d', strlen($name)).$name.'6004TEST6304';
        // Only synthetic IDs, no wallet or payment provider.
        $expected = (new \ReflectionMethod(WalletPaymentController::class, 'crc'))->invoke(null, $payload);
        $png = (new QRCode(new QROptions(['outputType' => QRCode::OUTPUT_IMAGE_PNG, 'outputBase64' => false])))->render($payload.$expected);

        return UploadedFile::fake()->createWithContent('wallet.png', $png);
    }
}
