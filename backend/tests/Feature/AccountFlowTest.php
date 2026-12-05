<?php

namespace Tests\Feature;

use App\Models\User;
use App\Notifications\VerifyAccountCode;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

final class AccountFlowTest extends TestCase
{
    use RefreshDatabase;

    public function test_verification_has_no_standalone_page_or_navigation_link(): void
    {
        $this->get('/auth/verify-email')->assertNotFound();

        foreach (['/auth/register', '/store/register', '/auth/login'] as $page) {
            $this->get($page)->assertOk()
                ->assertSee('id="inline-verification" class="stack" hidden', false)
                ->assertDontSee('href="/auth/verify-email"', false)
                ->assertDontSee('auth-monogram');
        }

        $this->get('/')->assertOk()->assertDontSee('href="/auth/verify-email"', false);
        $this->actingAs(User::factory()->unverified()->create());
        $this->get('/onboarding')->assertRedirect('/auth/login');
        $this->getJson('/api/v1/orders')->assertForbidden();
    }

    public function test_registration_verification_and_session_login(): void
    {
        Notification::fake();
        $password = 'synthetic-password-1';
        $registration = [
            'name' => 'Example Person',
            'email' => 'Example@tabo.test',
            'password' => $password,
            'is_admin' => true,
        ];
        $created = $this->postJson('/api/v1/auth/register', $registration)->assertCreated()->assertJsonMissingPath('user')->json();
        $this->postJson('/api/v1/auth/register', array_replace($registration, ['name' => 'Duplicate']))
            ->assertCreated()->assertExactJson($created);
        $this->assertDatabaseCount('users', 1);
        $user = User::where('email', 'example@tabo.test')->firstOrFail();
        $this->assertGuest();
        $this->assertSame('customer', $user->role);
        $this->assertFalse($user->is_admin);
        $this->postJson('/api/v1/auth/login', ['email' => $user->email, 'password' => 'Incorrect passphrase'])->assertUnprocessable()
            ->assertJsonMissingPath('code');
        $this->postJson('/api/v1/auth/login', ['email' => $user->email, 'password' => $password])
            ->assertForbidden()->assertJsonPath('code', 'email_not_verified');
        $this->assertGuest();
        Notification::assertCount(1);
        $code = Notification::sent($user, VerifyAccountCode::class)->first()->code;
        $this->assertMatchesRegularExpression('/^[0-9]{6}$/', $code);
        $this->assertNotSame($code, DB::table('email_verification_codes')->where('user_id', $user->id)->value('digest'));
        $this->postJson('/api/v1/auth/verify-email', ['email' => $user->email, 'code' => $code])
            ->assertOk();
        $this->assertGuest();
        $this->assertDatabaseMissing('email_verification_codes', ['user_id' => $user->id]);
        $this->postJson('/api/v1/auth/verify-email', ['email' => $user->email, 'code' => $code])->assertUnprocessable();
        $this->postJson('/api/v1/auth/login', ['email' => $user->email, 'password' => $password])
            ->assertOk()->assertJsonPath('user.email_verified', true)->assertJsonPath('user.onboarding_complete', false);
        $this->getJson('/api/v1/orders')->assertForbidden();
        $this->get('/')->assertRedirect('/onboarding');
        $this->getJson('/api/v1/customer/profile')->assertOk()->assertJsonPath('profile', null);
        $this->putJson('/api/v1/customer/profile', [
            'name' => 'Example Person', 'phone' => '09123456789', 'payment_preference' => 'e_wallet',
        ])->assertOk()->assertJsonPath('profile.address', null);
        $this->getJson('/api/v1/session')->assertOk()->assertJsonPath('user.onboarding_complete', true);
        $this->getJson('/api/v1/orders')->assertOk();
    }

    public function test_new_password_has_a_15_character_minimum_and_valid_existing_passwords_are_not_changed(): void
    {
        Notification::fake();
        $this->postJson('/api/v1/auth/register', [
            'name' => 'Test Person', 'email' => 'new@tabo.test', 'password' => '14-characters!',
        ])->assertUnprocessable()->assertJsonValidationErrors('password');
        $this->assertDatabaseCount('users', 0);
        $user = User::factory()->create(['password' => 'old-password']);
        $this->postJson('/api/v1/auth/login', ['email' => $user->email, 'password' => 'old-password'])->assertOk();
    }

    public function test_reset_link_changes_password_and_revokes_sessions(): void
    {
        Notification::fake();
        $user = User::factory()->create();
        DB::table('sessions')->insert(['id' => 'synthetic-session', 'user_id' => $user->id, 'payload' => '', 'last_activity' => time()]);
        $unknown = $this->postJson('/api/v1/auth/forgot-password', ['email' => 'unknown@tabo.test'])->assertOk()->json();
        $this->postJson('/api/v1/auth/forgot-password', ['email' => $user->email])->assertOk()->assertExactJson($unknown);
        $token = Notification::sent($user, ResetPassword::class)->first()->token;
        $password = 'synthetic-password-2';
        $input = ['email' => $user->email, 'token' => $token, 'password' => $password];
        $this->postJson('/api/v1/auth/reset-password', array_replace($input, ['password' => 'short password']))
            ->assertUnprocessable()->assertJsonValidationErrors('password');
        $this->postJson('/api/v1/auth/reset-password', $input)->assertOk();
        $this->assertTrue(Hash::check($password, $user->fresh()->password));
        $this->assertDatabaseMissing('sessions', ['user_id' => $user->id]);
        $this->postJson('/api/v1/auth/reset-password', $input)->assertUnprocessable();
    }
}
