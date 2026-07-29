<?php

namespace App\Filament\Widgets;

use App\Models\Campaign;
use App\Models\Contact;
use App\Models\WhatsAppMessage;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;

class MessageStatsOverview extends StatsOverviewWidget
{
    protected static ?int $sort = 1;

    protected function getStats(): array
    {
        $since = now()->subDays(30);

        $messages = WhatsAppMessage::query()->where('created_at', '>=', $since)->get(['direction', 'status']);
        $inbound = $messages->where('direction', WhatsAppMessage::DIRECTION_INBOUND)->count();
        $outbound = $messages->where('direction', WhatsAppMessage::DIRECTION_OUTBOUND);

        $delivered = $outbound->whereIn('status', [WhatsAppMessage::STATUS_DELIVERED, WhatsAppMessage::STATUS_READ])->count();
        $failed = $outbound->where('status', WhatsAppMessage::STATUS_FAILED)->count();
        $outboundTotal = $outbound->count();

        $deliveryRate = number_format($outboundTotal > 0 ? ($delivered / $outboundTotal) * 100 : 0, 1);

        $totalContacts = Contact::query()->count();
        $optedOutContacts = Contact::query()->whereNotNull('opted_out_at')->count();

        $activeCampaigns = Campaign::query()->where('status', Campaign::STATUS_SENDING)->count();
        $totalSent = Campaign::query()->sum('sent_count');

        return [
            Stat::make('Messages (30 days)', $messages->count())
                ->description("{$inbound} in / {$outboundTotal} out"),
            Stat::make('Delivery rate', "{$deliveryRate}%")
                ->description("{$failed} failed"),
            Stat::make('Contacts', $totalContacts)
                ->description("{$optedOutContacts} opted out"),
            Stat::make('Active campaigns', $activeCampaigns)
                ->description("{$totalSent} messages sent all-time"),
        ];
    }
}
