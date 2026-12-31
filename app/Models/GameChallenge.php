<?php

namespace App\Models;

use App\Support\Games\AttemptLedger;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\URL;

/**
 * One or more games opened to players for a window of time, cut into rounds.
 *
 * starts_at and ends_at are UTC INSTANTS, not the wall-clock times an event
 * stores. The form takes them on the office clock and converts once, on save.
 *
 * A challenge does not know which round is current and has no column for it:
 * that is RoundClock's answer, worked out from the time it is handed.
 */
class GameChallenge extends Model
{
    public const STATUS_DRAFT = 'draft';
    public const STATUS_OPEN = 'open';
    public const STATUS_PAUSED = 'paused';
    public const STATUS_CLOSED = 'closed';

    public const STATUSES = [
        self::STATUS_DRAFT => 'Draft',
        self::STATUS_OPEN => 'Open',
        self::STATUS_PAUSED => 'Paused',
        self::STATUS_CLOSED => 'Closed',
    ];

    public const PRIZE_ROUND = 'round';
    public const PRIZE_CUMULATIVE = 'cumulative';
    public const PRIZE_BOTH = 'both';

    public const PRIZE_MODES = [
        self::PRIZE_BOTH => 'Every round, and overall',
        self::PRIZE_ROUND => 'Every round only',
        self::PRIZE_CUMULATIVE => 'Overall only',
    ];

    /**
     * Words a challenge may not use as its public address, because /games/<word>
     * is already a page of its own and would be reached instead.
     */
    public const RESERVED_SLUGS = ['hall-of-fame', 'join', 'verify', 'me', 'logout', 'attempts', 'open', 'chess', 'quiz', 'words'];

    protected $fillable = [
        'event_id',
        'name',
        'slug',
        'status',
        'starts_at',
        'ends_at',
        'round_minutes',
        'attempts_per_round',
        'entry_cutoff_seconds',
        'prize_mode',
        'points_table',
        'participation_points',
        'round_prize_places',
        'overall_prize_places',
        'prize_labels',
        'one_round_prize_per_player',
        'join_code',
        'rules',
        'settings',
        'opened_at',
        'closed_at',
        'overall_confirmed_at',
        'overall_confirmed_by',
        'created_by',
    ];

    protected function casts(): array
    {
        return [
            'starts_at' => 'datetime',
            'ends_at' => 'datetime',
            'opened_at' => 'datetime',
            'closed_at' => 'datetime',
            'overall_confirmed_at' => 'datetime',
            'round_minutes' => 'integer',
            'attempts_per_round' => 'integer',
            'entry_cutoff_seconds' => 'integer',
            'participation_points' => 'integer',
            'round_prize_places' => 'integer',
            'overall_prize_places' => 'integer',
            'points_table' => 'array',
            'prize_labels' => 'array',
            'settings' => 'array',
            'one_round_prize_per_player' => 'boolean',
        ];
    }

    /* ---------------------------------------------------------------------
     | Relations
     * ------------------------------------------------------------------ */

    public function event(): BelongsTo
    {
        return $this->belongsTo(Event::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function games(): BelongsToMany
    {
        return $this->belongsToMany(Game::class, 'game_challenge_game')
            ->using(GameChallengeGame::class)
            ->withPivot(['sort_order', 'options'])
            ->orderByPivot('sort_order');
    }

    public function rounds(): HasMany
    {
        return $this->hasMany(GameRound::class)->orderBy('sequence');
    }

    public function enrolments(): HasMany
    {
        return $this->hasMany(GameEnrolment::class);
    }

    /** Every prize on record, rounds and overall, in the order they were won. */
    public function winners(): HasMany
    {
        return $this->hasMany(GameWinner::class)->orderBy('round_sequence')->orderBy('place');
    }

    /**
     * Whether what somebody arrived with is this challenge's join code.
     *
     * A challenge without one is open to anybody with the link. Compared without
     * regard to capitals, because the fallback is a person typing it off a
     * poster, and in constant time, because it is a secret all the same.
     */
    public function acceptsJoinCode(?string $offered): bool
    {
        if (! $this->needsJoinCode()) {
            return true;
        }

        return hash_equals(mb_strtolower($this->join_code), mb_strtolower(trim((string) $offered)));
    }

    public function needsJoinCode(): bool
    {
        return $this->join_code !== null && $this->join_code !== '';
    }

    /**
     * Where a visitor goes to join: the challenge's page.
     *
     * With the code, it is what the booth's QR code carries: whoever opens it
     * never has to type the code. That address is as secret as the code is.
     */
    public function joinUrl(bool $withCode = false): string
    {
        return $withCode && $this->needsJoinCode()
            ? route('games.challenge', ['challenge' => $this, 'code' => $this->join_code])
            : route('games.challenge', $this);
    }

    /**
     * The big screen, as staff open it: signed, so that its QR code may carry
     * the join code. See Games\ChallengeController::screen.
     *
     * Signed over the path only, and made into a full address afterwards.
     */
    public function screenUrl(): string
    {
        return url(URL::signedRoute('games.screen', $this, absolute: false));
    }

    /** Shown to the public at all: anything that has been opened, and nothing that has not. */
    public function isPublic(): bool
    {
        return ! $this->isDraft();
    }

    /* ---------------------------------------------------------------------
     | Scopes
     * ------------------------------------------------------------------ */

    /** Open or paused: the two states in which rounds exist and the clock matters. */
    public function scopeRunning(Builder $query): Builder
    {
        return $query->whereIn('status', [self::STATUS_OPEN, self::STATUS_PAUSED]);
    }

    /* ---------------------------------------------------------------------
     | State
     * ------------------------------------------------------------------ */

    public function isDraft(): bool
    {
        return $this->status === self::STATUS_DRAFT;
    }

    public function isOpen(): bool
    {
        return $this->status === self::STATUS_OPEN;
    }

    public function isPaused(): bool
    {
        return $this->status === self::STATUS_PAUSED;
    }

    public function isClosed(): bool
    {
        return $this->status === self::STATUS_CLOSED;
    }

    public function isRunning(): bool
    {
        return $this->isOpen() || $this->isPaused();
    }

    public function statusLabel(): string
    {
        return self::STATUSES[$this->status] ?? ucfirst((string) $this->status);
    }

    public function prizeModeLabel(): string
    {
        return self::PRIZE_MODES[$this->prize_mode] ?? ucfirst((string) $this->prize_mode);
    }

    public function awardsRoundPrizes(): bool
    {
        return in_array($this->prize_mode, [self::PRIZE_ROUND, self::PRIZE_BOTH], true);
    }

    public function awardsOverallPrizes(): bool
    {
        return in_array($this->prize_mode, [self::PRIZE_CUMULATIVE, self::PRIZE_BOTH], true);
    }

    /** Round prizes, and at least one place for them. */
    public function hasRoundPrizes(): bool
    {
        return $this->awardsRoundPrizes() && $this->round_prize_places > 0;
    }

    /** Overall prizes, and at least one place for them. */
    public function hasOverallPrizes(): bool
    {
        return $this->awardsOverallPrizes() && $this->overall_prize_places > 0;
    }

    /** The label of a prize place, first place being 1; '' when none was written. */
    public function prizeLabel(string $standing, int $place): string
    {
        $labels = array_values($this->prize_labels[$standing] ?? []);

        return (string) ($labels[$place - 1] ?? '');
    }

    public function overallConfirmed(): bool
    {
        return $this->overall_confirmed_at !== null;
    }

    /**
     * Whether anybody has started a run in it.
     *
     * From that moment the start, the round length, the attempts, the games and
     * the points table are fixed: changing any of them would leave results that
     * were recorded under one set of rules being ranked under another.
     */
    public function hasAttempts(): bool
    {
        return app(AttemptLedger::class)->existFor($this);
    }

    /* ---------------------------------------------------------------------
     | The window
     * ------------------------------------------------------------------ */

    public function roundSeconds(): int
    {
        return $this->round_minutes * 60;
    }

    /** Seconds from start to end, or 0 when either is missing or they are the wrong way round. */
    public function windowSeconds(): int
    {
        if ($this->starts_at === null || $this->ends_at === null) {
            return 0;
        }

        return max(0, $this->ends_at->getTimestamp() - $this->starts_at->getTimestamp());
    }

    /** How many whole rounds fit in the window. */
    public function roundCount(): int
    {
        return $this->roundSeconds() > 0 ? intdiv($this->windowSeconds(), $this->roundSeconds()) : 0;
    }

    /** Seconds left over after the last whole round; 0 for a window that divides exactly. */
    public function leftoverSeconds(): int
    {
        return $this->roundSeconds() > 0 ? $this->windowSeconds() % $this->roundSeconds() : 0;
    }

    /**
     * The longest one run may take, in milliseconds, whatever the game.
     *
     * Twenty seconds shorter than the entry cut-off. Those twenty seconds are for
     * the scene to load and the countdown to run, and they are what guarantee a
     * run started in the last second entries are open still ends inside its round.
     */
    public function runLimitMs(): int
    {
        return max(10, $this->entry_cutoff_seconds - 20) * 1000;
    }

    /** The points for finishing in this place, from this challenge's own table. */
    public function pointsFor(int $place): int
    {
        $table = $this->points_table ?? [];

        return (int) ($table[$place] ?? $table[(string) $place] ?? 0);
    }
}
