<?php

namespace App\Models;

use DateTimeInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * One run by one player, from the moment it was handed out.
 *
 * The row exists as soon as the run STARTS, and it is the row that is counted
 * against the round's limit. Whatever becomes of the run afterwards (finished,
 * given up, never heard from again) the attempt has been used.
 *
 *   running    handed out, nothing heard back yet
 *   finished   a result came back and was checked; `verdict` says how it went
 *   abandoned  the player quit or restarted
 *   expired    the time allowed ran out with nothing heard
 */
class GameAttempt extends Model
{
    public const STATUS_RUNNING = 'running';
    public const STATUS_FINISHED = 'finished';
    public const STATUS_ABANDONED = 'abandoned';
    public const STATUS_EXPIRED = 'expired';

    public const STATUSES = [
        self::STATUS_RUNNING => 'Running',
        self::STATUS_FINISHED => 'Finished',
        self::STATUS_ABANDONED => 'Abandoned',
        self::STATUS_EXPIRED => 'Expired',
    ];

    public const VERDICT_ACCEPTED = 'accepted';
    public const VERDICT_FLAGGED = 'flagged';
    public const VERDICT_REJECTED = 'rejected';

    /** The two verdicts that put a result on a leaderboard. */
    public const COUNTING_VERDICTS = [self::VERDICT_ACCEPTED, self::VERDICT_FLAGGED];

    /**
     * With milliseconds, because started_at, deadline_at and finished_at keep
     * them and Eloquent would otherwise cut them off on the way in. The columns
     * that hold whole seconds simply ignore the fraction.
     */
    protected $dateFormat = 'Y-m-d H:i:s.v';

    protected $fillable = [
        'game_challenge_id',
        'game_round_id',
        'game_id',
        'game_player_id',
        'sequence',
        'token_hash',
        'status',
        'started_at',
        'deadline_at',
        'finished_at',
        'result_value',
        'server_elapsed_ms',
        'splits',
        'verdict',
        'verdict_reasons',
        'voided_at',
        'voided_by',
        'void_reason',
        'ip_address',
        'user_agent',
    ];

    protected $hidden = ['token_hash'];

    protected function casts(): array
    {
        return [
            'sequence' => 'integer',
            'started_at' => 'datetime',
            'deadline_at' => 'datetime',
            'finished_at' => 'datetime',
            'voided_at' => 'datetime',
            'result_value' => 'integer',
            'server_elapsed_ms' => 'integer',
            'splits' => 'array',
            'verdict_reasons' => 'array',
        ];
    }

    /** What is stored in place of a token. */
    public static function hashToken(string $token): string
    {
        return hash('sha256', $token);
    }

    /* ---------------------------------------------------------------------
     | Relations
     * ------------------------------------------------------------------ */

    public function challenge(): BelongsTo
    {
        return $this->belongsTo(GameChallenge::class, 'game_challenge_id');
    }

    public function round(): BelongsTo
    {
        return $this->belongsTo(GameRound::class, 'game_round_id');
    }

    public function game(): BelongsTo
    {
        return $this->belongsTo(Game::class);
    }

    public function player(): BelongsTo
    {
        return $this->belongsTo(GamePlayer::class, 'game_player_id');
    }

    public function voider(): BelongsTo
    {
        return $this->belongsTo(User::class, 'voided_by');
    }

    public function trace(): HasOne
    {
        return $this->hasOne(GameAttemptTrace::class);
    }

    /* ---------------------------------------------------------------------
     | Scopes
     * ------------------------------------------------------------------ */

    /** Results that stand: finished, believed (or believed for now), not struck out. */
    public function scopeCounted(Builder $query): Builder
    {
        return $query
            ->where('status', self::STATUS_FINISHED)
            ->whereIn('verdict', self::COUNTING_VERDICTS)
            ->whereNull('voided_at');
    }

    /* ---------------------------------------------------------------------
     | State
     * ------------------------------------------------------------------ */

    public function isRunning(): bool
    {
        return $this->status === self::STATUS_RUNNING;
    }

    /**
     * Whether the time this run was given is up.
     *
     * Compared in whole milliseconds, here, and not in a query: a date bound
     * into a query is written to the second, and the deadline is not.
     */
    public function hasRunOut(DateTimeInterface $now): bool
    {
        return (int) $now->format('Uv') > (int) $this->deadline_at->format('Uv');
    }

    /** Milliseconds on the server's clock from the start of the run to a moment. */
    public function elapsedMsAt(DateTimeInterface $moment): int
    {
        return max(0, (int) $moment->format('Uv') - (int) $this->started_at->format('Uv'));
    }

    public function isFinished(): bool
    {
        return $this->status === self::STATUS_FINISHED;
    }

    public function isVoided(): bool
    {
        return $this->voided_at !== null;
    }

    public function isFlagged(): bool
    {
        return $this->verdict === self::VERDICT_FLAGGED;
    }

    public function isRejected(): bool
    {
        return $this->verdict === self::VERDICT_REJECTED;
    }

    /** Whether this run's result is on the leaderboard. */
    public function counts(): bool
    {
        return $this->isFinished()
            && in_array($this->verdict, self::COUNTING_VERDICTS, true)
            && ! $this->isVoided();
    }

    /** One word for staff: how the run ended, or how its result was judged. */
    public function outcomeLabel(): string
    {
        if ($this->isVoided()) {
            return 'Voided';
        }

        if ($this->isFinished()) {
            return ucfirst((string) $this->verdict);
        }

        return self::STATUSES[$this->status] ?? ucfirst((string) $this->status);
    }
}
