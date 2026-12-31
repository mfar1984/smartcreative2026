<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * What staff changed on top of a language's base list: a word added that the
 * list lacks, or a word blocked that should not be played.
 */
class WordChange extends Model
{
    public const ADDED = 'added';
    public const BLOCKED = 'blocked';

    public const NAMES = [self::ADDED => 'Added', self::BLOCKED => 'Blocked'];

    protected $fillable = ['language', 'word', 'change', 'note', 'user_id'];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
