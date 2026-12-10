<?php

namespace App\Ai\Avatars;

use RuntimeException;

/** The picture service could not make a picture. */
class AvatarUnavailable extends RuntimeException
{
    /** @param  bool  $busy  true when the service asked us to slow down, so trying again later is reasonable */
    public function __construct(string $message, public bool $busy = false)
    {
        parent::__construct($message);
    }
}
