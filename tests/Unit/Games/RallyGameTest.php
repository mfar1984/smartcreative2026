<?php

namespace Tests\Unit\Games;

use App\Games\Rally\RallyGame;
use App\Games\Rally\StageCatalogue;
use App\Games\Verdict;
use App\Models\Game;
use PHPUnit\Framework\TestCase;

/**
 * The parts of the rally game the catalogue and every leaderboard rely on.
 *
 * formatResult is the one that matters most here: every time on every board, in
 * the admin and on the public site, goes through it. A stage time that reads
 * "1:39.243" on a phone and "99.243" on the big screen is the kind of thing a
 * crowd notices.
 */
class RallyGameTest extends TestCase
{
    private function game(): RallyGame
    {
        // The path is spelled out because nothing here boots the application.
        return new RallyGame(new StageCatalogue(dirname(__DIR__, 3) . '/resources/games/rally'));
    }

    public function test_it_formats_milliseconds_as_a_stage_time(): void
    {
        $this->assertSame('1:39.243', ($this->game())->formatResult(99243));
    }

    public function test_it_keeps_the_minutes_place_for_a_run_under_a_minute(): void
    {
        $game = $this->game();

        $this->assertSame('0:59.900', $game->formatResult(59900));
        $this->assertSame('0:00.000', $game->formatResult(0));
        $this->assertSame('0:07.005', $game->formatResult(7005));
    }

    public function test_it_pads_seconds_and_thousandths(): void
    {
        $game = $this->game();

        $this->assertSame('2:03.040', $game->formatResult(123040));
        $this->assertSame('10:00.001', $game->formatResult(600001));
    }

    public function test_a_negative_value_is_shown_as_zero_rather_than_as_nonsense(): void
    {
        $this->assertSame('0:00.000', ($this->game())->formatResult(-5));
    }

    public function test_it_is_the_rally_game_and_the_lowest_time_wins(): void
    {
        $game = $this->game();

        $this->assertSame('rally', $game->slug());
        $this->assertSame(Game::TIME_ASC, $game->resultKind());
        $this->assertSame('resources/js/games/rally/main.js', $game->clientEntry());
    }

    public function test_a_flagged_result_still_counts_and_a_rejected_one_does_not(): void
    {
        $this->assertTrue(Verdict::accepted()->counts());
        $this->assertTrue(Verdict::flagged('near the floor')->counts());
        $this->assertFalse(Verdict::rejected('below the floor')->counts());
        $this->assertSame('below the floor', Verdict::rejected('below the floor')->reason());
        $this->assertSame(['one', 'two'], Verdict::flagged('one', 'two', 'one')->reasons);
        $this->assertTrue(Verdict::fromFlags([])->isAccepted());
        $this->assertTrue(Verdict::fromFlags(['one'])->isFlagged());
    }
}
