<?php

namespace Database\Factories;

use App\Models\MessageTemplate;
use App\Models\WhatsAppAccount;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<MessageTemplate>
 */
class MessageTemplateFactory extends Factory
{
    protected $model = MessageTemplate::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'tenant_id' => null,
            'whatsapp_account_id' => WhatsAppAccount::factory(),
            'meta_template_id' => fake()->numerify('##############'),
            'name' => fake()->unique()->word(),
            'language' => 'en_US',
            'category' => 'UTILITY',
            'status' => MessageTemplate::STATUS_PENDING,
            'components' => [],
        ];
    }

    public function approved(): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => MessageTemplate::STATUS_APPROVED,
        ]);
    }
}
