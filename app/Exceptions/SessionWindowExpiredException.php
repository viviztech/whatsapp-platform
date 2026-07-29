<?php

namespace App\Exceptions;

use Exception;
use Illuminate\Support\Carbon;

class SessionWindowExpiredException extends Exception
{
    public static function forContact(string $waId, ?Carbon $lastInboundAt): self
    {
        $detail = $lastInboundAt
            ? "the last inbound message was at {$lastInboundAt->toDateTimeString()}"
            : 'no inbound message has ever been received from this contact';

        return new self("Contact {$waId} is outside the 24-hour messaging window ({$detail}). Send an approved template instead.");
    }
}
