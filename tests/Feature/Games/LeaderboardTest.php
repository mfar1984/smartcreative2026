<?php

namespace Tests\Feature\Games;

use App\Models\Game;
use App\Models\GameChallenge;
use App\Models\GamePlayer;
use App\Models\GameRound;
use App\Models\GameRoundResult;
use App\Support\Games\BoardRow;
use App\Support\Games\Leaderboard;
use App\Support\Games\RoundSettler;
use App\Support\Games\StandingRow;

/**
 * Reading the boards.
 *
 * Two sources and no stored totals. A round being played is read from the runs
 * and moves; a settled round is read from what the settler wrote and does not;
 * every total is those written rows added up at the moment of asking.
 *
 * Every challenge here runs 10:00 to 13:00 in three rounds of an hour, pays
 * 25, 18, 15, 12, 10 and gives one point for taking part.
 */
class LeaderboardTest extends GamesTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->atNineInTheMorning();
    }

    private function boards(): Leaderboard
    {
        return app(Leaderboard::class);
    }

    private function settleAt(GameChallenge $challenge, string $time): int
    {
        $this->clockTo($time);

        return app(RoundSettler::class)->settleDue($challenge, now());
    }

    private function round(GameChallenge $challenge, int $sequence): GameRound
    {
        return $challenge->rounds()->where('sequence', $sequence)->firstOrFail();
    }

    /** @return array<int, GamePlayer> */
    private function players(string ...$names): array
    {
        return array_map(fn (string $name) => $this->player(['display_name' => $name]), $names);
    }

    /**
     * One round's board as plain rows: [place, name, result, points].
     *
     * @return array<int, array<int, mixed>>
     */
    private function roundBoard(GameChallenge $challenge, int $sequence): array
    {
        return $this->boards()->round($this->round($challenge, $sequence), $this->rally())->rows
            ->map(fn (BoardRow $row) => [$row->rank, $row->player->display_name, $row->value, $row->points])
            ->all();
    }

    /**
     * The totals as plain rows: [place, name, points, rounds won, rounds played].
     *
     * @return array<int, array<int, mixed>>
     */
    private function totals(GameChallenge $challenge): array
    {
        return $this->boards()->cumulative($challenge)
            ->map(fn (StandingRow $row) => [$row->rank, $row->player->display_name, $row->points, $row->roundsWon, $row->roundsPlayed])
            ->all();
    }

    /* ---------------------------------------------------------------------
     | A round being played
     * ------------------------------------------------------------------ */

    public function test_a_round_being_played_is_read_from_the_runs_and_carries_no_points(): void
    {
        $challenge = $this->opened();
        [$aina, $badrul] = $this->players('Aina', 'Badrul');

        $this->recordRun($challenge, $aina, 1, 84000, '10:10:00');
        $this->recordRun($challenge, $badrul, 1, 81000, '10:12:00');

        $this->clockTo('10:20:00');

        $board = $this->boards()->round($this->round($challenge, 1), $this->rally());

        $this->assertTrue($board->live);
        $this->assertSame([[1, 'Badrul', 81000, null], [2, 'Aina', 84000, null]], $this->roundBoard($challenge, 1));
        $this->assertSame(0, GameRoundResult::count());

        // It moves: Aina goes quicker, and is ahead the next time it is read.
        $best = $this->recordRun($challenge, $aina, 1, 79000, '10:25:00');

        $this->assertSame([[1, 'Aina', 79000, null], [2, 'Badrul', 81000, null]], $this->roundBoard($challenge, 1));
        $this->assertTrue($this->boards()->round($this->round($challenge, 1), $this->rally())->rows->first()->attempt->is($best));
    }

    public function test_a_round_nobody_has_finished_in_is_an_empty_board(): void
    {
        $challenge = $this->opened();

        $this->clockTo('10:20:00');

        $board = $this->boards()->round($this->round($challenge, 1), $this->rally());

        $this->assertTrue($board->live);
        $this->assertTrue($board->isEmpty());
        $this->assertSame(0, $board->flaggedCount());
    }

    /* ---------------------------------------------------------------------
     | A settled round
     * ------------------------------------------------------------------ */

    public function test_a_settled_round_is_read_from_what_was_written_and_does_not_move(): void
    {
        $challenge = $this->opened();
        [$aina, $badrul] = $this->players('Aina', 'Badrul');

        $this->recordRun($challenge, $aina, 1, 84000, '10:10:00');
        $this->recordRun($challenge, $badrul, 1, 81000, '10:12:00', ['verdict' => 'flagged', 'verdict_reasons' => ['clock_gap']]);

        $this->settleAt($challenge, '11:05:00');

        $board = $this->boards()->round($this->round($challenge, 1)->refresh(), $this->rally());

        $this->assertFalse($board->live);
        $this->assertSame(1, $board->flaggedCount());
        $this->assertSame([[1, 'Badrul', 81000, 26], [2, 'Aina', 84000, 19]], $this->roundBoard($challenge, 1));

        // A run that turns up in the table afterwards changes nothing: the board
        // of a settled round is the settler's rows, not the runs.
        $this->recordRun($challenge, $aina, 1, 60000, '10:50:00');

        $this->assertSame([[1, 'Badrul', 81000, 26], [2, 'Aina', 84000, 19]], $this->roundBoard($challenge, 1));
    }

    /* ---------------------------------------------------------------------
     | The totals
     * ------------------------------------------------------------------ */

    public function test_the_totals_are_the_settled_rounds_added_up(): void
    {
        $challenge = $this->opened();
        [$aina, $badrul, $chong] = $this->players('Aina', 'Badrul', 'Chong');

        $this->recordRun($challenge, $aina, 1, 80000, '10:10:00');
        $this->recordRun($challenge, $badrul, 1, 81000, '10:11:00');
        $this->recordRun($challenge, $chong, 1, 82000, '10:12:00');

        $this->recordRun($challenge, $badrul, 2, 79000, '11:10:00');
        $this->recordRun($challenge, $aina, 2, 80000, '11:11:00');

        $this->settleAt($challenge, '12:05:00');

        // Round 1: 26, 19, 16. Round 2: Badrul 26, Aina 19. Forty-five each and
        // a round won each, and Badrul's last result came a minute before hers.
        $this->assertSame([
            [1, 'Badrul', 45, 1, 2],
            [2, 'Aina', 45, 1, 2],
            [3, 'Chong', 16, 0, 1],
        ], $this->totals($challenge));

        $this->assertSame(2, $this->boards()->settledRounds($challenge));
    }

    public function test_no_total_is_kept_anywhere_the_rows_are_all_there_is(): void
    {
        $challenge = $this->opened();
        [$aina, $badrul] = $this->players('Aina', 'Badrul');

        $this->recordRun($challenge, $aina, 1, 80000, '10:10:00');
        $this->recordRun($challenge, $badrul, 1, 81000, '10:11:00');

        $this->settleAt($challenge, '11:05:00');

        $this->assertSame([[1, 'Aina', 26, 1, 1], [2, 'Badrul', 19, 0, 1]], $this->totals($challenge));

        // Change what is stored, and the total follows at once, along with who
        // is counted as having won the round. Nothing else had to be told.
        GameRoundResult::where('game_player_id', $badrul->id)->update(['points' => 40]);

        $this->assertSame([[1, 'Badrul', 40, 1, 1], [2, 'Aina', 26, 0, 1]], $this->totals($challenge));

        GameRoundResult::query()->delete();

        $this->assertSame([], $this->totals($challenge));
    }

    public function test_the_round_being_played_is_not_in_the_totals(): void
    {
        $challenge = $this->opened();
        [$aina, $badrul] = $this->players('Aina', 'Badrul');

        $this->recordRun($challenge, $aina, 1, 80000, '10:10:00');

        // Badrul is leading round 2, which has an hour still to run.
        $this->recordRun($challenge, $badrul, 2, 70000, '11:10:00');

        $this->settleAt($challenge, '11:30:00');

        $this->assertSame([[1, 'Aina', 26, 1, 1]], $this->totals($challenge));
        $this->assertSame(1, $this->boards()->settledRounds($challenge));

        // He is on the round's own board all the same.
        $this->assertSame([[1, 'Badrul', 70000, null]], $this->roundBoard($challenge, 2));
    }

    public function test_equal_points_are_separated_by_rounds_won_and_then_by_who_got_there_first(): void
    {
        // Paying 10 for a win and 5 for second or third, with nothing for taking
        // part, so that one win is worth exactly two lesser places.
        $challenge = $this->opened(['points_table' => '10, 5, 5, 0', 'participation_points' => '0']);
        [$aina, $badrul, $chong, $devi] = $this->players('Aina', 'Badrul', 'Chong', 'Devi');

        // Round 1: Aina 10, Badrul 5, Chong 5.
        $this->recordRun($challenge, $aina, 1, 80000, '10:10:00');
        $this->recordRun($challenge, $badrul, 1, 81000, '10:11:00');
        $this->recordRun($challenge, $chong, 1, 82000, '10:12:00');

        // Round 2: Devi 10, Badrul 5, Chong 5 (Chong finishing before Badrul this time).
        $this->recordRun($challenge, $devi, 2, 80000, '11:30:00');
        $this->recordRun($challenge, $badrul, 2, 81000, '11:20:00');
        $this->recordRun($challenge, $chong, 2, 82000, '11:15:00');

        $this->settleAt($challenge, '12:05:00');

        $this->assertSame([
            // Ten each with a round won each: Aina had hers an hour earlier.
            [1, 'Aina', 10, 1, 1],
            [2, 'Devi', 10, 1, 1],

            // Ten each with no round won: Chong's last result came first.
            [3, 'Chong', 10, 0, 2],
            [4, 'Badrul', 10, 0, 2],
        ], $this->totals($challenge));
    }

    public function test_more_points_always_come_before_more_rounds_won(): void
    {
        $challenge = $this->opened(['points_table' => '10, 9', 'participation_points' => '0']);
        [$aina, $badrul] = $this->players('Aina', 'Badrul');

        // Aina wins one round and misses the next; Badrul is second, then
        // alone, then second.
        $this->recordRun($challenge, $aina, 1, 80000, '10:10:00');
        $this->recordRun($challenge, $badrul, 1, 81000, '10:11:00');
        $this->recordRun($challenge, $badrul, 2, 99000, '11:11:00');

        $this->settleAt($challenge, '12:05:00');

        $this->assertSame([
            [1, 'Badrul', 19, 1, 2],
            [2, 'Aina', 10, 1, 1],
        ], $this->totals($challenge));
    }

    public function test_a_challenge_with_nothing_settled_has_no_totals(): void
    {
        $challenge = $this->opened();
        [$aina] = $this->players('Aina');

        $this->recordRun($challenge, $aina, 1, 80000, '10:10:00');
        $this->clockTo('10:30:00');

        $this->assertSame([], $this->totals($challenge));
        $this->assertSame(0, $this->boards()->settledRounds($challenge));
    }

    public function test_one_challenges_totals_never_include_anothers(): void
    {
        $first = $this->opened();
        $second = $this->opened(['name' => 'Second Rally', 'slug' => 'second-rally']);
        [$aina, $badrul] = $this->players('Aina', 'Badrul');

        $this->recordRun($first, $aina, 1, 80000, '10:10:00');
        $this->recordRun($second, $aina, 1, 90000, '10:20:00');
        $this->recordRun($second, $badrul, 1, 85000, '10:21:00');

        $this->settleAt($first, '11:05:00');
        $this->settleAt($second, '11:05:00');

        $this->assertSame([[1, 'Aina', 26, 1, 1]], $this->totals($first));
        $this->assertSame([[1, 'Badrul', 26, 1, 1], [2, 'Aina', 19, 0, 1]], $this->totals($second));
    }

    /* ---------------------------------------------------------------------
     | More than one game in a round
     * ------------------------------------------------------------------ */

    public function test_with_two_games_a_round_is_the_sum_of_both_and_is_won_by_the_highest_sum(): void
    {
        $challenge = $this->opened();
        [$aina, $badrul, $chong] = $this->players('Aina', 'Badrul', 'Chong');

        $rally = $this->rally();
        $other = Game::create(['slug' => 'another-game', 'name' => 'Another Game', 'result_kind' => Game::SCORE_DESC, 'is_active' => true, 'sort_order' => 2]);
        $round = $this->round($challenge, 1);

        // Written as the settler would write them, for two games: Aina wins the
        // rally and is third at the other; Badrul is second at both; Chong wins
        // the other and is third at the rally.
        $rows = [
            [$rally, $aina, 1, 26, '10:10:00'], [$rally, $badrul, 2, 19, '10:11:00'], [$rally, $chong, 3, 16, '10:12:00'],
            [$other, $chong, 1, 26, '10:40:00'], [$other, $badrul, 2, 19, '10:41:00'], [$other, $aina, 3, 16, '10:20:00'],
        ];

        foreach ($rows as [$game, $player, $rank, $points, $at]) {
            $run = $this->recordRun($challenge, $player, 1, 80000 + $rank, $at, ['game_id' => $game->id]);

            GameRoundResult::create([
                'game_challenge_id' => $challenge->id,
                'game_round_id' => $round->id,
                'game_id' => $game->id,
                'game_player_id' => $player->id,
                'game_attempt_id' => $run->id,
                'best_value' => $run->result_value,
                'achieved_at' => $run->finished_at,
                'rank' => $rank,
                'points' => $points,
            ]);
        }

        $round->forceFill(['settled_at' => $this->localTime('11:00:31')])->save();

        $totals = $this->boards()->roundTotals($round)
            ->map(fn (StandingRow $row) => [$row->rank, $row->player->display_name, $row->points, $row->bestRank])
            ->all();

        // 42 each for Aina and Chong, who each won a game: Aina had finished
        // both of hers first. Badrul's two seconds are 38.
        $this->assertSame([
            [1, 'Aina', 42, 1],
            [2, 'Chong', 42, 1],
            [3, 'Badrul', 38, 2],
        ], $totals);

        // And only the round's winner is counted as having won it.
        $this->assertSame([
            [1, 'Aina', 42, 1, 1],
            [2, 'Chong', 42, 0, 1],
            [3, 'Badrul', 38, 0, 1],
        ], $this->totals($challenge));
    }

    public function test_a_round_that_is_not_settled_has_no_round_totals(): void
    {
        $challenge = $this->opened();
        [$aina] = $this->players('Aina');

        $this->recordRun($challenge, $aina, 1, 80000, '10:10:00');

        $this->assertTrue($this->boards()->roundTotals($this->round($challenge, 1))->isEmpty());
    }
}
