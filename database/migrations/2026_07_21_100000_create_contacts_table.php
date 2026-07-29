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
        Schema::create('contacts', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('tenant_id')->nullable()->index();
            $table->foreignId('whatsapp_account_id')->constrained()->cascadeOnDelete();
            $table->string('wa_id')->index();
            $table->string('name')->nullable();
            $table->timestamp('opted_out_at')->nullable();
            $table->string('opt_out_source')->nullable();
            $table->timestamps();

            $table->unique(['whatsapp_account_id', 'wa_id']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('contacts');
    }
};
