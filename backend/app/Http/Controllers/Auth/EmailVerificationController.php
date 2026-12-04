<?php

namespace App\Http\Controllers\Auth;

use App\Services\AccountSettings;
use App\Services\EmailVerificationCodes;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

final class EmailVerificationController
{
    public function store(Request $request, EmailVerificationCodes $codes): JsonResponse
    {
        abort_unless(AccountSettings::mailReady(), 503, 'Email delivery is not available yet.');
        $this->validateEmail($request);
        $user = $request->user();

        if ($user->hasVerifiedEmail()) {
            return response()->json(['message' => 'Email is already verified.'])->header('Cache-Control', 'no-store');
        }

        abort_unless($codes->send($user), 503, 'Could not send a code. Try again later.');

        return response()->json(['message' => 'Check your email for a new verification code.'])->header('Cache-Control', 'no-store');
    }

    public function update(Request $request, EmailVerificationCodes $codes): JsonResponse
    {
        $this->validateEmail($request);
        $value = $request->validate(['code' => ['required', 'string', 'regex:/^[0-9]{6}$/']])['code'];
        $user = $request->user();
        if (! $codes->verify($user, $value)) {
            throw ValidationException::withMessages(['code' => 'Invalid or expired code. Request a new code if needed.']);
        }

        return response()->json([
            'message' => 'Email verified.',
            'user' => AccountSettings::sessionUser($user->refresh()),
        ])->header('Cache-Control', 'no-store');
    }

    private function validateEmail(Request $request): void
    {
        AccountSettings::normalizeEmail($request);
        $email = $request->validate(['email' => ['required', 'email', 'max:254']])['email'];
        abort_unless($request->user()->email === $email, 403, 'Sign in with the account you want to verify.');
    }
}
