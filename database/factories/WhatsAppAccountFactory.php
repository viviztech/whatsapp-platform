<?php

namespace Database\Factories;

use App\Models\WhatsAppAccount;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<WhatsAppAccount>
 */
class WhatsAppAccountFactory extends Factory
{
    protected $model = WhatsAppAccount::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'tenant_id' => null,
            'phone_number_id' => fake()->unique()->numerify('##############'),
            'waba_id' => fake()->numerify('##############'),
            'access_token' => Str::random(64),
            'app_secret' => Str::random(32),
            'webhook_verify_token' => Str::random(32),
            'display_name' => fake()->company(),
            'display_phone_number' => fake()->e164PhoneNumber(),
            'quality_rating' => fake()->randomElement(['GREEN', 'YELLOW', 'RED']),
            'messaging_tier' => fake()->randomElement(['TIER_1K', 'TIER_10K', 'TIER_100K']),
            'is_active' => true,
            'last_synced_at' => null,
        ];
    }

    public function inactive(): static
    {
        return $this->state(fn (array $attributes) => [
            'is_active' => false,
        ]);
    }
}
