<?php

namespace App\Support\Games;

use Carbon\CarbonImmutable;

/**
 * Where one instant falls in a challenge's window.
 *
 * Before the first round, inside a round, or after the last. Inside a round it
 * says which, when it ends, and whether a new run may still be started in it.
 */
final class RoundMoment
{
    public const BEFORE = 'before';
    public const LIVE = 'live';
    public const AFTER = 'after';

    public function __construct(
        public readonly string $phase,
        /** The round's number, counted from 1; null outside the window. */
        public readonly ?int $sequence,
        public readonly ?CarbonImmutable $roundStartsAt,
        public readonly ?CarbonImmutable $roundEndsAt,
        public readonly ?CarbonImmutable $entriesCloseAt,
        /** By the clock alone. Whether the challenge is paused is somebody else's question. */
        public readonly bool $entriesOpen,
        /** When the next round starts: the first, before the window; null in the last round and after it. */
        public readonly ?CarbonImmutable $nextRoundAt,
        /** How many rounds the window holds. */
        public readonly int $rounds,
    ) {
    }

    public function isBefore(): bool
    {
        return $this->phase === self::BEFORE;
    }

    public function isLive(): bool
    {
        return $this->phase === self::LIVE;
    }

    public function isAfter(): bool
    {
        return $this->phase === self::AFTER;
    }

    public function isLastRound(): bool
    {
        return $this->isLive() && $this->sequence === $this->rounds;
    }
}
