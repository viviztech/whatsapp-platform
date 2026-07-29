<?php

namespace App\Jobs;

use App\Exceptions\ContactOptedOutException;
use App\Exceptions\WhatsAppCloudApiException;
use App\Models\AutoReplyRule;
use App\Models\Contact;
use App\Services\WhatsAppCloudApiService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class SendAutoReply implements ShouldQueue
{
    use Queueable;

    public function __construct(public int $contactId, public int $ruleId) {}

    public function handle(): void
    {
        $contact = Contact::find($this->contactId);
        $rule = AutoReplyRule::find($this->ruleId);

        if (! $contact || ! $rule || ! $rule->is_active || $contact->isOptedOut()) {
            return;
        }

        try {
            WhatsAppCloudApiService::for($contact->whatsAppAccount)->sendText($contact->wa_id, $rule->reply_body);
        } catch (ContactOptedOutException|WhatsAppCloudApiException) {
            // Best-effort automation; failures surface as a normal failed job in Horizon.
        }
    }
}
