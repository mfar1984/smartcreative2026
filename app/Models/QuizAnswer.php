<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One player's answer to one question: what they chose, whether it was right,
 * how many milliseconds after the question opened, and the points it earned.
 */
class QuizAnswer extends Model
{
    protected $fillable = ['quiz_session_id', 'quiz_player_id', 'question_index', 'choice', 'is_correct', 'ms', 'points'];

    protected function casts(): array
    {
        return ['is_correct' => 'boolean', 'choice' => 'integer', 'ms' => 'integer', 'points' => 'integer', 'question_index' => 'integer'];
    }

    public function player(): BelongsTo
    {
        return $this->belongsTo(QuizPlayer::class, 'quiz_player_id');
    }
}
