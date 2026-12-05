<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('shops', function (Blueprint $table): void {
            $table->string('wallet_qr_path')->nullable();
        });
        Schema::table('orders', function (Blueprint $table): void {
            $table->string('wallet_qr_path')->nullable();
            $table->string('wallet_payment_status', 16)->nullable();
            $table->string('wallet_reference', 64)->nullable();
            $table->unsignedInteger('wallet_report_version')->default(0);
            $table->timestamp('wallet_reported_at')->nullable();
            $table->timestamp('wallet_decided_at')->nullable();
            $table->unique(['shop_id', 'wallet_reference'], 'orders_shop_wallet_reference_unique');
            $table->index(['shop_id', 'wallet_payment_status'], 'orders_shop_wallet_status_index');
        });
        Schema::table('order_messages', function (Blueprint $table): void {
            $table->boolean('is_notice')->default(false);
        });
    }

    public function down(): void
    {
        Schema::table('order_messages', fn (Blueprint $table) => $table->dropColumn('is_notice'));
        Schema::table('orders', function (Blueprint $table): void {
            $table->dropUnique('orders_shop_wallet_reference_unique');
            $table->dropIndex('orders_shop_wallet_status_index');
        });
        Schema::table('orders', fn (Blueprint $table) => $table->dropColumn([
            'wallet_qr_path', 'wallet_payment_status', 'wallet_reference', 'wallet_report_version', 'wallet_reported_at', 'wallet_decided_at',
        ]));
        Schema::table('shops', fn (Blueprint $table) => $table->dropColumn('wallet_qr_path'));
    }
};
