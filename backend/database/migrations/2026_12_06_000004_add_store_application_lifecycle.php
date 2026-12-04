<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('shops', function (Blueprint $table): void {
            $table->string('business_document_path')->nullable();
            $table->string('profile_image_path')->nullable();
            $table->string('cover_image_path')->nullable();
            $table->string('contact_phone', 30)->nullable();
            $table->string('pickup_address', 500)->nullable();
            $table->string('decision_reason', 500)->nullable();
            $table->timestamp('onboarded_at')->nullable();
        });

        Schema::create('store_invitations', function (Blueprint $table): void {
            $table->id();
            $table->string('email', 254);
            $table->string('token_digest', 64)->unique();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('expires_at');
            $table->timestamp('used_at')->nullable();
            $table->timestamp('created_at');
        });

        Schema::create('store_application_audits', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('shop_id')->nullable()->constrained('shops')->nullOnDelete();
            $table->foreignId('actor_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('action', 24);
            $table->string('from_status', 24)->nullable();
            $table->string('to_status', 24);
            $table->string('reason', 500)->nullable();
            $table->timestamp('created_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('store_application_audits');
        Schema::dropIfExists('store_invitations');
        Schema::table('shops', function (Blueprint $table): void {
            $table->dropColumn(['business_document_path', 'profile_image_path', 'cover_image_path',
                'contact_phone', 'pickup_address', 'decision_reason', 'onboarded_at']);
        });
    }
};
