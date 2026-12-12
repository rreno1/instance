<?php

namespace App\Providers;

use App\Models\User;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        Auth::viaRequest('tabo-token', function (Request $request): ?User {
            $token = $request->bearerToken();
            if (! is_string($token) || ! preg_match('/\A[0-9a-f]{64}\z/', $token)) {
                return null;
            }

            $userId = DB::table('api_tokens')->where('token_hash', hash('sha256', $token))
                ->where('expires_at', '>', now())->value('user_id');

            return $userId ? User::query()->find($userId) : null;
        });

        Gate::define('review-tabo-shops', fn (User $user): bool => $user->is_admin && $user->hasVerifiedEmail());

        RateLimiter::for('tabo-login', function (Request $request): array {
            $mail = $request->input('email');
            $email = is_string($mail) ? Str::lower(trim($mail)) : '';
            $identity = hash('sha256', $email.'|'.$request->ip());

            return [
                Limit::perMinute(8)->by('attempt:'.$identity),
                Limit::perMinutes(15, 24)->by('account:'.hash('sha256', $email)),
                Limit::perMinute(25)->by('ip:'.$request->ip()),
            ];
        });

        RateLimiter::for('tabo-recovery', function (Request $request): array {
            $mail = $request->input('email');
            $email = is_string($mail) ? Str::lower(trim($mail)) : '';

            return [
                Limit::perMinutes(15, 4)->by('account:'.hash('sha256', $email)),
                Limit::perMinute(6)->by('ip:'.$request->ip()),
            ];
        });

        RateLimiter::for('tabo-reset', function (Request $request): array {
            $mail = $request->input('email');
            $email = is_string($mail) ? Str::lower(trim($mail)) : '';

            return [
                Limit::perMinutes(15, 5)->by('account:'.hash('sha256', $email)),
                Limit::perMinute(5)->by('ip:'.$request->ip()),
            ];
        });

        ResetPassword::createUrlUsing(static function ($user, string $token): string {
            return rtrim((string) config('app.url'), '/').'/auth/reset-password#'.http_build_query([
                'token' => $token,
                'email' => $user->getEmailForPasswordReset(),
            ], '', '&', PHP_QUERY_RFC3986);
        });
    }
}
