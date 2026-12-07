<?php

namespace App\Support\Games;

use RuntimeException;

/**
 * A result that was not taken at all, as opposed to one taken and not believed.
 *
 * Either nobody was ever handed this token, or its run has already ended: a
 * token is good for one result.
 */
class ResultRefused extends RuntimeException
{
    public const UNKNOWN = 'unknown';
    public const SPENT = 'spent';

    public function __construct(public readonly string $reason, string $message)
    {
        parent::__construct($message);
    }
}
