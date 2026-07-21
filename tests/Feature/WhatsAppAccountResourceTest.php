<?php

use App\Filament\Resources\WhatsAppAccountResource;
use App\Filament\Resources\WhatsAppAccountResource\Pages\CreateWhatsAppAccount;
use App\Filament\Resources\WhatsAppAccountResource\Pages\EditWhatsAppAccount;
use App\Filament\Resources\WhatsAppAccountResource\Pages\ListWhatsAppAccounts;
use App\Models\User;
use App\Models\WhatsAppAccount;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;

beforeEach(function () {
    $this->actingAs(User::factory()->create());
});

test('the index page is reachable and lists records', function () {
    $accounts = WhatsAppAccount::factory()->count(3)->create();

    $this->get(WhatsAppAccountResource::getUrl('index'))->assertOk();

    Livewire::test(ListWhatsAppAccounts::class)
        ->assertCanSeeTableRecords($accounts);
});

test('an unauthenticated request to the index is redirected', function () {
    auth()->logout();

    $this->get(WhatsAppAccountResource::getUrl('index'))->assertRedirect();
});

test('creating an account auto-syncs successfully and keeps the record', function () {
    Http::fake([
        '*' => Http::response([
            'display_phone_number' => '+1 555-123-4567',
            'quality_rating' => 'GREEN',
            'messaging_tier' => 'TIER_1K',
        ]),
    ]);

    Livewire::test(CreateWhatsAppAccount::class)
        ->fillForm([
            'phone_number_id' => '123456789',
            'waba_id' => '987654321',
            'access_token' => 'token-value',
            'app_secret' => 'secret-value',
            'webhook_verify_token' => 'verify-value',
        ])
        ->call('create')
        ->assertHasNoFormErrors()
        ->assertNotified('WhatsApp account created and verified');

    $account = WhatsAppAccount::query()->where('phone_number_id', '123456789')->first();

    expect($account)->not->toBeNull();
    expect($account->quality_rating)->toBe('GREEN');
});

test('creating an account keeps the record even when sync verification fails', function () {
    Http::fake([
        '*' => Http::response(['error' => ['message' => 'Invalid OAuth access token']], 401),
    ]);

    Livewire::test(CreateWhatsAppAccount::class)
        ->fillForm([
            'phone_number_id' => '111222333',
            'waba_id' => '444555666',
            'access_token' => 'bad-token',
            'app_secret' => 'secret-value',
            'webhook_verify_token' => 'verify-value',
        ])
        ->call('create')
        ->assertHasNoFormErrors()
        ->assertNotified('Account created, but verification failed');

    $account = WhatsAppAccount::query()->where('phone_number_id', '111222333')->first();

    expect($account)->not->toBeNull();
    expect($account->quality_rating)->toBeNull();
});

test('the edit page loads non-secret fields correctly', function () {
    $account = WhatsAppAccount::factory()->create([
        'display_name' => 'Acme Support',
        'phone_number_id' => '999888777',
    ]);

    Livewire::test(EditWhatsAppAccount::class, ['record' => $account->getRouteKey()])
        ->assertOk()
        ->assertFormSet([
            'display_name' => 'Acme Support',
            'phone_number_id' => '999888777',
        ]);
});

test('leaving a secret field blank on edit does not overwrite the stored value', function () {
    $account = WhatsAppAccount::factory()->create();
    $originalToken = $account->access_token;

    Livewire::test(EditWhatsAppAccount::class, ['record' => $account->getRouteKey()])
        ->fillForm([
            'access_token' => '',
            'display_name' => 'Updated Name',
        ])
        ->call('save')
        ->assertHasNoFormErrors();

    expect($account->fresh()->access_token)->toBe($originalToken);
    expect($account->fresh()->display_name)->toBe('Updated Name');
});

test('submitting a new secret value on edit does overwrite it', function () {
    $account = WhatsAppAccount::factory()->create();

    Livewire::test(EditWhatsAppAccount::class, ['record' => $account->getRouteKey()])
        ->fillForm(['access_token' => 'brand-new-token'])
        ->call('save')
        ->assertHasNoFormErrors();

    expect($account->fresh()->access_token)->toBe('brand-new-token');
});

test('the delete row action removes the record', function () {
    $account = WhatsAppAccount::factory()->create();

    Livewire::test(ListWhatsAppAccounts::class)
        ->callTableAction('delete', $account);

    expect(WhatsAppAccount::find($account->id))->toBeNull();
});

test('the sync from meta row action updates fields on success', function () {
    $account = WhatsAppAccount::factory()->create(['quality_rating' => null]);

    Http::fake([
        '*' => Http::response([
            'display_phone_number' => '+1 555-000-0000',
            'quality_rating' => 'YELLOW',
            'messaging_tier' => 'TIER_10K',
        ]),
    ]);

    Livewire::test(ListWhatsAppAccounts::class)
        ->callTableAction('sync', $account)
        ->assertNotified('Synced from Meta');

    expect($account->fresh()->quality_rating)->toBe('YELLOW');
});

test('the sync from meta row action leaves fields unchanged on failure', function () {
    $account = WhatsAppAccount::factory()->create(['quality_rating' => 'GREEN']);

    Http::fake([
        '*' => Http::response(['error' => ['message' => 'Temporary failure']], 500),
    ]);

    Livewire::test(ListWhatsAppAccounts::class)
        ->callTableAction('sync', $account)
        ->assertNotified('Sync failed');

    expect($account->fresh()->quality_rating)->toBe('GREEN');
});
