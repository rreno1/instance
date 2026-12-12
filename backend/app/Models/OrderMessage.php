<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use LogicException;

final class OrderMessage extends Model
{
    /**
     * Call inside the transaction that authorizes and locks this specific order.
     * Keep the inbox pointer and the private message in the same transaction.
     */
    public static function appendForOrder(int $order, int $sender, string $body, bool $notice = false): array
    {
        if (DB::transactionLevel() === 0) {
            throw new LogicException('Order messages must be written in an order transaction.');
        }
        $row = [
            'order_id' => $order, 'sender_id' => $sender, 'body' => $body,
            'is_notice' => $notice, 'created_at' => now()->toDateTimeString(),
        ];
        $row['id'] = DB::table('order_messages')->insertGetId($row);
        DB::table('orders')->where('id', $order)->where(fn ($query) => $query
            ->whereNull('last_message_id')->orWhere('last_message_id', '<', $row['id']))
            ->update(['last_message_id' => $row['id']]);

        return $row;
    }
}
