<?php

namespace App\Services;

use App\Models\CustomerProfile;
use App\Models\Shop;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;

final class AccountSettings
{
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
}
