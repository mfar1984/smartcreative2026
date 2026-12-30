<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;

/**
 * Somebody who signed in to play.
 *
 * Not a staff account and not a tournament player: a person who gave an e-mail
 * address at a booth to have a go. There is no password. The address is proven
 * with a code each time a device signs in, and the device is then remembered.
 *
 * Signed in through the `player` guard, never `web`, so nothing a player holds
 * is ever mistaken for a staff session.
 */
class GamePlayer extends Authenticatable
{
    public const NAME_MIN = 3;
    public const NAME_MAX = 20;

    /**
     * The ready-made icons a player chooses from, by number. Each is a picture
     * in public/images/games/chess/avatars. There is no upload, so there is
     * never a picture for staff to check.
     */
    public const ICONS = [
        1 => 'Gold King', 2 => 'Silver Queen', 3 => 'Gold Knight', 4 => 'Silver Knight',
        5 => 'Bronze Rook', 6 => 'Ice Bishop', 7 => 'Royal Queen', 8 => 'Black King',
        9 => 'Red Knight', 10 => 'Silver Rook', 11 => 'Gold Bishop', 12 => 'Pearl Pawn',
        13 => 'Blue King', 14 => 'Ice Queen', 15 => 'Bronze Knight', 16 => 'Gold Pawn',
    ];

    /** Seen this recently, a player is shown as online. */
    public const ONLINE_MINUTES = 6;

    /** Letters and digits in any script, with single spaces, dots, hyphens and underscores between. */
    public const NAME_PATTERN = '/^[\pL\pN]+(?:[ ._\-][\pL\pN]+)*$/u';

    protected $fillable = [
        'email',
        'display_name',
        'icon',
        'email_verified_at',
        'marketing_consent',
        'consent_recorded_at',
        'consent_ip',
        'is_hidden',
        'banned_at',
        'banned_reason',
        'banned_by',
        'anonymised_at',
        'last_seen_at',
        'last_ip',
    ];

    protected $hidden = ['remember_token'];

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'marketing_consent' => 'boolean',
            'consent_recorded_at' => 'datetime',
            'is_hidden' => 'boolean',
            'banned_at' => 'datetime',
            'anonymised_at' => 'datetime',
            'last_seen_at' => 'datetime',
        ];
    }

    /* ---------------------------------------------------------------------
     | Relations
     * ------------------------------------------------------------------ */

    public function enrolments(): HasMany
    {
        return $this->hasMany(GameEnrolment::class);
    }

    public function challenges(): BelongsToMany
    {
        return $this->belongsToMany(GameChallenge::class, 'game_enrolments')
            ->withPivot('rules_accepted_at')
            ->withTimestamps();
    }

    public function bannedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'banned_by');
    }

    /* ---------------------------------------------------------------------
     | Finding
     * ------------------------------------------------------------------ */

    /** An address the way it is stored and compared: trimmed, lower case. */
    public static function normaliseEmail(string $email): string
    {
        return mb_strtolower(trim($email));
    }

    /** A display name the way it is stored: trimmed, with runs of spaces closed up. */
    public static function normaliseName(string $name): string
    {
        return trim((string) preg_replace('/\s+/u', ' ', $name));
    }

    /**
     * Whoever already answers to this name, whatever its capitals.
     *
     * Compared in lower case here rather than left to the database, because the
     * live database ignores case in a unique index and the test database does
     * not, and "Ali" and "ali" on one leaderboard are the same name to anybody
     * reading it.
     */
    public function scopeNamed(Builder $query, string $name): Builder
    {
        return $query->whereRaw('LOWER(display_name) = ?', [mb_strtolower(self::normaliseName($name))]);
    }

    /** Players who may appear on a public board. */
    public function scopeShown(Builder $query): Builder
    {
        return $query->where('is_hidden', false)->whereNull('banned_at');
    }

    /* ---------------------------------------------------------------------
     | State
     * ------------------------------------------------------------------ */

    public function isBanned(): bool
    {
        return $this->banned_at !== null;
    }

    public function isAnonymised(): bool
    {
        return $this->anonymised_at !== null;
    }

    public function needsName(): bool
    {
        return $this->display_name === null || $this->display_name === '';
    }

    /**
     * What to call them wherever a name is shown.
     *
     * A player who has been anonymised, or has not chosen a name yet, still has
     * results, and those results still need a label that says nothing about who
     * they were.
     */
    public function label(): string
    {
        return $this->needsName() ? 'Player ' . $this->getKey() : $this->display_name;
    }

    /** The picture for an icon number, or for this player's own. Somebody who has not chosen gets the first. */
    public static function iconPath(?int $icon): string
    {
        return sprintf('images/games/chess/avatars/avatar-%02d.webp', array_key_exists((int) $icon, self::ICONS) ? (int) $icon : 1);
    }

    public function iconUrl(): string
    {
        return asset(self::iconPath($this->icon));
    }

    public function isOnline(): bool
    {
        return $this->last_seen_at !== null && $this->last_seen_at->gte(now()->subMinutes(self::ONLINE_MINUTES));
    }

    /**
     * The players this one is friends with: asked and accepted, either way round.
     *
     * @return \Illuminate\Database\Eloquent\Collection<int, GamePlayer>
     */
    public function friends()
    {
        $rows = GameFriendship::query()->of($this)->whereNotNull('accepted_at')->get(['requester_id', 'addressee_id']);

        $ids = $rows->map(fn (GameFriendship $row) => $row->requester_id === $this->getKey() ? $row->addressee_id : $row->requester_id);

        return self::query()->whereKey($ids->all())->whereNull('banned_at')->whereNull('anonymised_at')->orderBy('display_name')->get();
    }

    public function hasJoined(GameChallenge $challenge): bool
    {
        return $this->enrolments()->where('game_challenge_id', $challenge->getKey())->exists();
    }

    /* ---------------------------------------------------------------------
     | No password
     * ------------------------------------------------------------------ */

    /**
     * There is none, and nothing may ever be checked against one.
     *
     * An empty string rather than null: the remember cookie carries this value,
     * and the guard compares it as a string.
     */
    public function getAuthPassword(): string
    {
        return '';
    }
}
