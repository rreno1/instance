<?php

namespace App\Http\Controllers\Auth;

use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class RegisteredUserController
{
    public function store(Request $request): JsonResponse
    {
        abort_unless(User::mailReady(), 503, 'Email delivery is not available yet.');
        User::normalizeEmail($request);
        $input = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'email', 'max:254'],
            'password' => User::newPasswordRules(),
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
        User::sendVerificationCode($user);

        return $response;
    }
}
