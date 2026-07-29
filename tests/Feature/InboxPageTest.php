<?php

use App\Filament\Pages\Inbox;
use App\Models\Contact;
use App\Models\User;
use App\Models\WhatsAppAccount;
use App\Models\WhatsAppMessage;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;

beforeEach(function () {
    $this->actingAs(User::factory()->create());
});

test('the inbox page is reachable', function () {
    $this->get(Inbox::getUrl())->assertOk();
});

test('conversations are scoped to the selected account and status filter', function () {
    $account = WhatsAppAccount::factory()->create(['is_active' => true]);
    $otherAccount = WhatsAppAccount::factory()->create(['is_active' => true]);

    $open = Contact::factory()->create(['whatsapp_account_id' => $account->id, 'status' => Contact::STATUS_OPEN, 'last_message_at' => now()]);
    $closed = Contact::factory()->create(['whatsapp_account_id' => $account->id, 'status' => Contact::STATUS_CLOSED, 'last_message_at' => now()]);
    $otherAccountContact = Contact::factory()->create(['whatsapp_account_id' => $otherAccount->id, 'last_message_at' => now()]);

    Livewire::test(Inbox::class)
        ->set('accountId', $account->id)
        ->set('statusFilter', 'open')
        ->assertSee($open->name)
        ->assertDontSee($closed->name)
        ->assertDontSee($otherAccountContact->name);
});

test('selecting a conversation loads its messages', function () {
    $account = WhatsAppAccount::factory()->create(['is_active' => true]);
    $contact = Contact::factory()->create(['whatsapp_account_id' => $account->id]);
    $message = WhatsAppMessage::factory()->for($account, 'whatsAppAccount')->create([
        'contact_id' => $contact->id,
        'direction' => WhatsAppMessage::DIRECTION_INBOUND,
        'body' => 'Hello from the customer',
    ]);

    Livewire::test(Inbox::class)
        ->set('accountId', $account->id)
        ->call('selectConversation', $contact->id)
        ->assertSee('Hello from the customer');

    expect($message->wasRecentlyCreated)->toBeTrue();
});

test('assignToMe, unassign, closeConversation, and reopenConversation mutate the contact', function () {
    $account = WhatsAppAccount::factory()->create(['is_active' => true]);
    $contact = Contact::factory()->create(['whatsapp_account_id' => $account->id]);
    $agent = auth()->user();

    $component = Livewire::test(Inbox::class)->set('accountId', $account->id);

    $component->call('assignToMe', $contact->id);
    expect($contact->fresh()->assigned_user_id)->toBe($agent->id);

    $component->call('unassign', $contact->id);
    expect($contact->fresh()->assigned_user_id)->toBeNull();

    $component->call('closeConversation', $contact->id);
    expect($contact->fresh()->status)->toBe(Contact::STATUS_CLOSED);

    $component->call('reopenConversation', $contact->id);
    expect($contact->fresh()->status)->toBe(Contact::STATUS_OPEN);
});

test('sendReply sends an outbound message and clears the composer', function () {
    $account = WhatsAppAccount::factory()->create(['is_active' => true]);
    $contact = Contact::factory()->create(['whatsapp_account_id' => $account->id, 'wa_id' => '15551234567']);

    Http::fake([
        '*/messages' => Http::response(['messages' => [['id' => 'wamid.REPLY1']]]),
    ]);

    Livewire::test(Inbox::class)
        ->set('accountId', $account->id)
        ->call('selectConversation', $contact->id)
        ->set('replyBody', 'Thanks for reaching out!')
        ->call('sendReply')
        ->assertSet('replyBody', '')
        ->assertNotified('Reply sent');

    $message = WhatsAppMessage::where('wamid', 'wamid.REPLY1')->first();
    expect($message)->not->toBeNull();
    expect($message->direction)->toBe(WhatsAppMessage::DIRECTION_OUTBOUND);
    expect($message->contact_id)->toBe($contact->id);
});

test('sendReply to an opted-out contact fails without sending', function () {
    $account = WhatsAppAccount::factory()->create(['is_active' => true]);
    $contact = Contact::factory()->optedOut()->create(['whatsapp_account_id' => $account->id, 'wa_id' => '15551234567']);

    Http::fake();

    Livewire::test(Inbox::class)
        ->set('accountId', $account->id)
        ->call('selectConversation', $contact->id)
        ->set('replyBody', 'Are you still there?')
        ->call('sendReply')
        ->assertNotified('Could not send reply');

    Http::assertNothingSent();
    expect(WhatsAppMessage::count())->toBe(0);
});

test('sendReply outside the session window fails without sending', function () {
    $account = WhatsAppAccount::factory()->create(['is_active' => true]);
    $contact = Contact::factory()->create([
        'whatsapp_account_id' => $account->id,
        'wa_id' => '15551234567',
        'last_inbound_at' => now()->subHours(25),
    ]);

    Http::fake();

    Livewire::test(Inbox::class)
        ->set('accountId', $account->id)
        ->call('selectConversation', $contact->id)
        ->set('replyBody', 'Are you still there?')
        ->call('sendReply')
        ->assertNotified('Could not send reply');

    Http::assertNothingSent();
    expect(WhatsAppMessage::count())->toBe(0);
});
