<?php

namespace App\Support\Games;

use App\Models\Game;
use App\Models\GameAttempt;
use App\Models\GameChallenge;
use App\Models\GamePlayer;
use App\Models\GameRound;
use Illuminate\Database\Eloquent\Builder;

/**
 * What the record of runs says about a challenge.
 *
 * Two questions, asked by the screens that manage a challenge: has anybody
 * played it at all (from which moment its rules are fixed), and how many people
 * played each of its rounds.
 *
 * Bound in the container rather than called statically so that a test about a
 * screen can say "this challenge has been played" without playing it.
 */
class AttemptLedger
{
    /** Whether any run has been started in the challenge, however it ended. */
    public function existFor(GameChallenge $challenge): bool
    {
        if (! $challenge->exists) {
            return false;
        }

        return GameAttempt::query()->where('game_challenge_id', $challenge->getKey())->exists();
    }

    /**
     * How many runs a player has started at one game in one round.
     *
     * Every one of them, however it ended: finished, given up, timed out,
     * rejected, or struck out by staff afterwards. Started is spent.
     */
    public function usedBy(GamePlayer $player, GameRound $round, Game $game): int
    {
        return $this->runsOf($player, $round, $game)->count();
    }

    /** The number the player's next run in this round would carry. */
    public function nextSequence(GamePlayer $player, GameRound $round, Game $game): int
    {
        return (int) $this->runsOf($player, $round, $game)->max('sequence') + 1;
    }

    /**
     * The player's best result that stands in this round, or null for none.
     *
     * "Best" is the game's to define: the lowest time or the highest score.
     * Between two equal results the earlier run is the one kept.
     */
    public function bestOf(GamePlayer $player, GameRound $round, Game $game): ?GameAttempt
    {
        return $this->runsOf($player, $round, $game)
            ->counted()
            ->orderBy('result_value', $game->result_kind === Game::SCORE_DESC ? 'desc' : 'asc')
            ->orderBy('id')
            ->first();
    }

    /**
     * Where a result would stand in its round right now, counted from 1.
     *
     * One line per player, their best. Players kept off the public boards are
     * left out, so the place somebody is told is the place they will see.
     *
     * A plain count, good for telling a player how a run went. The leaderboard
     * proper, with its tie-breaks and its points, is the settler's business.
     */
    public function placeOf(int $result, GameRound $round, Game $game, GamePlayer $player): int
    {
        $higherWins = $game->result_kind === Game::SCORE_DESC;

        $ahead = GameAttempt::query()
            ->where('game_round_id', $round->getKey())
            ->where('game_id', $game->getKey())
            ->where('game_player_id', '!=', $player->getKey())
            ->counted()
            ->where('result_value', $higherWins ? '>' : '<', $result)
            ->whereIn('game_player_id', GamePlayer::query()->shown()->select('id'))
            ->distinct()
            ->count('game_player_id');

        return $ahead + 1;
    }

    private function runsOf(GamePlayer $player, GameRound $round, Game $game): Builder
    {
        return GameAttempt::query()
            ->where('game_round_id', $round->getKey())
            ->where('game_id', $game->getKey())
            ->where('game_player_id', $player->getKey());
    }

    /**
     * How many runs each player has started at one game in one round.
     *
     * @return array<int, int>  player id => runs
     */
    public function runsByPlayer(GameRound $round, Game $game): array
    {
        return GameAttempt::query()
            ->where('game_round_id', $round->getKey())
            ->where('game_id', $game->getKey())
            ->selectRaw('game_player_id, count(*) as runs')
            ->groupBy('game_player_id')
            ->pluck('runs', 'game_player_id')
            ->map(fn ($runs) => (int) $runs)
            ->all();
    }

    /**
     * How many different players started a run in each round.
     *
     * @return array<int, int>  round id => players
     */
    public function playersByRound(GameChallenge $challenge): array
    {
        if (! $challenge->exists) {
            return [];
        }

        return GameAttempt::query()
            ->where('game_challenge_id', $challenge->getKey())
            ->selectRaw('game_round_id, count(distinct game_player_id) as players')
            ->groupBy('game_round_id')
            ->pluck('players', 'game_round_id')
            ->map(fn ($players) => (int) $players)
            ->all();
    }
}
