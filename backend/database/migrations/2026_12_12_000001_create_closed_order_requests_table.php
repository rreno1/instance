<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('closed_order_requests', function (Blueprint $table): void {
            $table->foreignId('buyer_id')->constrained('users');
            $table->uuid('request_id');
            $table->timestamp('created_at');
            $table->primary(['buyer_id', 'request_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('closed_order_requests');
    }
};
