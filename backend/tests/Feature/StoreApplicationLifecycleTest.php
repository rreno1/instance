<?php

namespace Tests\Feature;

use App\Models\User;
use App\Notifications\VerifyAccountCode;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

final class StoreApplicationLifecycleTest extends TestCase
{
    use RefreshDatabase;

    public function test_invitation_is_email_bound_single_use_and_expires(): void
    {
        Notification::fake();
        Storage::fake('local');
        $admin = $this->admin();
        $customer = User::factory()->create();
        $this->actingAs($customer)->postJson('/api/v1/admin/store-invitations', ['email' => 'store@example.test'])->assertForbidden();
        $token = $this->token($admin, 'store@example.test');
        $this->assertDatabaseHas('store_invitations', ['token_digest' => hash('sha256', $token)]);
        Notification::assertNothingSent();
        Auth::guard()->forgetUser();

        $this->postJson('/api/v1/store-registration', $this->form($token, 'different@example.test'))
            ->assertUnprocessable()->assertJsonValidationErrors('token');
        $this->assertDatabaseCount('shops', 0);
        $this->postJson('/api/v1/store-registration', $this->form($token, 'STORE@example.test'))
            ->assertCreated()->assertJsonPath('verification_sent', true);
        $owner = User::query()->where('email', 'store@example.test')->firstOrFail();
        $this->assertGuest();
        $this->assertSame('store', $owner->role);
        $this->assertFalse($owner->hasVerifiedEmail());
        Notification::assertSentTo($owner, VerifyAccountCode::class);
        $this->postJson('/api/v1/store-registration', $this->form($token, 'store@example.test'))
            ->assertUnprocessable()->assertJsonValidationErrors('token');

        $expired = $this->token($admin, 'expired@example.test');
        Auth::guard()->forgetUser();
        $this->travel(4)->days();
        $this->postJson('/api/v1/store-registration', $this->form($expired, 'expired@example.test'))
            ->assertUnprocessable()->assertJsonValidationErrors('token');
        $this->assertDatabaseCount('shops', 1);
    }

    public function test_verified_approval_and_onboarding_unlock_workspace_status_then_suspension_hides_assets(): void
    {
        Notification::fake();
        Storage::fake('local');
        $admin = $this->admin();
        $token = $this->token($admin, 'owner@example.test');
        Auth::guard()->forgetUser();
        $this->postJson('/api/v1/store-registration', $this->form($token, 'owner@example.test'))->assertCreated();
        $owner = User::query()->where('email', 'owner@example.test')->firstOrFail();
        $shop = DB::table('shops')->where('owner_id', $owner->id)->first();
        $status = "/api/v1/admin/store-applications/{$shop->id}/status";
        $document = "/api/v1/admin/store-applications/{$shop->id}/document";
        $this->actingAs(User::factory()->create())->getJson($document)->assertForbidden();
        $this->actingAs($admin)->getJson('/api/v1/admin/store-applications')
            ->assertOk()->assertJsonPath('data.0.has_business_document', true)
            ->assertJsonMissingPath('data.0.business_document_path');
        $this->getJson($document)->assertOk()->assertHeader('Content-Type', 'application/octet-stream');
        $this->patchJson($status, ['status' => 'approved'])->assertConflict();

        $owner->markEmailAsVerified();
        $this->actingAs($owner)->getJson('/api/v1/store/application')->assertOk()->assertJsonPath('shop.status', 'pending');
        $this->postJson('/api/v1/store/onboarding', $this->onboarding())->assertConflict();
        $proof = Storage::disk('local')->get($shop->business_document_path);
        Storage::disk('local')->delete($shop->business_document_path);
        $this->actingAs($admin)->patchJson($status, ['status' => 'approved'])->assertConflict();
        Storage::disk('local')->put($shop->business_document_path, $proof);
        $this->patchJson($status, ['status' => 'approved'])->assertOk();
        $this->patchJson($status, ['status' => 'rejected'])->assertConflict();
        $this->assertDatabaseHas('shops', ['id' => $shop->id, 'status' => 'approved', 'onboarded_at' => null, 'is_open' => false]);

        $this->actingAs($owner)->postJson('/api/v1/store/onboarding', array_replace($this->onboarding(), [
            'contact_phone' => '-------',
        ]))->assertUnprocessable()->assertJsonValidationErrors('contact_phone');
        $this->assertNull(DB::table('shops')->where('id', $shop->id)->value('onboarded_at'));

        $url = $this->actingAs($owner)->postJson('/api/v1/store/onboarding', $this->onboarding())
            ->assertOk()->assertJsonPath('shop.is_open', false)->json('shop.profile_image_url');
        $this->assertNotNull(DB::table('shops')->where('id', $shop->id)->value('onboarded_at'));
        $this->get($url)->assertOk()->assertHeader('Content-Type', 'image/png');
        $this->actingAs($admin)->patchJson($status, ['status' => 'suspended', 'reason' => 'Policy review'])->assertOk();
        $this->get($url)->assertNotFound();
        $this->assertDatabaseHas('store_application_audits', [
            'shop_id' => $shop->id, 'actor_id' => $admin->id, 'from_status' => 'approved',
            'to_status' => 'suspended', 'action' => 'suspended',
        ]);
    }

    private function admin(): User
    {
        $admin = User::factory()->create();
        $admin->forceFill(['is_admin' => true])->save();

        return $admin;
    }

    private function token(User $admin, string $email): string
    {
        $url = $this->actingAs($admin)->postJson('/api/v1/admin/store-invitations', ['email' => $email])
            ->assertCreated()->json('url');
        parse_str((string) parse_url($url, PHP_URL_FRAGMENT), $params);

        return $params['token'];
    }

    private function form(string $token, string $email): array
    {
        return [
            'token' => $token, 'email' => $email, 'name' => 'Example Seller',
            'store_name' => 'Example Store', 'password' => 'testing-passphrase',
            'password_confirmation' => 'testing-passphrase',
            'business_document' => UploadedFile::fake()->createWithContent('proof.pdf', "%PDF-1.4\n%%EOF\n"),
        ];
    }

    private function onboarding(): array
    {
        $png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+jK1sAAAAASUVORK5CYII=');

        return [
            'name' => 'Example Store', 'description' => 'Local groceries', 'contact_phone' => '09123456789',
            'pickup_address' => '1 Example Road', 'offers_pickup' => true, 'offers_delivery' => false,
            'profile_image' => UploadedFile::fake()->createWithContent('profile.png', $png),
            'cover_image' => UploadedFile::fake()->createWithContent('cover.png', $png),
        ];
    }
}
