<?php

namespace Tests\Unit\Games;

use App\Models\GameChallenge;
use App\Support\Games\RoundClock;
use App\Support\Games\RoundMoment;
use Carbon\CarbonImmutable;
use Tests\TestCase;

/**
 * Which round it is, to the millisecond.
 *
 * A window from 02:00 to 05:00 UTC (10 in the morning to 1 in the afternoon in
 * Kuala Lumpur), three rounds of an hour, entries closing three minutes before
 * each round ends. Every test hands the clock a time; nothing here waits, and
 * nothing here touches the database.
 */
class RoundClockTest extends TestCase
{
    private function challenge(array $overrides = []): GameChallenge
    {
        return new GameChallenge($overrides + [
            'starts_at' => '2026-12-12 02:00:00',
            'ends_at' => '2026-12-12 05:00:00',
            'round_minutes' => 60,
            'entry_cutoff_seconds' => 180,
        ]);
    }

    private function at(string $time, array $overrides = []): RoundMoment
    {
        return RoundClock::at($this->challenge($overrides), CarbonImmutable::parse($time, 'UTC'));
    }

    public function test_before_the_window_there_is_no_round_and_the_next_one_is_the_first(): void
    {
        $moment = $this->at('2026-12-12 01:59:59.999');

        $this->assertTrue($moment->isBefore());
        $this->assertNull($moment->sequence);
        $this->assertFalse($moment->entriesOpen);
        $this->assertSame('2026-12-12 02:00:00', $moment->nextRoundAt->format('Y-m-d H:i:s'));
        $this->assertSame(3, $moment->rounds);
    }

    public function test_the_first_millisecond_of_the_window_is_round_one(): void
    {
        $moment = $this->at('2026-12-12 02:00:00.000');

        $this->assertTrue($moment->isLive());
        $this->assertSame(1, $moment->sequence);
        $this->assertSame('02:00:00', $moment->roundStartsAt->format('H:i:s'));
        $this->assertSame('03:00:00', $moment->roundEndsAt->format('H:i:s'));
        $this->assertSame('02:57:00', $moment->entriesCloseAt->format('H:i:s'));
        $this->assertTrue($moment->entriesOpen);
        $this->assertSame('03:00:00', $moment->nextRoundAt->format('H:i:s'));
    }

    public function test_the_last_millisecond_of_round_one_is_still_round_one(): void
    {
        $moment = $this->at('2026-12-12 02:59:59.999');

        $this->assertSame(1, $moment->sequence);
        $this->assertFalse($moment->entriesOpen);
    }

    public function test_the_instant_round_one_ends_is_the_first_of_round_two(): void
    {
        $moment = $this->at('2026-12-12 03:00:00.000');

        $this->assertSame(2, $moment->sequence);
        $this->assertSame('03:00:00', $moment->roundStartsAt->format('H:i:s'));
        $this->assertSame('04:00:00', $moment->roundEndsAt->format('H:i:s'));
        $this->assertTrue($moment->entriesOpen);
    }

    public function test_one_millisecond_into_round_two(): void
    {
        $this->assertSame(2, $this->at('2026-12-12 03:00:00.001')->sequence);
    }

    public function test_entries_are_open_until_the_cut_off_and_closed_from_it(): void
    {
        $this->assertTrue($this->at('2026-12-12 02:56:59.999')->entriesOpen);
        $this->assertFalse($this->at('2026-12-12 02:57:00.000')->entriesOpen);
        $this->assertFalse($this->at('2026-12-12 02:57:00.001')->entriesOpen);
    }

    public function test_the_cut_off_is_the_challenges_own(): void
    {
        $this->assertTrue($this->at('2026-12-12 02:57:30', ['entry_cutoff_seconds' => 60])->entriesOpen);
        $this->assertFalse($this->at('2026-12-12 02:59:00', ['entry_cutoff_seconds' => 60])->entriesOpen);
    }

    public function test_the_last_round_has_no_next_round(): void
    {
        $moment = $this->at('2026-12-12 04:30:00');

        $this->assertSame(3, $moment->sequence);
        $this->assertTrue($moment->isLastRound());
        $this->assertNull($moment->nextRoundAt);
    }

    public function test_the_last_millisecond_of_the_window_is_the_last_round(): void
    {
        $this->assertSame(3, $this->at('2026-12-12 04:59:59.999')->sequence);
    }

    public function test_the_instant_the_window_ends_is_after_it(): void
    {
        $moment = $this->at('2026-12-12 05:00:00.000');

        $this->assertTrue($moment->isAfter());
        $this->assertNull($moment->sequence);
        $this->assertFalse($moment->entriesOpen);
        $this->assertNull($moment->nextRoundAt);
    }

    public function test_the_clock_it_is_handed_may_be_on_any_zone(): void
    {
        // 11:30 in Kuala Lumpur is 03:30 UTC: round two.
        $moment = RoundClock::at($this->challenge(), CarbonImmutable::parse('2026-12-12 11:30:00', 'Asia/Kuala_Lumpur'));

        $this->assertSame(2, $moment->sequence);
    }

    public function test_short_rounds_are_counted_the_same_way(): void
    {
        $overrides = ['round_minutes' => 15, 'ends_at' => '2026-12-12 04:00:00'];

        $this->assertSame(8, $this->at('2026-12-12 02:00:00', $overrides)->rounds);
        $this->assertSame(1, $this->at('2026-12-12 02:14:59.999', $overrides)->sequence);
        $this->assertSame(2, $this->at('2026-12-12 02:15:00', $overrides)->sequence);
        $this->assertSame(8, $this->at('2026-12-12 03:59:59.999', $overrides)->sequence);
    }

    public function test_the_timetable_lists_every_round_end_to_end(): void
    {
        $rows = RoundClock::timetable($this->challenge());

        $this->assertCount(3, $rows);
        $this->assertSame([1, 2, 3], array_column($rows, 'sequence'));
        $this->assertSame('02:00:00', $rows[0]['starts_at']->format('H:i:s'));
        $this->assertSame('03:57:00', $rows[1]['entries_close_at']->format('H:i:s'));
        $this->assertSame('05:00:00', $rows[2]['ends_at']->format('H:i:s'));

        // Each round starts on the instant the one before it ends.
        $this->assertTrue($rows[0]['ends_at']->equalTo($rows[1]['starts_at']));
        $this->assertTrue($rows[1]['ends_at']->equalTo($rows[2]['starts_at']));
    }

    public function test_a_window_with_no_whole_round_in_it_is_never_live(): void
    {
        $moment = $this->at('2026-12-12 02:10:00', ['ends_at' => '2026-12-12 02:30:00']);

        $this->assertSame(0, $moment->rounds);
        $this->assertTrue($moment->isAfter());
    }
}
