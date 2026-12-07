<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * One round of a challenge: a number, a start, an end, and when entries close.
 *
 * Every round of a challenge is written when the challenge opens, so staff can
 * read the whole day's timetable. A row being here does not make its round the
 * current one. That is never read from this table; RoundClock works it out.
 */
class GameRound extends Model
{
    public $timestamps = false;

    protected $fillable = [
        'game_challenge_id',
        'sequence',
        'starts_at',
        'ends_at',
        'entries_close_at',
        'settled_at',
        'winners_confirmed_at',
        'winners_confirmed_by',
    ];

    protected function casts(): array
    {
        return [
            'sequence' => 'integer',
            'starts_at' => 'datetime',
            'ends_at' => 'datetime',
            'entries_close_at' => 'datetime',
            'settled_at' => 'datetime',
            'winners_confirmed_at' => 'datetime',
        ];
    }

    public function challenge(): BelongsTo
    {
        return $this->belongsTo(GameChallenge::class, 'game_challenge_id');
    }

    public function setups(): HasMany
    {
        return $this->hasMany(GameRoundSetup::class);
    }

    public function confirmer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'winners_confirmed_by');
    }

    public function isSettled(): bool
    {
        return $this->settled_at !== null;
    }

    public function winnersConfirmed(): bool
    {
        return $this->winners_confirmed_at !== null;
    }
}
