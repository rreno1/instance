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

    public function test_registration_verification_and_token_login(): void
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
        $token = $this->postJson('/api/v1/auth/login', ['email' => $user->email, 'password' => $password])
            ->assertOk()->assertJsonPath('user.email_verified', true)->assertJsonPath('user.onboarding_complete', false)->json('token');
        $this->assertDatabaseHas('api_tokens', ['user_id' => $user->id, 'token_hash' => hash('sha256', $token)]);
        $this->withToken($token);
        $this->getJson('/api/v1/orders')->assertForbidden();
        $this->getJson('/api/v1/customer/profile')->assertOk()->assertJsonPath('profile', null);
        $this->putJson('/api/v1/customer/profile', [
            'name' => 'Example Person', 'phone' => '09123456789', 'payment_preference' => 'e_wallet',
        ])->assertOk()->assertJsonPath('profile.address', null);
        $this->getJson('/api/v1/session')->assertOk()->assertJsonPath('user.onboarding_complete', true);
        $this->getJson('/api/v1/orders')->assertOk();
        $this->postJson('/api/v1/auth/logout')->assertOk();
        $this->assertDatabaseMissing('api_tokens', ['token_hash' => hash('sha256', $token)]);
        $this->getJson('/api/v1/orders')->assertUnauthorized();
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
        DB::table('api_tokens')->insert(['user_id' => $user->id, 'token_hash' => hash('sha256', 'synthetic-token'), 'expires_at' => now()->addDay(), 'created_at' => now()]);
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
        $this->assertDatabaseMissing('api_tokens', ['user_id' => $user->id]);
        $this->postJson('/api/v1/auth/reset-password', $input)->assertUnprocessable();
    }

    public function test_reset_attempts_are_limited_across_ips_for_the_same_email(): void
    {
        $email = 'recovery@example.test';
        for ($i = 1; $i <= 5; $i++) {
            $this->withServerVariables(['REMOTE_ADDR' => '192.0.2.'.$i])
                ->postJson('/api/v1/auth/reset-password', [
                    'email' => $i % 2 ? strtoupper($email) : $email,
                    'token' => 'invalid-token',
                    'password' => 'a-synthetic-long-password',
                ])->assertUnprocessable();
        }
        $this->withServerVariables(['REMOTE_ADDR' => '192.0.2.6'])
            ->postJson('/api/v1/auth/reset-password', [
                'email' => $email,
                'token' => 'invalid-token',
                'password' => 'a-synthetic-long-password',
            ])->assertTooManyRequests();
    }

    public function test_expired_and_revoked_bearer_tokens_cannot_access_private_routes(): void
    {
        $user = User::factory()->create();
        $expired = str_repeat('a', 64);
        DB::table('api_tokens')->insert([
            'user_id' => $user->id, 'token_hash' => hash('sha256', $expired),
            'expires_at' => now()->subMinute(), 'created_at' => now()->subDay(),
        ]);
        $this->withToken($expired)->getJson('/api/v1/customer/profile')->assertUnauthorized();
        $this->app['auth']->forgetGuards();

        $active = str_repeat('b', 64);
        DB::table('api_tokens')->insert([
            'user_id' => $user->id, 'token_hash' => hash('sha256', $active),
            'expires_at' => now()->addDay(), 'created_at' => now(),
        ]);
        $this->withToken($active)->getJson('/api/v1/customer/profile')->assertOk();
        $this->app['auth']->forgetGuards();
        $this->postJson('/api/v1/auth/logout')->assertOk();
        $this->app['auth']->forgetGuards();
        $this->getJson('/api/v1/customer/profile')->assertUnauthorized();
    }
}
