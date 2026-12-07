<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A prize on record: who won it, as they were when it was confirmed.
 *
 * display_name and figures are COPIES, taken when staff pressed Confirm. They
 * are what the Winners screen and the hall of fame print, and nothing reads them
 * back through the player, so a later name change, ban or anonymisation leaves
 * the record as it was announced. Written and removed by WinnerBook only.
 *
 * figures holds, for a round:   rank, points, and with one game result + value
 *              for the overall: rank, points, won (rounds won)
 *
 * is_shown is false for a player who was hidden from the public screens when
 * the prize was confirmed. They still won it; the hall of fame leaves them off.
 */
class GameWinner extends Model
{
    /** round_sequence of the overall standing. */
    public const OVERALL = 0;

    protected $fillable = [
        'game_challenge_id',
        'round_sequence',
        'game_player_id',
        'place',
        'prize_label',
        'display_name',
        'figures',
        'is_shown',
        'confirmed_at',
        'confirmed_by',
        'claimed_at',
        'claimed_by',
        'claim_note',
    ];

    protected function casts(): array
    {
        return [
            'round_sequence' => 'integer',
            'place' => 'integer',
            'figures' => 'array',
            'is_shown' => 'boolean',
            'confirmed_at' => 'datetime',
            'claimed_at' => 'datetime',
        ];
    }

    public function challenge(): BelongsTo
    {
        return $this->belongsTo(GameChallenge::class, 'game_challenge_id');
    }

    public function player(): BelongsTo
    {
        return $this->belongsTo(GamePlayer::class, 'game_player_id');
    }

    public function confirmer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'confirmed_by');
    }

    public function claimer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'claimed_by');
    }

    /** Rows a public page may print. */
    public function scopeShown(Builder $query): Builder
    {
        return $query->where('is_shown', true);
    }

    public function isOverall(): bool
    {
        return $this->round_sequence === self::OVERALL;
    }

    public function isClaimed(): bool
    {
        return $this->claimed_at !== null;
    }

    /** "Round 2" or "Overall". */
    public function standingLabel(): string
    {
        return $this->isOverall() ? 'Overall' : 'Round ' . $this->round_sequence;
    }

    public function figure(string $key): mixed
    {
        return $this->figures[$key] ?? null;
    }
}
