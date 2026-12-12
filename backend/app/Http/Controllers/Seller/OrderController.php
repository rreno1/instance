<?php

namespace App\Http\Controllers\Seller;

use App\Models\Order;
use Illuminate\Support\Facades\DB;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

final class OrderController
{
    public function index(Request $request): JsonResponse
    {
        return response()->json(['orders' => Order::listing($request->user()->id, true)])->header('Cache-Control', 'private, no-store');
    }

    public function update(Request $request, int $order): JsonResponse
    {
        $input = $request->validate(['status' => ['required', Rule::in([
            'accepted', 'rejected', 'preparing', 'ready_for_pickup', 'out_for_delivery', 'completed',
        ])]]);

        return response()->json($this->transition($request->user()->id, $order, $input['status']));
    }

    private function transition(int $seller, int $id, string $status): array
    {
        return DB::transaction(function () use ($seller, $id, $status): array {
            $shop = DB::table('shops')->where('owner_id', $seller)->lockForUpdate()->first();
            abort_unless($shop && $shop->status === 'approved' && $shop->onboarded_at, 403);
            $order = DB::table('orders')->where('shop_id', $shop->id)->where('id', $id)->lockForUpdate()->first();
            abort_unless($order, 404);
            if ($order->status === $status) {
                return Order::receipt($order);
            }
            abort_unless(in_array($status, Order::next($order), true), 409, 'This order cannot move to that status.');
            DB::table('orders')->where('id', $id)->update(['status' => $status, 'updated_at' => now()]);
            $order->status = $status;

            return Order::receipt($order);
        }, 3);
    }
}
