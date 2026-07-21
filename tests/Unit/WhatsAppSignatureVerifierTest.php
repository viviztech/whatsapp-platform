<?php

use App\Support\WhatsAppSignatureVerifier;

beforeEach(function () {
    $this->verifier = new WhatsAppSignatureVerifier;
});

test('accepts a correctly signed body', function () {
    $body = '{"foo":"bar"}';
    $secret = 'shh-its-a-secret';
    $signature = 'sha256='.hash_hmac('sha256', $body, $secret);

    expect($this->verifier->verify($body, $signature, $secret))->toBeTrue();
});

test('rejects a signature computed with the wrong secret', function () {
    $body = '{"foo":"bar"}';
    $signature = 'sha256='.hash_hmac('sha256', $body, 'right-secret');

    expect($this->verifier->verify($body, $signature, 'wrong-secret'))->toBeFalse();
});

test('rejects a header missing the sha256= prefix', function () {
    $body = '{"foo":"bar"}';
    $secret = 'shh-its-a-secret';
    $signature = hash_hmac('sha256', $body, $secret);

    expect($this->verifier->verify($body, $signature, $secret))->toBeFalse();
});

test('rejects when no app secret is configured', function () {
    $body = '{"foo":"bar"}';
    $signature = 'sha256='.hash_hmac('sha256', $body, 'whatever');

    expect($this->verifier->verify($body, $signature, null))->toBeFalse();
});
