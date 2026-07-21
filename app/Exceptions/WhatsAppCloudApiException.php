<?php

namespace App\Exceptions;

use Exception;

class WhatsAppCloudApiException extends Exception
{
    public static function fromResponse(int $status, array $body): self
    {
        $error = $body['error'] ?? [];

        $message = sprintf(
            'WhatsApp Cloud API error (HTTP %d)%s: %s',
            $status,
            isset($error['code']) ? " [code {$error['code']}]" : '',
            $error['message'] ?? 'Unknown error',
        );

        return new self($message);
    }
}
