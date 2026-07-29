<?php

use App\Filament\Resources\AuditLogResource;
use App\Filament\Resources\AuditLogResource\Pages\ListAuditLogs;
use App\Models\AuditLog;
use App\Models\User;
use Livewire\Livewire;

beforeEach(function () {
    $this->actingAs(User::factory()->create());
});

test('the index page is reachable and lists records', function () {
    $entry = AuditLog::create([
        'action' => 'contact.opted_out',
        'description' => 'Manually opted out 15551234567',
    ]);

    $this->get(AuditLogResource::getUrl('index'))->assertOk();

    Livewire::test(ListAuditLogs::class)
        ->assertCanSeeTableRecords([$entry]);
});

test('the resource has no create or edit routes', function () {
    expect(array_keys(AuditLogResource::getPages()))->toBe(['index']);
});
