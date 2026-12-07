<?php

namespace App\Services\Games;

use RuntimeException;
use Throwable;

/**
 * The mail server did not take the message.
 *
 * Nothing about why is in the message: the reason is in the log, and what a
 * mail server says when it refuses can name hosts and accounts.
 */
final class LoginCodeNotSent extends RuntimeException
{
    public function __construct(?Throwable $previous = null)
    {
        parent::__construct(
            'The code could not be sent just now. Try again, or ask the staff at the booth for a pass.',
            0,
            $previous,
        );
    }
}
