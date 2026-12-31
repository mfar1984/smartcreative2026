<?php

namespace App\Models;

use App\Games\Words\WordsRules;
use App\Support\Words\WordList;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

/**
 * One game of Smart Words between two players: in Open Play, or as a game of a
 * tournament.
 *
 * THE SERVER IS THE BOARD, as it is for chess between two players: the bag,
 * both hands and the board are kept here, every turn is checked here against
 * the rules (WordsRules) and the word list (WordList), and the clocks are kept
 * here. A page is shown the board, the scores and its own player's hand, and
 * nobody else's.
 *
 * The two seats are called host and guest. Who plays first is `first`; whose
 * turn it is now is `turn`.
 *
 * The clocks: host_ms and guest_ms are what each player had left when the
 * present turn began, and turn_started_ms is when that was. A game with
 * `minutes` 0 has no clock.
 */
class WordMatch extends Model
{
    public const WAITING = 'waiting';
    public const PLAYING = 'playing';
    public const FINISHED = 'finished';
    public const CLOSED = 'closed';

    public const ANYONE = 'anyone';
    public const FRIENDS = 'friends';
    public const INVITED = 'invited';

    /** Who may take the open seat, as the form names it. */
    public const ACCESS = [
        self::ANYONE => 'Anybody',
        self::FRIENDS => 'Friends only',
        self::INVITED => 'Invited only',
    ];

    /** Minutes each player has for a whole game. 0 is no clock. */
    public const TIMES = [5 => '5 minutes each', 10 => '10 minutes each', 15 => '15 minutes each', 20 => '20 minutes each', 30 => '30 minutes each', 0 => 'No clock'];

    public const DEFAULT_MINUTES = 10;

    /** How the board can look. The names match resources/js/games/words/view/look.js. */
    public const LOOKS = ['paper' => 'Paper', 'midnight' => 'Midnight', 'board' => 'Blackboard'];

    /** What happens to a word that is not in the list. */
    public const WRONG_WORD = [
        'keep' => 'The letters go back and the player keeps the turn',
        'lose' => 'The letters go back and the turn is lost',
    ];

    public const DEFAULT_BONUS = 40;

    /** A game nobody has joined is taken off the list after this long. */
    public const WAIT_MINUTES = 30;

    /** This many turns in a row with no word made, and the game is over. */
    public const QUIET_END = 4;

    /** As long as a game may be. */
    public const MOST_TURNS = 400;

    private const CODE_LETTERS = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';

    protected $fillable = [
        'code', 'host_id', 'guest_id', 'word_pairing_id', 'language', 'size', 'look', 'wrong_word', 'bonus', 'minutes', 'access',
        'status', 'first', 'turn', 'result', 'ending', 'host_score', 'guest_score', 'state', 'host_ms', 'guest_ms',
        'turn_started_ms', 'version', 'started_at', 'finished_at',
    ];

    protected $attributes = [
        'language' => 'ms', 'size' => 13, 'look' => 'paper', 'wrong_word' => 'keep', 'bonus' => 40, 'minutes' => 10,
        'access' => 'anyone', 'status' => 'waiting', 'host_score' => 0, 'guest_score' => 0, 'version' => 1,
    ];

    protected function casts(): array
    {
        return [
            'state' => 'array',
            'size' => 'integer',
            'minutes' => 'integer',
            'bonus' => 'integer',
            'host_score' => 'integer',
            'guest_score' => 'integer',
            'started_at' => 'datetime',
            'finished_at' => 'datetime',
        ];
    }

    public function getRouteKeyName(): string
    {
        return 'code';
    }

    /* ---------------------------------------------------------------------
     | Relations and finding
     * ------------------------------------------------------------------ */

    public function host(): BelongsTo
    {
        return $this->belongsTo(GamePlayer::class, 'host_id');
    }

    public function guest(): BelongsTo
    {
        return $this->belongsTo(GamePlayer::class, 'guest_id');
    }

    /** The tournament pairing this game belongs to. An Open Play game has none. */
    public function pairing(): BelongsTo
    {
        return $this->belongsTo(WordPairing::class, 'word_pairing_id');
    }

    public function invited(): BelongsToMany
    {
        return $this->belongsToMany(GamePlayer::class, 'word_match_invites', 'word_match_id', 'player_id')->withTimestamps();
    }

    /** Games still waiting for a second player, and not left waiting too long. */
    public function scopeOpen(Builder $query): Builder
    {
        return $query->whereNull('word_pairing_id')->where('status', self::WAITING)->where('created_at', '>=', now()->subMinutes(self::WAIT_MINUTES));
    }

    /** Open Play games a player is in that are not over. */
    public function scopeLiveFor(Builder $query, GamePlayer $player): Builder
    {
        return $query->whereNull('word_pairing_id')->whereIn('status', [self::WAITING, self::PLAYING])
            ->where(fn (Builder $either) => $either->where('host_id', $player->getKey())->orWhere('guest_id', $player->getKey()));
    }

    /** A code nobody has: seven characters, read out as "K7Q-4MXB". */
    public static function newCode(): string
    {
        do {
            $code = '';

            for ($i = 0; $i < 7; $i++) {
                $code .= self::CODE_LETTERS[random_int(0, strlen(self::CODE_LETTERS) - 1)];
            }
        } while (self::where('code', $code)->exists());

        return $code;
    }

    public function codeText(): string
    {
        return substr($this->code, 0, 3) . '-' . substr($this->code, 3);
    }

    public function timeText(): string
    {
        return $this->minutes > 0 ? sprintf('%d minutes each', $this->minutes) : 'No clock';
    }

    public function languageText(): string
    {
        return WordsRules::LANGUAGES[$this->language] ?? $this->language;
    }

    /* ---------------------------------------------------------------------
     | Who is who
     * ------------------------------------------------------------------ */

    public function has(?GamePlayer $player): bool
    {
        return $this->seatOf($player) !== null;
    }

    /** 'host', 'guest', or null for somebody who is only watching. */
    public function seatOf(?GamePlayer $player): ?string
    {
        if ($player === null) {
            return null;
        }

        return match ((int) $player->getKey()) {
            (int) $this->host_id => 'host',
            (int) $this->guest_id => 'guest',
            default => null,
        };
    }

    private static function other(string $seat): string
    {
        return $seat === 'host' ? 'guest' : 'host';
    }

    /**
     * What a player's page shows to be handed its own letters.
     *
     * The page that asks how the game stands has no session (it asks every
     * second or so), so it cannot say who it is the ordinary way. It sends
     * this instead: something only the server could have made, for this game
     * and this seat.
     */
    public function seatToken(string $seat): string
    {
        return substr(hash_hmac('sha256', 'words-seat:' . $this->code . ':' . $seat . ':' . $this->{$seat . '_id'}, (string) config('app.key')), 0, 40);
    }

    public function seatForToken(mixed $token): ?string
    {
        if (! is_string($token) || strlen($token) !== 40) {
            return null;
        }

        foreach (['host', 'guest'] as $seat) {
            if ($this->{$seat . '_id'} !== null && hash_equals($this->seatToken($seat), $token)) {
                return $seat;
            }
        }

        return null;
    }

    /** Anybody who has the code may sit down: the code is the invitation. */
    public function admits(GamePlayer $player): bool
    {
        return $this->status === self::WAITING
            && (int) $this->host_id !== (int) $player->getKey()
            && ! $this->waitedTooLong();
    }

    public function waitedTooLong(): bool
    {
        return $this->status === self::WAITING && $this->created_at->lt(now()->subMinutes(self::WAIT_MINUTES));
    }

    /**
     * Whether a waiting game is put in front of a player on their page.
     *
     * @param  array<int, int>  $friendIds
     */
    public function listedFor(GamePlayer $player, array $friendIds): bool
    {
        if ($this->invited->contains($player)) {
            return true;
        }

        return match ($this->access) {
            self::ANYONE => true,
            self::FRIENDS => in_array((int) $this->host_id, $friendIds, true),
            default => false,
        };
    }

    /* ---------------------------------------------------------------------
     | Beginning
     * ------------------------------------------------------------------ */

    /** The second player sits down and the game begins. */
    public function seat(GamePlayer $guest, int $nowMs): void
    {
        $this->guest_id = $guest->getKey();

        // Who plays first comes from the code, which neither player chose.
        $this->begin(crc32($this->code) % 2 === 0 ? 'host' : 'guest', $nowMs);
    }

    /**
     * Shuffle the bag, deal both hands and start the clocks.
     *
     * @param  string  $first  host or guest
     * @param  int|null  $seed  the bag's seed; null to draw one
     */
    public function begin(string $first, int $nowMs, ?int $seed = null): void
    {
        $bag = WordsRules::bag($this->language, $this->size, $seed ?? random_int(1, 2147483646));
        $second = self::other($first);

        $this->fill([
            'status' => self::PLAYING,
            'first' => $first,
            'turn' => $first,
            'host_score' => 0,
            'guest_score' => 0,
            'state' => [
                'board' => WordsRules::emptyBoard($this->size),
                'hands' => [$first => substr($bag, 0, WordsRules::HAND), $second => substr($bag, WordsRules::HAND, WordsRules::HAND)],
                'bag' => substr($bag, 2 * WordsRules::HAND),
                'quiet' => 0,
                'turns' => [],
            ],
            'host_ms' => $this->minutes * 60000,
            'guest_ms' => $this->minutes * 60000,
            'turn_started_ms' => $nowMs,
            'started_at' => now(),
            'version' => $this->version + 1,
        ])->save();
    }

    /* ---------------------------------------------------------------------
     | Playing
     * ------------------------------------------------------------------ */

    public function hasClock(): bool
    {
        return $this->minutes > 0;
    }

    /** What a player has left on the clock at a moment, in milliseconds. May be below zero. */
    public function leftFor(string $seat, int $nowMs): int
    {
        $left = (int) $this->{$seat . '_ms'};

        if ($this->status === self::PLAYING && $seat === $this->turn) {
            $left -= max(0, $nowMs - (int) $this->turn_started_ms);
        }

        return $left;
    }

    /** Why a player may not take a turn now, or null when they may. Ends the game if their time is up. */
    private function refusal(?string $seat, int $nowMs): ?string
    {
        if ($this->status !== self::PLAYING) {
            return 'This game is not being played.';
        }

        if ($seat === null || $seat !== $this->turn) {
            return 'It is not your turn.';
        }

        if ($this->hasClock() && $this->leftFor($seat, $nowMs) <= 0) {
            $this->{$seat . '_ms'} = 0;
            $this->finish(self::other($seat), 'timeout');

            return 'Your time ran out.';
        }

        return null;
    }

    /**
     * Letters put on the board.
     *
     * @param  mixed  $given  [[row, column, letter], ...]
     * @return array{made: bool, message?: string, rejected?: array<int, string>, score?: int}
     */
    public function place(GamePlayer $player, mixed $given, int $nowMs): array
    {
        $seat = $this->seatOf($player);

        if (($refusal = $this->refusal($seat, $nowMs)) !== null) {
            return ['made' => false, 'message' => $refusal];
        }

        $tiles = WordsRules::tiles($given, $this->size);

        if ($tiles === null) {
            return ['made' => false, 'message' => 'That is not a turn.'];
        }

        $state = $this->state;
        $hand = (string) $state['hands'][$seat];

        foreach ($tiles as [, , $letter]) {
            $at = strpos($hand, $letter);

            if ($at === false) {
                return ['made' => false, 'message' => 'You do not hold those letters.'];
            }

            $hand = substr_replace($hand, '', $at, 1);
        }

        $judged = WordsRules::judge((string) $state['board'], $this->size, $tiles, $this->language, $this->bonus);

        if (isset($judged['error'])) {
            return ['made' => false, 'message' => WordsRules::MESSAGES[$judged['error']]];
        }

        $missing = WordList::missing($this->language, array_column($judged['words'], 0));

        if ($missing !== []) {
            $message = sprintf('%s is not in the word list.', implode(', ', $missing));

            if ($this->wrong_word === 'lose') {
                $state['quiet'] = (int) $state['quiet'] + 1;
                $state['turns'][] = ['by' => $seat, 'type' => 'lost', 'words' => array_map(fn (string $word) => [$word, 0], $missing), 'score' => 0];
                $this->endTurn($seat, $state, $nowMs);

                return ['made' => false, 'lost' => true, 'rejected' => $missing, 'message' => $message . ' The turn is lost.'];
            }

            return ['made' => false, 'rejected' => $missing, 'message' => $message];
        }

        $drawn = substr((string) $state['bag'], 0, count($tiles));

        $state['board'] = $judged['board'];
        $state['bag'] = (string) substr((string) $state['bag'], strlen($drawn));
        $state['hands'][$seat] = $hand . $drawn;
        $state['quiet'] = 0;
        $state['turns'][] = ['by' => $seat, 'type' => 'place', 'words' => $judged['words'], 'score' => $judged['score'], 'tiles' => $tiles];

        $this->{$seat . '_score'} += $judged['score'];
        $this->endTurn($seat, $state, $nowMs);

        return ['made' => true, 'score' => $judged['score']];
    }

    /**
     * Letters handed back for new ones. Costs the turn.
     *
     * @return array{made: bool, message?: string}
     */
    public function swap(GamePlayer $player, mixed $letters, int $nowMs): array
    {
        $seat = $this->seatOf($player);

        if (($refusal = $this->refusal($seat, $nowMs)) !== null) {
            return ['made' => false, 'message' => $refusal];
        }

        if (! is_string($letters) || $letters === '' || strlen($letters) > WordsRules::HAND || ! ctype_upper($letters)) {
            return ['made' => false, 'message' => 'Choose the letters to change.'];
        }

        $state = $this->state;

        if (strlen((string) $state['bag']) < WordsRules::HAND) {
            return ['made' => false, 'message' => 'There are too few letters left in the bag to change any.'];
        }

        $hand = (string) $state['hands'][$seat];

        foreach (str_split($letters) as $letter) {
            $at = strpos($hand, $letter);

            if ($at === false) {
                return ['made' => false, 'message' => 'You do not hold those letters.'];
            }

            $hand = substr_replace($hand, '', $at, 1);
        }

        $drawn = substr((string) $state['bag'], 0, strlen($letters));
        $rest = substr((string) $state['bag'], strlen($letters)) . $letters;

        $state['hands'][$seat] = $hand . $drawn;
        // The letters handed back go in anywhere, not on top.
        $state['bag'] = WordsRules::shuffle($rest, random_int(1, 2147483646));
        $state['quiet'] = (int) $state['quiet'] + 1;
        $state['turns'][] = ['by' => $seat, 'type' => 'swap', 'count' => strlen($letters), 'score' => 0];

        $this->endTurn($seat, $state, $nowMs);

        return ['made' => true];
    }

    /** @return array{made: bool, message?: string} */
    public function pass(GamePlayer $player, int $nowMs): array
    {
        $seat = $this->seatOf($player);

        if (($refusal = $this->refusal($seat, $nowMs)) !== null) {
            return ['made' => false, 'message' => $refusal];
        }

        $state = $this->state;
        $state['quiet'] = (int) $state['quiet'] + 1;
        $state['turns'][] = ['by' => $seat, 'type' => 'pass', 'score' => 0];

        $this->endTurn($seat, $state, $nowMs);

        return ['made' => true];
    }

    /** The turn passes to the other player, or the game ends. */
    private function endTurn(string $seat, array $state, int $nowMs): void
    {
        $other = self::other($seat);

        $this->{$seat . '_ms'} = $this->hasClock() ? max(0, $this->leftFor($seat, $nowMs)) : 0;
        $this->state = $state;
        $this->turn = $other;
        $this->turn_started_ms = $nowMs;
        $this->version++;

        $out = $state['bag'] === '' && $state['hands'][$seat] === '';

        if ($out) {
            // Out of letters with none to draw: what the other player still
            // holds comes off their score and goes on this one's.
            $held = WordsRules::worth((string) $state['hands'][$other], $this->language);

            $this->{$seat . '_score'} += $held;
            $this->{$other . '_score'} = max(0, $this->{$other . '_score'} - $held);

            $this->finish($this->leader(), 'out');
        } elseif ((int) $state['quiet'] >= self::QUIET_END || count($state['turns']) >= self::MOST_TURNS) {
            // Nobody can go on: each loses what they are left holding.
            foreach (['host', 'guest'] as $each) {
                $this->{$each . '_score'} = max(0, $this->{$each . '_score'} - WordsRules::worth((string) $state['hands'][$each], $this->language));
            }

            $this->finish($this->leader(), 'passes');
        } else {
            $this->save();
        }
    }

    /** host, guest or draw: who has more points. */
    private function leader(): string
    {
        return $this->host_score <=> $this->guest_score
            ? ($this->host_score > $this->guest_score ? 'host' : 'guest')
            : 'draw';
    }

    /** Ends the game on time if the player to move has none left. True when it did. */
    public function flagIfOut(int $nowMs): bool
    {
        if ($this->status !== self::PLAYING || ! $this->hasClock() || $this->leftFor((string) $this->turn, $nowMs) > 0) {
            return false;
        }

        $this->{$this->turn . '_ms'} = 0;
        $this->finish(self::other((string) $this->turn), 'timeout');

        return true;
    }

    public function resign(GamePlayer $player): bool
    {
        $seat = $this->seatOf($player);

        if ($this->status !== self::PLAYING || $seat === null) {
            return false;
        }

        $this->finish(self::other($seat), 'resign');

        return true;
    }

    /**
     * @param  string  $result  host, guest or draw
     */
    public function finish(string $result, string $ending): void
    {
        $this->fill([
            'status' => self::FINISHED,
            'result' => $result,
            'ending' => $ending,
            'finished_at' => now(),
            'version' => $this->version + 1,
        ])->save();

        // A tournament game: the result goes on to the league table or the bracket.
        if ($this->word_pairing_id !== null) {
            app(\App\Support\Words\WordTournamentDirector::class)->gameOver($this);
        }
    }

    /** The winner, or null for a draw or a game not over. */
    public function winner(): ?GamePlayer
    {
        return match ($this->result) {
            'host' => $this->host,
            'guest' => $this->guest,
            default => null,
        };
    }

    /* ---------------------------------------------------------------------
     | What a page is told
     * ------------------------------------------------------------------ */

    /**
     * Everything a page needs to draw the game.
     *
     * @param  string|null  $seat  whose page it is: host, guest, or null for somebody watching
     * @return array<string, mixed>
     */
    public function state(int $nowMs, ?string $seat = null): array
    {
        $person = fn (?GamePlayer $player): ?array => $player === null ? null : [
            'name' => $player->label(),
            'icon' => $player->iconUrl(),
        ];

        $state = $this->state ?? [];
        $hands = $state['hands'] ?? ['host' => '', 'guest' => ''];
        $over = $this->status === self::FINISHED;

        // The letters this page cannot see: the bag, and every hand but its own.
        $unseen = (string) ($state['bag'] ?? '');

        foreach (['host', 'guest'] as $each) {
            if ($each !== $seat) {
                $unseen .= $hands[$each] ?? '';
            }
        }

        $unseen = str_split($unseen);
        sort($unseen);

        $turns = $state['turns'] ?? [];
        $last = null;

        for ($i = count($turns) - 1; $i >= 0; $i--) {
            if (($turns[$i]['type'] ?? '') === 'place') {
                $last = $turns[$i]['tiles'];
                break;
            }
        }

        return [
            'code' => $this->code,
            'version' => (int) $this->version,
            'status' => $this->status,
            'language' => $this->language,
            'size' => (int) $this->size,
            'look' => $this->look,
            'bonus' => (int) $this->bonus,
            'minutes' => (int) $this->minutes,
            'first' => $this->first,
            'turn' => $this->turn,
            'host' => $person($this->host),
            'guest' => $person($this->guest),
            'scores' => ['host' => (int) $this->host_score, 'guest' => (int) $this->guest_score],
            'clocks' => ['host' => max(0, (int) $this->host_ms), 'guest' => max(0, (int) $this->guest_ms)],
            'turn_started_ms' => $this->turn_started_ms === null ? null : (int) $this->turn_started_ms,
            'board' => (string) ($state['board'] ?? ''),
            'bag' => strlen((string) ($state['bag'] ?? '')),
            'held' => ['host' => strlen((string) ($hands['host'] ?? '')), 'guest' => strlen((string) ($hands['guest'] ?? ''))],
            'unseen' => implode('', array_filter($unseen, fn ($letter) => $letter !== '')),
            'turns' => array_map(fn (array $turn) => [
                'by' => $turn['by'],
                'type' => $turn['type'],
                'words' => $turn['words'] ?? [],
                'score' => (int) ($turn['score'] ?? 0),
                'count' => (int) ($turn['count'] ?? 0),
            ], $turns),
            'last' => $last,
            // A hand is its own player's business until the game is over.
            'rack' => $seat !== null ? (string) ($hands[$seat] ?? '') : null,
            'racks' => $over ? ['host' => (string) ($hands['host'] ?? ''), 'guest' => (string) ($hands['guest'] ?? '')] : null,
            'me' => $seat,
            'result' => $this->result,
            'ending' => $this->ending,
            'server_now' => $nowMs,
        ];
    }
}
