<?php

namespace App\Support\Games;

use App\Games\GameRegistry;
use App\Models\Game;
use App\Models\GameChallenge;
use App\Models\GameRound;
use App\Models\GameWinner;
use App\Models\User;
use App\Support\LocalTime;
use DateTimeInterface;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Who wins a prize, and the record of it.
 *
 * PROVISIONAL winners are not rows. They are worked out from a round's results
 * every time they are read, so they are right the moment a round is settled and
 * move if a result is struck out. That is what the public page shows, marked as
 * provisional.
 *
 * CONFIRMING copies them into game_winners: the name, the place, the result and
 * the points as they stand at that moment. From then on the record is what is
 * printed, and nothing that happens to the player changes it.
 *
 * ONE ROUND PRIZE EACH. When the challenge says so, a player who already holds a
 * round prize is passed over and the prize goes to the next player down. Their
 * points are not touched: they still finished where they finished. Because who
 * is passed over in round 3 depends on who won rounds 1 and 2, the rounds are
 * then confirmed in order and withdrawn in reverse. Without the rule, any order.
 *
 * WHILE A ROUND'S WINNERS ARE CONFIRMED its results are locked: ResultVoider
 * refuses to strike one out or put one back. The order is always withdraw,
 * correct, confirm again. A confirmation with a prize already handed over cannot
 * be withdrawn at all.
 */
class WinnerBook
{
    public function __construct(private readonly Leaderboard $boards)
    {
    }

    /* ---------------------------------------------------------------------
     | Reading
     * ------------------------------------------------------------------ */

    /**
     * A settled round's prize list as it would be confirmed now, passed-over
     * players included in their place on the board. Empty for a round that is
     * not settled, or a challenge with no round prizes.
     *
     * @return Collection<int, WinnerLine>
     */
    public function provisional(GameRound $round): Collection
    {
        $challenge = $round->challenge;

        if (! $round->isSettled() || ! $challenge->hasRoundPrizes()) {
            return collect();
        }

        return $this->pick($round, $this->heldBefore($round));
    }

    /**
     * The overall prize list as it would be confirmed now: the top of the
     * totals. Read at any time; confirmed only once the challenge is closed.
     *
     * @return Collection<int, WinnerLine>
     */
    public function provisionalOverall(GameChallenge $challenge): Collection
    {
        if (! $challenge->hasOverallPrizes()) {
            return collect();
        }

        return $this->boards->cumulative($challenge)
            ->take($challenge->overall_prize_places)
            ->values()
            ->map(fn (StandingRow $row, int $index) => new WinnerLine(
                $index + 1,
                $challenge->prizeLabel('overall', $index + 1),
                $row->player,
                $row->rank,
                $row->points,
                roundsWon: $row->roundsWon,
            ));
    }

    /**
     * The prizes on record for one standing: a round's sequence, or
     * GameWinner::OVERALL.
     *
     * @return Collection<int, GameWinner>
     */
    public function confirmed(GameChallenge $challenge, int $sequence): Collection
    {
        return GameWinner::query()
            ->where('game_challenge_id', $challenge->getKey())
            ->where('round_sequence', $sequence)
            ->orderBy('place')
            ->get();
    }

    /* ---------------------------------------------------------------------
     | A round
     * ------------------------------------------------------------------ */

    /**
     * @return Collection<int, GameWinner>  the prizes written; empty when nobody finished
     *
     * @throws WinnerRefused
     */
    public function confirm(GameRound $round, User $by, DateTimeInterface $now): Collection
    {
        return $this->guarded(function () use ($round, $by, $now) {
            $locked = $this->lockRound($round);
            $challenge = $locked->challenge;

            if (! $locked->isSettled()) {
                throw new WinnerRefused(sprintf('Round %d has not been settled yet. Its winners can be confirmed once it is over and its results are counted.', $locked->sequence));
            }

            if ($locked->winnersConfirmed()) {
                throw new WinnerRefused(sprintf('Round %d\'s winners are already confirmed.', $locked->sequence));
            }

            if (! $challenge->hasRoundPrizes()) {
                throw new WinnerRefused('This challenge gives no round prizes, so there is nothing to confirm for a round.');
            }

            if ($challenge->one_round_prize_per_player) {
                $waiting = GameRound::query()
                    ->where('game_challenge_id', $challenge->getKey())
                    ->where('sequence', '<', $locked->sequence)
                    ->whereNull('winners_confirmed_at')
                    ->orderBy('sequence')
                    ->value('sequence');

                if ($waiting !== null) {
                    throw new WinnerRefused(sprintf(
                        'Confirm round %d first. Each player can win one round prize only, so who wins round %d depends on who won the rounds before it.',
                        $waiting,
                        $locked->sequence,
                    ));
                }
            }

            $winners = $this->pick($locked, $this->heldBefore($locked))
                ->reject(fn (WinnerLine $line) => $line->isPassedOver())
                ->map(fn (WinnerLine $line) => $this->write($challenge, $locked->sequence, $line, [
                    'rank' => $line->rank,
                    'points' => $line->points,
                ] + ($line->result === null ? [] : ['result' => $line->result, 'value' => $line->value]), $by, $now))
                ->values();

            $locked->forceFill(['winners_confirmed_at' => $now, 'winners_confirmed_by' => $by->getKey()])->save();
            $round->setRawAttributes($locked->getAttributes(), true);

            return $winners;
        });
    }

    /**
     * @return int  how many prizes were taken off the record
     *
     * @throws WinnerRefused
     */
    public function withdraw(GameRound $round): int
    {
        return DB::transaction(function () use ($round) {
            $locked = $this->lockRound($round);
            $challenge = $locked->challenge;

            if (! $locked->winnersConfirmed()) {
                throw new WinnerRefused(sprintf('Round %d\'s winners are not confirmed.', $locked->sequence));
            }

            $this->mustBeUnclaimed($challenge, $locked->sequence, sprintf('round %d', $locked->sequence));

            if ($challenge->one_round_prize_per_player) {
                $later = GameRound::query()
                    ->where('game_challenge_id', $challenge->getKey())
                    ->where('sequence', '>', $locked->sequence)
                    ->whereNotNull('winners_confirmed_at')
                    ->orderByDesc('sequence')
                    ->value('sequence');

                if ($later !== null) {
                    throw new WinnerRefused(sprintf(
                        'Withdraw round %d first. Each player can win one round prize only, so the later rounds were decided with this one\'s winners in mind.',
                        $later,
                    ));
                }
            }

            $removed = GameWinner::query()
                ->where('game_challenge_id', $challenge->getKey())
                ->where('round_sequence', $locked->sequence)
                ->delete();

            $locked->forceFill(['winners_confirmed_at' => null, 'winners_confirmed_by' => null])->save();
            $round->setRawAttributes($locked->getAttributes(), true);

            return $removed;
        });
    }

    /* ---------------------------------------------------------------------
     | Overall
     * ------------------------------------------------------------------ */

    /**
     * @return Collection<int, GameWinner>
     *
     * @throws WinnerRefused
     */
    public function confirmOverall(GameChallenge $challenge, User $by, DateTimeInterface $now): Collection
    {
        return $this->guarded(function () use ($challenge, $by, $now) {
            $locked = $this->lockChallenge($challenge);

            if (! $locked->isClosed()) {
                throw new WinnerRefused('The overall winners can be confirmed once the challenge has closed. Until then the totals can still change.');
            }

            if ($locked->rounds()->whereNull('settled_at')->exists()) {
                throw new WinnerRefused('A round of this challenge has not been settled yet. Open the Leaderboard to have it counted, then confirm.');
            }

            if ($locked->overallConfirmed()) {
                throw new WinnerRefused('The overall winners are already confirmed.');
            }

            if (! $locked->hasOverallPrizes()) {
                throw new WinnerRefused('This challenge gives no overall prizes.');
            }

            $winners = $this->provisionalOverall($locked)
                ->map(fn (WinnerLine $line) => $this->write($locked, GameWinner::OVERALL, $line, [
                    'rank' => $line->rank,
                    'points' => $line->points,
                    'won' => $line->roundsWon,
                ], $by, $now))
                ->values();

            $locked->forceFill(['overall_confirmed_at' => $now, 'overall_confirmed_by' => $by->getKey()])->save();
            $challenge->setRawAttributes($locked->getAttributes(), true);

            return $winners;
        });
    }

    /** @throws WinnerRefused */
    public function withdrawOverall(GameChallenge $challenge): int
    {
        return DB::transaction(function () use ($challenge) {
            $locked = $this->lockChallenge($challenge);

            if (! $locked->overallConfirmed()) {
                throw new WinnerRefused('The overall winners are not confirmed.');
            }

            $this->mustBeUnclaimed($locked, GameWinner::OVERALL, 'the overall standing');

            $removed = GameWinner::query()
                ->where('game_challenge_id', $locked->getKey())
                ->where('round_sequence', GameWinner::OVERALL)
                ->delete();

            $locked->forceFill(['overall_confirmed_at' => null, 'overall_confirmed_by' => null])->save();
            $challenge->setRawAttributes($locked->getAttributes(), true);

            return $removed;
        });
    }

    /* ---------------------------------------------------------------------
     | Handing a prize over
     * ------------------------------------------------------------------ */

    /**
     * Mark a prize as handed over. Once only: the second press is refused and
     * says who did it and when, which is the question being asked at the booth.
     *
     * @throws WinnerRefused
     */
    public function claim(GameWinner $winner, User $by, ?string $note, DateTimeInterface $now): GameWinner
    {
        // One statement, so two marshals pressing at once cannot both succeed.
        $marked = GameWinner::query()
            ->whereKey($winner->getKey())
            ->whereNull('claimed_at')
            ->update([
                'claimed_at' => $now,
                'claimed_by' => $by->getKey(),
                'claim_note' => $note === null || trim($note) === '' ? null : mb_substr(trim($note), 0, 255),
                'updated_at' => $now,
            ]);

        $winner->refresh();

        if ($marked === 0) {
            throw new WinnerRefused(sprintf(
                'This prize was already handed over%s on %s.',
                $winner->claimer ? ' by ' . $winner->claimer->name : '',
                LocalTime::format($winner->claimed_at),
            ));
        }

        return $winner;
    }

    /* ---------------------------------------------------------------------
     | Working it out
     * ------------------------------------------------------------------ */

    /**
     * Who already holds a round prize from a round before this one, by player
     * id, with the round they hold it from. Empty when the challenge lets a
     * player win more than one.
     *
     * An earlier round that is confirmed counts by its record. One that is
     * settled and not yet confirmed counts by its provisional winners, so the
     * public page shows round 3 as it will come out when the rounds are
     * confirmed in order, which is the only order they can be.
     *
     * @return array<int, int>
     */
    private function heldBefore(GameRound $round): array
    {
        $challenge = $round->challenge;

        if (! $challenge->one_round_prize_per_player) {
            return [];
        }

        $held = [];

        $earlier = GameRound::query()
            ->where('game_challenge_id', $challenge->getKey())
            ->where('sequence', '<', $round->sequence)
            ->orderBy('sequence')
            ->get();

        foreach ($earlier as $before) {
            $before->setRelation('challenge', $challenge);

            if ($before->winnersConfirmed()) {
                foreach ($this->confirmed($challenge, $before->sequence) as $winner) {
                    $held[$winner->game_player_id] ??= $before->sequence;
                }
            } elseif ($before->isSettled()) {
                foreach ($this->pick($before, $held) as $line) {
                    if (! $line->isPassedOver()) {
                        $held[$line->player->getKey()] ??= $before->sequence;
                    }
                }
            }
        }

        return $held;
    }

    /**
     * Down the round's board until every prize place is filled, passing over
     * anybody in $held.
     *
     * @param  array<int, int>  $held
     * @return Collection<int, WinnerLine>
     */
    private function pick(GameRound $round, array $held): Collection
    {
        $challenge = $round->challenge;
        $places = $challenge->round_prize_places;
        $lines = [];
        $place = 1;

        foreach ($this->standings($round) as [$rank, $player, $points, $result, $value]) {
            if ($place > $places) {
                break;
            }

            if (isset($held[$player->getKey()])) {
                $lines[] = new WinnerLine(null, '', $player, $rank, $points, $result, $value, holdsRound: $held[$player->getKey()]);

                continue;
            }

            $lines[] = new WinnerLine($place, $challenge->prizeLabel('round', $place), $player, $rank, $points, $result, $value);
            $place++;
        }

        return collect($lines);
    }

    /**
     * A settled round in finishing order: [rank, player, points, result, value].
     *
     * With one game, that game's board, and the result goes beside the name.
     * With several, the round totals, and a place is a sum of points.
     *
     * @return Collection<int, array{0: int, 1: \App\Models\GamePlayer, 2: int, 3: ?string, 4: ?int}>
     */
    private function standings(GameRound $round): Collection
    {
        $challenge = $round->challenge;
        $challenge->loadMissing('games');

        if ($challenge->games->count() === 1) {
            $game = $challenge->games->first();

            return $this->boards->round($round, $game)->rows->map(fn (BoardRow $row) => [
                $row->rank, $row->player, (int) $row->points, $this->format($game, $row->value), $row->value,
            ]);
        }

        return $this->boards->roundTotals($round)->map(fn (StandingRow $row) => [
            $row->rank, $row->player, $row->points, null, null,
        ]);
    }

    /** @param  array<string, mixed>  $figures */
    private function write(GameChallenge $challenge, int $sequence, WinnerLine $line, array $figures, User $by, DateTimeInterface $now): GameWinner
    {
        return GameWinner::query()->create([
            'game_challenge_id' => $challenge->getKey(),
            'round_sequence' => $sequence,
            'game_player_id' => $line->player->getKey(),
            'place' => $line->place,
            'prize_label' => mb_substr($line->prize, 0, 120),
            'display_name' => $line->player->needsName() ? PublicBoard::NAMELESS : $line->player->display_name,
            'figures' => $figures,
            'is_shown' => $line->isShown(),
            'confirmed_at' => $now,
            'confirmed_by' => $by->getKey(),
        ]);
    }

    private function mustBeUnclaimed(GameChallenge $challenge, int $sequence, string $what): void
    {
        $claimed = GameWinner::query()
            ->where('game_challenge_id', $challenge->getKey())
            ->where('round_sequence', $sequence)
            ->whereNotNull('claimed_at')
            ->count();

        if ($claimed > 0) {
            throw new WinnerRefused(sprintf(
                'A prize for %s has already been handed over (%d of them), so its winners cannot be withdrawn. The record of who was given what has to stay.',
                $what,
                $claimed,
            ));
        }
    }

    private function lockRound(GameRound $round): GameRound
    {
        $locked = GameRound::query()->whereKey($round->getKey())->lockForUpdate()->firstOrFail();
        $locked->setRelation('challenge', GameChallenge::query()->findOrFail($locked->game_challenge_id));

        return $locked;
    }

    private function lockChallenge(GameChallenge $challenge): GameChallenge
    {
        return GameChallenge::query()->whereKey($challenge->getKey())->lockForUpdate()->firstOrFail();
    }

    /**
     * In a transaction, with the unique index on (challenge, standing, place) as
     * the second net: if two confirmations get past the lock together, the
     * second fails to write and says the winners are already confirmed.
     */
    private function guarded(callable $work): mixed
    {
        try {
            return DB::transaction($work);
        } catch (UniqueConstraintViolationException) {
            throw new WinnerRefused('These winners have just been confirmed by somebody else.');
        }
    }

    private function format(Game $game, int $value): string
    {
        return GameRegistry::has($game->slug)
            ? GameRegistry::for($game)->formatResult($value)
            : (string) $value;
    }
}
