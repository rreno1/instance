<?php

namespace App\Http\Middleware;

use App\Models\Shop;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

final class EnsureStoreWorkspace
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        abort_unless($user && ! $user->is_admin && $user->role === 'store', 403, 'Use a store account.');
        $shop = Shop::query()->where('owner_id', $user->id)->first();

        if (! $shop || $shop->status !== 'approved' || ! $shop->onboarded_at) {
            if ($request->is('api/*')) {
                return response()->json(['message' => 'This store must be approved and onboarded before using the workspace.'], 403);
            }

            return redirect()->route('store.application');
        }

        return $next($request);
    }
}
