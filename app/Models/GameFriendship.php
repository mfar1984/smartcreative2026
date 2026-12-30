<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One player asking to be another's friend, and the answer.
 *
 * A row with no accepted_at is a request waiting. Accepting stamps it;
 * declining, or ending a friendship, deletes it. There is one row for a pair
 * whichever of them asked.
 */
class GameFriendship extends Model
{
    protected $fillable = ['requester_id', 'addressee_id', 'accepted_at'];

    protected function casts(): array
    {
        return ['accepted_at' => 'datetime'];
    }

    public function requester(): BelongsTo
    {
        return $this->belongsTo(GamePlayer::class, 'requester_id');
    }

    public function addressee(): BelongsTo
    {
        return $this->belongsTo(GamePlayer::class, 'addressee_id');
    }

    /** Rows that have this player on either side. */
    public function scopeOf(Builder $query, GamePlayer $player): Builder
    {
        return $query->where(fn (Builder $either) => $either
            ->where('requester_id', $player->getKey())
            ->orWhere('addressee_id', $player->getKey()));
    }

    /** The row for a pair, whichever of them asked; null when there is none. */
    public static function between(GamePlayer $one, GamePlayer $other): ?self
    {
        return self::query()
            ->where(fn (Builder $pair) => $pair
                ->where(fn (Builder $way) => $way->where('requester_id', $one->getKey())->where('addressee_id', $other->getKey()))
                ->orWhere(fn (Builder $way) => $way->where('requester_id', $other->getKey())->where('addressee_id', $one->getKey())))
            ->first();
    }

    public function isAccepted(): bool
    {
        return $this->accepted_at !== null;
    }

    /** The one of the two who is not the player given. */
    public function otherThan(GamePlayer $player): ?GamePlayer
    {
        return $this->requester_id === $player->getKey() ? $this->addressee : $this->requester;
    }
}
