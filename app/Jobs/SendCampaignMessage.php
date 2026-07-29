<?php

namespace App\Jobs;

use App\Exceptions\ContactOptedOutException;
use App\Exceptions\TemplateNotApprovedException;
use App\Exceptions\WhatsAppCloudApiException;
use App\Models\CampaignRecipient;
use App\Services\WhatsAppCloudApiService;
use Illuminate\Bus\Batchable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class SendCampaignMessage implements ShouldQueue
{
    use Batchable, Queueable;

    public function __construct(public int $campaignRecipientId) {}

    public function handle(): void
    {
        if ($this->batch()?->cancelled()) {
            return;
        }

        $recipient = CampaignRecipient::query()
            ->with(['campaign.whatsAppAccount', 'campaign.messageTemplate', 'contact'])
            ->find($this->campaignRecipientId);

        if (! $recipient) {
            return;
        }

        $campaign = $recipient->campaign;

        try {
            $message = WhatsAppCloudApiService::for($campaign->whatsAppAccount)->sendTemplate(
                $recipient->contact->wa_id,
                $campaign->messageTemplate->name,
                $campaign->messageTemplate->language,
                $campaign->components ?? [],
            );

            $recipient->update([
                'status' => CampaignRecipient::STATUS_SENT,
                'whatsapp_message_id' => $message->id,
            ]);

            $campaign->increment('sent_count');
        } catch (ContactOptedOutException|TemplateNotApprovedException|WhatsAppCloudApiException $e) {
            $recipient->update([
                'status' => CampaignRecipient::STATUS_FAILED,
                'error_message' => $e->getMessage(),
            ]);

            $campaign->increment('failed_count');
        }
    }
}
