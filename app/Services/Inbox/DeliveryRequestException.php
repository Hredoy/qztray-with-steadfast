<?php

namespace App\Services\Inbox;

use RuntimeException;

/** One message for invalid, expired and used links, so a caller cannot tell them apart. */
class DeliveryRequestException extends RuntimeException
{
    public function __construct()
    {
        parent::__construct('This link is no longer valid.');
    }
}
