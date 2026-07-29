<?php

namespace App\Exceptions;

use Exception;

class TemplateNotApprovedException extends Exception
{
    public static function notFound(string $name, string $language): self
    {
        return new self("Template '{$name}' ({$language}) has not been submitted for approval.");
    }

    public static function notApproved(string $name, string $language, string $status): self
    {
        return new self("Template '{$name}' ({$language}) is not approved for sending (status: {$status}).");
    }
}
