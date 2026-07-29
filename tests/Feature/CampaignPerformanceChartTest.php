<?php

use App\Filament\Widgets\CampaignPerformanceChart;
use App\Models\Campaign;

function getChartWidgetData(object $widget): array
{
    $method = new ReflectionMethod($widget, 'getData');
    $method->setAccessible(true);

    return $method->invoke($widget);
}

test('draft campaigns are excluded and sent/failed counts match', function () {
    Campaign::factory()->create(['name' => 'Draft campaign', 'status' => Campaign::STATUS_DRAFT, 'sent_count' => 0, 'failed_count' => 0]);
    Campaign::factory()->create([
        'name' => 'Spring sale',
        'status' => Campaign::STATUS_COMPLETED,
        'sent_count' => 40,
        'failed_count' => 2,
        'started_at' => now()->subDays(2),
    ]);
    Campaign::factory()->create([
        'name' => 'Summer promo',
        'status' => Campaign::STATUS_SENDING,
        'sent_count' => 10,
        'failed_count' => 1,
        'started_at' => now()->subDay(),
    ]);

    $data = getChartWidgetData(new CampaignPerformanceChart);

    expect($data['labels'])->toBe(['Spring sale', 'Summer promo']);
    expect($data['datasets'][0]['label'])->toBe('Sent');
    expect($data['datasets'][0]['data'])->toBe([40, 10]);
    expect($data['datasets'][1]['label'])->toBe('Failed');
    expect($data['datasets'][1]['data'])->toBe([2, 1]);
});

test('only the latest 8 non-draft campaigns are included', function () {
    foreach (range(1, 10) as $i) {
        Campaign::factory()->create([
            'name' => "Campaign {$i}",
            'status' => Campaign::STATUS_COMPLETED,
            'sent_count' => $i,
            'started_at' => now()->subDays(10 - $i),
        ]);
    }

    $data = getChartWidgetData(new CampaignPerformanceChart);

    expect($data['labels'])->toHaveCount(8);
    expect($data['labels'])->toBe(['Campaign 3', 'Campaign 4', 'Campaign 5', 'Campaign 6', 'Campaign 7', 'Campaign 8', 'Campaign 9', 'Campaign 10']);
});
