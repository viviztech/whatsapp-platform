<?php

namespace App\Filament\Widgets;

use App\Models\WhatsAppMessage;
use Filament\Widgets\ChartWidget;
use Illuminate\Support\Carbon;

class MessageVolumeChart extends ChartWidget
{
    protected static ?int $sort = 2;

    protected ?string $heading = 'Message volume (last 14 days)';

    protected function getType(): string
    {
        return 'line';
    }

    protected function getData(): array
    {
        $days = collect(range(13, 0))->map(fn (int $daysAgo) => now()->subDays($daysAgo)->toDateString());

        $messages = WhatsAppMessage::query()
            ->where('created_at', '>=', now()->subDays(13)->startOfDay())
            ->get(['direction', 'created_at']);

        $countsFor = fn (string $direction) => $days->map(
            fn (string $day) => $messages
                ->where('direction', $direction)
                ->filter(fn (WhatsAppMessage $message) => Carbon::parse($message->created_at)->toDateString() === $day)
                ->count(),
        );

        return [
            'datasets' => [
                [
                    'label' => 'Inbound',
                    'data' => $countsFor(WhatsAppMessage::DIRECTION_INBOUND)->all(),
                ],
                [
                    'label' => 'Outbound',
                    'data' => $countsFor(WhatsAppMessage::DIRECTION_OUTBOUND)->all(),
                ],
            ],
            'labels' => $days->map(fn (string $day) => Carbon::parse($day)->format('M j'))->all(),
        ];
    }
}
