<?php

namespace App\Http\Controllers\Admin;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

final class ShopController
{
    public function index(): JsonResponse
    {
        return response()->json(['shops' => DB::table('shops')->latest('id')->limit(100)->get()]);
    }

    public function review(Request $request, int $shop): JsonResponse
    {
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
}
