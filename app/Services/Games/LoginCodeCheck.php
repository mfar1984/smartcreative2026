<?php

namespace App\Services\Games;

/**
 * How entering a code went.
 */
final class LoginCodeCheck
{
    public const VERIFIED = 'verified';

    /** Not the code. `attemptsLeft` says how many more tries it has. */
    public const WRONG = 'wrong';

    /** Out of time. A new one has to be asked for. */
    public const EXPIRED = 'expired';

    /** That was the last try, and the code is now spent. */
    public const BURNED = 'burned';

    /** No code is waiting for this address at all. */
    public const NONE = 'none';

    public function __construct(
        public readonly string $outcome,
        public readonly int $attemptsLeft = 0,
    ) {
    }

    public function passed(): bool
    {
        return $this->outcome === self::VERIFIED;
    }
}
