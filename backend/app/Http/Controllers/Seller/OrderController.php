<?php

namespace App\Http\Controllers\Seller;

use App\Services\Orders;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

final class OrderController
{
    public function index(Request $request, Orders $orders): JsonResponse
    {
        return response()->json(['orders' => $orders->listing($request->user()->id, true)])->header('Cache-Control', 'private, no-store');
    }

    public function update(Request $request, Orders $orders, int $order): JsonResponse
    {
        $input = $request->validate(['status' => ['required', Rule::in([
            'accepted', 'rejected', 'preparing', 'ready_for_pickup', 'out_for_delivery', 'completed',
        ])]]);

        return response()->json($orders->transition($request->user()->id, $order, $input['status']));
    }
}
