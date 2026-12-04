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
            'password' => ['required', 'string', 'max:72'],
        ]);

        if (strlen($credentials['password']) > 72 || ! Auth::attemptWhen($credentials, fn (User $user): bool => $user->hasVerifiedEmail())) {
            throw ValidationException::withMessages(['email' => 'Sign in with a verified email and the correct password.']);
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
