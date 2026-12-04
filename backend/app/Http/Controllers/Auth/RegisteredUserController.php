<?php

namespace App\Http\Controllers\Auth;

use App\Models\User;
use App\Services\AccountSettings;
use App\Services\EmailVerificationCodes;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

final class RegisteredUserController
{
    public function store(Request $request, EmailVerificationCodes $codes): JsonResponse
    {
        abort_unless(AccountSettings::mailReady(), 503, 'Email delivery is not available yet.');
        AccountSettings::normalizeEmail($request);
        $input = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'email', 'max:254', 'unique:users,email'],
            'password' => AccountSettings::newPasswordRules(),
        ]);

        $user = User::create($input);
        Auth::login($user);
        $request->session()->regenerate();
        $sent = $codes->send($user);

        return response()->json([
            'user' => AccountSettings::sessionUser($user),
            'message' => $sent ? 'Check your email for a verification code.' : 'Account created. Use resend to request a new code.',
        ], 201)->header('Cache-Control', 'no-store');
    }
}
