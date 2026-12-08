<?php

namespace App\Services;

use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class WalletPayments
{
    public function __construct(private readonly OrderMessages $messages) {}

    public function report(int $buyer, int $id, string $reference): void
    {
        try {
            DB::transaction(function () use ($buyer, $id, $reference): void {
                $target = DB::table('orders')->where(['id' => $id, 'buyer_id' => $buyer])->first(['shop_id']);
                abort_unless($target, 404);
                $shop = DB::table('shops')->where('id', $target->shop_id)->lockForUpdate()->first();
                $order = DB::table('orders')->where(['id' => $id, 'buyer_id' => $buyer])->lockForUpdate()->first();
                abort_unless($order, 404);
                if ($order->wallet_payment_status === 'reported' && $order->wallet_reference === $reference) {
                    return;
                }
                abort_unless($shop?->status === 'approved' && $order->status === 'accepted'
                    && $order->wallet_qr_path && in_array($order->wallet_payment_status, ['unpaid', 'not_found'], true),
                    409, 'This order is not accepting a payment report.');
                DB::table('orders')->where('id', $id)->update([
                    'wallet_payment_status' => 'reported', 'wallet_reference' => $reference,
                    'wallet_report_version' => $order->wallet_report_version + 1, 'wallet_reported_at' => now(), 'wallet_decided_at' => null, 'updated_at' => now(),
                ]);
                $this->notice($id, $buyer, 'Payment reported. Check the transaction reference and amount in your wallet before confirming payment.');
            }, 3);
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['reference' => 'This reference has already been used for another order at this store.']);
        }
    }

    public function decide(int $seller, int $id, bool $confirmed, int $version): void
    {
        DB::transaction(function () use ($seller, $id, $confirmed, $version): void {
            $shop = DB::table('shops')->where('owner_id', $seller)->lockForUpdate()->first();
            abort_unless($shop?->status === 'approved' && $shop->onboarded_at, 403);
            $order = DB::table('orders')->where(['id' => $id, 'shop_id' => $shop->id])->lockForUpdate()->first();
            abort_unless($order, 404);
            if ($order->wallet_payment_status === ($confirmed ? 'paid' : 'not_found')
                && (int) $order->wallet_report_version === $version) {
                return;
            }
            abort_unless($order->status === 'accepted' && $order->wallet_payment_status === 'reported'
                && (int) $order->wallet_report_version === $version, 409, 'This report changed. Reload the order before reviewing payment.');
            DB::table('orders')->where('id', $id)->update([
                'wallet_payment_status' => $confirmed ? 'paid' : 'not_found',
                'wallet_reference' => $confirmed ? $order->wallet_reference : null,
                'wallet_decided_at' => now(), 'updated_at' => now(),
            ]);
            $this->notice($id, $seller, $confirmed ? 'The store confirmed your payment.'
                : 'The store could not match your transfer. Check your wallet and reference before reporting it again. Do not send a second payment.');
        }, 3);
    }

    private function notice(int $order, int $sender, string $body): void
    {
        $this->messages->append($order, $sender, $body, notice: true);
    }
}
