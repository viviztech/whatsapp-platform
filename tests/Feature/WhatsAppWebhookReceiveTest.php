<?php

use App\Jobs\ProcessWhatsAppWebhook;
use App\Models\WhatsAppAccount;
use App\Models\WhatsAppWebhookLog;
use Illuminate\Support\Facades\Bus;

function whatsappStatusPayload(string $phoneNumberId): array
{
    return [
        'object' => 'whatsapp_business_account',
        'entry' => [[
            'id' => 'waba-id',
            'changes' => [[
                'field' => 'messages',
                'value' => [
                    'messaging_product' => 'whatsapp',
                    'metadata' => ['phone_number_id' => $phoneNumberId],
                    'statuses' => [],
                ],
            ]],
        ]],
    ];
}

function postSignedWebhook($testCase, array $payload, string $secret)
{
    $body = json_encode($payload);
    $signature = 'sha256='.hash_hmac('sha256', $body, $secret);

    return $testCase->withHeaders(['X-Hub-Signature-256' => $signature])
        ->postJson('/api/webhooks/whatsapp', $payload);
}

test('a validly signed webhook is logged and dispatched for processing', function () {
    Bus::fake();

    $account = WhatsAppAccount::factory()->create();
    $payload = whatsappStatusPayload($account->phone_number_id);

    $response = postSignedWebhook($this, $payload, $account->app_secret);

    $response->assertStatus(200);

    $log = WhatsAppWebhookLog::first();
    expect($log)->not->toBeNull();
    expect($log->signature_valid)->toBeTrue();
    expect($log->whatsapp_account_id)->toBe($account->id);

    Bus::assertDispatched(ProcessWhatsAppWebhook::class, fn ($job) => $job->webhookLogId === $log->id);
});

test('an invalidly signed webhook is logged but not dispatched', function () {
    Bus::fake();

    $account = WhatsAppAccount::factory()->create();
    $payload = whatsappStatusPayload($account->phone_number_id);

    $body = json_encode($payload);
    $badSignature = 'sha256='.hash_hmac('sha256', $body, 'not-the-real-secret');

    $response = $this->withHeaders(['X-Hub-Signature-256' => $badSignature])
        ->postJson('/api/webhooks/whatsapp', $payload);

    $response->assertStatus(200);

    $log = WhatsAppWebhookLog::first();
    expect($log)->not->toBeNull();
    expect($log->signature_valid)->toBeFalse();

    Bus::assertNotDispatched(ProcessWhatsAppWebhook::class);
});

test('a webhook for an unresolvable account falls back to the global secret', function () {
    Bus::fake();

    $payload = whatsappStatusPayload('unknown-phone-number-id');

    $response = postSignedWebhook($this, $payload, config('services.whatsapp.app_secret'));

    $response->assertStatus(200);

    $log = WhatsAppWebhookLog::first();
    expect($log)->not->toBeNull();
    expect($log->signature_valid)->toBeTrue();
    expect($log->whatsapp_account_id)->toBeNull();

    Bus::assertDispatched(ProcessWhatsAppWebhook::class);
});
