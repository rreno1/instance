<?php

namespace App\Http\Controllers\Customer;

use App\Services\Orders;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

final class OrderController
{
    public function index(Request $request, Orders $orders): JsonResponse
    {
        return response()->json(['orders' => $orders->listing($request->user()->id, false)])->header('Cache-Control', 'private, no-store');
    }

    public function store(Request $request, Orders $orders): JsonResponse
    {
        $input = $request->validate([
            'shop_id' => ['required', 'integer', 'min:1'],
            'payment_method' => ['sometimes', 'required', Rule::in(['cash', 'e_wallet'])],
            'method' => ['required', Rule::in(['pickup', 'delivery'])],
            'items' => ['required', 'array', 'list', 'min:1', 'max:25'],
            'items.*' => ['required', 'array:id,quantity'],
            'items.*.id' => ['required', 'integer', 'min:1', 'distinct'],
            'items.*.quantity' => ['required', 'integer', 'between:1,25'],
            'phone' => ['required', 'string', 'min:7', 'max:30', 'regex:/^[0-9+() .-]+$/'],
            'delivery_address' => ['exclude_unless:method,delivery', 'required', 'string', 'min:8', 'max:500'],
            'note' => ['nullable', 'string', 'max:500'],
            'request_id' => ['required', 'uuid'],
            'expected_total_cents' => ['sometimes', 'required', 'integer', 'min:1', 'max:62501000000'],
        ]);
        if (strlen(preg_replace('/\D/', '', $input['phone'])) < 7) {
            throw ValidationException::withMessages(['phone' => 'Enter a contact phone number with at least seven digits.']);
        }

        [$receipt, $created] = $orders->place($request->user()->id, $input);

        return response()->json($receipt, $created ? 201 : 200);
    }
}
