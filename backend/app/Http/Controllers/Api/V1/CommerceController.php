<?php

namespace App\Http\Controllers\Api\V1;

use App\Services\Orders;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

final class CommerceController
{
    public function catalog(): JsonResponse
    {
        $shops = DB::table('shops')->where('status', 'approved')->where('is_open', true)->orderBy('name')->get([
            'id', 'name', 'description', 'offers_pickup', 'offers_delivery', 'delivery_fee_cents',
        ]);
        $menu = DB::table('menu_items')->whereIn('shop_id', $shops->pluck('id'))
            ->where('is_available', true)->orderBy('name')->get(['id', 'shop_id', 'name', 'description', 'price_cents'])
            ->groupBy('shop_id');
        $shops->each(function ($shop) use ($menu): void {
            $shop->offers_pickup = (bool) $shop->offers_pickup;
            $shop->offers_delivery = (bool) $shop->offers_delivery;
            $shop->items = $menu->get($shop->id, collect())->values()->all();
        });

        return response()->json(['shops' => $shops]);
    }

    public function buyerOrders(Request $request, Orders $orders): JsonResponse
    {
        return response()->json(['orders' => $orders->listing($request->user()->id, false)]);
    }

    public function placeOrder(Request $request, Orders $orders): JsonResponse
    {
        $input = $request->validate([
            'shop_id' => ['required', 'integer', 'min:1'],
            'method' => ['required', Rule::in(['pickup', 'delivery'])],
            'items' => ['required', 'array', 'list', 'min:1', 'max:25'],
            'items.*' => ['required', 'array:id,quantity'],
            'items.*.id' => ['required', 'integer', 'min:1', 'distinct'],
            'items.*.quantity' => ['required', 'integer', 'between:1,25'],
            'phone' => ['required', 'string', 'min:7', 'max:30', 'regex:/^[0-9+() .-]+$/'],
            'delivery_address' => ['exclude_unless:method,delivery', 'required', 'string', 'min:8', 'max:500'],
            'note' => ['nullable', 'string', 'max:500'],
            'request_id' => ['required', 'uuid'],
        ]);
        if (strlen(preg_replace('/\D/', '', $input['phone'])) < 7) {
            throw ValidationException::withMessages(['phone' => 'Enter a contact phone number with at least seven digits.']);
        }

        [$receipt, $created] = $orders->place($request->user()->id, $input);

        return response()->json($receipt, $created ? 201 : 200);
    }

    public function sellerOrders(Request $request, Orders $orders): JsonResponse
    {
        return response()->json(['orders' => $orders->listing($request->user()->id, true)]);
    }

    public function changeStatus(Request $request, Orders $orders, int $order): JsonResponse
    {
        $input = $request->validate(['status' => ['required', Rule::in([
            'accepted', 'rejected', 'preparing', 'ready_for_pickup', 'out_for_delivery', 'completed',
        ])]]);

        return response()->json($orders->transition($request->user()->id, $order, $input['status']));
    }
}
