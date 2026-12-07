<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\Pivot;

/**
 * One game on one challenge, with whatever that game asked for on the form.
 *
 * A class of its own only so `options` comes back as an array. The platform
 * never looks inside it: it is stored as the game's form gave it and handed
 * back to the game when a round is set up.
 */
class GameChallengeGame extends Pivot
{
    protected $table = 'game_challenge_game';

    public $timestamps = false;

    protected function casts(): array
    {
        return [
            'options' => 'array',
            'sort_order' => 'integer',
        ];
    }
}
