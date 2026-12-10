<?php

namespace App\Http\Controllers\Auth;

use App\Models\User;
use App\Services\AccountSettings;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;

final class PasswordResetController
{
    public function store(Request $request): JsonResponse
    {
        abort_unless(AccountSettings::mailReady(), 503, 'Email delivery is not available yet.');
        AccountSettings::normalizeEmail($request);
        $input = $request->validate(['email' => ['required', 'email', 'max:254']]);

        try {
            Password::sendResetLink($input);
        } catch (TransportExceptionInterface) {
            Log::warning('Tabo password recovery email delivery failed.');
        }

        return response()->json([
            'message' => 'If an account matches, a password reset link will be sent.',
        ])->header('Cache-Control', 'no-store');
    }

    public function update(Request $request): JsonResponse
    {
        AccountSettings::normalizeEmail($request);
        $input = $request->validate([
            'email' => ['required', 'email', 'max:254'],
            'token' => ['required', 'string', 'max:255'],
            'password' => AccountSettings::newPasswordRules(),
            'password_confirmation' => ['sometimes', 'required', 'same:password'],
        ]);

        $status = DB::transaction(function () use ($input): string {
            User::query()->where('email', $input['email'])->lockForUpdate()->first();

            return Password::reset($input, function (User $user, string $password): void {
                $user->forceFill(['password' => $password, 'remember_token' => Str::random(60)])->save();
                DB::table('sessions')->where('user_id', $user->id)->delete();
                DB::table('api_tokens')->where('user_id', $user->id)->delete();
                DB::table('email_verification_codes')->where('user_id', $user->id)->delete();
                DB::afterCommit(fn () => event(new PasswordReset($user)));
            });
        }, 3);

        if ($status !== Password::PasswordReset) {
            throw ValidationException::withMessages(['token' => 'This password reset link is invalid or expired.']);
        }

        Auth::guard()->forgetUser();

        return response()->json(['message' => 'Password updated. Sign in again.'])->header('Cache-Control', 'no-store');
    }
}
