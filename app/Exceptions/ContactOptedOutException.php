<?php

namespace App\Exceptions;

use Exception;

class ContactOptedOutException extends Exception
{
    public static function fromContact(string $waId): self
    {
        return new self("Contact {$waId} has opted out and cannot be sent messages.");
    }
}
