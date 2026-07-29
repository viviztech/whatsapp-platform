<?php

namespace App\Filament\Widgets;

use App\Models\Campaign;
use Filament\Widgets\ChartWidget;

class CampaignPerformanceChart extends ChartWidget
{
    protected static ?int $sort = 3;

    protected ?string $heading = 'Campaign performance';

    protected function getType(): string
    {
        return 'bar';
    }

    protected function getData(): array
    {
        $campaigns = Campaign::query()
            ->where('status', '!=', Campaign::STATUS_DRAFT)
            ->latest('started_at')
            ->limit(8)
            ->get(['name', 'sent_count', 'failed_count'])
            ->reverse()
            ->values();

        return [
            'datasets' => [
                [
                    'label' => 'Sent',
                    'data' => $campaigns->pluck('sent_count')->all(),
                ],
                [
                    'label' => 'Failed',
                    'data' => $campaigns->pluck('failed_count')->all(),
                ],
            ],
            'labels' => $campaigns->pluck('name')->all(),
        ];
    }
}
