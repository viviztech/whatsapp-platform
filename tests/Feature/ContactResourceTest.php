<?php

use App\Filament\Resources\ContactResource;
use App\Filament\Resources\ContactResource\Pages\ListContacts;
use App\Models\AuditLog;
use App\Models\Contact;
use App\Models\User;
use Livewire\Livewire;

beforeEach(function () {
    $this->actingAs(User::factory()->create());
});

test('the index page is reachable and lists contacts', function () {
    $contacts = Contact::factory()->count(2)->create();

    $this->get(ContactResource::getUrl('index'))->assertOk();

    Livewire::test(ListContacts::class)
        ->assertCanSeeTableRecords($contacts);
});

test('the opt-out action marks a contact opted out with a manual source', function () {
    $contact = Contact::factory()->create();

    Livewire::test(ListContacts::class)
        ->callTableAction('optOut', $contact)
        ->assertNotified('Contact opted out');

    $contact->refresh();
    expect($contact->isOptedOut())->toBeTrue();
    expect($contact->opt_out_source)->toBe('manual');
});

test('the opt-in action clears a contact\'s opt-out status', function () {
    $contact = Contact::factory()->optedOut()->create();

    Livewire::test(ListContacts::class)
        ->callTableAction('optIn', $contact)
        ->assertNotified('Contact opted back in');

    $contact->refresh();
    expect($contact->isOptedOut())->toBeFalse();
    expect($contact->opt_out_source)->toBeNull();
});

test('the opt-out action records an audit log entry with the acting user', function () {
    $user = auth()->user();
    $contact = Contact::factory()->create();

    Livewire::test(ListContacts::class)
        ->callTableAction('optOut', $contact);

    $entry = AuditLog::where('action', 'contact.opted_out')->first();
    expect($entry)->not->toBeNull();
    expect($entry->user_id)->toBe($user->id);
    expect($entry->subject_id)->toBe($contact->id);
});

test('the opt-in action records an audit log entry with the acting user', function () {
    $user = auth()->user();
    $contact = Contact::factory()->optedOut()->create();

    Livewire::test(ListContacts::class)
        ->callTableAction('optIn', $contact);

    $entry = AuditLog::where('action', 'contact.opted_in')->first();
    expect($entry)->not->toBeNull();
    expect($entry->user_id)->toBe($user->id);
    expect($entry->subject_id)->toBe($contact->id);
});

test('filtering by opt-out status returns the right subset', function () {
    $optedOut = Contact::factory()->optedOut()->create();
    $subscribed = Contact::factory()->create();

    Livewire::test(ListContacts::class)
        ->filterTable('opted_out', true)
        ->assertCanSeeTableRecords([$optedOut])
        ->assertCanNotSeeTableRecords([$subscribed]);
});
