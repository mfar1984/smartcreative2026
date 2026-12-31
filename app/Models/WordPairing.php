<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * One meeting of two players in a Smart Words tournament.
 *
 * The two seats are called a and b. A seat holds a player, a bye, or nothing
 * yet: in a bracket, who sits there may depend on a pairing that has not been
 * played. The game is a WordMatch; a bracket pairing that is drawn is played
 * again, so one pairing can have several.
 */
class WordPairing extends Model
{
    public const PENDING = 'pending';
    public const READY = 'ready';
    public const PLAYING = 'playing';
    public const DONE = 'done';

    protected $fillable = [
        'word_tournament_id', 'stage', 'round', 'slot', 'key', 'label', 'a_id', 'b_id', 'a_bye', 'b_bye', 'a_from', 'b_from',
        'white', 'a_ready_at', 'b_ready_at', 'status', 'result', 'winner_id', 'loser_id', 'walkover', 'games_played',
        'a_score', 'b_score', 'a_used_ms', 'b_used_ms',
    ];

    protected function casts(): array
    {
        return [
            'a_bye' => 'boolean',
            'b_bye' => 'boolean',
            'walkover' => 'boolean',
            'a_ready_at' => 'datetime',
            'b_ready_at' => 'datetime',
        ];
    }

    public function tournament(): BelongsTo
    {
        return $this->belongsTo(WordTournament::class, 'word_tournament_id');
    }

    public function a(): BelongsTo
    {
        return $this->belongsTo(GamePlayer::class, 'a_id');
    }

    public function b(): BelongsTo
    {
        return $this->belongsTo(GamePlayer::class, 'b_id');
    }

    public function winner(): BelongsTo
    {
        return $this->belongsTo(GamePlayer::class, 'winner_id');
    }

    public function matches(): HasMany
    {
        return $this->hasMany(WordMatch::class);
    }

    /** The game being played now, or the last one played. */
    public function game(): ?WordMatch
    {
        return $this->matches->sortByDesc('id')->first();
    }

    /** 'a', 'b', or null for somebody who is in neither seat. */
    public function seatOf(?GamePlayer $player): ?string
    {
        if ($player === null) {
            return null;
        }

        return match ((int) $player->getKey()) {
            (int) $this->a_id => 'a',
            (int) $this->b_id => 'b',
            default => null,
        };
    }

    public function isReady(string $seat): bool
    {
        return $this->{$seat . '_ready_at'} !== null;
    }

    public function isBye(): bool
    {
        return $this->a_bye || $this->b_bye;
    }

    /** What a seat is waiting on, in words: "Winner of Upper Semi 1". */
    public function waitingFor(string $seat, array $labels): string
    {
        $from = (string) $this->{$seat . '_from'};

        if (! str_contains($from, ':')) {
            return 'To be decided';
        }

        [$kind, $key] = explode(':', $from, 2);

        return match ($kind) {
            'W' => 'Winner of ' . ($labels[$key] ?? $key),
            'L' => 'Loser of ' . ($labels[$key] ?? $key),
            default => 'To be decided',
        };
    }
}
