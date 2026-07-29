<?php

namespace Database\Factories;

use App\Models\AutoReplyRule;
use App\Models\WhatsAppAccount;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<AutoReplyRule>
 */
class AutoReplyRuleFactory extends Factory
{
    protected $model = AutoReplyRule::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'tenant_id' => null,
            'whatsapp_account_id' => WhatsAppAccount::factory(),
            'type' => AutoReplyRule::TYPE_KEYWORD,
            'keywords' => ['hours', 'opening time'],
            'reply_body' => "We're open Mon-Sat, 9am-6pm.",
            'is_active' => true,
            'priority' => 0,
        ];
    }

    public function welcome(): static
    {
        return $this->state(fn (array $attributes) => [
            'type' => AutoReplyRule::TYPE_WELCOME,
            'keywords' => null,
            'reply_body' => 'Thanks for reaching out! Someone from our team will be with you shortly.',
        ]);
    }
}
