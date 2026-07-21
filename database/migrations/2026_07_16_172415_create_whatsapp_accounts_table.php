<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('whatsapp_accounts', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('tenant_id')->nullable()->index();
            $table->string('phone_number_id')->unique();
            $table->string('waba_id');
            $table->text('access_token');
            $table->text('app_secret');
            $table->text('webhook_verify_token');
            $table->string('display_name')->nullable();
            $table->string('display_phone_number')->nullable();
            $table->string('quality_rating')->nullable();
            $table->string('messaging_tier')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamp('last_synced_at')->nullable();
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('whatsapp_accounts');
    }
};
