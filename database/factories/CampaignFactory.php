<?php

namespace Database\Factories;

use App\Models\Campaign;
use App\Models\MessageTemplate;
use App\Models\WhatsAppAccount;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Campaign>
 */
class CampaignFactory extends Factory
{
    protected $model = Campaign::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $account = WhatsAppAccount::factory()->create();

        return [
            'tenant_id' => null,
            'whatsapp_account_id' => $account->id,
            'message_template_id' => MessageTemplate::factory()->approved()->create(['whatsapp_account_id' => $account->id])->id,
            'name' => fake()->words(3, true),
            'components' => [],
            'status' => Campaign::STATUS_DRAFT,
        ];
    }
}
