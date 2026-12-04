<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->boolean('is_admin')->default(false);
        });

        Schema::create('shops', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('owner_id')->unique()->constrained('users');
            $table->string('name', 120);
            $table->string('description', 1000)->nullable();
            $table->string('status')->default('pending')->index();
            $table->boolean('is_open')->default(false);
            $table->boolean('offers_pickup')->default(true);
            $table->boolean('offers_delivery')->default(false);
            $table->unsignedInteger('delivery_fee_cents')->default(0);
            $table->timestamps();
        });

        Schema::create('menu_items', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('shop_id')->constrained();
            $table->string('name', 120);
            $table->string('description', 1000)->nullable();
            $table->unsignedInteger('price_cents');
            $table->boolean('is_available')->default(true);
            $table->timestamps();
        });

        Schema::create('orders', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('buyer_id')->constrained('users');
            $table->foreignId('shop_id')->constrained();
            $table->uuid('request_id');
            $table->string('request_hash', 64);
            $table->string('shop_name', 120);
            $table->string('method', 16);
            $table->string('status', 24)->default('placed');
            $table->string('currency', 3)->default('PHP');
            $table->unsignedBigInteger('subtotal_cents');
            $table->unsignedBigInteger('delivery_fee_cents');
            $table->unsignedBigInteger('total_cents');
            $table->string('phone', 30);
            $table->string('delivery_address', 500)->nullable();
            $table->string('note', 500)->nullable();
            $table->timestamps();
            $table->unique(['buyer_id', 'request_id']);
            $table->index(['shop_id', 'created_at']);
        });

        Schema::create('order_items', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('order_id')->constrained()->cascadeOnDelete();
            $table->foreignId('menu_item_id')->constrained();
            $table->string('item_name', 120);
            $table->unsignedInteger('unit_price_cents');
            $table->unsignedTinyInteger('quantity');
            $table->unique(['order_id', 'menu_item_id']);
        });
    }

    public function down(): void
    {
        foreach (['order_items', 'orders', 'menu_items', 'shops'] as $name) {
            Schema::dropIfExists($name);
        }
        Schema::table('users', function (Blueprint $table): void {
            $table->dropColumn('is_admin');
        });
    }
};
