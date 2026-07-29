<?php

use App\Exceptions\CampaignLaunchException;
use App\Jobs\SendCampaignMessage;
use App\Models\Campaign;
use App\Models\CampaignRecipient;
use App\Models\Contact;
use App\Models\MessageTemplate;
use App\Models\WhatsAppAccount;
use Illuminate\Support\Facades\Bus;

test('launching a draft campaign creates a recipient for every opted-in contact', function () {
    Bus::fake();

    $campaign = Campaign::factory()->create();
    $account = $campaign->whatsAppAccount;

    $optedIn = Contact::factory()->count(2)->create(['whatsapp_account_id' => $account->id]);
    Contact::factory()->optedOut()->create(['whatsapp_account_id' => $account->id]);

    $campaign->launch();

    expect($campaign->fresh()->status)->toBe(Campaign::STATUS_SENDING);
    expect($campaign->fresh()->total_recipients)->toBe(2);
    expect(CampaignRecipient::where('campaign_id', $campaign->id)->count())->toBe(2);
    expect(CampaignRecipient::where('campaign_id', $campaign->id)->pluck('contact_id')->sort()->values()->all())
        ->toBe($optedIn->pluck('id')->sort()->values()->all());

    Bus::assertBatched(fn ($batch) => $batch->jobs->count() === 2 && $batch->jobs->first() instanceof SendCampaignMessage);
});

test('launching an already-launched campaign throws', function () {
    Bus::fake();

    $campaign = Campaign::factory()->create(['status' => Campaign::STATUS_SENDING]);

    expect(fn () => $campaign->launch())->toThrow(CampaignLaunchException::class);
});

test('launching a campaign whose template is not approved throws', function () {
    Bus::fake();

    $account = WhatsAppAccount::factory()->create();
    $template = MessageTemplate::factory()->create([
        'whatsapp_account_id' => $account->id,
        'status' => MessageTemplate::STATUS_PENDING,
    ]);
    $campaign = Campaign::factory()->create([
        'whatsapp_account_id' => $account->id,
        'message_template_id' => $template->id,
    ]);

    expect(fn () => $campaign->launch())->toThrow(CampaignLaunchException::class);
});

test('launching a campaign whose template belongs to a different account throws', function () {
    Bus::fake();

    $campaign = Campaign::factory()->create();
    $otherTemplate = MessageTemplate::factory()->approved()->create();

    $campaign->update(['message_template_id' => $otherTemplate->id]);

    expect(fn () => $campaign->launch())->toThrow(CampaignLaunchException::class);
});
