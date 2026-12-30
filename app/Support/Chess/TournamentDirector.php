<?php

namespace App\Support\Chess;

use App\Models\ChessMatch;
use App\Models\ChessPairing;
use App\Models\ChessTournament;
use App\Models\ChessTournamentPlayer;
use App\Models\GamePlayer;

/**
 * Runs a chess tournament: who plays whom, what a result leads to, and who won.
 *
 * THE LEAGUE is paired round by round (the Swiss way): each round a player
 * meets somebody on about the same points whom they have not met before. A win
 * is a point and a draw is half. With an odd number of players, the lowest
 * placed player who has not yet sat out sits out and is given the point.
 *
 * THE BRACKET is double elimination. The top places start in Upper, and lose
 * once and drop to Lower; the next places start in Lower, and lose once and
 * are out. Every bracket pairing is laid out when the bracket is built, each
 * seat saying where its player comes from ("the winner of Upper Semi 1"), and
 * resolve() fills the seats in as results arrive. A drawn bracket game is
 * played again, colours changed, on a shorter clock.
 *
 * Nothing here needs staff once a tournament has started: a result arriving
 * (gameOver) settles its pairing, and settling the last pairing of a round
 * makes the next round. Staff step in only for a player who does not turn up
 * (walkover).
 */
class TournamentDirector
{
    private const BRACKET_STAGES = ['upper', 'lower', 'final'];

    /* ---------------------------------------------------------------------
     | Before it starts
     * ------------------------------------------------------------------ */

    /** @return string|null why not, or null when the player is in */
    public function join(ChessTournament $tournament, GamePlayer $player): ?string
    {
        if ($tournament->status !== ChessTournament::REGISTRATION) {
            return 'This tournament is not taking players now.';
        }

        if ($tournament->entries()->where('game_player_id', $player->getKey())->exists()) {
            return null;
        }

        if ($tournament->entries()->count() >= $tournament->max_players) {
            return 'This tournament is full.';
        }

        ChessTournamentPlayer::create(['chess_tournament_id' => $tournament->getKey(), 'game_player_id' => $player->getKey()]);

        return null;
    }

    public function leave(ChessTournament $tournament, GamePlayer $player): bool
    {
        if ($tournament->status !== ChessTournament::REGISTRATION) {
            return false;
        }

        return $tournament->entries()->where('game_player_id', $player->getKey())->delete() > 0;
    }

    /** @return string|null why not, or null when it has started */
    public function start(ChessTournament $tournament): ?string
    {
        if ($tournament->status !== ChessTournament::REGISTRATION) {
            return 'Only a tournament that is open for players can be started.';
        }

        $count = $tournament->entries()->count();

        if ($count < 2) {
            return 'A tournament needs at least two players.';
        }

        $tournament->started_at = now();

        if ($tournament->hasLeague()) {
            // Never more rounds than there are different opponents to meet.
            $tournament->league_rounds = max(1, min($tournament->league_rounds, $count % 2 === 0 ? $count - 1 : $count));
            $tournament->status = ChessTournament::LEAGUE;
            $tournament->save();
            $this->createRound($tournament, 1);
        } else {
            // No league to seed from: drawn, the same way every time it is asked.
            $ids = $tournament->entries()->pluck('game_player_id')
                ->sortBy(fn ($id) => crc32($tournament->getKey() . ':' . $id))->values()->all();

            $this->buildBracket($tournament, $ids);
        }

        return null;
    }

    /* ---------------------------------------------------------------------
     | The league
     * ------------------------------------------------------------------ */

    /**
     * The league table, best first.
     *
     * Level on points: whoever did better in the games among those level, then
     * whoever used less time on their clock.
     *
     * @return array<int, array<string, mixed>>
     */
    public function standings(ChessTournament $tournament): array
    {
        $rows = [];

        foreach ($tournament->entries()->with('player')->orderBy('id')->get() as $entry) {
            $rows[(int) $entry->game_player_id] = [
                'id' => (int) $entry->game_player_id, 'entry' => $entry, 'player' => $entry->player,
                'played' => 0, 'won' => 0, 'drawn' => 0, 'lost' => 0, 'points2' => 0, 'used_ms' => 0,
                'whites' => 0, 'bye' => false, 'opponents' => [], 'beat' => [], 'drew' => [],
            ];
        }

        foreach ($tournament->pairings()->where('stage', 'league')->get() as $game) {
            $white = (int) $game->{$game->white . '_id'};

            if ($game->a_id && $game->b_id && isset($rows[$white])) {
                $rows[$white]['whites']++;
            }

            if ($game->status !== ChessPairing::DONE) {
                continue;
            }

            foreach (['a' => 'b', 'b' => 'a'] as $seat => $other) {
                $id = (int) $game->{$seat . '_id'};

                if (! isset($rows[$id])) {
                    continue;
                }

                $against = (int) $game->{$other . '_id'};

                $rows[$id]['played']++;
                $rows[$id]['used_ms'] += (int) $game->{$seat . '_used_ms'};

                if ($game->{$other . '_bye'}) {
                    $rows[$id]['bye'] = true;
                } elseif ($against) {
                    $rows[$id]['opponents'][] = $against;
                }

                if ($game->result === $seat) {
                    $rows[$id]['won']++;
                    $rows[$id]['points2'] += 2;
                    $rows[$id]['beat'][] = $against;
                } elseif ($game->result === 'draw') {
                    $rows[$id]['drawn']++;
                    $rows[$id]['points2']++;
                    $rows[$id]['drew'][] = $against;
                } else {
                    $rows[$id]['lost']++;
                }
            }
        }

        // Among the players level on points, what each took off the others.
        $level = [];

        foreach ($rows as $row) {
            $level[$row['points2']][] = $row['id'];
        }

        foreach ($rows as $id => $row) {
            $group = $level[$row['points2']];

            $rows[$id]['between'] = 2 * count(array_intersect($row['beat'], $group)) + count(array_intersect($row['drew'], $group));
        }

        $rows = array_values($rows);

        usort($rows, fn (array $x, array $y) => [$y['points2'], $y['between'], $x['used_ms'], $x['entry']->id]
            <=> [$x['points2'], $x['between'], $y['used_ms'], $y['entry']->id]);

        foreach ($rows as $index => $row) {
            $rows[$index]['rank'] = $index + 1;
            $rows[$index]['points'] = self::pointsText($row['points2']);
        }

        return $rows;
    }

    /** 3 → "1½", 4 → "2". */
    public static function pointsText(int $points2): string
    {
        $whole = intdiv($points2, 2);

        return $points2 % 2 === 0 ? (string) $whole : ($whole > 0 ? $whole . '½' : '½');
    }

    private function createRound(ChessTournament $tournament, int $number): void
    {
        $rows = $this->standings($tournament);
        $byId = array_column($rows, null, 'id');

        // The first round has no table to pair from, so it is drawn.
        $ids = $number === 1
            ? collect($rows)->pluck('id')->sortBy(fn ($id) => crc32($tournament->getKey() . ':' . $id))->values()->all()
            : array_column($rows, 'id');

        $slot = 0;

        if (count($ids) % 2 === 1) {
            // The lowest placed player who has not sat out yet sits out, with the point.
            $out = collect(array_reverse($ids))->first(fn ($id) => ! $byId[$id]['bye']) ?? end($ids);
            $ids = array_values(array_diff($ids, [$out]));

            ChessPairing::create([
                'chess_tournament_id' => $tournament->getKey(), 'stage' => 'league', 'round' => $number, 'slot' => 0,
                'key' => "R{$number}.0", 'label' => "Round {$number} · sits out", 'a_id' => $out, 'b_bye' => true,
                'status' => ChessPairing::DONE, 'result' => 'a', 'winner_id' => $out, 'walkover' => true,
            ]);
        }

        $met = array_map(fn (array $row) => $row['opponents'], $byId);
        $budget = 20000;
        $pairs = $this->pairUp($ids, $met, $budget) ?? array_chunk($ids, 2);

        foreach ($pairs as [$one, $two]) {
            $slot++;

            // Whoever has had White less often has it now.
            $white = $byId[$one]['whites'] <= $byId[$two]['whites'] ? 'a' : 'b';

            if ($byId[$one]['whites'] === $byId[$two]['whites']) {
                $white = crc32("{$tournament->getKey()}:{$number}:{$one}:{$two}") % 2 === 0 ? 'a' : 'b';
            }

            ChessPairing::create([
                'chess_tournament_id' => $tournament->getKey(), 'stage' => 'league', 'round' => $number, 'slot' => $slot,
                'key' => "R{$number}.{$slot}", 'label' => "Round {$number} · Board {$slot}",
                'a_id' => $one, 'b_id' => $two, 'white' => $white, 'status' => ChessPairing::READY,
            ]);
        }

        $tournament->update(['current_round' => $number]);
    }

    /**
     * Pair a list, best first, so that nobody meets somebody they have met.
     *
     * The first player takes the highest placed one they have not met; if that
     * leaves the rest with no way to pair, the next one is tried.
     *
     * @param  array<int, int>               $ids
     * @param  array<int, array<int, int>>   $met     player => the players they have met
     * @param  int                           $budget  tries left before giving up
     * @return array<int, array{0: int, 1: int}>|null
     */
    private function pairUp(array $ids, array $met, int &$budget): ?array
    {
        if ($ids === []) {
            return [];
        }

        $first = array_shift($ids);

        foreach ($ids as $other) {
            if (--$budget < 0) {
                return null;
            }

            if (in_array($other, $met[$first] ?? [], true)) {
                continue;
            }

            $rest = $this->pairUp(array_values(array_diff($ids, [$other])), $met, $budget);

            if ($rest !== null) {
                return [[$first, $other], ...$rest];
            }
        }

        return null;
    }

    /* ---------------------------------------------------------------------
     | The bracket
     * ------------------------------------------------------------------ */

    /**
     * Lay out every pairing of the bracket.
     *
     * @param  array<int, int>  $ids  the players, best first
     */
    private function buildBracket(ChessTournament $tournament, array $ids): void
    {
        $count = count($ids);

        if ($tournament->format === 'league_bracket') {
            // As many as were asked for, or as many as there are.
            $upper = 2;

            while ($upper * 2 <= min($tournament->upper_size, $count)) {
                $upper *= 2;
            }

            $lower = $tournament->lower_size > 0 && $count >= $upper * 2 ? $upper : 0;
        } else {
            // Everybody starts in Upper. Seats nobody fills are byes.
            $upper = 2;

            while ($upper < $count) {
                $upper *= 2;
            }

            $lower = 0;
        }

        foreach (array_slice($ids, 0, $upper + $lower) as $index => $id) {
            $tournament->entries()->where('game_player_id', $id)->update(['seed' => $index + 1]);
        }

        $rows = [];
        $add = function (string $stage, int $round, int $slot, string $label, string $a, string $b) use (&$rows, $tournament): string {
            $key = match ($stage) {
                'upper' => "U{$round}.{$slot}",
                'lower' => "L{$round}.{$slot}",
                default => 'GF',
            };

            $rows[] = [
                'chess_tournament_id' => $tournament->getKey(), 'stage' => $stage, 'round' => $round, 'slot' => $slot,
                'key' => $key, 'label' => $label, 'a_from' => $a, 'b_from' => $b,
                'white' => crc32($tournament->getKey() . ':' . $key) % 2 === 0 ? 'a' : 'b',
            ];

            return $key;
        };

        if ($upper === 2 && $lower === 0) {
            // Two players: one game decides it.
            $add('final', 1, 1, 'Final', 'S:1', 'S:2');
        } else {
            $rounds = (int) log($upper, 2);

            // 1 v 4 and 2 v 3; with eight, 1 v 8, 4 v 5, 2 v 7 and 3 v 6: the
            // best two can only meet in the Upper Final.
            $order = [1];

            while (count($order) < $upper) {
                $size = count($order) * 2;
                $order = array_merge(...array_map(fn (int $seed) => [$seed, $size + 1 - $seed], $order));
            }

            $upperLabel = fn (int $round, int $slot): string => match (true) {
                $round === $rounds => 'Upper Final',
                $round === $rounds - 1 => "Upper Semi {$slot}",
                default => "Upper Round {$round} · Game {$slot}",
            };

            for ($slot = 1; $slot <= $upper / 2; $slot++) {
                $add('upper', 1, $slot, $upperLabel(1, $slot), 'S:' . $order[2 * $slot - 2], 'S:' . $order[2 * $slot - 1]);
            }

            for ($round = 2; $round <= $rounds; $round++) {
                for ($slot = 1; $slot <= $upper / 2 ** $round; $slot++) {
                    $add('upper', $round, $slot, $upperLabel($round, $slot), 'W:U' . ($round - 1) . '.' . (2 * $slot - 1), 'W:U' . ($round - 1) . '.' . (2 * $slot));
                }
            }

            // Lower. `alive` is who is still in it, as the seats they come from.
            $lowerRound = 1;
            $lowerRows = [];
            $alive = [];

            if ($lower > 0) {
                // Those who start in Lower meet each other first: 5 v 8 and 6 v 7.
                for ($slot = 1; $slot <= $lower / 2; $slot++) {
                    $lowerRows[] = [1, $slot, 'S:' . ($upper + $slot), 'S:' . ($upper + $lower + 1 - $slot)];
                    $alive[] = "W:L1.{$slot}";
                }

                $from = 1;
            } else {
                // Nobody starts in Lower: it begins with the losers of Upper's first round.
                for ($slot = 1; $slot <= $upper / 4; $slot++) {
                    $lowerRows[] = [1, $slot, 'L:U1.' . (2 * $slot - 1), 'L:U1.' . (2 * $slot)];
                    $alive[] = "W:L1.{$slot}";
                }

                $from = 2;
            }

            for ($round = $from; $round <= $rounds; $round++) {
                // Those still alive meet the players just dropped from Upper,
                // taken in the opposite order so two who have just played do
                // not meet again at once.
                $dropped = [];

                for ($slot = $upper / 2 ** $round; $slot >= 1; $slot--) {
                    $dropped[] = "L:U{$round}.{$slot}";
                }

                $lowerRound++;
                $next = [];

                foreach ($alive as $index => $seat) {
                    $lowerRows[] = [$lowerRound, $index + 1, $seat, $dropped[$index]];
                    $next[] = "W:L{$lowerRound}." . ($index + 1);
                }

                $alive = $next;

                if (count($alive) > 1) {
                    // And then each other, to halve them.
                    $lowerRound++;
                    $next = [];

                    foreach (array_chunk($alive, 2) as $index => [$one, $two]) {
                        $lowerRows[] = [$lowerRound, $index + 1, $one, $two];
                        $next[] = "W:L{$lowerRound}." . ($index + 1);
                    }

                    $alive = $next;
                }
            }

            $perRound = array_count_values(array_column($lowerRows, 0));

            foreach ($lowerRows as [$round, $slot, $a, $b]) {
                $label = $round === $lowerRound ? 'Lower Final' : "Lower Round {$round}" . ($perRound[$round] > 1 ? " · Game {$slot}" : '');

                $add('lower', $round, $slot, $label, $a, $b);
            }

            $add('final', 1, 1, 'Grand Final', "W:U{$rounds}.1", "W:L{$lowerRound}.1");
        }

        foreach ($rows as $row) {
            ChessPairing::create($row);
        }

        $tournament->update(['status' => ChessTournament::BRACKET]);

        $this->resolve($tournament);
        $this->advance($tournament);
    }

    /**
     * Fill in every bracket seat that can now be filled.
     *
     * A seat that turns out to be a bye sends the other player straight
     * through, and that may fill a seat further on, so this goes round until
     * nothing changes.
     */
    public function resolve(ChessTournament $tournament): void
    {
        $pairings = $tournament->pairings()->whereIn('stage', self::BRACKET_STAGES)->orderBy('id')->get()->keyBy('key');
        $seeds = $tournament->entries()->whereNotNull('seed')->pluck('game_player_id', 'seed');

        do {
            $changed = false;

            foreach ($pairings as $pairing) {
                if ($pairing->status !== ChessPairing::PENDING) {
                    continue;
                }

                foreach (['a', 'b'] as $seat) {
                    if ($pairing->{$seat . '_id'} !== null || $pairing->{$seat . '_bye'}) {
                        continue;
                    }

                    [$kind, $ref] = explode(':', (string) $pairing->{$seat . '_from'}, 2) + [1 => ''];

                    if ($kind === 'S') {
                        $player = $seeds[(int) $ref] ?? null;
                    } else {
                        $source = $pairings[$ref] ?? null;

                        if ($source === null || $source->status !== ChessPairing::DONE) {
                            continue;
                        }

                        $player = $kind === 'W' ? $source->winner_id : $source->loser_id;
                    }

                    $pairing->{$seat . '_id'} = $player;
                    $pairing->{$seat . '_bye'} = $player === null;
                    $changed = true;
                }

                $known = fn (string $seat): bool => $pairing->{$seat . '_id'} !== null || $pairing->{$seat . '_bye'};

                if ($known('a') && $known('b')) {
                    if ($pairing->a_id !== null && $pairing->b_id !== null) {
                        $pairing->status = ChessPairing::READY;
                    } else {
                        // Nobody to play: whoever is there goes through.
                        $pairing->fill([
                            'status' => ChessPairing::DONE,
                            'winner_id' => $pairing->a_id ?? $pairing->b_id,
                            'result' => $pairing->a_id !== null ? 'a' : ($pairing->b_id !== null ? 'b' : null),
                            'walkover' => true,
                        ]);
                    }

                    $changed = true;
                }

                if ($pairing->isDirty()) {
                    $pairing->save();
                }
            }
        } while ($changed);
    }

    /* ---------------------------------------------------------------------
     | Playing a pairing
     * ------------------------------------------------------------------ */

    /**
     * A player says they are ready. When both have, the game begins and the
     * clocks start.
     *
     * @return string|null why not, or null when it was taken
     */
    public function ready(ChessPairing $pairing, GamePlayer $player): ?string
    {
        $seat = $pairing->seatOf($player);

        if ($seat === null) {
            return 'This is not your game.';
        }

        if ($pairing->status !== ChessPairing::READY) {
            return $pairing->status === ChessPairing::PLAYING ? null : 'This game cannot be started now.';
        }

        $pairing->{$seat . '_ready_at'} ??= now();
        $pairing->save();

        if ($pairing->isReady('a') && $pairing->isReady('b')) {
            $this->begin($pairing);
        }

        return null;
    }

    private function begin(ChessPairing $pairing): ChessMatch
    {
        $tournament = $pairing->tournament;
        $white = (int) $pairing->{$pairing->white . '_id'};
        $black = (int) $pairing->{($pairing->white === 'a' ? 'b' : 'a') . '_id'};
        $entries = $tournament->entries()->whereIn('game_player_id', [$white, $black])->get()->keyBy('game_player_id');

        // A bracket game being played again after a draw is on the shorter clock.
        $minutes = $pairing->games_played > 0 && $pairing->stage !== 'league' ? $tournament->replay_minutes : $tournament->minutes;

        $match = ChessMatch::create([
            'code' => ChessMatch::newCode(),
            'host_id' => $pairing->a_id,
            'guest_id' => $pairing->b_id,
            'chess_pairing_id' => $pairing->getKey(),
            'white_id' => $white,
            'minutes' => $minutes,
            'increment' => $tournament->increment,
            'access' => ChessMatch::INVITED,
            'light' => $tournament->lightFor($entries[$white]->light ?? null),
            'dark' => $tournament->darkFor($entries[$black]->dark ?? null),
            'status' => ChessMatch::PLAYING,
            'moves' => [],
            'white_ms' => $minutes * 60000,
            'black_ms' => $minutes * 60000,
            'turn_started_ms' => (int) now()->getTimestampMs(),
            'started_at' => now(),
        ]);

        $pairing->update(['status' => ChessPairing::PLAYING]);

        return $match;
    }

    /** A tournament game has ended. Called by ChessMatch::finish(). */
    public function gameOver(ChessMatch $match): void
    {
        $pairing = $match->pairing;

        if ($pairing === null || $pairing->status === ChessPairing::DONE) {
            return;
        }

        $whiteSeat = (int) $match->white_id === (int) $pairing->a_id ? 'a' : 'b';
        $blackSeat = $whiteSeat === 'a' ? 'b' : 'a';
        $start = $match->minutes * 60000;

        $pairing->{$whiteSeat . '_used_ms'} += max(0, $start - (int) $match->white_ms);
        $pairing->{$blackSeat . '_used_ms'} += max(0, $start - (int) $match->black_ms);
        $pairing->games_played++;

        $result = match ($match->result) {
            'white' => $whiteSeat,
            'black' => $blackSeat,
            default => 'draw',
        };

        if ($result === 'draw' && $pairing->stage !== 'league') {
            // Somebody has to go through: played again, colours changed.
            $pairing->fill(['white' => $blackSeat, 'a_ready_at' => null, 'b_ready_at' => null, 'status' => ChessPairing::READY])->save();

            return;
        }

        $this->settle($pairing, $result, false);
    }

    /**
     * Staff give a pairing to one of its players: the other did not turn up, or
     * left.
     *
     * @return string|null why not, or null when it was done
     */
    public function walkover(ChessPairing $pairing, string $seat): ?string
    {
        if (! in_array($seat, ['a', 'b'], true) || $pairing->{$seat . '_id'} === null) {
            return 'Choose one of the two players.';
        }

        if (! in_array($pairing->status, [ChessPairing::READY, ChessPairing::PLAYING], true)) {
            return 'Only a game that is waiting or being played can be given to a player.';
        }

        // A game on the board is stopped where it stands. Written directly:
        // finish() would report it here again.
        $pairing->matches()->where('status', ChessMatch::PLAYING)->get()->each(function (ChessMatch $match) use ($pairing, $seat) {
            $match->update([
                'status' => ChessMatch::FINISHED,
                'result' => (int) $match->white_id === (int) $pairing->{$seat . '_id'} ? 'white' : 'black',
                'ending' => 'walkover',
                'finished_at' => now(),
                'version' => $match->version + 1,
            ]);
        });

        $this->settle($pairing, $seat, true);

        return null;
    }

    private function settle(ChessPairing $pairing, string $result, bool $walkover): void
    {
        $other = $result === 'a' ? 'b' : 'a';

        $pairing->fill([
            'status' => ChessPairing::DONE,
            'result' => $result,
            'winner_id' => $result === 'draw' ? null : $pairing->{$result . '_id'},
            'loser_id' => $result === 'draw' ? null : $pairing->{$other . '_id'},
            'walkover' => $walkover,
        ])->save();

        $tournament = $pairing->tournament;

        if ($pairing->stage !== 'league') {
            $this->resolve($tournament);
        }

        $this->advance($tournament);
    }

    /* ---------------------------------------------------------------------
     | What comes next
     * ------------------------------------------------------------------ */

    private function advance(ChessTournament $tournament): void
    {
        if ($tournament->status === ChessTournament::LEAGUE) {
            $open = $tournament->pairings()->where('stage', 'league')
                ->where('round', $tournament->current_round)->where('status', '!=', ChessPairing::DONE)->exists();

            if ($open) {
                return;
            }

            if ($tournament->current_round < $tournament->league_rounds) {
                $this->createRound($tournament, $tournament->current_round + 1);
            } elseif ($tournament->format === 'league') {
                $this->finish($tournament);
            } else {
                $this->buildBracket($tournament, array_column($this->standings($tournament), 'id'));
            }

            return;
        }

        if ($tournament->status === ChessTournament::BRACKET) {
            $final = $tournament->pairings()->where('stage', 'final')->first();

            if ($final !== null && $final->status === ChessPairing::DONE) {
                $this->finish($tournament);
            }
        }
    }

    /** Write down where everybody finished, and close the tournament. */
    private function finish(ChessTournament $tournament): void
    {
        $order = [];
        $seeds = $tournament->entries()->pluck('seed', 'game_player_id');
        $bySeed = fn ($pairings) => $pairings->pluck('loser_id')->filter()->sortBy(fn ($id) => $seeds[$id] ?? 9999)->values()->all();

        $bracket = $tournament->pairings()->whereIn('stage', self::BRACKET_STAGES)->get();
        $final = $bracket->firstWhere('stage', 'final');

        if ($final !== null) {
            // The champion, the other finalist, then everybody knocked out of
            // Lower, the latest out first.
            array_push($order, $final->winner_id, $final->loser_id);

            foreach ($bracket->where('stage', 'lower')->groupBy('round')->sortKeysDesc() as $round) {
                array_push($order, ...$bySeed($round));
            }
        }

        // Then everybody else, as the league left them (or in the order they joined).
        array_push($order, ...array_column($this->standings($tournament), 'id'));

        $place = 0;

        foreach (array_unique(array_filter($order)) as $id) {
            $tournament->entries()->where('game_player_id', $id)->update(['place' => ++$place]);
        }

        $tournament->update(['status' => ChessTournament::FINISHED, 'finished_at' => now()]);
    }

    /* ---------------------------------------------------------------------
     | Reading
     * ------------------------------------------------------------------ */

    /**
     * The games being played right now, for the list of live games.
     *
     * @return \Illuminate\Database\Eloquent\Collection<int, ChessMatch>
     */
    public function live(ChessTournament $tournament)
    {
        return ChessMatch::query()
            ->with(['host', 'guest', 'pairing'])
            ->where('status', ChessMatch::PLAYING)
            ->whereIn('chess_pairing_id', $tournament->pairings()->select('id'))
            ->orderBy('id')
            ->get();
    }

    /** The pairing a player has to play next, or is playing: the one not done. */
    public function nextFor(ChessTournament $tournament, GamePlayer $player): ?ChessPairing
    {
        return $tournament->pairings()
            ->with(['a', 'b', 'matches'])
            ->whereIn('status', [ChessPairing::READY, ChessPairing::PLAYING])
            ->where(fn ($either) => $either->where('a_id', $player->getKey())->orWhere('b_id', $player->getKey()))
            ->orderBy('id')
            ->first();
    }
}
