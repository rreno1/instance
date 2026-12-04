<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\InvalidStateException;

class GoogleController extends Controller
{
    public function redirect(): RedirectResponse
    {
        $this->ensureConfigured();

        return Socialite::driver('google')->redirect();
    }

    public function callback(Request $request): RedirectResponse
    {
        $this->ensureConfigured();

        try {
            $identity = Socialite::driver('google')->user();
        } catch (InvalidStateException) {
            abort(403, 'This sign-in session expired. Start again from Tabo.');
        }

        $subject = (string) $identity->getId();
        $email = strtolower(trim((string) $identity->getEmail()));
        $verified = filter_var($identity->getRaw()['email_verified'] ?? false, FILTER_VALIDATE_BOOLEAN);
        abort_unless($subject !== '' && filter_var($email, FILTER_VALIDATE_EMAIL) && $verified, 403, 'Use a verified Google account.');

        $user = User::query()->where('google_id', $subject)->first();
        if (! $user) {
            abort_if(User::query()->where('email', $email)->exists(), 409, 'This email already has a Tabo account. Ask Tabo support before linking it.');
            $user = new User;
            $user->forceFill([
                'name' => Str::limit(trim((string) $identity->getName()) ?: 'Tabo customer', 255, ''),
                'email' => $email,
                'email_verified_at' => now(),
                'google_id' => $subject,
                'password' => Hash::make(Str::random(64)),
            ])->save();
        }

        Auth::login($user);
        $request->session()->regenerate();

        return redirect()->to('/');
    }

    public function logout(Request $request): RedirectResponse
    {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->to('/');
    }

    private function ensureConfigured(): void
    {
        abort_unless(config('services.google.client_id') && config('services.google.client_secret'), 503, 'Google sign-in is not configured.');
    }
}
