<?php

namespace App\Http\Controllers\Auth;

use App\Models\User;
use App\Services\AccountSettings;
use App\Services\EmailVerificationCodes;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class RegisteredUserController
{
    public function store(Request $request, EmailVerificationCodes $codes): JsonResponse
    {
        abort_unless(AccountSettings::mailReady(), 503, 'Email delivery is not available yet.');
        AccountSettings::normalizeEmail($request);
        $input = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'email', 'max:254'],
            'password' => AccountSettings::newPasswordRules(),
            'password_confirmation' => ['sometimes', 'required', 'same:password'],
        ]);

        $response = response()->json([
            'message' => 'If this address is eligible, check your email for a verification code.',
        ], 201)->header('Cache-Control', 'no-store');

        if (User::query()->where('email', $input['email'])->exists()) {
            return $response;
        }
        try {
            $user = new User(collect($input)->only(['name', 'email', 'password'])->all());
            $user->role = 'customer';
            $user->save();
        } catch (UniqueConstraintViolationException $error) {
            if (User::query()->where('email', $input['email'])->exists()) {
                return $response;
            }
            throw $error;
        }
        $codes->send($user);

        return $response;
    }
}
