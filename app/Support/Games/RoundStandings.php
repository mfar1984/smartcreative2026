<?php

namespace App\Support\Games;

use App\Models\Game;
use App\Models\GameAttempt;
use App\Models\GamePlayer;
use App\Models\GameRound;
use Illuminate\Database\Eloquent\Collection;

/**
 * The order players stand in, at one game in one round, read from their runs.
 *
 * One line per player: their best result that stands. Best is the game's to
 * define (the lowest time, or the highest score). Where two results are the
 * same, the run that FINISHED first is ahead, to the millisecond; that is true
 * between two players and between two runs of the same player.
 *
 * This is the one place that order is decided. The live board reads it as it
 * is; the settler reads it once, when the round is over, and writes it down.
 *
 * A banned player is not in it. They are not ranked, hold no place and push
 * nobody down. A player who is only hidden from the public screens is still a
 * competitor and is ranked like anybody else.
 */
final class RoundStandings
{
    /**
     * The best run of every player, in finishing order.
     *
     * @return Collection<int, GameAttempt>  first place first
     */
    public static function of(GameRound $round, Game $game): Collection
    {
        return GameAttempt::query()
            ->where('game_round_id', $round->getKey())
            ->where('game_id', $game->getKey())
            ->counted()
            ->whereNotIn('game_player_id', GamePlayer::query()->whereNotNull('banned_at')->select('id'))
            ->orderBy('result_value', $game->result_kind === Game::SCORE_DESC ? 'desc' : 'asc')
            ->orderBy('finished_at')
            ->orderBy('id')
            ->get()
            ->unique('game_player_id')
            ->values();
    }
}
