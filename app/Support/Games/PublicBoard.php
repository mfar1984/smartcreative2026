<?php

namespace App\Support\Games;

use App\Games\GameRegistry;
use App\Models\Game;
use App\Models\GameChallenge;
use App\Models\GamePlayer;
use App\Models\GameRound;
use App\Models\GameWinner;
use App\Support\LocalTime;
use Carbon\CarbonImmutable;
use DateTimeInterface;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;

/**
 * One challenge as the public is shown it: where the clock stands, the board of
 * the round on show, the totals, and the last round's top places.
 *
 * The challenge page, the big screen and the feed they both ask again every few
 * seconds all draw THIS, so the three can never disagree about a place or a
 * word.
 *
 * WHAT MAY BE IN IT. A player appears by display name and by nothing else. No
 * e-mail address, no IP address, no player id: nothing a stranger could use to
 * tell two visits by the same person apart, beyond the name that person chose to
 * be seen by. Nothing that is true of one visitor only is in it either, which is
 * what lets one answer be handed to everybody for a few seconds.
 *
 * WHO IS LEFT OFF. A player staff have hidden, and a banned one. Hidden players
 * keep their place and their points (hiding is about what is shown, not about
 * who competed), so a board with one hidden reads 1, 3, 4. The numbers are the
 * real places. Closing the gap would show somebody as second with third place's
 * points, and would name a different winner here than the one staff see.
 *
 * Reads only. The one thing it sets off is the settling of a round that is due,
 * and only on the feed's path, where a screen left alone at a booth is very
 * often the only thing looking when a round ends.
 */
class PublicBoard
{
    /** How long one built answer is handed out to everybody who asks. */
    public const CACHE_SECONDS = 5;

    /** The most lines of any one board that are sent. A page shows fewer if it likes. */
    public const ROWS = 50;

    /** How many top places are shown for a round that carries no round prizes. */
    private const PLACES_WITHOUT_PRIZES = 3;

    /** What somebody with no name left is called in public. Never "Player 12": that is their id. */
    public const NAMELESS = 'Anonymous';

    public function __construct(
        private readonly Leaderboard $boards,
        private readonly RoundSettler $settler,
        private readonly WinnerBook $winners,
    ) {
    }

    /**
     * The answer for the feed: built at most once every few seconds for each
     * challenge, however many screens ask.
     *
     * Null for an address that is not a challenge the public may see.
     *
     * Looked up by slug inside the miss, so that a hit costs one cache read and
     * not a query for the challenge as well.
     *
     * @return array<string, mixed>|null
     */
    public function cached(string $slug, DateTimeInterface $now): ?array
    {
        $key = 'games.board.' . $slug;
        $held = Cache::get($key);

        if (is_array($held)) {
            return $held;
        }

        $challenge = GameChallenge::query()->where('slug', $slug)->first();

        if ($challenge === null || ! $challenge->isPublic()) {
            return null;
        }

        // A round that ended a minute ago is ranked here if nothing else has
        // looked since. Usually there is nothing due and this is one query.
        $this->settler->settleDueQuietly($challenge, $now);

        $built = $this->of($challenge, $now);

        Cache::put($key, $built, self::CACHE_SECONDS);

        return $built;
    }

    /**
     * The answer, built now.
     *
     * @return array<string, mixed>
     */
    public function of(GameChallenge $challenge, DateTimeInterface $now): array
    {
        $now = CarbonImmutable::instance($now);

        $challenge->loadMissing('games');

        $moment = $challenge->isRunning() ? RoundClock::at($challenge, $now) : null;
        $rounds = $challenge->rounds()->get();
        $settled = $rounds->filter(fn (GameRound $round) => $round->isSettled())->values();
        $onShow = $this->roundOnShow($challenge, $moment, $rounds, $settled);

        return [
            // Changes when the page around the boards has gone out of date: a
            // new round, a pause, the end. The page offers a refresh when it does.
            'key' => implode(':', [$challenge->status, $moment?->phase ?? 'none', $moment?->sequence ?? 0]),
            'poll_seconds' => GameSettings::boardPollSeconds(),
            'challenge' => ['name' => $challenge->name, 'status' => $challenge->status],
            'headline' => $this->headline($challenge, $moment),
            'countdown' => $this->countdown($moment),
            'round' => $onShow === null ? null : $this->round($challenge, $onShow, $moment),
            'cumulative' => $this->cumulative($challenge, $moment, $rounds->count(), $settled->count()),
            'last_round' => $settled->isEmpty() ? null : $this->places($challenge, $settled->last()),
        ];
    }

    /** The server's clock, as the feed and the pages hand it to a browser. */
    public static function milliseconds(DateTimeInterface $moment): int
    {
        return (int) CarbonImmutable::instance($moment)->getPreciseTimestamp(3);
    }

    /* ---------------------------------------------------------------------
     | Where the clock stands
     * ------------------------------------------------------------------ */

    /**
     * The few words at the top: what is happening, in a sentence.
     *
     * Written here and not in a template, because the page prints them once and
     * the feed then replaces them, and two copies of a sentence drift apart.
     *
     * @return array{tone: string, kicker: string, title: string, detail: string}
     */
    public function headline(GameChallenge $challenge, ?RoundMoment $moment): array
    {
        $clock = fn (?DateTimeInterface $at) => LocalTime::format($at, LocalTime::timeFormat());

        if ($challenge->isClosed()) {
            return [
                'tone' => 'gray',
                'kicker' => 'Finished',
                'title' => 'This challenge is over',
                'detail' => sprintf('It closed on %s.', LocalTime::format($challenge->closed_at)),
            ];
        }

        if ($moment?->isLive()) {
            return [
                'tone' => $challenge->isPaused() ? 'blue' : 'green',
                'kicker' => $challenge->isPaused() ? 'Paused' : 'On now',
                'title' => sprintf('Round %d of %d, until %s', $moment->sequence, $moment->rounds, $clock($moment->roundEndsAt)),
                'detail' => match (true) {
                    $challenge->isPaused() => 'The staff have paused new runs for the moment. The round clock is still running.',
                    $moment->entriesOpen => sprintf('New runs can start until %s.', $clock($moment->entriesCloseAt)),
                    $moment->nextRoundAt !== null => sprintf('This round is taking no new runs. The next one starts at %s.', $clock($moment->nextRoundAt)),
                    default => 'The last round is taking no new runs.',
                },
            ];
        }

        if ($moment?->isBefore()) {
            return [
                'tone' => 'amber',
                'kicker' => 'Starting soon',
                'title' => sprintf('Round 1 starts on %s', LocalTime::format($moment->nextRoundAt)),
                'detail' => 'You can join now and be ready when it does.',
            ];
        }

        return [
            'tone' => 'gray',
            'kicker' => 'Rounds finished',
            'title' => 'The last round has ended',
            'detail' => 'The results are being checked.',
        ];
    }

    /**
     * What is being counted down to, as an instant on the server's clock.
     *
     * An instant and not a number of seconds: every browser works the time left
     * out for itself, against the server's clock, so an answer that is a few
     * seconds old still counts down to the right moment.
     *
     * @return array{to: int, label: string}|null
     */
    private function countdown(?RoundMoment $moment): ?array
    {
        if ($moment?->isLive()) {
            return [
                'to' => self::milliseconds($moment->roundEndsAt),
                'label' => sprintf('left in round %d', $moment->sequence),
            ];
        }

        if ($moment?->isBefore() && $moment->nextRoundAt !== null) {
            return [
                'to' => self::milliseconds($moment->nextRoundAt),
                'label' => 'until round 1 starts',
            ];
        }

        return null;
    }

    /* ---------------------------------------------------------------------
     | The round on show
     * ------------------------------------------------------------------ */

    /**
     * Which round's board is shown.
     *
     * The one being played. Once the window is over, the last one, first while
     * it is being checked and then as it was settled. For a challenge that is
     * closed, the last round that was settled: one staff closed early may have
     * later rounds that were never played.
     *
     * @param  Collection<int, GameRound>  $rounds
     * @param  Collection<int, GameRound>  $settled
     */
    private function roundOnShow(GameChallenge $challenge, ?RoundMoment $moment, Collection $rounds, Collection $settled): ?GameRound
    {
        if ($moment?->isLive()) {
            return $rounds->firstWhere('sequence', $moment->sequence);
        }

        if ($moment?->isAfter()) {
            return $rounds->last();
        }

        return $challenge->isClosed() ? $settled->last() : null;
    }

    /** @return array<string, mixed> */
    private function round(GameChallenge $challenge, GameRound $round, ?RoundMoment $moment): array
    {
        $state = match (true) {
            $round->isSettled() => 'settled',
            $moment?->isLive() && $moment->sequence === $round->sequence => 'live',
            default => 'checking',
        };

        return [
            'sequence' => $round->sequence,
            'state' => $state,
            'title' => sprintf('Round %d', $round->sequence),
            'badge' => ['settled' => 'Final', 'live' => 'Live', 'checking' => 'Being checked'][$state],
            'note' => [
                'settled' => 'These places are final, and the points for them are in the standings.',
                'live' => 'Places move as runs come in. Points are awarded when the round ends.',
                'checking' => 'The round is over and its results are being checked.',
            ][$state],
            'games' => $challenge->games->map(fn (Game $game) => $this->game($round, $game))->values()->all(),
        ];
    }

    /** @return array<string, mixed> */
    private function game(GameRound $round, Game $game): array
    {
        $rows = $this->boards->round($round, $game)->rows
            ->filter(fn (BoardRow $row) => $this->shows($row->player))
            ->values();

        return [
            'name' => $game->name,
            'result_label' => $game->result_kind === Game::SCORE_DESC ? 'Score' : 'Time',
            'total' => $rows->count(),
            'rows' => $rows->take(self::ROWS)->map(fn (BoardRow $row) => [
                'rank' => $row->rank,
                'name' => $this->name($row->player),
                'result' => $this->format($game, $row->value),
                'points' => $row->points,
            ])->all(),
        ];
    }

    /* ---------------------------------------------------------------------
     | The totals
     * ------------------------------------------------------------------ */

    /** @return array<string, mixed> */
    private function cumulative(GameChallenge $challenge, ?RoundMoment $moment, int $rounds, int $settled): array
    {
        $rows = $settled === 0
            ? collect()
            : $this->boards->cumulative($challenge)->filter(fn (StandingRow $row) => $this->shows($row->player))->values();

        $note = match (true) {
            $settled === 0 => 'Points appear here when the first round is over.',
            $challenge->isClosed() => sprintf('Final standings, from %d %s.', $settled, $settled === 1 ? 'round' : 'rounds'),
            default => sprintf('%d of %d %s counted.', $settled, $rounds, $rounds === 1 ? 'round' : 'rounds'),
        };

        // Said in so many words, because a player who has just set a time looks
        // for their points here and they are not here yet.
        if ($settled > 0 && $moment?->isLive()) {
            $note .= sprintf(' Round %d is being played and is not included yet.', $moment->sequence);
        }

        return [
            'settled' => $settled,
            'rounds' => $rounds,
            'note' => $note,
            'total' => $rows->count(),
            'rows' => $rows->take(self::ROWS)->map(fn (StandingRow $row) => [
                'rank' => $row->rank,
                'name' => $this->name($row->player),
                'points' => $row->points,
                'won' => $row->roundsWon,
            ])->all(),
        ];
    }

    /* ---------------------------------------------------------------------
     | The last round's top places
     * ------------------------------------------------------------------ */

    /**
     * Who finished at the top of the round that was settled last.
     *
     * Until staff confirm, WinnerBook works them out from the round's results
     * each time, so they are right the moment a round is settled and move if a
     * result is struck out. They are PROVISIONAL, and said to be: a prize is not
     * promised by a board. Once confirmed, the frozen record is shown instead.
     *
     * A round with no prizes shows its top three, which are places, not winners.
     *
     * @return array<string, mixed>|null  null when nobody who may be shown is in them
     */
    private function places(GameChallenge $challenge, GameRound $round): ?array
    {
        $prizes = $challenge->hasRoundPrizes();
        $confirmed = $round->winnersConfirmed();
        $round->setRelation('challenge', $challenge);

        $places = match (true) {
            // The record, as it was confirmed: the names are the copies.
            $prizes && $confirmed => $this->winners->confirmed($challenge, $round->sequence)
                ->filter(fn (GameWinner $winner) => $winner->is_shown)
                ->map(fn (GameWinner $winner) => [
                    'place' => $winner->place,
                    'label' => self::ordinal($winner->place),
                    'name' => $winner->display_name,
                    'result' => $winner->figure('result'),
                    'points' => $winner->figure('points'),
                    'prize' => $winner->prize_label !== '' ? $winner->prize_label : null,
                ]),

            // As it would be confirmed now, the one-prize rule included.
            $prizes => $this->winners->provisional($round)
                ->filter(fn (WinnerLine $line) => ! $line->isPassedOver() && $this->shows($line->player))
                ->map(fn (WinnerLine $line) => [
                    'place' => $line->place,
                    'label' => self::ordinal($line->place),
                    'name' => $this->name($line->player),
                    'result' => $line->result,
                    'points' => $line->points,
                    'prize' => $line->prize !== '' ? $line->prize : null,
                ]),

            default => $this->topPlaces($challenge, $round),
        };

        $places = $places->values()->all();

        if ($places === []) {
            return null;
        }

        return [
            'sequence' => $round->sequence,
            'title' => sprintf($prizes ? 'Round %d winners' : 'Round %d top places', $round->sequence),
            'provisional' => ! $confirmed,
            'note' => $confirmed
                ? 'Confirmed by the organisers.'
                : 'Provisional until the organisers have checked and confirmed them.',
            'places' => $places,
        ];
    }

    /**
     * The top three of a round that carries no prizes: places, not winners.
     *
     * With one game, the round's order is that game's board, and the result can
     * be shown beside the name. With several, a place is a sum of points.
     *
     * @return Collection<int, array<string, mixed>>
     */
    private function topPlaces(GameChallenge $challenge, GameRound $round): Collection
    {
        $game = $challenge->games->count() === 1 ? $challenge->games->first() : null;

        $lines = $game !== null
            ? $this->boards->round($round, $game)->rows->map(fn (BoardRow $row) => [
                $row->rank, $row->player, $this->format($game, $row->value), $row->points,
            ])
            : $this->boards->roundTotals($round)->map(fn (StandingRow $row) => [
                $row->rank, $row->player, null, $row->points,
            ]);

        return $lines
            ->filter(fn (array $line) => $line[0] <= self::PLACES_WITHOUT_PRIZES && $this->shows($line[1]))
            ->map(fn (array $line) => [
                'place' => $line[0],
                'label' => self::ordinal($line[0]),
                'name' => $this->name($line[1]),
                'result' => $line[2],
                'points' => $line[3],
                'prize' => null,
            ]);
    }

    /* ---------------------------------------------------------------------
     | Who, and how they are named
     * ------------------------------------------------------------------ */

    /** 1 as "1st", 22 as "22nd", 13 as "13th". */
    private static function ordinal(int $place): string
    {
        $suffix = in_array($place % 100, [11, 12, 13], true)
            ? 'th'
            : (['th', 'st', 'nd', 'rd'][$place % 10] ?? 'th');

        return $place . $suffix;
    }

    private function shows(GamePlayer $player): bool
    {
        return ! $player->is_hidden && ! $player->isBanned();
    }

    private function name(GamePlayer $player): string
    {
        return $player->needsName() ? self::NAMELESS : $player->display_name;
    }

    /** A result as a person reads it; the bare number for a game whose code is not installed. */
    private function format(Game $game, int $value): string
    {
        return GameRegistry::has($game->slug)
            ? GameRegistry::for($game)->formatResult($value)
            : (string) $value;
    }
}
