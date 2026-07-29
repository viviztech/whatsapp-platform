<?php

use App\Events\WhatsAppMessageUpdated;
use App\Exceptions\ContactOptedOutException;
use App\Exceptions\SessionWindowExpiredException;
use App\Exceptions\WhatsAppCloudApiException;
use App\Models\Contact;
use App\Models\MessageTemplate;
use App\Models\WhatsAppAccount;
use App\Models\WhatsAppMessage;
use App\Services\WhatsAppCloudApiService;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;

test('sendText posts a text message and records it', function () {
    $account = WhatsAppAccount::factory()->create();
    Contact::factory()->create(['whatsapp_account_id' => $account->id, 'wa_id' => '15551234567']);

    Http::fake([
        '*/messages' => Http::response([
            'messaging_product' => 'whatsapp',
            'messages' => [['id' => 'wamid.SENT1']],
        ]),
    ]);

    $message = WhatsAppCloudApiService::for($account)->sendText('15551234567', 'Hi there');

    expect($message->wamid)->toBe('wamid.SENT1');
    expect($message->direction)->toBe(WhatsAppMessage::DIRECTION_OUTBOUND);
    expect($message->body)->toBe('Hi there');
    expect($message->whatsapp_account_id)->toBe($account->id);

    Http::assertSent(function (Request $request) use ($account) {
        return str_contains($request->url(), $account->phone_number_id.'/messages')
            && $request['type'] === 'text'
            && $request['text']['body'] === 'Hi there'
            && $request->hasHeader('Authorization', 'Bearer '.$account->access_token);
    });
});

test('sendTemplate posts a template message and records the template name', function () {
    $account = WhatsAppAccount::factory()->create();
    MessageTemplate::factory()->approved()->create([
        'whatsapp_account_id' => $account->id,
        'name' => 'order_confirmation',
        'language' => 'en_US',
    ]);

    Http::fake([
        '*/messages' => Http::response([
            'messages' => [['id' => 'wamid.SENT2']],
        ]),
    ]);

    $message = WhatsAppCloudApiService::for($account)->sendTemplate('15551234567', 'order_confirmation', 'en_US');

    expect($message->type)->toBe('template');
    expect($message->template_name)->toBe('order_confirmation');

    Http::assertSent(fn (Request $request) => $request['template']['name'] === 'order_confirmation'
        && $request['template']['language']['code'] === 'en_US');
});

test('a Graph API error response throws WhatsAppCloudApiException', function () {
    $account = WhatsAppAccount::factory()->create();
    Contact::factory()->create(['whatsapp_account_id' => $account->id, 'wa_id' => '15551234567']);

    Http::fake([
        '*/messages' => Http::response([
            'error' => ['message' => 'Invalid parameter', 'code' => 100],
        ], 400),
    ]);

    expect(fn () => WhatsAppCloudApiService::for($account)->sendText('15551234567', 'Hi'))
        ->toThrow(WhatsAppCloudApiException::class);
});

test('syncPhoneNumber updates account fields from the Graph API', function () {
    $account = WhatsAppAccount::factory()->create(['quality_rating' => null, 'messaging_tier' => null]);

    Http::fake([
        '*' => Http::response([
            'display_phone_number' => '+1 555-123-4567',
            'quality_rating' => 'GREEN',
            'messaging_tier' => 'TIER_10K',
        ]),
    ]);

    $updated = WhatsAppCloudApiService::for($account)->syncPhoneNumber();

    expect($updated->quality_rating)->toBe('GREEN');
    expect($updated->messaging_tier)->toBe('TIER_10K');
    expect($updated->display_phone_number)->toBe('+1 555-123-4567');
    expect($updated->last_synced_at)->not->toBeNull();
});

test('sendText refuses to send to an opted-out contact', function () {
    $account = WhatsAppAccount::factory()->create();
    Contact::factory()->optedOut()->create([
        'whatsapp_account_id' => $account->id,
        'wa_id' => '15551234567',
    ]);

    Http::fake();

    expect(fn () => WhatsAppCloudApiService::for($account)->sendText('15551234567', 'Hi'))
        ->toThrow(ContactOptedOutException::class);

    Http::assertNothingSent();
    expect(WhatsAppMessage::count())->toBe(0);
});

test('sendTemplate refuses to send to an opted-out contact', function () {
    $account = WhatsAppAccount::factory()->create();
    Contact::factory()->optedOut()->create([
        'whatsapp_account_id' => $account->id,
        'wa_id' => '15551234567',
    ]);

    Http::fake();

    expect(fn () => WhatsAppCloudApiService::for($account)->sendTemplate('15551234567', 'order_confirmation', 'en_US'))
        ->toThrow(ContactOptedOutException::class);

    Http::assertNothingSent();
    expect(WhatsAppMessage::count())->toBe(0);
});

test('sendText succeeds for a contact with no opt-out record', function () {
    $account = WhatsAppAccount::factory()->create();
    Contact::factory()->create(['whatsapp_account_id' => $account->id, 'wa_id' => '15551234567']);

    Http::fake([
        '*/messages' => Http::response(['messages' => [['id' => 'wamid.SENT3']]]),
    ]);

    $message = WhatsAppCloudApiService::for($account)->sendText('15551234567', 'Hi there');

    expect($message->wamid)->toBe('wamid.SENT3');
});

test('sendText throws SessionWindowExpiredException when no contact has ever messaged in', function () {
    $account = WhatsAppAccount::factory()->create();

    Http::fake();

    expect(fn () => WhatsAppCloudApiService::for($account)->sendText('15559998888', 'Hi'))
        ->toThrow(SessionWindowExpiredException::class);

    Http::assertNothingSent();
});

test('sendText throws SessionWindowExpiredException when the last inbound message was more than 24 hours ago', function () {
    $account = WhatsAppAccount::factory()->create();
    Contact::factory()->create([
        'whatsapp_account_id' => $account->id,
        'wa_id' => '15551234567',
        'last_inbound_at' => now()->subHours(25),
    ]);

    Http::fake();

    expect(fn () => WhatsAppCloudApiService::for($account)->sendText('15551234567', 'Hi'))
        ->toThrow(SessionWindowExpiredException::class);

    Http::assertNothingSent();
});

test('sendText succeeds when the last inbound message was within 24 hours', function () {
    $account = WhatsAppAccount::factory()->create();
    Contact::factory()->create([
        'whatsapp_account_id' => $account->id,
        'wa_id' => '15551234567',
        'last_inbound_at' => now()->subHours(23),
    ]);

    Http::fake([
        '*/messages' => Http::response(['messages' => [['id' => 'wamid.SENT5']]]),
    ]);

    $message = WhatsAppCloudApiService::for($account)->sendText('15551234567', 'Hi there');

    expect($message->wamid)->toBe('wamid.SENT5');
});

test('sendTemplate is unaffected by the session window regardless of last_inbound_at', function () {
    $account = WhatsAppAccount::factory()->create();
    Contact::factory()->create([
        'whatsapp_account_id' => $account->id,
        'wa_id' => '15551234567',
        'last_inbound_at' => null,
    ]);
    MessageTemplate::factory()->approved()->create([
        'whatsapp_account_id' => $account->id,
        'name' => 'order_confirmation',
        'language' => 'en_US',
    ]);

    Http::fake([
        '*/messages' => Http::response(['messages' => [['id' => 'wamid.SENT6']]]),
    ]);

    $message = WhatsAppCloudApiService::for($account)->sendTemplate('15551234567', 'order_confirmation', 'en_US');

    expect($message->wamid)->toBe('wamid.SENT6');
});

test('recordOutboundMessage links the contact, touches last_message_at, and dispatches WhatsAppMessageUpdated', function () {
    Event::fake([WhatsAppMessageUpdated::class]);

    $account = WhatsAppAccount::factory()->create();
    $contact = Contact::factory()->create([
        'whatsapp_account_id' => $account->id,
        'wa_id' => '15551234567',
        'last_message_at' => null,
    ]);

    Http::fake([
        '*/messages' => Http::response(['messages' => [['id' => 'wamid.SENT4']]]),
    ]);

    $message = WhatsAppCloudApiService::for($account)->sendText('15551234567', 'Hi there');

    expect($message->contact_id)->toBe($contact->id);
    expect($contact->fresh()->last_message_at)->not->toBeNull();

    Event::assertDispatched(WhatsAppMessageUpdated::class, fn (WhatsAppMessageUpdated $event) => $event->message->id === $message->id);
});

test('markAsRead posts a read receipt', function () {
    $account = WhatsAppAccount::factory()->create();

    Http::fake([
        '*/messages' => Http::response(['success' => true]),
    ]);

    $result = WhatsAppCloudApiService::for($account)->markAsRead('wamid.IN1');

    expect($result)->toBeTrue();

    Http::assertSent(fn (Request $request) => $request['status'] === 'read' && $request['message_id'] === 'wamid.IN1');
});
