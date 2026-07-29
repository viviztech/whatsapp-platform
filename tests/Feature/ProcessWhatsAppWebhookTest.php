<?php

use App\Events\WhatsAppMessageUpdated;
use App\Jobs\ProcessWhatsAppWebhook;
use App\Jobs\SendAutoReply;
use App\Models\AuditLog;
use App\Models\AutoReplyRule;
use App\Models\Contact;
use App\Models\MessageTemplate;
use App\Models\WhatsAppAccount;
use App\Models\WhatsAppMessage;
use App\Models\WhatsAppWebhookLog;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Event;

function templateStatusPayload(string $wabaId, string $name, string $language, string $event, ?string $reason = null): array
{
    return [
        'entry' => [[
            'id' => $wabaId,
            'changes' => [[
                'field' => 'message_template_status_update',
                'value' => array_filter([
                    'event' => $event,
                    'message_template_id' => '123456789',
                    'message_template_name' => $name,
                    'message_template_language' => $language,
                    'reason' => $reason,
                ], fn ($value) => $value !== null),
            ]],
        ]],
    ];
}

function inboundMessagePayload(
    string $phoneNumberId,
    string $wamid = 'wamid.INBOUND1',
    string $body = 'Hello there',
    string $from = '15551234567',
    ?string $name = 'Jane Doe',
): array {
    return [
        'entry' => [[
            'changes' => [[
                'value' => [
                    'metadata' => ['phone_number_id' => $phoneNumberId],
                    'contacts' => $name ? [['wa_id' => $from, 'profile' => ['name' => $name]]] : [],
                    'messages' => [[
                        'from' => $from,
                        'id' => $wamid,
                        'timestamp' => '1700000000',
                        'type' => 'text',
                        'text' => ['body' => $body],
                    ]],
                ],
            ]],
        ]],
    ];
}

function statusPayload(string $phoneNumberId, string $wamid, string $status, int $timestamp = 1700000005): array
{
    return [
        'entry' => [[
            'changes' => [[
                'value' => [
                    'metadata' => ['phone_number_id' => $phoneNumberId],
                    'statuses' => [[
                        'id' => $wamid,
                        'status' => $status,
                        'timestamp' => (string) $timestamp,
                    ]],
                ],
            ]],
        ]],
    ];
}

test('an inbound text message creates a WhatsAppMessage', function () {
    $account = WhatsAppAccount::factory()->create();
    $log = WhatsAppWebhookLog::factory()->create([
        'whatsapp_account_id' => $account->id,
        'payload' => inboundMessagePayload($account->phone_number_id),
    ]);

    (new ProcessWhatsAppWebhook($log->id))->handle();

    $message = WhatsAppMessage::where('wamid', 'wamid.INBOUND1')->first();

    expect($message)->not->toBeNull();
    expect($message->direction)->toBe(WhatsAppMessage::DIRECTION_INBOUND);
    expect($message->wa_id)->toBe('15551234567');
    expect($message->body)->toBe('Hello there');
    expect($message->whatsapp_account_id)->toBe($account->id);
    expect($log->fresh()->processed_at)->not->toBeNull();
});

test('redelivering the same wamid does not create a duplicate message', function () {
    $account = WhatsAppAccount::factory()->create();
    $payload = inboundMessagePayload($account->phone_number_id);

    $log1 = WhatsAppWebhookLog::factory()->create(['whatsapp_account_id' => $account->id, 'payload' => $payload]);
    (new ProcessWhatsAppWebhook($log1->id))->handle();

    $log2 = WhatsAppWebhookLog::factory()->create(['whatsapp_account_id' => $account->id, 'payload' => $payload]);
    (new ProcessWhatsAppWebhook($log2->id))->handle();

    expect(WhatsAppMessage::where('wamid', 'wamid.INBOUND1')->count())->toBe(1);
});

test('a status update sets the matching timestamp and status', function () {
    $account = WhatsAppAccount::factory()->create();
    $message = WhatsAppMessage::factory()->for($account, 'whatsAppAccount')->create([
        'wamid' => 'wamid.OUT1',
        'status' => WhatsAppMessage::STATUS_SENT,
    ]);

    $log = WhatsAppWebhookLog::factory()->create([
        'whatsapp_account_id' => $account->id,
        'payload' => statusPayload($account->phone_number_id, 'wamid.OUT1', 'delivered'),
    ]);

    (new ProcessWhatsAppWebhook($log->id))->handle();

    $message->refresh();
    expect($message->status)->toBe(WhatsAppMessage::STATUS_DELIVERED);
    expect($message->delivered_at)->not->toBeNull();
});

test('an out-of-order status does not regress an already-read message', function () {
    $account = WhatsAppAccount::factory()->create();
    $message = WhatsAppMessage::factory()->for($account, 'whatsAppAccount')->create([
        'wamid' => 'wamid.OUT2',
        'status' => WhatsAppMessage::STATUS_READ,
    ]);

    $log = WhatsAppWebhookLog::factory()->create([
        'whatsapp_account_id' => $account->id,
        'payload' => statusPayload($account->phone_number_id, 'wamid.OUT2', 'delivered'),
    ]);

    (new ProcessWhatsAppWebhook($log->id))->handle();

    expect($message->fresh()->status)->toBe(WhatsAppMessage::STATUS_READ);
});

test('a status update for an unknown wamid is a no-op', function () {
    $account = WhatsAppAccount::factory()->create();

    $log = WhatsAppWebhookLog::factory()->create([
        'whatsapp_account_id' => $account->id,
        'payload' => statusPayload($account->phone_number_id, 'wamid.UNKNOWN', 'delivered'),
    ]);

    (new ProcessWhatsAppWebhook($log->id))->handle();

    expect($log->fresh()->processed_at)->not->toBeNull();
    expect(WhatsAppMessage::count())->toBe(0);
});

test('an inbound message creates a Contact with the sender\'s name', function () {
    $account = WhatsAppAccount::factory()->create();
    $log = WhatsAppWebhookLog::factory()->create([
        'whatsapp_account_id' => $account->id,
        'payload' => inboundMessagePayload($account->phone_number_id, from: '15559876543', name: 'Jane Doe'),
    ]);

    (new ProcessWhatsAppWebhook($log->id))->handle();

    $contact = Contact::query()->where('whatsapp_account_id', $account->id)->where('wa_id', '15559876543')->first();

    expect($contact)->not->toBeNull();
    expect($contact->name)->toBe('Jane Doe');
    expect($contact->isOptedOut())->toBeFalse();
});

test('a normal message updates the contact name without touching opt-out status', function () {
    $account = WhatsAppAccount::factory()->create();
    Contact::factory()->optedOut()->create([
        'whatsapp_account_id' => $account->id,
        'wa_id' => '15559876543',
        'name' => 'Old Name',
    ]);

    $log = WhatsAppWebhookLog::factory()->create([
        'whatsapp_account_id' => $account->id,
        'payload' => inboundMessagePayload($account->phone_number_id, from: '15559876543', name: 'New Name'),
    ]);

    (new ProcessWhatsAppWebhook($log->id))->handle();

    $contact = Contact::query()->where('whatsapp_account_id', $account->id)->where('wa_id', '15559876543')->first();

    expect($contact->name)->toBe('New Name');
    expect($contact->isOptedOut())->toBeTrue();
});

test('opt-out keywords opt a contact out', function (string $body) {
    $account = WhatsAppAccount::factory()->create();
    $log = WhatsAppWebhookLog::factory()->create([
        'whatsapp_account_id' => $account->id,
        'payload' => inboundMessagePayload($account->phone_number_id, body: $body),
    ]);

    (new ProcessWhatsAppWebhook($log->id))->handle();

    $contact = Contact::query()->where('whatsapp_account_id', $account->id)->where('wa_id', '15551234567')->first();

    expect($contact->isOptedOut())->toBeTrue();
    expect($contact->opt_out_source)->toBe('keyword');
})->with([
    'STOP',
    '  stop.  ',
    'UNSUBSCRIBE',
    'Opt Out',
]);

test('a keyword-triggered opt-out is recorded in the audit log', function () {
    $account = WhatsAppAccount::factory()->create();
    $log = WhatsAppWebhookLog::factory()->create([
        'whatsapp_account_id' => $account->id,
        'payload' => inboundMessagePayload($account->phone_number_id, body: 'STOP'),
    ]);

    (new ProcessWhatsAppWebhook($log->id))->handle();

    $contact = Contact::query()->where('whatsapp_account_id', $account->id)->where('wa_id', '15551234567')->first();
    $entry = AuditLog::where('action', 'contact.opted_out')->first();

    expect($entry)->not->toBeNull();
    expect($entry->user_id)->toBeNull();
    expect($entry->subject_type)->toBe($contact->getMorphClass());
    expect($entry->subject_id)->toBe($contact->id);
});

test('a message that merely contains a stop-like word does not opt out', function () {
    $account = WhatsAppAccount::factory()->create();
    $log = WhatsAppWebhookLog::factory()->create([
        'whatsapp_account_id' => $account->id,
        'payload' => inboundMessagePayload($account->phone_number_id, body: 'please stop calling me'),
    ]);

    (new ProcessWhatsAppWebhook($log->id))->handle();

    $contact = Contact::query()->where('whatsapp_account_id', $account->id)->where('wa_id', '15551234567')->first();

    expect($contact->isOptedOut())->toBeFalse();
});

test('an approved template status update updates a pending template', function () {
    $account = WhatsAppAccount::factory()->create();
    $template = MessageTemplate::factory()->create([
        'whatsapp_account_id' => $account->id,
        'name' => 'order_confirmation',
        'language' => 'en_US',
        'status' => MessageTemplate::STATUS_PENDING,
    ]);

    $log = WhatsAppWebhookLog::factory()->create([
        'whatsapp_account_id' => $account->id,
        'payload' => templateStatusPayload($account->waba_id, 'order_confirmation', 'en_US', 'APPROVED'),
    ]);

    (new ProcessWhatsAppWebhook($log->id))->handle();

    expect($template->fresh()->status)->toBe('APPROVED');
});

test('a rejected template status update stores the rejection reason', function () {
    $account = WhatsAppAccount::factory()->create();
    $template = MessageTemplate::factory()->create([
        'whatsapp_account_id' => $account->id,
        'name' => 'order_confirmation',
        'language' => 'en_US',
        'status' => MessageTemplate::STATUS_PENDING,
    ]);

    $log = WhatsAppWebhookLog::factory()->create([
        'whatsapp_account_id' => $account->id,
        'payload' => templateStatusPayload($account->waba_id, 'order_confirmation', 'en_US', 'REJECTED', 'Contains promotional content'),
    ]);

    (new ProcessWhatsAppWebhook($log->id))->handle();

    $template->refresh();
    expect($template->status)->toBe('REJECTED');
    expect($template->rejected_reason)->toBe('Contains promotional content');
});

test('an inbound message is linked to its Contact and touches last_message_at', function () {
    $account = WhatsAppAccount::factory()->create();
    $log = WhatsAppWebhookLog::factory()->create([
        'whatsapp_account_id' => $account->id,
        'payload' => inboundMessagePayload($account->phone_number_id, from: '15559876543', name: 'Jane Doe'),
    ]);

    (new ProcessWhatsAppWebhook($log->id))->handle();

    $contact = Contact::query()->where('whatsapp_account_id', $account->id)->where('wa_id', '15559876543')->first();
    $message = WhatsAppMessage::where('wamid', 'wamid.INBOUND1')->first();

    expect($message->contact_id)->toBe($contact->id);
    expect($contact->last_message_at)->not->toBeNull();
});

test('an inbound message dispatches WhatsAppMessageUpdated', function () {
    Event::fake([WhatsAppMessageUpdated::class]);

    $account = WhatsAppAccount::factory()->create();
    $log = WhatsAppWebhookLog::factory()->create([
        'whatsapp_account_id' => $account->id,
        'payload' => inboundMessagePayload($account->phone_number_id),
    ]);

    (new ProcessWhatsAppWebhook($log->id))->handle();

    Event::assertDispatched(WhatsAppMessageUpdated::class, fn (WhatsAppMessageUpdated $event) => $event->message->wamid === 'wamid.INBOUND1');
});

test('a status update dispatches WhatsAppMessageUpdated', function () {
    Event::fake([WhatsAppMessageUpdated::class]);

    $account = WhatsAppAccount::factory()->create();
    $message = WhatsAppMessage::factory()->for($account, 'whatsAppAccount')->create([
        'wamid' => 'wamid.OUT3',
        'status' => WhatsAppMessage::STATUS_SENT,
    ]);

    $log = WhatsAppWebhookLog::factory()->create([
        'whatsapp_account_id' => $account->id,
        'payload' => statusPayload($account->phone_number_id, 'wamid.OUT3', 'delivered'),
    ]);

    (new ProcessWhatsAppWebhook($log->id))->handle();

    Event::assertDispatched(WhatsAppMessageUpdated::class, fn (WhatsAppMessageUpdated $event) => $event->message->id === $message->id);
});

test('an out-of-order status that is a no-op does not dispatch WhatsAppMessageUpdated', function () {
    Event::fake([WhatsAppMessageUpdated::class]);

    $account = WhatsAppAccount::factory()->create();
    WhatsAppMessage::factory()->for($account, 'whatsAppAccount')->create([
        'wamid' => 'wamid.OUT4',
        'status' => WhatsAppMessage::STATUS_READ,
    ]);

    $log = WhatsAppWebhookLog::factory()->create([
        'whatsapp_account_id' => $account->id,
        'payload' => statusPayload($account->phone_number_id, 'wamid.OUT4', 'delivered'),
    ]);

    (new ProcessWhatsAppWebhook($log->id))->handle();

    Event::assertNotDispatched(WhatsAppMessageUpdated::class);
});

test('an inbound message from a brand-new contact dispatches SendAutoReply for an active welcome rule', function () {
    Bus::fake();

    $account = WhatsAppAccount::factory()->create();
    $welcome = AutoReplyRule::factory()->welcome()->create(['whatsapp_account_id' => $account->id]);

    $log = WhatsAppWebhookLog::factory()->create([
        'whatsapp_account_id' => $account->id,
        'payload' => inboundMessagePayload($account->phone_number_id, from: '15559990000'),
    ]);

    (new ProcessWhatsAppWebhook($log->id))->handle();

    $contact = Contact::query()->where('whatsapp_account_id', $account->id)->where('wa_id', '15559990000')->first();

    Bus::assertDispatched(SendAutoReply::class, fn (SendAutoReply $job) => $job->contactId === $contact->id && $job->ruleId === $welcome->id);
});

test('an inbound message matching an active keyword rule dispatches SendAutoReply for that rule', function () {
    Bus::fake();

    $account = WhatsAppAccount::factory()->create();
    $contact = Contact::factory()->create(['whatsapp_account_id' => $account->id, 'wa_id' => '15551112222']);
    $rule = AutoReplyRule::factory()->create(['whatsapp_account_id' => $account->id, 'keywords' => ['hours']]);

    $log = WhatsAppWebhookLog::factory()->create([
        'whatsapp_account_id' => $account->id,
        'payload' => inboundMessagePayload($account->phone_number_id, from: '15551112222', body: 'what are your hours?'),
    ]);

    (new ProcessWhatsAppWebhook($log->id))->handle();

    Bus::assertDispatched(SendAutoReply::class, fn (SendAutoReply $job) => $job->contactId === $contact->id && $job->ruleId === $rule->id);
});

test('a message that also opts the contact out does not dispatch an auto-reply', function () {
    Bus::fake();

    $account = WhatsAppAccount::factory()->create();
    AutoReplyRule::factory()->welcome()->create(['whatsapp_account_id' => $account->id]);

    $log = WhatsAppWebhookLog::factory()->create([
        'whatsapp_account_id' => $account->id,
        'payload' => inboundMessagePayload($account->phone_number_id, from: '15559990001', body: 'STOP'),
    ]);

    (new ProcessWhatsAppWebhook($log->id))->handle();

    Bus::assertNotDispatched(SendAutoReply::class);
});

test('a message matching no rule does not dispatch an auto-reply', function () {
    Bus::fake();

    $account = WhatsAppAccount::factory()->create();
    $contact = Contact::factory()->create(['whatsapp_account_id' => $account->id, 'wa_id' => '15553334444']);
    AutoReplyRule::factory()->create(['whatsapp_account_id' => $account->id, 'keywords' => ['hours']]);

    $log = WhatsAppWebhookLog::factory()->create([
        'whatsapp_account_id' => $account->id,
        'payload' => inboundMessagePayload($account->phone_number_id, from: '15553334444', body: 'completely unrelated message'),
    ]);

    (new ProcessWhatsAppWebhook($log->id))->handle();

    Bus::assertNotDispatched(SendAutoReply::class);
});

test('a malformed payload records a processing error', function () {
    $log = WhatsAppWebhookLog::factory()->create([
        'payload' => [
            'entry' => [[
                'changes' => [[
                    'value' => 'not-an-array',
                ]],
            ]],
        ],
    ]);

    expect(fn () => (new ProcessWhatsAppWebhook($log->id))->handle())->toThrow(TypeError::class);

    expect($log->fresh()->processing_error)->not->toBeNull();
});
