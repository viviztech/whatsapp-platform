<?php

use App\Models\AutoReplyRule;
use App\Models\Contact;
use App\Models\WhatsAppAccount;

test('a brand-new contact matches the welcome rule', function () {
    $account = WhatsAppAccount::factory()->create();
    $welcome = AutoReplyRule::factory()->welcome()->create(['whatsapp_account_id' => $account->id]);
    AutoReplyRule::factory()->create(['whatsapp_account_id' => $account->id, 'keywords' => ['hi']]);

    $contact = Contact::factory()->create(['whatsapp_account_id' => $account->id]);
    expect($contact->wasRecentlyCreated)->toBeTrue();

    $match = AutoReplyRule::findMatch($account, $contact, 'hi there');

    expect($match->id)->toBe($welcome->id);
});

test('falls back to keyword matching when the contact is not new', function () {
    $account = WhatsAppAccount::factory()->create();
    AutoReplyRule::factory()->welcome()->create(['whatsapp_account_id' => $account->id]);
    $keywordRule = AutoReplyRule::factory()->create(['whatsapp_account_id' => $account->id, 'keywords' => ['hours']]);

    $contact = Contact::factory()->create(['whatsapp_account_id' => $account->id]);
    $contact->wasRecentlyCreated = false;

    $match = AutoReplyRule::findMatch($account, $contact, 'What are your hours?');

    expect($match->id)->toBe($keywordRule->id);
});

test('falls back to keyword matching when a new contact but no welcome rule exists', function () {
    $account = WhatsAppAccount::factory()->create();
    $keywordRule = AutoReplyRule::factory()->create(['whatsapp_account_id' => $account->id, 'keywords' => ['hours']]);

    $contact = Contact::factory()->create(['whatsapp_account_id' => $account->id]);

    $match = AutoReplyRule::findMatch($account, $contact, 'What are your hours?');

    expect($match->id)->toBe($keywordRule->id);
});

test('keyword matching is a case-insensitive substring match', function () {
    $account = WhatsAppAccount::factory()->create();
    $rule = AutoReplyRule::factory()->create(['whatsapp_account_id' => $account->id, 'keywords' => ['Pricing']]);

    $contact = Contact::factory()->create(['whatsapp_account_id' => $account->id]);
    $contact->wasRecentlyCreated = false;

    $match = AutoReplyRule::findMatch($account, $contact, 'can you tell me about your PRICING plans');

    expect($match->id)->toBe($rule->id);
});

test('the lowest-priority matching keyword rule wins', function () {
    $account = WhatsAppAccount::factory()->create();
    $low = AutoReplyRule::factory()->create(['whatsapp_account_id' => $account->id, 'keywords' => ['hours'], 'priority' => 1]);
    $lower = AutoReplyRule::factory()->create(['whatsapp_account_id' => $account->id, 'keywords' => ['hours'], 'priority' => 0]);

    $contact = Contact::factory()->create(['whatsapp_account_id' => $account->id]);
    $contact->wasRecentlyCreated = false;

    $match = AutoReplyRule::findMatch($account, $contact, 'hours?');

    expect($match->id)->toBe($lower->id);
});

test('inactive rules are ignored', function () {
    $account = WhatsAppAccount::factory()->create();
    AutoReplyRule::factory()->create(['whatsapp_account_id' => $account->id, 'keywords' => ['hours'], 'is_active' => false]);

    $contact = Contact::factory()->create(['whatsapp_account_id' => $account->id]);
    $contact->wasRecentlyCreated = false;

    $match = AutoReplyRule::findMatch($account, $contact, 'hours?');

    expect($match)->toBeNull();
});

test('rules scoped to a different account never match', function () {
    $account = WhatsAppAccount::factory()->create();
    $otherAccount = WhatsAppAccount::factory()->create();
    AutoReplyRule::factory()->create(['whatsapp_account_id' => $otherAccount->id, 'keywords' => ['hours']]);

    $contact = Contact::factory()->create(['whatsapp_account_id' => $account->id]);
    $contact->wasRecentlyCreated = false;

    $match = AutoReplyRule::findMatch($account, $contact, 'hours?');

    expect($match)->toBeNull();
});

test('no matching rule returns null', function () {
    $account = WhatsAppAccount::factory()->create();
    AutoReplyRule::factory()->create(['whatsapp_account_id' => $account->id, 'keywords' => ['hours']]);

    $contact = Contact::factory()->create(['whatsapp_account_id' => $account->id]);
    $contact->wasRecentlyCreated = false;

    $match = AutoReplyRule::findMatch($account, $contact, 'completely unrelated message');

    expect($match)->toBeNull();
});
