<?php

namespace App\Http\Controllers\Admin;

use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

final class OperationsController
{
    public function dashboard(): JsonResponse
    {
        $stores = DB::table('shops')->selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status');

        return response()->json([
            'customers' => User::query()->where('role', 'customer')->where('is_admin', false)->count(),
            'orders' => DB::table('orders')->count(),
            'stores' => [
                'pending' => (int) ($stores['pending'] ?? 0),
                'approved' => (int) ($stores['approved'] ?? 0),
                'rejected' => (int) ($stores['rejected'] ?? 0),
                'suspended' => (int) ($stores['suspended'] ?? 0),
            ],
        ])->header('Cache-Control', 'private, no-store');
    }

    public function users(Request $request): JsonResponse
    {
        $validated = $request->validate(['q' => ['nullable', 'string', 'max:80']]);
        $term = trim($validated['q'] ?? '');
        $query = User::query()->select(['id', 'name', 'email', 'role', 'email_verified_at', 'is_admin']);
        if (filter_var($term, FILTER_VALIDATE_EMAIL) !== false) {
            // Submitted full addresses can use the unique email index.
            $query->where('email', mb_strtolower($term));
        } elseif ($term !== '') {
            $pattern = '%'.strtr(mb_strtolower($term), ['!' => '!!', '%' => '!%', '_' => '!_']).'%';
            $query->where(fn ($match) => $match
                ->whereRaw("lower(name) like ? escape '!'", [$pattern])
                ->orWhereRaw("lower(email) like ? escape '!'", [$pattern]));
        }
        $users = $query->latest('id')->paginate(25)->withQueryString();

        return response()->json($users)->header('Cache-Control', 'private, no-store');
    }

    public function audit(): JsonResponse
    {
        $events = DB::table('store_application_audits as audits')
            ->leftJoin('users', 'users.id', '=', 'audits.actor_id')
            ->leftJoin('shops', 'shops.id', '=', 'audits.shop_id')
            ->select(['audits.id', 'audits.action', 'audits.from_status', 'audits.to_status',
                'audits.reason', 'audits.created_at', 'users.name as actor_name', 'shops.name as store_name'])
            ->latest('audits.id')->paginate(25);

        return response()->json($events)->header('Cache-Control', 'private, no-store');
    }
}
