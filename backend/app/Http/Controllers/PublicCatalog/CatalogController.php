<?php

namespace App\Http\Controllers\PublicCatalog;

use Illuminate\Database\Query\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

final class CatalogController
{
    public function index(Request $request): JsonResponse
    {
        $input = $request->validate([
            'after' => ['nullable', 'integer', 'min:0'],
            'q' => ['nullable', 'string', 'max:80'],
            'mode' => ['nullable', 'in:all,pickup,delivery'],
            'view' => ['nullable', 'in:stores,items'],
            'shop_id' => ['nullable', 'integer', 'min:1'],
        ]);
        $after = (int) ($input['after'] ?? 0);
        $terms = preg_split('/\s+/u', trim($input['q'] ?? ''), 8, PREG_SPLIT_NO_EMPTY) ?: [];
        $mode = $input['mode'] ?? 'all';
        if (($input['view'] ?? 'items') === 'stores') {
            return $this->stores($after, $terms, $mode);
        }
        $query = $this->items()->where('items.id', '>', $after)
            ->when(isset($input['shop_id']), fn (Builder $query) => $query->where('items.shop_id', $input['shop_id']))
            ->whereExists(function (Builder $shops) use ($mode): void {
                $this->shopExists($shops);
                if ($mode !== 'all') {
                    $shops->where($mode === 'pickup' ? 'shops.offers_pickup' : 'shops.offers_delivery', true);
                }
            });

        foreach ($terms as $term) {
            $pattern = '%'.strtr(mb_strtolower($term), ['!' => '!!', '%' => '!%', '_' => '!_']).'%';
            $query->where(fn (Builder $match) => $match
                ->whereRaw("lower(items.name) like ? escape '!'", [$pattern])
                ->orWhereRaw("lower(items.description) like ? escape '!'", [$pattern])
                ->orWhereExists(fn (Builder $shops) => $shops->from('shops')->selectRaw('1')
                    ->whereColumn('shops.id', 'items.shop_id')->whereRaw("lower(shops.name) like ? escape '!'", [$pattern])));
        }

        $rows = $query->orderBy('items.id')->limit(31)->get();
        $page = $rows->take(30);

        return response()->json([
            'shops' => $this->groupShops($page),
            'next_after' => $rows->count() > 30 ? (int) $page->last()->item_id : null,
        ])->header('Cache-Control', 'public, max-age=10, s-maxage=15');
    }

    private function stores(int $after, array $terms, string $mode): JsonResponse
    {
        $query = $this->publicShops(DB::table('shops'))->where('shops.id', '>', $after);
        if ($mode !== 'all') {
            $query->where($mode === 'pickup' ? 'shops.offers_pickup' : 'shops.offers_delivery', true);
        }
        $query->whereExists(fn (Builder $items) => $items->from('menu_items')
            ->selectRaw('1')->whereColumn('menu_items.shop_id', 'shops.id')->where('is_available', true));
        foreach ($terms as $term) {
            $pattern = '%'.strtr(mb_strtolower($term), ['!' => '!!', '%' => '!%', '_' => '!_']).'%';
            $query->where(fn (Builder $match) => $match
                ->whereRaw("lower(shops.name) like ? escape '!'", [$pattern])
                ->orWhereRaw("lower(shops.description) like ? escape '!'", [$pattern])
                ->orWhereExists(fn (Builder $items) => $items->from('menu_items')->selectRaw('1')
                    ->whereColumn('menu_items.shop_id', 'shops.id')->where('is_available', true)
                    ->where(fn (Builder $item) => $item
                        ->whereRaw("lower(menu_items.name) like ? escape '!'", [$pattern])
                        ->orWhereRaw("lower(menu_items.description) like ? escape '!'", [$pattern]))));
        }
        $rows = $query->orderBy('shops.id')->limit(31)->get([
            'id', 'name', 'description', 'offers_pickup', 'offers_delivery',
            'delivery_fee_cents', 'profile_image_path', 'cover_image_path',
            'wallet_qr_path',
        ]);
        $page = $rows->take(30);

        return response()->json([
            'shops' => $page->map(fn ($shop) => $this->shopData($shop, (bool) $shop->wallet_qr_path))->values(),
            'next_after' => $rows->count() > 30 ? (int) $page->last()->id : null,
        ])->header('Cache-Control', 'public, max-age=10, s-maxage=15');
    }

    private function shopData(object $shop, bool $wallet): array
    {
        $id = (int) $shop->id;

        return [
            'id' => $id,
            'name' => $shop->name,
            'description' => $shop->description,
            'offers_pickup' => (bool) $shop->offers_pickup,
            'offers_delivery' => (bool) $shop->offers_delivery,
            'delivery_fee_cents' => (int) $shop->delivery_fee_cents,
            'profile_image_url' => $shop->profile_image_path ? '/api/v1/store-images/'.$id.'/profile' : null,
            'cover_image_url' => $shop->cover_image_path ? '/api/v1/store-images/'.$id.'/cover' : null,
            'supports_wallet' => $wallet,
            'items' => [],
        ];
    }

    public function cart(Request $request): JsonResponse
    {
        $input = $request->validate([
            'shop_id' => ['required', 'integer', 'min:1'],
            'items' => ['required', 'array', 'min:1', 'max:25'],
            'items.*' => ['required', 'integer', 'min:1', 'distinct'],
        ]);

        $rows = $this->items()->where('items.shop_id', $input['shop_id'])
            ->whereExists($this->shopExists(...))
            ->whereIn('items.id', $input['items'])->orderBy('items.id')->get();

        return response()->json(['shops' => $this->groupShops($rows)])
            ->header('Cache-Control', 'no-store');
    }

    private function items(): Builder
    {
        return DB::table('menu_items as items')->where('items.is_available', true)
            ->select(['items.id as item_id', 'items.shop_id', 'items.name as item_name',
                'items.description as item_description', 'items.price_cents']);
    }

    private function publicShops(Builder $shops): Builder
    {
        return $shops->where('shops.status', 'approved')->whereNotNull('shops.onboarded_at')
            ->where('shops.is_open', true);
    }

    private function shopExists(Builder $shops): Builder
    {
        return $this->publicShops($shops->from('shops'))->selectRaw('1')
            ->whereColumn('shops.id', 'items.shop_id');
    }

    private function groupShops(Collection $rows): array
    {
        if ($rows->isEmpty()) {
            return [];
        }
        // Enrich only the bounded product page, never the whole shop table.
        $eligible = $this->publicShops(DB::table('shops'))->whereIn('id', $rows->pluck('shop_id')->unique())
            ->select(['id', 'name', 'description', 'offers_pickup', 'offers_delivery', 'delivery_fee_cents',
                'profile_image_path', 'cover_image_path'])
            ->selectRaw('case when wallet_qr_path is null then 0 else 1 end as supports_wallet')->get()->keyBy('id');
        $shops = [];
        foreach ($rows as $row) {
            $id = (int) $row->shop_id;
            $shop = $eligible->get($id);
            if (! $shop) {
                continue;
            }
            $shops[$id] ??= $this->shopData($shop, (bool) $shop->supports_wallet);
            $shops[$id]['items'][] = [
                'id' => (int) $row->item_id,
                'shop_id' => $id,
                'name' => $row->item_name,
                'description' => $row->item_description,
                'price_cents' => (int) $row->price_cents,
            ];
        }

        return array_values($shops);
    }
}
