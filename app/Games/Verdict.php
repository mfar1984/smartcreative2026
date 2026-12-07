<?php

namespace App\Games;

/**
 * What is made of a reported result.
 *
 *   accepted  counts, nothing unusual about it
 *   flagged   counts, and staff should look at it before a prize is handed over
 *   rejected  does not count
 *
 * The reasons are for staff. A player whose run is rejected is told only that it
 * could not be verified: a precise reason is an instruction to a cheat about
 * what to fix next time.
 *
 * A rejection carries the one reason it was rejected for, the first thing that
 * failed. A flag can carry several, because nothing stops at a flag: a run can
 * be both suspiciously close to the limit and oddly slow to report.
 */
final class Verdict
{
    public const ACCEPTED = 'accepted';
    public const FLAGGED = 'flagged';
    public const REJECTED = 'rejected';

    /**
     * @param  array<int, string>  $reasons
     */
    private function __construct(
        public readonly string $status,
        public readonly array $reasons = [],
    ) {
    }

    public static function accepted(): self
    {
        return new self(self::ACCEPTED);
    }

    public static function flagged(string ...$reasons): self
    {
        return new self(self::FLAGGED, array_values(array_unique($reasons)));
    }

    public static function rejected(string $reason): self
    {
        return new self(self::REJECTED, [$reason]);
    }

    /** Accepted when there is nothing to flag, flagged with all of it otherwise. */
    public static function fromFlags(array $flags): self
    {
        return $flags === [] ? self::accepted() : self::flagged(...array_values($flags));
    }

    /** Whether the result goes on a leaderboard. A flagged one does. */
    public function counts(): bool
    {
        return $this->status !== self::REJECTED;
    }

    public function isAccepted(): bool
    {
        return $this->status === self::ACCEPTED;
    }

    public function isFlagged(): bool
    {
        return $this->status === self::FLAGGED;
    }

    public function isRejected(): bool
    {
        return $this->status === self::REJECTED;
    }

    /** The first reason, or null when there is none to give. */
    public function reason(): ?string
    {
        return $this->reasons[0] ?? null;
    }
}
