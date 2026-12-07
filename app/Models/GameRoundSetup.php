<?php

namespace App\Models;

use App\Games\RoundSetup;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * What one game plays in one round, with the quickest result that can be
 * believed and the longest a run may take.
 *
 * Written by the game itself when the round is created. The two numbers are kept
 * rather than worked out again so that checking a result never has to know what
 * a stage is.
 */
class GameRoundSetup extends Model
{
    public $timestamps = false;

    protected $fillable = [
        'game_round_id',
        'game_id',
        'setup',
        'floor_value',
        'limit_value',
    ];

    protected function casts(): array
    {
        return [
            'setup' => 'array',
            'floor_value' => 'integer',
            'limit_value' => 'integer',
        ];
    }

    public function round(): BelongsTo
    {
        return $this->belongsTo(GameRound::class, 'game_round_id');
    }

    public function game(): BelongsTo
    {
        return $this->belongsTo(Game::class);
    }

    /** The same thing as the value object a game is handed. */
    public function toRoundSetup(): RoundSetup
    {
        return new RoundSetup($this->setup ?? [], $this->floor_value, $this->limit_value);
    }
}
