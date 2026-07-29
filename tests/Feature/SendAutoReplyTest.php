<?php

use App\Jobs\SendAutoReply;
use App\Models\AutoReplyRule;
use App\Models\Contact;
use App\Models\WhatsAppAccount;
use App\Models\WhatsAppMessage;
use Illuminate\Support\Facades\Http;

test('a successful send records an outbound message with the rule\'s reply body', function () {
    $account = WhatsAppAccount::factory()->create();
    $contact = Contact::factory()->create(['whatsapp_account_id' => $account->id, 'wa_id' => '15551234567']);
    $rule = AutoReplyRule::factory()->create([
        'whatsapp_account_id' => $account->id,
        'reply_body' => 'Thanks for your message!',
    ]);

    Http::fake([
        '*/messages' => Http::response(['messages' => [['id' => 'wamid.AUTO1']]]),
    ]);

    (new SendAutoReply($contact->id, $rule->id))->handle();

    $message = WhatsAppMessage::where('wamid', 'wamid.AUTO1')->first();
    expect($message)->not->toBeNull();
    expect($message->body)->toBe('Thanks for your message!');
    expect($message->direction)->toBe(WhatsAppMessage::DIRECTION_OUTBOUND);
    expect($message->contact_id)->toBe($contact->id);
});

test('a missing contact is a no-op', function () {
    $account = WhatsAppAccount::factory()->create();
    $rule = AutoReplyRule::factory()->create(['whatsapp_account_id' => $account->id]);

    Http::fake();

    (new SendAutoReply(999999, $rule->id))->handle();

    Http::assertNothingSent();
});

test('a missing rule is a no-op', function () {
    $account = WhatsAppAccount::factory()->create();
    $contact = Contact::factory()->create(['whatsapp_account_id' => $account->id]);

    Http::fake();

    (new SendAutoReply($contact->id, 999999))->handle();

    Http::assertNothingSent();
});

test('an inactive rule is a no-op', function () {
    $account = WhatsAppAccount::factory()->create();
    $contact = Contact::factory()->create(['whatsapp_account_id' => $account->id]);
    $rule = AutoReplyRule::factory()->create(['whatsapp_account_id' => $account->id, 'is_active' => false]);

    Http::fake();

    (new SendAutoReply($contact->id, $rule->id))->handle();

    Http::assertNothingSent();
});

test('an opted-out contact by execution time is a no-op without throwing', function () {
    $account = WhatsAppAccount::factory()->create();
    $contact = Contact::factory()->optedOut()->create(['whatsapp_account_id' => $account->id]);
    $rule = AutoReplyRule::factory()->create(['whatsapp_account_id' => $account->id]);

    Http::fake();

    (new SendAutoReply($contact->id, $rule->id))->handle();

    Http::assertNothingSent();
    expect(WhatsAppMessage::count())->toBe(0);
});
