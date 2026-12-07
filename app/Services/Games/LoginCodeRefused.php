<?php

namespace App\Services\Games;

use DomainException;
use Illuminate\Support\Carbon;

/**
 * A code was not issued because of one of our own limits.
 *
 * The message is written for the visitor and is safe to show as it is.
 */
final class LoginCodeRefused extends DomainException
{
    public const TOO_SOON = 'too_soon';
    public const NETWORK_BUSY = 'network_busy';

    private function __construct(
        string $message,
        public readonly string $reason,
        public readonly ?Carbon $retryAt = null,
    ) {
        parent::__construct($message);
    }

    /** A code went to this address moments ago. */
    public static function tooSoon(Carbon $retryAt): self
    {
        $seconds = max(1, (int) ceil(now()->diffInSeconds($retryAt, true)));

        return new self(
            sprintf(
                'A code was sent to this address a moment ago. Use that one, or ask for another in %d %s.',
                $seconds,
                $seconds === 1 ? 'second' : 'seconds',
            ),
            self::TOO_SOON,
            $retryAt,
        );
    }

    /** Too many codes have gone out to the network this request came from. */
    public static function networkBusy(): self
    {
        return new self(
            'Too many codes have been requested from this network in the last hour. Ask the staff at the booth for a pass, or try again later.',
            self::NETWORK_BUSY,
        );
    }
}
