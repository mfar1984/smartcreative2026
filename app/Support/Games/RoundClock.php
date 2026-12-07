<?php

namespace App\Support\Games;

use App\Models\GameChallenge;
use Carbon\CarbonImmutable;
use DateTimeInterface;

/**
 * Which round a challenge is in, from the time alone.
 *
 * Nothing here reads the database and nothing here asks what time it is: the
 * time is handed in. That is the whole design. There is no scheduled task and no
 * worker on this hosting to move a challenge from one round to the next, so a
 * round is never "started" by anything. It simply is the current one for as long
 * as the clock says so, and every request works that out again for itself.
 *
 * Being pure is also what lets the edges be tested to the millisecond, which is
 * where a leaderboard that resets on the hour goes wrong.
 *
 * A round runs from its start up to, but not including, its end. The instant a
 * round ends is the first instant of the next one.
 */
final class RoundClock
{
    public static function at(GameChallenge $challenge, DateTimeInterface $now): RoundMoment
    {
        $rounds = $challenge->roundCount();
        $start = CarbonImmutable::instance($challenge->starts_at)->utc();
        $roundMs = $challenge->roundSeconds() * 1000;

        // Whole milliseconds, as integers. A float of seconds is exact enough
        // until the one comparison that matters, on the boundary.
        $elapsed = self::ms($now) - self::ms($start);

        if ($elapsed < 0) {
            return new RoundMoment(RoundMoment::BEFORE, null, null, null, null, false, $rounds > 0 ? $start : null, $rounds);
        }

        $index = $roundMs > 0 ? intdiv($elapsed, $roundMs) : $rounds;

        if ($index >= $rounds) {
            return new RoundMoment(RoundMoment::AFTER, null, null, null, null, false, null, $rounds);
        }

        [$startsAt, $endsAt, $closesAt] = self::bounds($challenge, $start, $index + 1);

        return new RoundMoment(
            RoundMoment::LIVE,
            $index + 1,
            $startsAt,
            $endsAt,
            $closesAt,
            self::ms($now) < self::ms($closesAt),
            $index + 1 < $rounds ? $endsAt : null,
            $rounds,
        );
    }

    /**
     * Every round of the window, in order.
     *
     * @return array<int, array{sequence: int, starts_at: CarbonImmutable, ends_at: CarbonImmutable, entries_close_at: CarbonImmutable}>
     */
    public static function timetable(GameChallenge $challenge): array
    {
        $start = CarbonImmutable::instance($challenge->starts_at)->utc();
        $rows = [];

        for ($sequence = 1; $sequence <= $challenge->roundCount(); $sequence++) {
            [$startsAt, $endsAt, $closesAt] = self::bounds($challenge, $start, $sequence);

            $rows[] = [
                'sequence' => $sequence,
                'starts_at' => $startsAt,
                'ends_at' => $endsAt,
                'entries_close_at' => $closesAt,
            ];
        }

        return $rows;
    }

    /**
     * @return array{0: CarbonImmutable, 1: CarbonImmutable, 2: CarbonImmutable}  start, end, entries close
     */
    private static function bounds(GameChallenge $challenge, CarbonImmutable $start, int $sequence): array
    {
        $seconds = $challenge->roundSeconds();
        $startsAt = $start->addSeconds(($sequence - 1) * $seconds);
        $endsAt = $start->addSeconds($sequence * $seconds);

        return [$startsAt, $endsAt, $endsAt->subSeconds($challenge->entry_cutoff_seconds)];
    }

    private static function ms(DateTimeInterface $moment): int
    {
        return (int) $moment->format('Uv');
    }
}
