<?php

use App\Jobs\SendCampaignMessage;
use App\Models\Campaign;
use App\Models\CampaignRecipient;
use App\Models\Contact;
use App\Models\WhatsAppMessage;
use Illuminate\Support\Facades\Http;

test('a successful send marks the recipient sent and increments the campaign counter', function () {
    $campaign = Campaign::factory()->create();
    $contact = Contact::factory()->create(['whatsapp_account_id' => $campaign->whatsapp_account_id]);
    $recipient = CampaignRecipient::factory()->create([
        'campaign_id' => $campaign->id,
        'contact_id' => $contact->id,
    ]);

    Http::fake([
        '*/messages' => Http::response(['messages' => [['id' => 'wamid.CAMPAIGN1']]]),
    ]);

    (new SendCampaignMessage($recipient->id))->handle();

    $recipient->refresh();
    expect($recipient->status)->toBe(CampaignRecipient::STATUS_SENT);
    expect($recipient->whatsapp_message_id)->not->toBeNull();
    expect(WhatsAppMessage::find($recipient->whatsapp_message_id)->wamid)->toBe('wamid.CAMPAIGN1');
    expect($campaign->fresh()->sent_count)->toBe(1);
});

test('a recipient whose contact has since opted out is marked failed without crashing', function () {
    $campaign = Campaign::factory()->create();
    $contact = Contact::factory()->optedOut()->create(['whatsapp_account_id' => $campaign->whatsapp_account_id]);
    $recipient = CampaignRecipient::factory()->create([
        'campaign_id' => $campaign->id,
        'contact_id' => $contact->id,
    ]);

    Http::fake();

    (new SendCampaignMessage($recipient->id))->handle();

    $recipient->refresh();
    expect($recipient->status)->toBe(CampaignRecipient::STATUS_FAILED);
    expect($recipient->error_message)->toContain('opted out');
    expect($campaign->fresh()->failed_count)->toBe(1);
    Http::assertNothingSent();
});

test('a missing recipient is a no-op', function () {
    expect(fn () => (new SendCampaignMessage(999999))->handle())->not->toThrow(Exception::class);
});
