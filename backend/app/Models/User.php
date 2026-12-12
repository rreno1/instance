<?php

namespace App\Models;

use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;
use App\Notifications\VerifyAccountCode;
use Illuminate\Auth\Events\Verified;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;
use Database\Factories\UserFactory;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

#[Fillable(['name', 'email', 'password'])]
#[Hidden(['password', 'remember_token'])]
class User extends Authenticatable implements MustVerifyEmail
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

    protected $attributes = ['role' => 'customer', 'is_admin' => false];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'is_admin' => 'boolean',
            'password' => 'hashed',
        ];
    }

    public static function mailReady(): bool
    {
        return app()->environment(['local', 'testing']) ||
            (config('app.auth_mail_ready') && ! in_array(config('mail.default'), ['log', 'array'], true));
    }

    public static function normalizeEmail(Request $request): void
    {
        $email = $request->input('email');
        if (is_string($email)) {
            $request->merge(['email' => Str::lower(trim($email))]);
        }
    }

    public static function newPasswordRules(): array
    {
        return ['bail', 'required', 'string', 'max:128', Password::min(15), function ($attribute, $value, $fail): void {
            if (str_contains($value, chr(0)) || self::tooLongForBcrypt($value)) {
                $fail('Use a shorter password or passphrase.');
            }
        }];
    }

    public static function tooLongForBcrypt(string $password): bool
    {
        return config('hashing.driver', 'bcrypt') === 'bcrypt' && strlen($password) > 72;
    }

    public static function sessionUser(?User $user): ?array
    {
        if (! $user) {
            return null;
        }
        $role = $user->is_admin ? 'admin' : ($user->role ?? 'customer');
        $shop = $role === 'store' ? Shop::query()->where('owner_id', $user->id)->first() : null;

        return [
            'id' => $user->id,
            'name' => $user->name,
            'email' => $user->email,
            'is_admin' => (bool) $user->is_admin,
            'email_verified' => $user->hasVerifiedEmail(),
            'role' => $role,
            'onboarding_complete' => $role === 'customer'
                ? CustomerProfile::query()->where('customer_id', $user->id)->exists()
                : ($role === 'admin' || ($shop && $shop->onboarded_at !== null)),
            'store_status' => $shop?->status,
        ];
    }

    public static function sendVerificationCode(User $user): bool
    {
        $code = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
        $digest = self::verificationDigest($user, $code);
        $issued = DB::transaction(function () use ($user, $digest): bool {
            $locked = User::query()->whereKey($user->id)->lockForUpdate()->firstOrFail();
            if ($locked->hasVerifiedEmail()) {
                return false;
            }

            DB::table('email_verification_codes')->updateOrInsert(['user_id' => $user->id], [
                'digest' => $digest, 'expires_at' => now()->addMinutes(10), 'attempts' => 0,
            ]);

            return true;
        }, 3);

        if (! $issued) {
            return true;
        }

        try {
            $user->notify(new VerifyAccountCode($code));

            return true;
        } catch (TransportExceptionInterface) {
            DB::table('email_verification_codes')->where('user_id', $user->id)->where('digest', $digest)->delete();
            Log::warning('Tabo verification email delivery failed.');

            return false;
        }
    }

    public static function verifyCode(User $user, string $code): bool
    {
        return DB::transaction(function () use ($user, $code): bool {
            $locked = User::query()->whereKey($user->id)->lockForUpdate()->firstOrFail();
            if ($locked->hasVerifiedEmail()) {
                return false;
            }

            $query = DB::table('email_verification_codes')->where('user_id', $user->id);
            $entry = $query->lockForUpdate()->first();
            if (! $entry || now()->gte($entry->expires_at) || $entry->attempts >= 5) {
                return false;
            }

            if (! hash_equals($entry->digest, self::verificationDigest($user, $code))) {
                $query->increment('attempts');

                return false;
            }

            $locked->markEmailAsVerified();
            $query->delete();
            DB::afterCommit(fn () => event(new Verified($locked)));

            return true;
        }, 3);
    }

    private static function verificationDigest(User $user, string $code): string
    {
        return hash_hmac('sha256', $user->id.':'.$code, config('app.key'));
    }
}
