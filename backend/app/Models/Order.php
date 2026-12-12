<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

final class Order extends Model
{
    public static function listing(int $user, bool $seller): array
    {
        $query = DB::table('orders')->select([
            'id', 'shop_id', 'shop_name', 'status', 'method', 'currency', 'created_at',
            'payment_preference', 'delivery_address', 'pickup_address', 'subtotal_cents',
            'delivery_fee_cents', 'total_cents', 'wallet_payment_status', 'wallet_reference',
            'wallet_qr_path', 'wallet_report_version',
        ]);
        if ($seller) {
            $query->addSelect(['phone', 'note']);
        }
        if ($seller) {
            $shop = DB::table('shops')->where('owner_id', $user)->first(['id']);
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
        $orderIds = $orders->pluck('id');
        $activeShops = $seller ? collect() : DB::table('shops')->whereIn('id', $orders->pluck('shop_id')->unique())->where('status', 'approved')->pluck('id', 'id');
        $items = DB::table('order_items')->whereIn('order_id', $orderIds)
            ->get(['order_id', 'menu_item_id', 'item_name', 'quantity', 'unit_price_cents'])->groupBy('order_id');

        $reviewed = DB::table('store_reviews')->whereIn('order_id', $orderIds)->pluck('id', 'order_id');

        return $orders->map(function ($order) use ($seller, $items, $reviewed, $activeShops): array {
            $result = self::receipt($order) + [
                'shop_id' => $order->shop_id, 'shop_name' => $order->shop_name,
                'method' => $order->method, 'currency' => $order->currency, 'created_at' => $order->created_at,
                'has_review' => $reviewed->has($order->id), 'payment_preference' => $order->payment_preference,
                'can_review' => ! $seller && $order->status === 'completed' && $activeShops->has($order->shop_id) && ! $reviewed->has($order->id),
                'delivery_address' => $order->delivery_address,
                'pickup_address' => $order->pickup_address,
                'subtotal_cents' => (int) $order->subtotal_cents, 'delivery_fee_cents' => (int) $order->delivery_fee_cents,
                'can_report_payment' => ! $seller && self::canPay($order, $activeShops->has($order->shop_id)),
                'wallet_reference' => $order->wallet_reference,
                'items' => $items->get($order->id, collect())->values()->all(),
            ];
            if ($seller) {
                $result += ['phone' => $order->phone, 'delivery_address' => $order->delivery_address,
                    'note' => $order->note, 'next_statuses' => self::next($order), 'wallet_report_version' => (int) $order->wallet_report_version];
            }

            return $result;
        })->all();
    }

    public static function receipt(object $order): array
    {
        return ['id' => $order->id, 'status' => $order->status, 'wallet_payment_status' => $order->wallet_payment_status, 'total_cents' => (int) $order->total_cents];
    }

    public static function canPay(object $order, bool $active): bool
    {
        return $active && $order->status === 'accepted' && $order->wallet_qr_path
            && in_array($order->wallet_payment_status, ['unpaid', 'not_found'], true);
    }

    public static function next(object $order): array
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
