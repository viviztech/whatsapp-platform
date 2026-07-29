<?php

use App\Filament\Resources\AutoReplyRuleResource;
use App\Filament\Resources\AutoReplyRuleResource\Pages\CreateAutoReplyRule;
use App\Filament\Resources\AutoReplyRuleResource\Pages\EditAutoReplyRule;
use App\Filament\Resources\AutoReplyRuleResource\Pages\ListAutoReplyRules;
use App\Models\AutoReplyRule;
use App\Models\User;
use App\Models\WhatsAppAccount;
use Livewire\Livewire;

beforeEach(function () {
    $this->actingAs(User::factory()->create());
});

test('the index page is reachable and lists records', function () {
    $rules = AutoReplyRule::factory()->count(2)->create();

    $this->get(AutoReplyRuleResource::getUrl('index'))->assertOk();

    Livewire::test(ListAutoReplyRules::class)
        ->assertCanSeeTableRecords($rules);
});

test('a keyword rule can be created through the form', function () {
    $account = WhatsAppAccount::factory()->create();

    Livewire::test(CreateAutoReplyRule::class)
        ->fillForm([
            'whatsapp_account_id' => $account->id,
            'type' => AutoReplyRule::TYPE_KEYWORD,
            'keywords' => 'hours, pricing',
            'reply_body' => 'We are open 9-6, Mon-Sat.',
            'is_active' => true,
            'priority' => 0,
        ])
        ->call('create')
        ->assertHasNoFormErrors();

    $rule = AutoReplyRule::where('whatsapp_account_id', $account->id)->first();
    expect($rule)->not->toBeNull();
    expect($rule->keywords)->toBe(['hours', 'pricing']);
    expect($rule->reply_body)->toBe('We are open 9-6, Mon-Sat.');
});

test('an existing rule can be edited', function () {
    $rule = AutoReplyRule::factory()->create(['reply_body' => 'Old reply']);

    Livewire::test(EditAutoReplyRule::class, ['record' => $rule->getRouteKey()])
        ->fillForm(['reply_body' => 'New reply'])
        ->call('save')
        ->assertHasNoFormErrors();

    expect($rule->fresh()->reply_body)->toBe('New reply');
});

test('a rule can be deleted', function () {
    $rule = AutoReplyRule::factory()->create();

    Livewire::test(ListAutoReplyRules::class)
        ->callTableAction('delete', $rule);

    expect(AutoReplyRule::find($rule->id))->toBeNull();
});
