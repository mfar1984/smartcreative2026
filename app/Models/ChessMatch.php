<?php

namespace App\Models;

use App\Games\Chess\ChessRules;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

/**
 * One game of chess between two players in Open Play.
 *
 * The host creates it and waits; whoever is allowed to takes the other seat
 * and it begins. From then on THE SERVER IS THE BOARD: every move is checked
 * here against the rules (ChessRules), the clocks are kept here, and a page
 * shows only what this says. A browser that sends a move the rules do not
 * allow, or a move when it is not its turn, is refused.
 *
 * The clocks: white_ms and black_ms are what each side had left when the
 * present turn began, and turn_started_ms is when that was. The running clock
 * is worked out from those when somebody asks, so nothing is written while a
 * player thinks.
 */
class ChessMatch extends Model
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

    /** The times a game can be created with: key => [name, minutes, seconds added a move]. */
    public const TIMES = [
        'blitz-3-2' => ['Blitz 3+2', 3, 2],
        'blitz-5-0' => ['Blitz 5+0', 5, 0],
        'rapid-10-0' => ['Rapid 10+0', 10, 0],
        'rapid-15-10' => ['Rapid 15+10', 15, 10],
        'classical-30-0' => ['Classical 30+0', 30, 0],
    ];

    public const DEFAULT_TIME = 'rapid-10-0';

    /** A game nobody has joined is taken off the list after this long. */
    public const WAIT_MINUTES = 30;

    /** As long as a game may be. Past it, it is a draw. */
    public const MOST_MOVES = 600;

    private const CODE_LETTERS = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';

    protected $fillable = [
        'code', 'host_id', 'guest_id', 'chess_pairing_id', 'light', 'dark', 'white_id', 'minutes', 'increment', 'access', 'status', 'result', 'ending',
        'moves', 'white_ms', 'black_ms', 'turn_started_ms', 'version', 'started_at', 'finished_at',
    ];

    protected function casts(): array
    {
        return [
            'moves' => 'array',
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
        return $this->belongsTo(ChessPairing::class, 'chess_pairing_id');
    }

    public function invited(): BelongsToMany
    {
        return $this->belongsToMany(GamePlayer::class, 'chess_match_invites', 'chess_match_id', 'player_id')->withTimestamps();
    }

    /** Games still waiting for a second player, and not left waiting too long. */
    public function scopeOpen(Builder $query): Builder
    {
        return $query->whereNull('chess_pairing_id')->where('status', self::WAITING)->where('created_at', '>=', now()->subMinutes(self::WAIT_MINUTES));
    }

    /** Games a player is in that are not over. */
    public function scopeLiveFor(Builder $query, GamePlayer $player): Builder
    {
        return $query->whereNull('chess_pairing_id')->whereIn('status', [self::WAITING, self::PLAYING])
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

    /** "K7Q-4MXB", the way a code is shown. */
    public function codeText(): string
    {
        return substr($this->code, 0, 3) . '-' . substr($this->code, 3);
    }

    public function timeText(): string
    {
        return sprintf('%d+%d', $this->minutes, $this->increment);
    }

    /* ---------------------------------------------------------------------
     | Who is who
     * ------------------------------------------------------------------ */

    public function has(?GamePlayer $player): bool
    {
        return $player !== null && in_array((int) $player->getKey(), [(int) $this->host_id, (int) $this->guest_id], true);
    }

    /** 'white', 'black', or null for somebody who is only watching. */
    public function sideOf(?GamePlayer $player): ?string
    {
        if (! $this->has($player) || $this->white_id === null) {
            return null;
        }

        return (int) $player->getKey() === (int) $this->white_id ? 'white' : 'black';
    }

    /**
     * Whether a player may take the open seat.
     *
     * Anybody who has the code may: the code is the invitation. Who may join
     * (`access`) decides who is SHOWN the game, in listedFor().
     */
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
     * Whether a waiting game is put in front of a player on their Open Play page.
     *
     * @param  array<int, int>  $friendIds  the ids of the player's friends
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
     | Playing
     * ------------------------------------------------------------------ */

    /**
     * The second player sits down and the game begins.
     *
     * Who plays White comes from the code, which neither player chose: as good
     * as a coin, and the same answer every time it is asked.
     */
    public function seat(GamePlayer $guest, int $nowMs): void
    {
        $start = $this->minutes * 60000;

        $this->fill([
            'guest_id' => $guest->getKey(),
            'white_id' => crc32($this->code) % 2 === 0 ? $this->host_id : $guest->getKey(),
            'status' => self::PLAYING,
            'moves' => [],
            'white_ms' => $start,
            'black_ms' => $start,
            'turn_started_ms' => $nowMs,
            'started_at' => now(),
            'version' => $this->version + 1,
        ])->save();
    }

    /**
     * The game played through from the start: [position, how often each position has come up].
     *
     * @return array{0: array<string, mixed>, 1: array<string, int>}
     */
    public function replay(): array
    {
        $position = ChessRules::start();
        $seen = [ChessRules::key($position) => 1];

        foreach ($this->moves ?? [] as $move) {
            $position = ChessRules::play($position, (int) $move);
            $key = ChessRules::key($position);
            $seen[$key] = ($seen[$key] ?? 0) + 1;
        }

        return [$position, $seen];
    }

    /** Whose turn it is: 'white' or 'black'. */
    public function turn(): string
    {
        return count($this->moves ?? []) % 2 === 0 ? 'white' : 'black';
    }

    /** What the side to move has left on its clock at a moment, in milliseconds. May be below zero. */
    public function leftFor(string $side, int $nowMs): int
    {
        $left = (int) $this->{$side . '_ms'};

        if ($this->status === self::PLAYING && $side === $this->turn()) {
            $left -= max(0, $nowMs - (int) $this->turn_started_ms);
        }

        return $left;
    }

    /**
     * A move from one of the two players.
     *
     * @return string|null  why it was refused, or null when it was made
     */
    public function move(GamePlayer $player, int $move, int $nowMs): ?string
    {
        if ($this->status !== self::PLAYING) {
            return 'This game is not being played.';
        }

        $side = $this->sideOf($player);

        if ($side === null || $side !== $this->turn()) {
            return 'It is not your move.';
        }

        // Out of time before the move was made: the move does not count.
        if ($this->leftFor($side, $nowMs) <= 0) {
            $this->finish($side === 'white' ? 'black' : 'white', 'timeout');

            return 'Your time ran out.';
        }

        [$position, $seen] = $this->replay();

        if (! in_array($move, ChessRules::legalMoves($position), true)) {
            return 'That move is not allowed.';
        }

        $position = ChessRules::play($position, $move);
        $key = ChessRules::key($position);
        $seen[$key] = ($seen[$key] ?? 0) + 1;

        // What the mover has left is worked out before the move is added: once
        // it is, the turn has passed and the time spent would not be taken off.
        $left = $this->leftFor($side, $nowMs);

        $this->moves = [...($this->moves ?? []), $move];
        $this->{$side . '_ms'} = $left + $this->increment * 1000;
        $this->turn_started_ms = $nowMs;
        $this->version++;

        $status = ChessRules::status($position, $seen);

        if ($status === ChessRules::CHECKMATE) {
            $this->finish($side, 'checkmate');
        } elseif ($status !== ChessRules::PLAYING) {
            $this->finish('draw', $status);
        } elseif (count($this->moves) >= self::MOST_MOVES) {
            $this->finish('draw', 'too_long');
        } else {
            $this->save();
        }

        return null;
    }

    /** Ends the game on time if the side to move has none left. True when it did. */
    public function flagIfOut(int $nowMs): bool
    {
        if ($this->status !== self::PLAYING || $this->leftFor($this->turn(), $nowMs) > 0) {
            return false;
        }

        $this->{$this->turn() . '_ms'} = 0;
        $this->finish($this->turn() === 'white' ? 'black' : 'white', 'timeout');

        return true;
    }

    public function resign(GamePlayer $player): bool
    {
        $side = $this->sideOf($player);

        if ($this->status !== self::PLAYING || $side === null) {
            return false;
        }

        $this->finish($side === 'white' ? 'black' : 'white', 'resign');

        return true;
    }

    /**
     * @param  string  $result  white, black or draw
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
        if ($this->chess_pairing_id !== null) {
            app(\App\Support\Chess\TournamentDirector::class)->gameOver($this);
        }
    }

    /** The winner, or null for a draw or a game not over. */
    public function winner(): ?GamePlayer
    {
        if (! in_array($this->result, ['white', 'black'], true)) {
            return null;
        }

        $white = $this->white_id === $this->host_id ? $this->host : $this->guest;
        $black = $this->white_id === $this->host_id ? $this->guest : $this->host;

        return $this->result === 'white' ? $white : $black;
    }

    /**
     * Everything a page needs to draw the game. The same for everybody: a game
     * of chess has nothing to hide.
     *
     * @return array<string, mixed>
     */
    public function state(int $nowMs): array
    {
        $seat = fn (?GamePlayer $player): ?array => $player === null ? null : [
            'name' => $player->label(),
            'icon' => $player->iconUrl(),
        ];

        $white = $this->white_id === null ? null : ($this->white_id === $this->host_id ? $this->host : $this->guest);
        $black = $this->white_id === null ? null : ($this->white_id === $this->host_id ? $this->guest : $this->host);

        return [
            'code' => $this->code,
            'version' => (int) $this->version,
            'status' => $this->status,
            'time' => $this->timeText(),
            'moves' => array_map('intval', $this->moves ?? []),
            'white' => $seat($white),
            'black' => $seat($black),
            'white_ms' => max(0, (int) $this->white_ms),
            'black_ms' => max(0, (int) $this->black_ms),
            'turn_started_ms' => $this->turn_started_ms === null ? null : (int) $this->turn_started_ms,
            'result' => $this->result,
            'ending' => $this->ending,
            'server_now' => $nowMs,
        ];
    }
}
