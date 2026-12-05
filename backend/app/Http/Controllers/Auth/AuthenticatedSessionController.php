<?php

namespace App\Http\Controllers\Auth;

use App\Models\User;
use App\Services\AccountSettings;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;

final class AuthenticatedSessionController
{
    public function store(Request $request): JsonResponse
    {
        AccountSettings::normalizeEmail($request);
        $credentials = $request->validate([
            'email' => ['required', 'email', 'max:254'],
            'password' => ['required', 'string', 'max:128'],
        ]);

        $needsVerification = false;
        $authenticated = ! AccountSettings::tooLongForBcrypt($credentials['password'])
            && Auth::attemptWhen($credentials, function (User $user) use (&$needsVerification): bool {
                $needsVerification = ! $user->hasVerifiedEmail();

                return ! $needsVerification;
            });
        if ($needsVerification) {
            return response()->json(['code' => 'email_not_verified', 'message' => 'Verify your email to continue.'], 403)
                ->header('Cache-Control', 'no-store');
        }
        if (! $authenticated) {
            throw ValidationException::withMessages(['email' => 'The email or password is incorrect.']);
        }

        $request->session()->regenerate();

        return response()->json(['user' => AccountSettings::sessionUser($request->user())])->header('Cache-Control', 'no-store');
    }

    public function destroy(Request $request): JsonResponse
    {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return response()->json(['message' => 'Signed out.'])->header('Cache-Control', 'no-store');
    }
}
