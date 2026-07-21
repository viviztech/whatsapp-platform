<?php

namespace App\Support;

class WhatsAppSignatureVerifier
{
    public function verify(string $rawBody, string $signatureHeader, ?string $appSecret): bool
    {
        if (! $appSecret || ! str_starts_with($signatureHeader, 'sha256=')) {
            return false;
        }

        $expected = hash_hmac('sha256', $rawBody, $appSecret);
        $provided = substr($signatureHeader, strlen('sha256='));

        return hash_equals($expected, $provided);
    }
}
