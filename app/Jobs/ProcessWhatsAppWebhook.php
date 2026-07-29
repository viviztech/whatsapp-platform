<?php

namespace App\Jobs;

use App\Events\WhatsAppMessageUpdated;
use App\Models\AuditLog;
use App\Models\AutoReplyRule;
use App\Models\Contact;
use App\Models\MessageTemplate;
use App\Models\WhatsAppAccount;
use App\Models\WhatsAppMessage;
use App\Models\WhatsAppWebhookLog;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Throwable;

class ProcessWhatsAppWebhook implements ShouldQueue
{
    use Queueable;

    public function __construct(public int $webhookLogId) {}

    public function handle(): void
    {
        $log = WhatsAppWebhookLog::find($this->webhookLogId);

        if (! $log) {
            return;
        }

        try {
            foreach (data_get($log->payload, 'entry', []) as $entry) {
                $wabaId = data_get($entry, 'id');

                foreach (data_get($entry, 'changes', []) as $change) {
                    $value = data_get($change, 'value', []);

                    if (data_get($change, 'field') === 'message_template_status_update') {
                        $this->processTemplateStatusUpdate($value, $wabaId);

                        continue;
                    }

                    $phoneNumberId = data_get($value, 'metadata.phone_number_id');
                    $account = $phoneNumberId
                        ? WhatsAppAccount::query()->where('phone_number_id', $phoneNumberId)->first()
                        : null;

                    $this->processMessages($value, $account, $log);
                    $this->processStatuses($value);
                }
            }

            $log->update(['processed_at' => now(), 'processing_error' => null]);
        } catch (Throwable $e) {
            $log->update(['processing_error' => $e->getMessage()]);

            throw $e;
        }
    }

    protected function processMessages(array $value, ?WhatsAppAccount $account, WhatsAppWebhookLog $log): void
    {
        foreach (data_get($value, 'messages', []) as $message) {
            $type = $message['type'] ?? 'unknown';
            $content = data_get($message, $type, []);

            $contact = ($account && ($waId = $message['from'] ?? null))
                ? $this->upsertContact($account, $waId, $value, $type, $content)
                : null;

            $whatsAppMessage = WhatsAppMessage::query()->updateOrCreate(
                ['wamid' => $message['id']],
                [
                    'tenant_id' => $account?->tenant_id,
                    'whatsapp_account_id' => $account?->id,
                    'contact_id' => $contact?->id,
                    'direction' => WhatsAppMessage::DIRECTION_INBOUND,
                    'wa_id' => $message['from'] ?? null,
                    'type' => $type,
                    'status' => WhatsAppMessage::STATUS_RECEIVED,
                    'body' => $type === 'text' ? data_get($content, 'body') : null,
                    'media_id' => $type !== 'text' ? data_get($content, 'id') : null,
                    'raw_payload' => $message,
                ],
            );

            event(new WhatsAppMessageUpdated($whatsAppMessage));

            if ($account && $contact && $type === 'text' && ! $contact->isOptedOut()) {
                $matchedRule = AutoReplyRule::findMatch($account, $contact, data_get($content, 'body', ''));

                if ($matchedRule) {
                    SendAutoReply::dispatch($contact->id, $matchedRule->id)->onQueue('default');
                }
            }
        }
    }

    protected function upsertContact(WhatsAppAccount $account, string $waId, array $value, string $type, array $content): Contact
    {
        $matchedContact = collect(data_get($value, 'contacts', []))->firstWhere('wa_id', $waId);
        $profileName = data_get($matchedContact, 'profile.name');

        $contact = Contact::query()->updateOrCreate(
            ['whatsapp_account_id' => $account->id, 'wa_id' => $waId],
            array_filter(['name' => $profileName], fn ($attributeValue) => $attributeValue !== null) + [
                'last_message_at' => now(),
                'last_inbound_at' => now(),
            ],
        );

        if ($type === 'text' && Contact::matchesOptOutKeyword(data_get($content, 'body', ''))) {
            $contact->optOut('keyword');

            AuditLog::record(
                'contact.opted_out',
                $contact,
                "Automatically opted out {$contact->wa_id} via keyword match",
                ['source' => 'keyword'],
            );
        }

        return $contact;
    }

    protected function processTemplateStatusUpdate(array $value, ?string $wabaId): void
    {
        $account = $wabaId
            ? WhatsAppAccount::query()->where('waba_id', $wabaId)->first()
            : null;

        if (! $account) {
            return;
        }

        $template = MessageTemplate::query()
            ->where('whatsapp_account_id', $account->id)
            ->where('name', data_get($value, 'message_template_name'))
            ->where('language', data_get($value, 'message_template_language'))
            ->first();

        if (! $template) {
            return;
        }

        $event = data_get($value, 'event');

        if (! $event) {
            return;
        }

        $template->update([
            'status' => $event,
            'rejected_reason' => $event === MessageTemplate::STATUS_REJECTED ? data_get($value, 'reason') : $template->rejected_reason,
        ]);
    }

    protected function processStatuses(array $value): void
    {
        foreach (data_get($value, 'statuses', []) as $status) {
            $message = WhatsAppMessage::query()->where('wamid', $status['id'] ?? null)->first();

            if (! $message) {
                continue;
            }

            $incomingStatus = $status['status'] ?? null;

            if (! $incomingStatus || ! isset(WhatsAppMessage::STATUS_RANK[$incomingStatus])) {
                continue;
            }

            $currentRank = WhatsAppMessage::STATUS_RANK[$message->status] ?? 0;
            $incomingRank = WhatsAppMessage::STATUS_RANK[$incomingStatus];

            if ($incomingRank < $currentRank) {
                continue;
            }

            $timestamp = isset($status['timestamp'])
                ? now()->setTimestamp((int) $status['timestamp'])
                : now();

            $attributes = ['status' => $incomingStatus];

            $attributes[match ($incomingStatus) {
                WhatsAppMessage::STATUS_DELIVERED => 'delivered_at',
                WhatsAppMessage::STATUS_READ => 'read_at',
                WhatsAppMessage::STATUS_FAILED => 'failed_at',
                default => 'sent_at',
            }] = $timestamp;

            if ($incomingStatus === WhatsAppMessage::STATUS_FAILED) {
                $error = data_get($status, 'errors.0', []);
                $attributes['error_code'] = $error['code'] ?? null;
                $attributes['error_title'] = $error['title'] ?? null;
                $attributes['error_message'] = $error['message'] ?? null;
            }

            $message->update($attributes);

            event(new WhatsAppMessageUpdated($message));
        }
    }
}
