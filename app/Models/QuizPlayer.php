<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Somebody playing one quiz session: a name, a cartoon icon and a score.
 *
 * Not a GamePlayer. With "Name only" a quiz player is nobody the site knows:
 * a name typed on a phone, good for this one session. A session that asks for
 * registered players also notes which signed-in player it is.
 */
class QuizPlayer extends Model
{
    /**
     * The cartoon icons, 1 to 24, in public/images/games/quiz/avatars. Drawn
     * for this game; the names are what a screen reader is told.
     */
    public const AVATARS = [
        1 => 'Cat', 2 => 'Bear', 3 => 'Bunny', 4 => 'Fox', 5 => 'Panda', 6 => 'Frog', 7 => 'Lion', 8 => 'Tiger',
        9 => 'Chick', 10 => 'Penguin', 11 => 'Koala', 12 => 'Monkey', 13 => 'Mouse', 14 => 'Dog', 15 => 'Pig', 16 => 'Owl',
        17 => 'Robot', 18 => 'Alien', 19 => 'Ghost', 20 => 'Monster', 21 => 'Ogre', 22 => 'Octopus', 23 => 'Unicorn', 24 => 'Dino',
    ];

    protected $fillable = [
        'quiz_session_id', 'game_player_id', 'name', 'name_key', 'avatar', 'token_hash', 'score', 'time_ms', 'streak',
        'last_gain', 'standing', 'previous_standing', 'place', 'removed_at',
    ];

    protected $hidden = ['token_hash'];

    protected function casts(): array
    {
        return ['removed_at' => 'datetime', 'score' => 'integer', 'time_ms' => 'integer', 'avatar' => 'integer'];
    }

    public function session(): BelongsTo
    {
        return $this->belongsTo(QuizSession::class, 'quiz_session_id');
    }

    public function answers(): HasMany
    {
        return $this->hasMany(QuizAnswer::class);
    }

    public static function hashToken(string $token): string
    {
        return hash('sha256', $token);
    }

    public static function avatarPath(?int $avatar): ?string
    {
        return $avatar !== null && array_key_exists($avatar, self::AVATARS)
            ? sprintf('images/games/quiz/avatars/avatar-%02d.svg', $avatar)
            : null;
    }

    public function avatarUrl(): ?string
    {
        $path = self::avatarPath($this->avatar);

        return $path ? asset($path) : null;
    }

    /** What the screens are told about a player. Never the token. */
    public function forScreen(): array
    {
        return ['id' => $this->getKey(), 'name' => $this->name, 'avatar' => $this->avatar];
    }
}
