<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * That one player accepted the rules of one challenge, and when.
 *
 * It is also the proof, where the challenge has a join code, that they showed
 * it: a row is only written after the code has been checked.
 */
class GameEnrolment extends Model
{
    protected $fillable = [
        'game_challenge_id',
        'game_player_id',
        'rules_accepted_at',
        'joined_ip',
    ];

    protected function casts(): array
    {
        return [
            'rules_accepted_at' => 'datetime',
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
}
