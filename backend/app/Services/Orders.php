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
        // Keep outstanding obligations ahead of history. Oldest active orders
        // come first so a stream of new orders cannot starve earlier work.
        $active = ['placed', 'accepted', 'preparing', 'ready_for_pickup', 'out_for_delivery'];
        $orders = collect();
        $outstanding = (clone $query)->whereIn('status', $active);
        if ($seller) {
            $orders = (clone $outstanding)->where('wallet_payment_status', 'reported')->orderBy('id')->limit(100)->get();
            $outstanding->where(fn ($other) => $other->whereNull('wallet_payment_status')
                ->orWhere('wallet_payment_status', '<>', 'reported'));
        }
        if ($orders->count() < 100) {
            $orders = $orders->concat($outstanding->orderBy('id')->limit(100 - $orders->count())->get());
        }
        if ($orders->count() < 100) {
            $orders = $orders->concat((clone $query)->whereNotIn('status', $active)
                ->latest('id')->limit(100 - $orders->count())->get());
        }
        if ($orders->isEmpty()) {
            return [];
        }
        $activeShops = DB::table('shops')->whereIn('id', $orders->pluck('shop_id'))->where('status', 'approved')->pluck('id', 'id');
        $items = DB::table('order_items')->whereIn('order_id', $orders->pluck('id'))
            ->get(['order_id', 'menu_item_id', 'item_name', 'quantity', 'unit_price_cents'])->groupBy('order_id');

        $reviewed = DB::table('store_reviews')->whereIn('order_id', $orders->pluck('id'))->pluck('id', 'order_id');

        return $orders->map(function ($order) use ($seller, $items, $reviewed, $activeShops): array {
            $result = $this->receipt($order) + [
                'shop_id' => $order->shop_id, 'shop_name' => $order->shop_name,
                'method' => $order->method, 'currency' => $order->currency, 'created_at' => $order->created_at,
                'has_review' => $reviewed->has($order->id), 'payment_preference' => $order->payment_preference,
                'pickup_address' => $order->pickup_address,
                'subtotal_cents' => (int) $order->subtotal_cents, 'delivery_fee_cents' => (int) $order->delivery_fee_cents,
                'can_report_payment' => ! $seller && $this->canPay($order, $activeShops->has($order->shop_id)),
                'wallet_reference' => $order->wallet_reference,
                'items' => $items->get($order->id, collect())->values()->all(),
            ];
            if ($seller) {
                $result += ['phone' => $order->phone, 'delivery_address' => $order->delivery_address,
                    'note' => $order->note, 'next_statuses' => $this->next($order), 'wallet_report_version' => (int) $order->wallet_report_version];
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
            if ($order->status === $status) {
                return $this->receipt($order);
            }
            abort_unless(in_array($status, $this->next($order), true), 409, 'This order cannot move to that status.');
            DB::table('orders')->where('id', $id)->update(['status' => $status, 'updated_at' => now()]);
            $order->status = $status;

            return $this->receipt($order);
        }, 3);
    }

    private function receipt(object $order): array
    {
        return ['id' => $order->id, 'status' => $order->status, 'wallet_payment_status' => $order->wallet_payment_status, 'total_cents' => (int) $order->total_cents];
    }

    public function canPay(object $order, bool $active): bool
    {
        return $active && $order->status === 'accepted' && $order->wallet_qr_path
            && in_array($order->wallet_payment_status, ['unpaid', 'not_found'], true);
    }

    private function next(object $order): array
    {
        return match ($order->status) {
            'placed' => ['accepted', 'rejected'],
            'accepted' => $order->wallet_payment_status === null || $order->wallet_payment_status === 'paid' ? ['preparing'] : [],
            'preparing' => [$order->method === 'delivery' ? 'out_for_delivery' : 'ready_for_pickup'],
            'out_for_delivery', 'ready_for_pickup' => ['completed'],
            default => [],
        };
    }
}
