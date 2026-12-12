<?php

namespace App\Http\Controllers\Seller;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class ShopController
{
    private const SETTINGS = ['id', 'name', 'description', 'status', 'offers_pickup', 'offers_delivery',
        'delivery_fee_cents', 'is_open', 'pickup_address', 'contact_phone', 'wallet_qr_path', 'cover_image_path'];

    public function show(Request $request): JsonResponse
    {
        $input = $request->validate(['include_menu' => ['sometimes', 'boolean']]);
        $shop = $this->shop($request->user()->id);

        $shop->has_wallet_qr = $shop->wallet_qr_path !== null;
        $shop->cover_image_url = $shop->cover_image_path ? '/api/v1/store-images/'.$shop->id.'/cover' : null;
        unset($shop->wallet_qr_path, $shop->cover_image_path);

        return response()->json([
            'shop' => $shop,
            'items' => ($input['include_menu'] ?? true)
                ? DB::table('menu_items')->where('shop_id', $shop->id)->orderBy('name')->get()
                : [],
        ])->header('Cache-Control', 'private, no-store');
    }

    public function update(Request $request): JsonResponse
    {
        $input = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'description' => ['nullable', 'string', 'max:1000'],
            'offers_pickup' => ['required', 'boolean'],
            'pickup_address' => ['nullable', 'string', 'max:500'],
            'offers_delivery' => ['required', 'boolean'],
            'delivery_fee_cents' => ['required', 'integer', 'min:0', 'max:1000000'],
            'is_open' => ['required', 'boolean'],
        ]);
        if (! $input['offers_pickup'] && ! $input['offers_delivery']) {
            throw ValidationException::withMessages(['offers_pickup' => 'Choose at least one fulfillment method.']);
        }
        if (! $input['offers_delivery']) {
            $input['delivery_fee_cents'] = 0;
        }

        $shop = DB::transaction(function () use ($request, $input): object {
            $shop = $this->shop($request->user()->id, true);
            $pickupAddress = array_key_exists('pickup_address', $input) ? $input['pickup_address'] : $shop->pickup_address;
            if ($input['offers_pickup'] && ! $pickupAddress) {
                throw ValidationException::withMessages(['offers_pickup' => 'Add a pickup address before offering pickup.']);
            }
            DB::table('shops')->where('id', $shop->id)->update($input + ['updated_at' => now()]);

            return $this->shop($request->user()->id);
        }, 3);

        $shop->has_wallet_qr = $shop->wallet_qr_path !== null;
        unset($shop->wallet_qr_path);

        return response()->json(['shop' => $shop]);
    }

    public function toggle(Request $request): JsonResponse
    {
        $input = $request->validate(['is_open' => ['required', 'boolean']]);

        return DB::transaction(function () use ($request, $input): JsonResponse {
            $shop = $this->shop($request->user()->id, true);
            if ($input['is_open'] && ((! $shop->offers_pickup && ! $shop->offers_delivery) || ($shop->offers_pickup && ! $shop->pickup_address))) {
                throw ValidationException::withMessages(['is_open' => 'Complete your fulfillment settings before opening.']);
            }
            DB::table('shops')->where('id', $shop->id)->update(['is_open' => (bool) $input['is_open'], 'updated_at' => now()]);
            $shop = $this->shop($request->user()->id);
            $shop->has_wallet_qr = $shop->wallet_qr_path !== null;
            unset($shop->wallet_qr_path);

            return response()->json(['shop' => $shop])->header('Cache-Control', 'private, no-store');
        }, 3);
    }

    public function createItem(Request $request): JsonResponse
    {
        return $this->saveItem($request, null);
    }

    public function updateItem(Request $request, int $item): JsonResponse
    {
        return $this->saveItem($request, $item);
    }

    private function saveItem(Request $request, ?int $id): JsonResponse
    {
        $input = $request->validate([
            'name' => [$id === null ? 'required' : 'sometimes', 'required', 'string', 'max:120'],
            'description' => ['nullable', 'string', 'max:1000'],
            'price_cents' => [$id === null ? 'required' : 'sometimes', 'required', 'integer', 'min:1', 'max:100000000'],
            'is_available' => [$id === null ? 'required' : 'sometimes', 'required', 'boolean'],
        ]);

        if ($input === []) {
            throw ValidationException::withMessages(['item' => 'Provide at least one product field to update.']);
        }

        return DB::transaction(function () use ($request, $input, $id): JsonResponse {
            $shop = $this->shop($request->user()->id, true);
            $input['updated_at'] = now();
            $created = $id === null;
            if ($created) {
                $id = DB::table('menu_items')->insertGetId($input + ['shop_id' => $shop->id, 'created_at' => now()]);
            } else {
                $item = DB::table('menu_items')->where('id', $id)->where('shop_id', $shop->id);
                abort_unless($item->exists(), 404);
                $item->update($input);
            }

            return response()->json(['item' => DB::table('menu_items')->find($id)], $created ? 201 : 200);
        }, 3);
    }

    private function shop(int $owner, bool $lock = false): object
    {
        $shop = DB::table('shops')->where('owner_id', $owner)->where('status', 'approved')->whereNotNull('onboarded_at')
            ->when($lock, fn ($query) => $query->lockForUpdate())->first(self::SETTINGS);
        abort_unless($shop, 403, 'This store is not active.');

        return $shop;
    }
}
