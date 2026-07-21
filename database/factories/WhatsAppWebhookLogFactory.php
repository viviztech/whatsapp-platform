<?php

namespace Database\Factories;

use App\Models\WhatsAppAccount;
use App\Models\WhatsAppWebhookLog;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<WhatsAppWebhookLog>
 */
class WhatsAppWebhookLogFactory extends Factory
{
    protected $model = WhatsAppWebhookLog::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'whatsapp_account_id' => WhatsAppAccount::factory(),
            'payload' => [],
            'signature_valid' => true,
        ];
    }
}
