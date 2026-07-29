<?php

use App\Filament\Resources\CampaignResource;
use App\Filament\Resources\CampaignResource\Pages\CreateCampaign;
use App\Filament\Resources\CampaignResource\Pages\EditCampaign;
use App\Filament\Resources\CampaignResource\Pages\ListCampaigns;
use App\Models\AuditLog;
use App\Models\Campaign;
use App\Models\Contact;
use App\Models\MessageTemplate;
use App\Models\User;
use App\Models\WhatsAppAccount;
use Illuminate\Support\Facades\Bus;
use Livewire\Livewire;

beforeEach(function () {
    $this->actingAs(User::factory()->create());
});

test('the index page is reachable and lists records', function () {
    $campaigns = Campaign::factory()->count(2)->create();

    $this->get(CampaignResource::getUrl('index'))->assertOk();

    Livewire::test(ListCampaigns::class)
        ->assertCanSeeTableRecords($campaigns);
});

test('a draft campaign can be created through the form', function () {
    $account = WhatsAppAccount::factory()->create();
    $template = MessageTemplate::factory()->approved()->create(['whatsapp_account_id' => $account->id]);

    Livewire::test(CreateCampaign::class)
        ->fillForm([
            'name' => 'Spring sale',
            'whatsapp_account_id' => $account->id,
            'message_template_id' => $template->id,
            'components' => '[]',
        ])
        ->call('create')
        ->assertHasNoFormErrors();

    $campaign = Campaign::where('name', 'Spring sale')->first();
    expect($campaign)->not->toBeNull();
    expect($campaign->status)->toBe(Campaign::STATUS_DRAFT);
});

test('the launch action transitions status and creates recipients', function () {
    Bus::fake();

    $campaign = Campaign::factory()->create();
    Contact::factory()->count(3)->create(['whatsapp_account_id' => $campaign->whatsapp_account_id]);

    Livewire::test(ListCampaigns::class)
        ->callTableAction('launch', $campaign)
        ->assertNotified('Campaign launched');

    $campaign->refresh();
    expect($campaign->status)->toBe(Campaign::STATUS_SENDING);
    expect($campaign->total_recipients)->toBe(3);
});

test('the launch action records an audit log entry', function () {
    Bus::fake();

    $user = auth()->user();
    $campaign = Campaign::factory()->create(['name' => 'Spring sale']);
    Contact::factory()->count(2)->create(['whatsapp_account_id' => $campaign->whatsapp_account_id]);

    Livewire::test(ListCampaigns::class)
        ->callTableAction('launch', $campaign);

    $entry = AuditLog::where('action', 'campaign.launched')->first();
    expect($entry)->not->toBeNull();
    expect($entry->user_id)->toBe($user->id);
    expect($entry->subject_id)->toBe($campaign->id);
    expect($entry->description)->toContain('Spring sale');
});

test('the launch action reports an error for an unapproved template', function () {
    $account = WhatsAppAccount::factory()->create();
    $template = MessageTemplate::factory()->create([
        'whatsapp_account_id' => $account->id,
        'status' => MessageTemplate::STATUS_PENDING,
    ]);
    $campaign = Campaign::factory()->create([
        'whatsapp_account_id' => $account->id,
        'message_template_id' => $template->id,
    ]);

    Livewire::test(ListCampaigns::class)
        ->callTableAction('launch', $campaign)
        ->assertNotified('Could not launch campaign');

    expect($campaign->fresh()->status)->toBe(Campaign::STATUS_DRAFT);
});

test('edit fields are disabled once a campaign is no longer draft', function () {
    $campaign = Campaign::factory()->create(['status' => Campaign::STATUS_SENDING]);

    Livewire::test(EditCampaign::class, ['record' => $campaign->getRouteKey()])
        ->assertFormFieldIsDisabled('name')
        ->assertFormFieldIsDisabled('whatsapp_account_id');
});

test('delete is hidden for a launched campaign', function () {
    $draft = Campaign::factory()->create();
    $launched = Campaign::factory()->create(['status' => Campaign::STATUS_SENDING]);

    Livewire::test(ListCampaigns::class)
        ->assertTableActionVisible('delete', $draft)
        ->assertTableActionHidden('delete', $launched);
});
