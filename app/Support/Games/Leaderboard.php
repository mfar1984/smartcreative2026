<?php

namespace App\Support\Games;

use App\Models\Game;
use App\Models\GameChallenge;
use App\Models\GamePlayer;
use App\Models\GameRound;
use App\Models\GameRoundResult;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * Reads the boards. Writes nothing.
 *
 * Three boards, from two sources:
 *
 *   a round being played    the runs themselves, as they stand this second
 *   a round that is settled the rows the settler wrote, which do not move
 *   the totals              those same rows, added up when asked
 *
 * NO TOTAL IS STORED. A player's points in a challenge are the sum of their rows
 * in game_round_results at the moment somebody looks, so a result struck out an
 * hour later changes the total by exactly what it was worth and nothing has to
 * be kept in step with anything.
 *
 * The totals only ever include settled rounds. The round being played has no
 * rows yet, and the screens say so.
 *
 * Everybody the settler ranked is here, including players staff have hidden
 * from the public screens. Leaving those off a public page is the page's
 * business; the order and the points are the same for everyone.
 */
class Leaderboard
{
    /** The board of one game in one round: live until the round is settled, frozen after. */
    public function round(GameRound $round, Game $game): RoundBoard
    {
        if ($round->isSettled()) {
            $rows = GameRoundResult::query()
                ->with(['player', 'attempt'])
                ->where('game_round_id', $round->getKey())
                ->where('game_id', $game->getKey())
                ->orderBy('rank')
                ->get()
                ->map(fn (GameRoundResult $result) => new BoardRow(
                    $result->rank,
                    $result->player,
                    $result->attempt,
                    $result->best_value,
                    $result->achieved_at,
                    $result->points,
                ));

            return new RoundBoard($round, $game, false, $rows->values()->toBase());
        }

        $attempts = RoundStandings::of($round, $game)->load('player');

        $rows = $attempts->values()->toBase()->map(fn ($attempt, int $index) => new BoardRow(
            $index + 1,
            $attempt->player,
            $attempt,
            $attempt->result_value,
            $attempt->finished_at,
            null,
        ));

        return new RoundBoard($round, $game, true, $rows);
    }

    /**
     * What each player collected in one settled round, across its games.
     *
     * With one game in the challenge this is that game's board again. With
     * several, a player's round is the sum of their points at each, and the
     * round is won by the highest sum.
     *
     * Ordered by points, then by the best single place, then by who got there
     * first. Empty for a round that has not been settled.
     *
     * @return Collection<int, StandingRow>
     */
    public function roundTotals(GameRound $round): Collection
    {
        $totals = $this->totalsByRound(
            GameRoundResult::query()->where('game_round_id', $round->getKey()),
        );

        return $this->rows($totals[$round->getKey()] ?? []);
    }

    /**
     * The whole challenge: every player's points across its settled rounds.
     *
     * Ordered by points, then by rounds won, then by who reached their total
     * first.
     *
     * @return Collection<int, StandingRow>
     */
    public function cumulative(GameChallenge $challenge): Collection
    {
        $byRound = $this->totalsByRound(
            GameRoundResult::query()->where('game_challenge_id', $challenge->getKey()),
        );

        $players = [];

        foreach ($byRound as $roundTotals) {
            foreach ($roundTotals as $position => $line) {
                $id = $line['player'];

                $players[$id] ??= ['player' => $id, 'points' => 0, 'won' => 0, 'played' => 0, 'best' => PHP_INT_MAX, 'last' => ''];

                $players[$id]['points'] += $line['points'];
                $players[$id]['won'] += $position === 0 ? 1 : 0;
                $players[$id]['played']++;
                $players[$id]['best'] = min($players[$id]['best'], $line['best']);
                $players[$id]['last'] = max($players[$id]['last'], $line['last']);
            }
        }

        $players = array_values($players);

        usort($players, fn (array $a, array $b) => [$b['points'], $b['won'], $a['last'], $a['player']]
            <=> [$a['points'], $a['won'], $b['last'], $b['player']]);

        return $this->rows($players);
    }

    /** How many rounds of the challenge have been settled, and so are in the totals. */
    public function settledRounds(GameChallenge $challenge): int
    {
        return GameRound::query()
            ->where('game_challenge_id', $challenge->getKey())
            ->whereNotNull('settled_at')
            ->count();
    }

    /* ---------------------------------------------------------------------
     | Adding up
     * ------------------------------------------------------------------ */

    /**
     * The stored rows of a query, added up per player within each round, and
     * each round put in its finishing order.
     *
     * @return array<int, array<int, array{player: int, points: int, won: int, played: int, best: int, last: string}>>
     *         round id => lines, the round's winner first
     */
    private function totalsByRound($query): array
    {
        $rounds = [];

        // Plain rows: a few thousand at the most, and five columns of each.
        // achieved_at is compared as the text the database holds, which sorts
        // exactly as the instant does and loses no milliseconds on the way.
        foreach ($query->toBase()->get(['game_round_id', 'game_player_id', 'rank', 'points', 'achieved_at']) as $row) {
            $round = (int) $row->game_round_id;
            $player = (int) $row->game_player_id;

            $rounds[$round][$player] ??= ['player' => $player, 'points' => 0, 'won' => 0, 'played' => 1, 'best' => PHP_INT_MAX, 'last' => ''];

            $rounds[$round][$player]['points'] += (int) $row->points;
            $rounds[$round][$player]['best'] = min($rounds[$round][$player]['best'], (int) $row->rank);
            $rounds[$round][$player]['last'] = max($rounds[$round][$player]['last'], (string) $row->achieved_at);
        }

        foreach ($rounds as $round => $lines) {
            $lines = array_values($lines);

            usort($lines, fn (array $a, array $b) => [$b['points'], $a['best'], $a['last'], $a['player']]
                <=> [$a['points'], $b['best'], $b['last'], $b['player']]);

            if ($lines !== []) {
                $lines[0]['won'] = 1;
            }

            $rounds[$round] = $lines;
        }

        return $rounds;
    }

    /**
     * Lines already in order, numbered and given their players.
     *
     * @param  array<int, array{player: int, points: int, won: int, played: int, best: int, last: string}>  $lines
     * @return Collection<int, StandingRow>
     */
    private function rows(array $lines): Collection
    {
        $players = GamePlayer::query()
            ->whereIn('id', array_column($lines, 'player'))
            ->get()
            ->keyBy('id');

        $rows = [];

        foreach ($lines as $line) {
            $player = $players->get($line['player']);

            if ($player === null) {
                continue;
            }

            $rows[] = new StandingRow(
                count($rows) + 1,
                $player,
                $line['points'],
                $line['won'],
                $line['played'],
                $line['best'],
                CarbonImmutable::parse($line['last'], 'UTC'),
            );
        }

        return collect($rows);
    }
}
