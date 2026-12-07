<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One sign-in code, as a hash.
 *
 * The digits are never here. They exist in the message that carried them, or
 * for a moment on a staff screen, and nowhere that can be read back later.
 */
class GameLoginCode extends Model
{
    protected $fillable = [
        'email',
        'code_hash',
        'attempts',
        'max_attempts',
        'expires_at',
        'issued_by',
        'issued_ip',
    ];

    protected $hidden = ['code_hash'];

    protected function casts(): array
    {
        return [
            'attempts' => 'integer',
            'max_attempts' => 'integer',
            'expires_at' => 'datetime',
            'sent_at' => 'datetime',
            'verified_at' => 'datetime',
            'burned_at' => 'datetime',
        ];
    }

    public function issuer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'issued_by');
    }

    public function hasExpired(): bool
    {
        return $this->expires_at->isPast();
    }

    public function attemptsLeft(): int
    {
        return max(0, $this->max_attempts - $this->attempts);
    }

    /** Read out by staff at the booth rather than sent by e-mail. */
    public function isBoothPass(): bool
    {
        return $this->issued_by !== null;
    }
}
