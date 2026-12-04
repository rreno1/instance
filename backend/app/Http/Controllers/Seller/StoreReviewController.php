<?php

namespace App\Http\Controllers\Seller;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

final class StoreReviewController
{
    public function index(Request $request): JsonResponse
    {
        $user = $request->user();
        abort_unless(! $user->is_admin && $user->role === 'store', 403);
        $reviews = DB::table('store_reviews')->join('orders', 'orders.id', '=', 'store_reviews.order_id')
            ->join('shops', 'shops.id', '=', 'orders.shop_id')->where('shops.owner_id', $user->id)
            ->latest('store_reviews.id')->limit(100)
            ->get(['store_reviews.id', 'store_reviews.order_id', 'store_reviews.rating', 'store_reviews.comment', 'store_reviews.created_at']);

        return response()->json(['reviews' => $reviews])->header('Cache-Control', 'private, no-store');
    }

    public function store(Request $request, int $order): JsonResponse
    {
        $user = $request->user();
        abort_unless(! $user->is_admin && $user->role === 'customer', 403);

        return DB::transaction(function () use ($request, $order, $user): JsonResponse {
            $purchase = DB::table('orders')->join('shops', 'shops.id', '=', 'orders.shop_id')
                ->where('orders.id', $order)->where('orders.buyer_id', $user->id)
                ->whereColumn('orders.buyer_id', '<>', 'shops.owner_id')->lockForUpdate()
                ->first(['orders.status', 'shops.status as shop_status']);
            abort_unless($purchase, 404);
            abort_unless($purchase->status === 'completed' && $purchase->shop_status === 'approved', 409, 'Only completed orders from approved stores can be reviewed.');
            $input = $request->validate(['rating' => 'required|integer|between:1,5', 'comment' => 'nullable|string|max:1000']);
            abort_if(DB::table('store_reviews')->where('order_id', $order)->exists(), 409, 'You already reviewed this order.');
            $review = ['order_id' => $order, 'rating' => (int) $input['rating'], 'comment' => $input['comment'] ?? null, 'created_at' => now()->toDateTimeString()];
            $review['id'] = DB::table('store_reviews')->insertGetId($review);

            return response()->json(['review' => $review], 201)->header('Cache-Control', 'private, no-store');
        }, 3);
    }
}
