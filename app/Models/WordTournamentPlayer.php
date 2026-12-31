<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One player's place in one Smart Words tournament: their seed, and where they finished. */
class WordTournamentPlayer extends Model
{
    protected $fillable = ['word_tournament_id', 'game_player_id', 'seed', 'place'];

    public function tournament(): BelongsTo
    {
        return $this->belongsTo(WordTournament::class, 'word_tournament_id');
    }

    public function player(): BelongsTo
    {
        return $this->belongsTo(GamePlayer::class, 'game_player_id');
    }
}
