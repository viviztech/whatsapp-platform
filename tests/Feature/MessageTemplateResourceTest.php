<?php

use App\Filament\Resources\MessageTemplateResource\Pages\CreateMessageTemplate;
use App\Filament\Resources\MessageTemplateResource\Pages\ListMessageTemplates;
use App\Models\MessageTemplate;
use App\Models\User;
use App\Models\WhatsAppAccount;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;

beforeEach(function () {
    $this->actingAs(User::factory()->create());
});

test('creating a template through the form submits it to the graph api and stores the result', function () {
    $account = WhatsAppAccount::factory()->create();

    Http::fake([
        '*/message_templates' => Http::response([
            'id' => '999',
            'status' => 'PENDING',
            'category' => 'UTILITY',
        ]),
    ]);

    Livewire::test(CreateMessageTemplate::class)
        ->fillForm([
            'whatsapp_account_id' => $account->id,
            'name' => 'order_confirmation',
            'language' => 'en_US',
            'category' => 'UTILITY',
            'components' => '[]',
        ])
        ->call('create')
        ->assertHasNoFormErrors();

    $template = MessageTemplate::where('name', 'order_confirmation')->first();
    expect($template)->not->toBeNull();
    expect($template->meta_template_id)->toBe('999');
    expect($template->status)->toBe('PENDING');
});

test('a failed submission shows a notification and creates no local record', function () {
    $account = WhatsAppAccount::factory()->create();

    Http::fake([
        '*/message_templates' => Http::response(['error' => ['message' => 'Invalid parameter']], 400),
    ]);

    Livewire::test(CreateMessageTemplate::class)
        ->fillForm([
            'whatsapp_account_id' => $account->id,
            'name' => 'bad_template',
            'language' => 'en_US',
            'category' => 'UTILITY',
            'components' => '[]',
        ])
        ->call('create')
        ->assertNotified('Could not submit template');

    expect(MessageTemplate::where('name', 'bad_template')->exists())->toBeFalse();
});

test('the sync from meta action upserts templates from the graph api', function () {
    $account = WhatsAppAccount::factory()->create();

    Http::fake([
        '*/message_templates' => Http::response([
            'data' => [
                ['id' => '1', 'name' => 'order_confirmation', 'language' => 'en_US', 'category' => 'UTILITY', 'status' => 'APPROVED', 'components' => []],
            ],
        ]),
    ]);

    Livewire::test(ListMessageTemplates::class)
        ->callAction('syncFromMeta', data: ['whatsapp_account_id' => $account->id])
        ->assertNotified('Synced 1 templates from Meta');

    expect(MessageTemplate::where('whatsapp_account_id', $account->id)->count())->toBe(1);
});

test('delete removes a local template record', function () {
    $template = MessageTemplate::factory()->create();

    Livewire::test(ListMessageTemplates::class)
        ->callTableAction('delete', $template);

    expect(MessageTemplate::find($template->id))->toBeNull();
});
