<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Where one player finished at one game in one round, and the points for it.
 *
 * Written by RoundSettler and by nothing else. A row is never updated: when a
 * round has to be worked out again, all of its rows are removed and written
 * afresh, so a row that exists is always one the settler wrote whole.
 */
class GameRoundResult extends Model
{
    public $timestamps = false;

    /** With milliseconds: achieved_at keeps them, and a tie is decided by them. */
    protected $dateFormat = 'Y-m-d H:i:s.v';

    protected $fillable = [
        'game_challenge_id',
        'game_round_id',
        'game_id',
        'game_player_id',
        'game_attempt_id',
        'best_value',
        'achieved_at',
        'rank',
        'points',
    ];

    protected function casts(): array
    {
        return [
            'best_value' => 'integer',
            'achieved_at' => 'datetime',
            'rank' => 'integer',
            'points' => 'integer',
        ];
    }

    public function challenge(): BelongsTo
    {
        return $this->belongsTo(GameChallenge::class, 'game_challenge_id');
    }

    public function round(): BelongsTo
    {
        return $this->belongsTo(GameRound::class, 'game_round_id');
    }

    public function game(): BelongsTo
    {
        return $this->belongsTo(Game::class);
    }

    public function player(): BelongsTo
    {
        return $this->belongsTo(GamePlayer::class, 'game_player_id');
    }

    public function attempt(): BelongsTo
    {
        return $this->belongsTo(GameAttempt::class, 'game_attempt_id');
    }
}
