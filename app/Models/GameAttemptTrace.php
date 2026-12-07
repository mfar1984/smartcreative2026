<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * What the browser recorded of one run, exactly as it was sent and accepted
 * for checking.
 *
 * Kept for every run that reported a result, believed or not, so that staff can
 * look at a questioned run after the fact. The platform never reads inside it:
 * what a trace means is the business of the game that produced it.
 */
class GameAttemptTrace extends Model
{
    public const UPDATED_AT = null;

    public $incrementing = false;

    protected $primaryKey = 'game_attempt_id';

    protected $fillable = ['game_attempt_id', 'trace'];

    protected function casts(): array
    {
        return [
            'trace' => 'array',
        ];
    }

    public function attempt(): BelongsTo
    {
        return $this->belongsTo(GameAttempt::class, 'game_attempt_id');
    }
}
