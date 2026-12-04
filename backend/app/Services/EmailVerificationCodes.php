<?php

namespace App\Services;

use App\Models\User;
use App\Notifications\VerifyAccountCode;
use Illuminate\Auth\Events\Verified;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;

final class EmailVerificationCodes
{
    public function send(User $user): bool
    {
        $code = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
        $digest = $this->digest($user, $code);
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

    public function verify(User $user, string $code): bool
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

            if (! hash_equals($entry->digest, $this->digest($user, $code))) {
                $query->increment('attempts');

                return false;
            }

            $locked->markEmailAsVerified();
            $query->delete();
            DB::afterCommit(fn () => event(new Verified($locked)));

            return true;
        }, 3);
    }

    private function digest(User $user, string $code): string
    {
        return hash_hmac('sha256', $user->id.':'.$code, config('app.key'));
    }
}
