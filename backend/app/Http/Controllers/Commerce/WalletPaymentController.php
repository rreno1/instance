<?php

namespace App\Http\Controllers\Commerce;

use App\Services\Orders;
use App\Services\WalletPayments;
use App\Services\WalletQr;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

final class WalletPaymentController
{
    public function image(Request $request, Orders $orders, WalletQr $qr, int $order): StreamedResponse
    {
        $row = DB::table('orders')->where(['id' => $order, 'buyer_id' => $request->user()->id])->first();
        abort_unless($row && $orders->canPay($row, DB::table('shops')->where(['id' => $row->shop_id, 'status' => 'approved'])->exists()), 404);

        return $qr->image($row->wallet_qr_path);
    }

    public function report(Request $request, WalletPayments $payments, int $order): Response
    {
        $input = $request->validate(['reference' => ['required', 'string', 'regex:/\A[A-Z0-9-]{5,64}\z/i', 'regex:/[A-Z0-9]/i']]);
        $reference = strtoupper(str_replace('-', '', $input['reference']));
        if (strlen($reference) < 5) {
            throw ValidationException::withMessages(['reference' => 'Enter at least five letters or digits from your wallet reference.']);
        }
        $payments->report($request->user()->id, $order, $reference);

        return response()->noContent();
    }

    public function decide(Request $request, WalletPayments $payments, int $order): Response
    {
        $input = $request->validate(['confirmed' => ['required', 'boolean'], 'version' => ['required', 'integer', 'min:1']]);
        $payments->decide($request->user()->id, $order, (bool) $input['confirmed'], (int) $input['version']);

        return response()->noContent();
    }

    public function configure(Request $request, WalletQr $qr): JsonResponse
    {
        $input = $request->validate([
            'wallet_qr' => ['required', ...WalletQr::IMAGE_RULES],
            'wallet_owner_confirmed' => ['accepted'],
        ]);
        $path = $qr->store($input['wallet_qr']);
        try {
            DB::transaction(function () use ($request, $path): void {
                $shop = DB::table('shops')->where('owner_id', $request->user()->id)->lockForUpdate()->first();
                abort_unless($shop?->status === 'approved' && $shop->onboarded_at, 403);
                DB::table('shops')->where('id', $shop->id)->update(['wallet_qr_path' => $path, 'updated_at' => now()]);
            }, 3);
        } catch (Throwable $e) {
            Storage::disk('local')->delete($path);
            throw $e;
        }

        return response()->json(['has_wallet_qr' => true])->header('Cache-Control', 'private, no-store');
    }

    public function preview(Request $request, WalletQr $qr): StreamedResponse
    {
        return $qr->image(DB::table('shops')->where('owner_id', $request->user()->id)->where('status', 'approved')->value('wallet_qr_path'));
    }
}
