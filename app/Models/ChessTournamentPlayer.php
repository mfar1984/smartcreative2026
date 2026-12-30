<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One player's place in one chess tournament: their seed, their colours, and where they finished. */
class ChessTournamentPlayer extends Model
{
    protected $fillable = ['chess_tournament_id', 'game_player_id', 'seed', 'place', 'light', 'dark'];

    public function tournament(): BelongsTo
    {
        return $this->belongsTo(ChessTournament::class, 'chess_tournament_id');
    }

    public function player(): BelongsTo
    {
        return $this->belongsTo(GamePlayer::class, 'game_player_id');
    }
}
