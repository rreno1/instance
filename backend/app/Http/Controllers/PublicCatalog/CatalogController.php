<?php

namespace App\Http\Controllers\PublicCatalog;

use App\Models\MenuItem;
use App\Models\Shop;
use Illuminate\Http\JsonResponse;

final class CatalogController
{
    public function index(): JsonResponse
    {
        $shops = Shop::query()->where('status', 'approved')->whereNotNull('onboarded_at')->where('is_open', true)->orderBy('name')->get([
            'id', 'name', 'description', 'offers_pickup', 'offers_delivery', 'delivery_fee_cents', 'profile_image_path', 'cover_image_path', 'wallet_qr_path',
        ]);
        $menu = MenuItem::query()->whereIn('shop_id', $shops->pluck('id'))
            ->where('is_available', true)->orderBy('name')->get(['id', 'shop_id', 'name', 'description', 'price_cents'])
            ->groupBy('shop_id');
        $shops->each(function ($shop) use ($menu): void {
            $shop->offers_pickup = (bool) $shop->offers_pickup;
            $shop->offers_delivery = (bool) $shop->offers_delivery;
            $shop->profile_image_url = $shop->profile_image_path ? '/api/v1/store-images/'.$shop->id.'/profile' : null;
            $shop->cover_image_url = $shop->cover_image_path ? '/api/v1/store-images/'.$shop->id.'/cover' : null;
            $shop->supports_wallet = $shop->wallet_qr_path !== null;
            $shop->makeHidden(['profile_image_path', 'cover_image_path', 'wallet_qr_path']);
            $shop->items = $menu->get($shop->id, collect())->values()->all();
        });

        return response()->json(['shops' => $shops]);
    }
}
