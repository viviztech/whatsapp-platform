<?php

namespace Database\Factories;

use App\Models\Contact;
use App\Models\WhatsAppAccount;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Contact>
 */
class ContactFactory extends Factory
{
    protected $model = Contact::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'tenant_id' => null,
            'whatsapp_account_id' => WhatsAppAccount::factory(),
            'wa_id' => fake()->numerify('91##########'),
            'name' => fake()->name(),
            'last_inbound_at' => now(),
            'opted_out_at' => null,
            'opt_out_source' => null,
        ];
    }

    public function optedOut(): static
    {
        return $this->state(fn (array $attributes) => [
            'opted_out_at' => now(),
            'opt_out_source' => 'keyword',
        ]);
    }
}
