<?php

namespace App\Http\Controllers\Auth;

use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

final class AuthenticatedSessionController
{
    public function store(Request $request): JsonResponse
    {
        User::normalizeEmail($request);
        $credentials = $request->validate([
            'email' => ['required', 'email', 'max:254'],
            'password' => ['required', 'string', 'max:128'],
        ]);

        return DB::transaction(function () use ($credentials): JsonResponse {
            $user = User::query()->where('email', $credentials['email'])->lockForUpdate()->first();
            if (str_contains($credentials['password'], chr(0)) || User::tooLongForBcrypt($credentials['password'])) {
                throw ValidationException::withMessages(['email' => 'The email or password is incorrect.']);
            }
            // Perform comparable password-hashing work for unknown accounts,
            // rather than providing an immediate account-existence timing signal.
            if (! $user) {
                Hash::make($credentials['password']);
                throw ValidationException::withMessages(['email' => 'The email or password is incorrect.']);
            }
            if (! Hash::check($credentials['password'], $user->password)) {
                throw ValidationException::withMessages(['email' => 'The email or password is incorrect.']);
            }
            if (! $user->hasVerifiedEmail()) {
                return response()->json(['code' => 'email_not_verified', 'message' => 'Verify your email to continue.'], 403)
                    ->header('Cache-Control', 'no-store');
            }
            if (Hash::needsRehash($user->password)) {
                $user->forceFill(['password' => $credentials['password']])->save();
            }

            $token = bin2hex(random_bytes(32));
            $expires = now()->addDays(30);
            DB::table('api_tokens')->where('user_id', $user->id)->where('expires_at', '<=', now())->delete();
            DB::table('api_tokens')->insert([
                'user_id' => $user->id, 'token_hash' => hash('sha256', $token),
                'expires_at' => $expires, 'created_at' => now(),
            ]);

            return response()->json([
                'user' => User::sessionUser($user),
                'token' => $token,
                'token_type' => 'Bearer',
                'expires_at' => $expires->toIso8601String(),
            ])->header('Cache-Control', 'no-store');
        }, 3);
    }

    public function destroy(Request $request): JsonResponse
    {
        DB::table('api_tokens')->where('user_id', $request->user()->id)
            ->where('token_hash', hash('sha256', (string) $request->bearerToken()))->delete();
        Auth::guard()->forgetUser();

        return response()->json(['message' => 'Signed out.'])->header('Cache-Control', 'no-store');
    }

    public function show(Request $request): JsonResponse
    {
        return response()->json(['user' => User::sessionUser($request->user())])
            ->header('Cache-Control', 'no-store');
    }
}
