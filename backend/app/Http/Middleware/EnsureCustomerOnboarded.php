<?php

namespace App\Http\Middleware;

use App\Models\CustomerProfile;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

final class EnsureCustomerOnboarded
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        abort_unless($user && ! $user->is_admin && ($user->role ?? 'customer') === 'customer', 403, 'Use a customer account.');

        if (! CustomerProfile::query()->where('customer_id', $user->id)->exists()) {
            if ($request->expectsJson() || $request->is('api/*')) {
                return response()->json(['message' => 'Complete customer onboarding before using this feature.'], 403);
            }

            return redirect()->route('customer.onboarding');
        }

        return $next($request);
    }
}
