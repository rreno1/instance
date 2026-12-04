<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class Orders
{
    public function place(int $buyer, array $input): array
    {
        $input['shop_id'] = (int) $input['shop_id'];
        $input['items'] = array_map(fn ($line) => ['id' => (int) $line['id'], 'quantity' => (int) $line['quantity']], $input['items']);
        usort($input['items'], fn ($a, $b) => $a['id'] <=> $b['id']);
        $input['delivery_address'] = $input['method'] === 'delivery' ? $input['delivery_address'] : null;
        $input['note'] ??= null;
        $input['request_id'] = strtolower($input['request_id']);
        $hash = hash('sha256', json_encode([
            $input['shop_id'], $input['method'], $input['items'], $input['phone'],
            $input['delivery_address'], $input['note'],
        ], JSON_THROW_ON_ERROR));

        return DB::transaction(function () use ($buyer, $input, $hash): array {
            DB::table('users')->where('id', $buyer)->lockForUpdate()->first();
            $old = DB::table('orders')->where('buyer_id', $buyer)->where('request_id', $input['request_id'])->first();
            if ($old) {
                abort_unless(hash_equals($old->request_hash, $hash), 409, 'That request ID belongs to a different order.');

                return [$this->receipt($old), false];
            }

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
            $payment = DB::table('customer_profiles')->where('customer_id', $buyer)->value('payment_preference');
            abort_unless(in_array($payment, ['cash', 'e_wallet'], true), 403, 'Complete customer onboarding first.');
            $fee = $delivery ? $shop->delivery_fee_cents : 0;
            $id = DB::table('orders')->insertGetId([
                'buyer_id' => $buyer, 'shop_id' => $shop->id, 'shop_name' => $shop->name,
                'request_id' => $input['request_id'], 'request_hash' => $hash,
                'method' => $input['method'], 'phone' => $input['phone'], 'payment_preference' => $payment,
                'delivery_address' => $input['delivery_address'], 'note' => $input['note'],
                'pickup_address' => $delivery ? null : $shop->pickup_address,
                'subtotal_cents' => $subtotal, 'delivery_fee_cents' => $fee,
                'total_cents' => $subtotal + $fee, 'created_at' => now(), 'updated_at' => now(),
            ]);
            DB::table('order_items')->insert(array_map(fn ($line) => ['order_id' => $id] + $line, $lines));

            return [$this->receipt(DB::table('orders')->find($id)), true];
        }, 3);
    }

    public function listing(int $user, bool $seller): array
    {
        $query = DB::table('orders');
        if ($seller) {
            $shop = DB::table('shops')->where('owner_id', $user)->first();
            if (! $shop) {
                return [];
            }
            $query->where('shop_id', $shop->id);
        } else {
            $query->where('buyer_id', $user);
        }
        $orders = $query->latest('id')->limit(100)->get();
        $items = DB::table('order_items')->whereIn('order_id', $orders->pluck('id'))
            ->get(['order_id', 'menu_item_id', 'item_name', 'quantity', 'unit_price_cents'])->groupBy('order_id');

        $reviewed = DB::table('store_reviews')->whereIn('order_id', $orders->pluck('id'))->pluck('id', 'order_id');

        return $orders->map(function ($order) use ($seller, $items, $reviewed): array {
            $result = $this->receipt($order) + [
                'shop_id' => $order->shop_id, 'shop_name' => $order->shop_name,
                'method' => $order->method, 'currency' => $order->currency, 'created_at' => $order->created_at,
                'has_review' => $reviewed->has($order->id), 'payment_preference' => $order->payment_preference,
                'pickup_address' => $order->pickup_address,
                'subtotal_cents' => (int) $order->subtotal_cents, 'delivery_fee_cents' => (int) $order->delivery_fee_cents,
                'items' => $items->get($order->id, collect())->values()->all(),
            ];
            if ($seller) {
                $result += ['phone' => $order->phone, 'delivery_address' => $order->delivery_address,
                    'note' => $order->note, 'next_statuses' => $this->next($order)];
            }

            return $result;
        })->all();
    }

    public function transition(int $seller, int $id, string $status): array
    {
        return DB::transaction(function () use ($seller, $id, $status): array {
            $shop = DB::table('shops')->where('owner_id', $seller)->lockForUpdate()->first();
            abort_unless($shop && $shop->status === 'approved' && $shop->onboarded_at, 403);
            $order = DB::table('orders')->where('shop_id', $shop->id)->where('id', $id)->lockForUpdate()->first();
            abort_unless($order, 404);
            abort_unless(in_array($status, $this->next($order), true), 409, 'This order cannot move to that status.');
            DB::table('orders')->where('id', $id)->update(['status' => $status, 'updated_at' => now()]);
            $order->status = $status;

            return $this->receipt($order);
        }, 3);
    }

    private function receipt(object $order): array
    {
        return ['id' => $order->id, 'status' => $order->status, 'total_cents' => (int) $order->total_cents];
    }

    private function next(object $order): array
    {
        return match ($order->status) {
            'placed' => ['accepted', 'rejected'],
            'accepted' => ['preparing'],
            'preparing' => [$order->method === 'delivery' ? 'out_for_delivery' : 'ready_for_pickup'],
            'out_for_delivery', 'ready_for_pickup' => ['completed'],
            default => [],
        };
    }
}
