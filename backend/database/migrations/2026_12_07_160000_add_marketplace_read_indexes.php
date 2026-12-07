<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('menu_items', function (Blueprint $table): void {
            $table->index(['is_available', 'id'], 'menu_items_available_cursor');
            $table->index(['shop_id', 'is_available', 'id'], 'menu_items_shop_available_cursor');
        });
        Schema::table('orders', function (Blueprint $table): void {
            $table->index(['buyer_id', 'id'], 'orders_buyer_latest');
            $table->index(['shop_id', 'id'], 'orders_shop_latest');
        });
        Schema::table('users', function (Blueprint $table): void {
            $table->index(['role', 'is_admin'], 'users_role_admin_count');
        });
    }

    public function down(): void
    {
        Schema::table('menu_items', function (Blueprint $table): void {
            $table->dropIndex('menu_items_available_cursor');
            $table->dropIndex('menu_items_shop_available_cursor');
        });
        Schema::table('orders', function (Blueprint $table): void {
            $table->dropIndex('orders_buyer_latest');
            $table->dropIndex('orders_shop_latest');
        });
        Schema::table('users', fn (Blueprint $table) => $table->dropIndex('users_role_admin_count'));
    }
};
