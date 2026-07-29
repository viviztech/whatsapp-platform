<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('whatsapp_messages', function (Blueprint $table) {
            $table->foreignId('contact_id')->nullable()->after('whatsapp_account_id')->constrained()->nullOnDelete();
        });

        DB::table('contacts')
            ->select('id', 'whatsapp_account_id', 'wa_id')
            ->orderBy('id')
            ->chunk(200, function ($contacts) {
                foreach ($contacts as $contact) {
                    DB::table('whatsapp_messages')
                        ->where('whatsapp_account_id', $contact->whatsapp_account_id)
                        ->where('wa_id', $contact->wa_id)
                        ->update(['contact_id' => $contact->id]);
                }
            });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('whatsapp_messages', function (Blueprint $table) {
            $table->dropConstrainedForeignId('contact_id');
        });
    }
};
