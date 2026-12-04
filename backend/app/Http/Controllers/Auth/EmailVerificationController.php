<?php

namespace App\Http\Controllers\Auth;

use App\Models\User;
use App\Services\AccountSettings;
use App\Services\EmailVerificationCodes;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;

final class EmailVerificationController
{
    public function store(Request $request, EmailVerificationCodes $codes): JsonResponse
    {
        abort_unless(AccountSettings::mailReady(), 503, 'Email delivery is not available yet.');
        $email = $this->email($request);
        RateLimiter::attempt('verify-resend:'.hash('sha256', $email), 1, function () use ($codes, $email): void {
            $user = User::query()->where('email', $email)->whereNull('email_verified_at')->first();
            if ($user) {
                $codes->send($user);
            }
        }, 60);

        return response()->json(['message' => 'If an unverified account matches, a verification code will be sent.'])
            ->header('Cache-Control', 'no-store');
    }

    public function update(Request $request, EmailVerificationCodes $codes): JsonResponse
    {
        $email = $this->email($request);
        $code = $request->validate(['code' => ['required', 'string', 'regex:/^[0-9]{6}$/']])['code'];
        $success = RateLimiter::attempt('verify-attempt:'.hash('sha256', $email), 10, function () use ($codes, $email, $code): bool {
            $user = User::query()->where('email', $email)->whereNull('email_verified_at')->first();

            return $user && $codes->verify($user, $code);
        }, 600);
        if (! $success) {
            throw ValidationException::withMessages(['code' => 'Invalid or expired code. Request a new code if needed.']);
        }

        return response()->json(['message' => 'Email verified. Sign in to continue.'])->header('Cache-Control', 'no-store');
    }

    private function email(Request $request): string
    {
        AccountSettings::normalizeEmail($request);

        return $request->validate(['email' => ['required', 'email', 'max:254']])['email'];
    }
}
