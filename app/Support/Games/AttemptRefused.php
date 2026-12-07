<?php

namespace App\Support\Games;

use Carbon\CarbonInterface;
use RuntimeException;

/**
 * A run that was not handed out, and the one reason why.
 *
 * The message is written for the player and is safe to show them as it is. The
 * reason is a fixed word for the client and for tests, so neither has to read
 * the sentence to know what happened.
 */
class AttemptRefused extends RuntimeException
{
    public const SWITCHED_OFF = 'switched_off';
    public const PAUSED = 'paused';
    public const CLOSED = 'closed';
    public const NOT_STARTED = 'not_started';
    public const OVER = 'over';
    public const ENTRIES_CLOSED = 'entries_closed';
    public const BANNED = 'banned';
    public const NOT_JOINED = 'not_joined';
    public const IN_PROGRESS = 'in_progress';
    public const NONE_LEFT = 'none_left';
    public const NOT_PLAYED = 'not_played';
    public const BUSY = 'busy';

    public function __construct(
        public readonly string $reason,
        string $message,
        /** When it is worth trying again: the next round, or the end of a run in progress. */
        public readonly ?CarbonInterface $retryAt = null,
    ) {
        parent::__construct($message);
    }
}
