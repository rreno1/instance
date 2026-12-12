<?php

namespace App\Http\Controllers\Customer;

use App\Models\Order;
use Illuminate\Support\Facades\DB;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

final class OrderController
{
    public function index(Request $request): JsonResponse
    {
        return response()->json(['orders' => Order::listing($request->user()->id, false)])->header('Cache-Control', 'private, no-store');
    }

    public function store(Request $request): JsonResponse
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

        [$receipt, $created] = $this->place($request->user()->id, $input);

        return response()->json($receipt, $created ? 201 : 200);
    }

    // Close an uncertain submission under the same buyer lock as order placement.
    // A late arrival with this request ID can never create a second order.
    public function resolve(Request $request): JsonResponse
    {
        $input = $request->validate(['request_id' => ['required', 'uuid']]);
        $buyer = $request->user()->id;
        $id = strtolower($input['request_id']);

        $result = DB::transaction(function () use ($buyer, $id): array {
            DB::table('users')->where('id', $buyer)->lockForUpdate()->firstOrFail();
            $existing = DB::table('orders')->where(['buyer_id' => $buyer, 'request_id' => $id])->first();
            if ($existing) {
                return ['resolution' => 'placed', 'order' => Order::receipt($existing)];
            }

            DB::table('closed_order_requests')->insertOrIgnore([
                'buyer_id' => $buyer, 'request_id' => $id, 'created_at' => now(),
            ]);

            return ['resolution' => 'closed'];
        }, 3);

        return response()->json($result)->header('Cache-Control', 'private, no-store');
    }

    private function place(int $buyer, array $input): array
    {
        $input['shop_id'] = (int) $input['shop_id'];
        $input['items'] = array_map(fn ($line) => ['id' => (int) $line['id'], 'quantity' => (int) $line['quantity']], $input['items']);
        usort($input['items'], fn ($a, $b) => $a['id'] <=> $b['id']);
        $input['delivery_address'] = $input['method'] === 'delivery' ? $input['delivery_address'] : null;
        $input['note'] ??= null;
        $input['request_id'] = strtolower($input['request_id']);
        $hashInput = [
            $input['shop_id'], $input['method'], $input['items'], $input['phone'],
            $input['delivery_address'], $input['note'],
        ];
        if (isset($input['payment_method'])) {
            $hashInput[] = $input['payment_method'];
        }
        $hash = hash('sha256', json_encode($hashInput, JSON_THROW_ON_ERROR));

        return DB::transaction(function () use ($buyer, $input, $hash): array {
            DB::table('users')->where('id', $buyer)->lockForUpdate()->first();
            $old = DB::table('orders')->where('buyer_id', $buyer)->where('request_id', $input['request_id'])->first();
            if ($old) {
                abort_unless(hash_equals($old->request_hash, $hash), 409, 'That request ID belongs to a different order.');

                if (isset($input['expected_total_cents']) && (int) $input['expected_total_cents'] !== (int) $old->total_cents) {
                    abort(409, 'That request ID belongs to an order with a different total.');
                }

                return [Order::receipt($old), false];
            }

            abort_if(DB::table('closed_order_requests')->where([
                'buyer_id' => $buyer, 'request_id' => $input['request_id'],
            ])->exists(), 409, 'This order request was closed. Review your cart and start a new order.');

            $shop = DB::table('shops')->where('id', $input['shop_id'])->lockForUpdate()->first();
            if (! $shop || $shop->status !== 'approved' || ! $shop->onboarded_at || ! $shop->is_open || (int) $shop->owner_id === $buyer) {
                throw ValidationException::withMessages(['shop_id' => 'This shop is not accepting orders.']);
            }
            $delivery = $input['method'] === 'delivery';
            if ($delivery ? ! $shop->offers_delivery : ! $shop->offers_pickup) {
                throw ValidationException::withMessages(['method' => 'This shop does not offer that fulfillment method.']);
            }

            $menu = DB::table('menu_items')->where('shop_id', $shop->id)
                ->where('is_available', true)->whereIn('id', array_column($input['items'], 'id'))
                ->orderBy('id')->lockForUpdate()->get()->keyBy('id');
            $lines = [];
            $subtotal = 0;
            foreach ($input['items'] as $entry) {
                $item = $menu->get($entry['id']);
                if (! $item) {
                    throw ValidationException::withMessages(['items' => 'Some items are unavailable at this shop.']);
                }
                $subtotal += $item->price_cents * $entry['quantity'];
                $lines[] = ['menu_item_id' => $item->id, 'item_name' => $item->name,
                    'unit_price_cents' => $item->price_cents, 'quantity' => $entry['quantity']];
            }
            $preference = DB::table('customer_profiles')->where('customer_id', $buyer)->value('payment_preference');
            abort_unless(in_array($preference, ['cash', 'e_wallet'], true), 403, 'Complete customer onboarding first.');
            $payment = $input['payment_method'] ?? ($shop->wallet_qr_path ? $preference : 'cash');
            if ($payment === 'e_wallet' && ! $shop->wallet_qr_path) {
                throw ValidationException::withMessages(['payment_method' => 'This store takes cash only.']);
            }
            $fee = $delivery ? $shop->delivery_fee_cents : 0;
            // The reviewed amount must match the authoritative locked catalog.
            if (isset($input['expected_total_cents']) && (int) $input['expected_total_cents'] !== $subtotal + $fee) {
                throw ValidationException::withMessages([
                    'expected_total_cents' => 'The order total changed. Review the updated cart before ordering.',
                ]);
            }
            $id = DB::table('orders')->insertGetId([
                'buyer_id' => $buyer, 'shop_id' => $shop->id, 'shop_name' => $shop->name,
                'request_id' => $input['request_id'], 'request_hash' => $hash,
                'method' => $input['method'], 'phone' => $input['phone'], 'payment_preference' => $payment,
                'delivery_address' => $input['delivery_address'], 'note' => $input['note'],
                'wallet_qr_path' => $payment === 'e_wallet' ? $shop->wallet_qr_path : null,
                'wallet_payment_status' => $payment === 'e_wallet' ? 'unpaid' : null,
                'pickup_address' => $delivery ? null : $shop->pickup_address,
                'subtotal_cents' => $subtotal, 'delivery_fee_cents' => $fee,
                'total_cents' => $subtotal + $fee, 'created_at' => now(), 'updated_at' => now(),
            ]);
            DB::table('order_items')->insert(array_map(fn ($line) => ['order_id' => $id] + $line, $lines));

            return [Order::receipt(DB::table('orders')->find($id)), true];
        }, 3);
    }
}
