<?php

namespace Database\Factories;

use App\Models\WhatsAppAccount;
use App\Models\WhatsAppMessage;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<WhatsAppMessage>
 */
class WhatsAppMessageFactory extends Factory
{
    protected $model = WhatsAppMessage::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'tenant_id' => null,
            'whatsapp_account_id' => WhatsAppAccount::factory(),
            'wamid' => 'wamid.'.Str::random(20),
            'direction' => WhatsAppMessage::DIRECTION_OUTBOUND,
            'wa_id' => fake()->numerify('91##########'),
            'type' => 'text',
            'status' => WhatsAppMessage::STATUS_SENT,
            'body' => fake()->sentence(),
            'sent_at' => now(),
            'raw_payload' => [],
        ];
    }

    public function inbound(): static
    {
        return $this->state(fn (array $attributes) => [
            'direction' => WhatsAppMessage::DIRECTION_INBOUND,
            'status' => WhatsAppMessage::STATUS_RECEIVED,
            'sent_at' => null,
        ]);
    }

    public function delivered(): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => WhatsAppMessage::STATUS_DELIVERED,
            'delivered_at' => now(),
        ]);
    }

    public function failed(): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => WhatsAppMessage::STATUS_FAILED,
            'failed_at' => now(),
            'error_code' => '131047',
            'error_title' => 'Re-engagement message',
            'error_message' => fake()->sentence(),
        ]);
    }
}
