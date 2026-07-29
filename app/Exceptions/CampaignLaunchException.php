<?php

namespace App\Exceptions;

use Exception;

class CampaignLaunchException extends Exception
{
    public static function notDraft(): self
    {
        return new self('Only draft campaigns can be launched.');
    }

    public static function templateNotApproved(): self
    {
        return new self('This campaign\'s template is not approved for sending.');
    }

    public static function templateBelongsToDifferentAccount(): self
    {
        return new self('This campaign\'s template does not belong to its WhatsApp account.');
    }
}
