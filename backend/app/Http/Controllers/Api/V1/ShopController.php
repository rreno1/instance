<?php

namespace App\Http\Controllers\Api\V1;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

final class ShopController
{
    public function sellerShop(Request $request): JsonResponse
    {
        $shop = DB::table('shops')->where('owner_id', $request->user()->id)->first();

        return response()->json(['shop' => $shop, 'items' => $shop ? DB::table('menu_items')->where('shop_id', $shop->id)->orderBy('name')->get() : []]);
    }

    public function saveShop(Request $request): JsonResponse
    {
        $input = $request->validate([
            'name' => ['required', 'string', 'max:120'], 'description' => ['nullable', 'string', 'max:1000'],
            'offers_pickup' => ['required', 'boolean'], 'offers_delivery' => ['required', 'boolean'],
            'delivery_fee_cents' => ['required', 'integer', 'min:0', 'max:10000000'],
            'is_open' => ['required', 'boolean'],
        ]);
        if (! $input['offers_pickup'] && ! $input['offers_delivery']) {
            throw ValidationException::withMessages(['offers_pickup' => 'Choose at least one fulfillment method.']);
        }
        if (! $input['offers_delivery']) {
            $input['delivery_fee_cents'] = 0;
        }
        $owner = $request->user()->id;
        [$shop, $created] = DB::transaction(function () use ($owner, $input): array {
            $input['updated_at'] = now();
            DB::table('users')->where('id', $owner)->lockForUpdate()->first();
            $shop = DB::table('shops')->where('owner_id', $owner)->lockForUpdate()->first();
            $created = ! $shop;
            if ($created) {
                $input['is_open'] = false;
                $id = DB::table('shops')->insertGetId($input + ['owner_id' => $owner, 'created_at' => now()]);
            } else {
                $id = $shop->id;
                $input['is_open'] = $shop->status === 'approved' && $input['is_open'];
                DB::table('shops')->where('id', $id)->update($input);
            }

            return [DB::table('shops')->find($id), $created];
        }, 3);

        return response()->json(['shop' => $shop], $created ? 201 : 200);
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
            'name' => ['required', 'string', 'max:120'], 'description' => ['nullable', 'string', 'max:1000'],
            'price_cents' => ['required', 'integer', 'min:1', 'max:100000000'],
            'is_available' => ['required', 'boolean'],
        ]);
        $shop = DB::table('shops')->where('owner_id', $request->user()->id)->first();
        abort_unless($shop, 404);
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
    }

    public function adminShops(Request $request): JsonResponse
    {
        abort_unless($this->isAdmin($request), 403);

        return response()->json(['shops' => DB::table('shops')->latest('id')->limit(100)->get()]);
    }

    public function review(Request $request, int $shop): JsonResponse
    {
        abort_unless($this->isAdmin($request), 403);
        $input = $request->validate(['status' => ['required', Rule::in(['approved', 'rejected'])]]);
        $selected = DB::transaction(function () use ($shop, $input): object {
            $selected = DB::table('shops')->where('id', $shop)->lockForUpdate()->first();
            abort_unless($selected, 404);
            if ($selected->status !== $input['status']) {
                DB::table('shops')->where('id', $shop)->update([
                    'status' => $input['status'], 'is_open' => false, 'updated_at' => now(),
                ]);
            }

            return DB::table('shops')->find($shop);
        }, 3);

        return response()->json(['shop' => $selected]);
    }

    private function isAdmin(Request $request): bool
    {
        return DB::table('users')->where('id', $request->user()->id)->where('is_admin', true)->exists();
    }
}
