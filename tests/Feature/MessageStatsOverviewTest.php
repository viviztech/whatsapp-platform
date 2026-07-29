<?php

use App\Filament\Widgets\MessageStatsOverview;
use App\Models\Campaign;
use App\Models\Contact;
use App\Models\User;
use App\Models\WhatsAppAccount;
use App\Models\WhatsAppMessage;

test('the dashboard page is reachable', function () {
    $this->actingAs(User::factory()->create());

    $this->get('/app')->assertOk();
});

function getWidgetStats(object $widget): array
{
    $method = new ReflectionMethod($widget, 'getStats');
    $method->setAccessible(true);

    return $method->invoke($widget);
}

test('the stats reflect message volume, delivery rate, contacts, and active campaigns', function () {
    $account = WhatsAppAccount::factory()->create();

    // 3 inbound within the last 30 days.
    WhatsAppMessage::factory()->for($account, 'whatsAppAccount')->count(3)->create([
        'direction' => WhatsAppMessage::DIRECTION_INBOUND,
        'status' => WhatsAppMessage::STATUS_RECEIVED,
        'created_at' => now()->subDays(2),
    ]);

    // 5 outbound within the window: 2 delivered, 1 read, 1 failed, 1 sent.
    WhatsAppMessage::factory()->for($account, 'whatsAppAccount')->count(2)->create([
        'direction' => WhatsAppMessage::DIRECTION_OUTBOUND,
        'status' => WhatsAppMessage::STATUS_DELIVERED,
        'created_at' => now()->subDays(1),
    ]);
    WhatsAppMessage::factory()->for($account, 'whatsAppAccount')->create([
        'direction' => WhatsAppMessage::DIRECTION_OUTBOUND,
        'status' => WhatsAppMessage::STATUS_READ,
        'created_at' => now()->subDays(1),
    ]);
    WhatsAppMessage::factory()->for($account, 'whatsAppAccount')->create([
        'direction' => WhatsAppMessage::DIRECTION_OUTBOUND,
        'status' => WhatsAppMessage::STATUS_FAILED,
        'created_at' => now()->subDays(1),
    ]);
    WhatsAppMessage::factory()->for($account, 'whatsAppAccount')->create([
        'direction' => WhatsAppMessage::DIRECTION_OUTBOUND,
        'status' => WhatsAppMessage::STATUS_SENT,
        'created_at' => now()->subDays(1),
    ]);

    // Outside the 30-day window — must be excluded.
    WhatsAppMessage::factory()->for($account, 'whatsAppAccount')->create([
        'direction' => WhatsAppMessage::DIRECTION_OUTBOUND,
        'status' => WhatsAppMessage::STATUS_DELIVERED,
        'created_at' => now()->subDays(45),
    ]);

    Contact::factory()->count(3)->create(['whatsapp_account_id' => $account->id]);
    Contact::factory()->optedOut()->create(['whatsapp_account_id' => $account->id]);

    Campaign::factory()->create(['whatsapp_account_id' => $account->id, 'status' => Campaign::STATUS_DRAFT, 'sent_count' => 0]);
    Campaign::factory()->create(['whatsapp_account_id' => $account->id, 'status' => Campaign::STATUS_SENDING, 'sent_count' => 10]);
    Campaign::factory()->create(['whatsapp_account_id' => $account->id, 'status' => Campaign::STATUS_SENDING, 'sent_count' => 5]);

    $stats = getWidgetStats(new MessageStatsOverview);

    expect($stats[0]->getLabel())->toBe('Messages (30 days)');
    expect($stats[0]->getValue())->toBe(8);
    expect($stats[0]->getDescription())->toBe('3 in / 5 out');

    expect($stats[1]->getLabel())->toBe('Delivery rate');
    expect($stats[1]->getValue())->toBe('60.0%');
    expect($stats[1]->getDescription())->toBe('1 failed');

    expect($stats[2]->getLabel())->toBe('Contacts');
    expect($stats[2]->getValue())->toBe(4);
    expect($stats[2]->getDescription())->toBe('1 opted out');

    expect($stats[3]->getLabel())->toBe('Active campaigns');
    expect($stats[3]->getValue())->toBe(2);
    expect($stats[3]->getDescription())->toBe('15 messages sent all-time');
});
