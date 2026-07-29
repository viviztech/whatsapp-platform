<?php

use App\Filament\Widgets\MessageVolumeChart;
use App\Models\WhatsAppAccount;
use App\Models\WhatsAppMessage;

function getWidgetChartData(object $widget): array
{
    $method = new ReflectionMethod($widget, 'getData');
    $method->setAccessible(true);

    return $method->invoke($widget);
}

test('the chart returns 14 zero-filled days with correct inbound/outbound counts', function () {
    $account = WhatsAppAccount::factory()->create();

    $today = now()->toDateString();
    $yesterday = now()->subDay()->toDateString();

    WhatsAppMessage::factory()->for($account, 'whatsAppAccount')->count(2)->create([
        'direction' => WhatsAppMessage::DIRECTION_INBOUND,
        'created_at' => now(),
    ]);
    WhatsAppMessage::factory()->for($account, 'whatsAppAccount')->create([
        'direction' => WhatsAppMessage::DIRECTION_OUTBOUND,
        'created_at' => now(),
    ]);
    WhatsAppMessage::factory()->for($account, 'whatsAppAccount')->count(3)->create([
        'direction' => WhatsAppMessage::DIRECTION_OUTBOUND,
        'created_at' => now()->subDay(),
    ]);

    // Outside the 14-day window entirely.
    WhatsAppMessage::factory()->for($account, 'whatsAppAccount')->create([
        'direction' => WhatsAppMessage::DIRECTION_INBOUND,
        'created_at' => now()->subDays(20),
    ]);

    $data = getWidgetChartData(new MessageVolumeChart);

    expect($data['labels'])->toHaveCount(14);

    $inbound = $data['datasets'][0];
    $outbound = $data['datasets'][1];

    expect($inbound['label'])->toBe('Inbound');
    expect($outbound['label'])->toBe('Outbound');
    expect($inbound['data'])->toHaveCount(14);
    expect($outbound['data'])->toHaveCount(14);

    // Last two entries are yesterday and today.
    expect(array_slice($inbound['data'], -2))->toBe([0, 2]);
    expect(array_slice($outbound['data'], -2))->toBe([3, 1]);

    // Every other day (no messages seeded) is zero, not missing.
    expect(array_sum(array_slice($inbound['data'], 0, 12)))->toBe(0);
    expect(array_sum(array_slice($outbound['data'], 0, 12)))->toBe(0);
});
