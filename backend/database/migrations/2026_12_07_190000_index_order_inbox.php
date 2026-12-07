<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    // Backfill in small committed ranges rather than holding one table-wide write transaction.
    public $withinTransaction = false;

    public function up(): void
    {
        if (! Schema::hasColumn('orders', 'last_message_id')) {
            Schema::table('orders', fn (Blueprint $table) => $table->unsignedBigInteger('last_message_id')->nullable());
        }

        $last = DB::table('order_messages')->selectRaw('max(id)')->whereColumn('order_id', 'orders.id');
        $maxOrder = (int) DB::table('orders')->max('id');
        for ($from = 1; $from <= $maxOrder;) {
            // Seek to the next populated primary-key range even if IDs are sparse.
            $ids = DB::table('orders')->where('id', '>=', $from)->where('id', '<=', $maxOrder)
                ->orderBy('id')->limit(2000)->pluck('id');
            if ($ids->isEmpty()) {
                break;
            }
            $through = (int) $ids->last();
            DB::table('orders')->whereBetween('id', [$from, $through])->whereExists(
                DB::table('order_messages')->whereColumn('order_id', 'orders.id'),
            )->update(['last_message_id' => $last]);
            $from = $through + 1;
        }

        foreach (['buyer_id' => 'orders_buyer_inbox', 'shop_id' => 'orders_shop_inbox'] as $column => $index) {
            if (! Schema::hasIndex('orders', $index)) {
                Schema::table('orders', fn (Blueprint $table) => $table->index([$column, 'last_message_id'], $index));
            }
        }
    }

    public function down(): void
    {
        Schema::table('orders', function (Blueprint $table): void {
            $table->dropIndex('orders_buyer_inbox');
            $table->dropIndex('orders_shop_inbox');
            $table->dropColumn('last_message_id');
        });
    }
};
