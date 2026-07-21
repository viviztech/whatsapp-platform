<?php

use App\Models\WhatsAppAccount;

test('verification succeeds against the global fallback token', function () {
    $response = $this->get('/api/webhooks/whatsapp?hub.mode=subscribe&hub.verify_token=test-verify-token&hub.challenge=12345');

    $response->assertStatus(200);
    $response->assertSee('12345');
});

test('verification succeeds against an active account token', function () {
    $account = WhatsAppAccount::factory()->create(['webhook_verify_token' => 'account-token']);

    $response = $this->get('/api/webhooks/whatsapp?hub.mode=subscribe&hub.verify_token=account-token&hub.challenge=abc');

    $response->assertStatus(200);
    $response->assertSee('abc');
});

test('verification fails for an inactive account token', function () {
    WhatsAppAccount::factory()->inactive()->create(['webhook_verify_token' => 'inactive-token']);

    $response = $this->get('/api/webhooks/whatsapp?hub.mode=subscribe&hub.verify_token=inactive-token&hub.challenge=abc');

    $response->assertStatus(403);
});

test('verification fails with a mismatched token', function () {
    $response = $this->get('/api/webhooks/whatsapp?hub.mode=subscribe&hub.verify_token=wrong&hub.challenge=abc');

    $response->assertStatus(403);
});

test('verification fails when hub mode is not subscribe', function () {
    $response = $this->get('/api/webhooks/whatsapp?hub.mode=unsubscribe&hub.verify_token=test-verify-token&hub.challenge=abc');

    $response->assertStatus(403);
});
