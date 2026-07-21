<?php

use App\Jobs\ProcessWhatsAppWebhook;
use App\Models\WhatsAppAccount;
use App\Models\WhatsAppMessage;
use App\Models\WhatsAppWebhookLog;

function inboundMessagePayload(string $phoneNumberId, string $wamid = 'wamid.INBOUND1'): array
{
    return [
        'entry' => [[
            'changes' => [[
                'value' => [
                    'metadata' => ['phone_number_id' => $phoneNumberId],
                    'messages' => [[
                        'from' => '15551234567',
                        'id' => $wamid,
                        'timestamp' => '1700000000',
                        'type' => 'text',
                        'text' => ['body' => 'Hello there'],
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
