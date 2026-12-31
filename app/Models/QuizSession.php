<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * One playing of a quiz: the big screen, the code players join with, the
 * players and their answers.
 *
 * What happens in one (who may join, when a question closes, what an answer is
 * worth) is decided by App\Support\Quiz\QuizDirector. This model holds the
 * settings and answers questions about them.
 */
class QuizSession extends Model
{
    public const DRAFT = 'draft';
    public const LOBBY = 'lobby';
    public const PLAYING = 'playing';
    public const FINISHED = 'finished';

    public const STATUS_NAMES = [
        self::DRAFT => 'Draft',
        self::LOBBY => 'Lobby open',
        self::PLAYING => 'Being played',
        self::FINISHED => 'Finished',
    ];

    public const QUESTION = 'question';
    public const REVEAL = 'reveal';
    public const SCORES = 'scores';

    public const JOIN_MODES = [
        'name' => ['Name only', 'Scan the QR code, type a name, play. No e-mail.'],
        'registered' => ['Registered players', 'Sign in by e-mail first, as in the other games. For when a prize must reach a known person.'],
    ];

    public const ADVANCES = ['host' => 'When the host presses Next', 'auto' => 'By itself after 5 seconds'];

    public const LEADERBOARDS = ['every' => 'After every question', 'end' => 'Only at the end'];

    protected $fillable = [
        'quiz_set_id', 'name', 'code', 'status', 'phase', 'join_mode', 'give_icons', 'change_icon', 'block_rude',
        'max_players', 'advance', 'leaderboard', 'prize_places', 'hall_of_fame', 'questions', 'current_index',
        'opens_at_ms', 'closes_at_ms', 'phase_at_ms', 'started_at', 'finished_at',
    ];

    /** The same as the table's own defaults, so a session just created already has them. */
    protected $attributes = [
        'status' => self::DRAFT, 'join_mode' => 'name', 'give_icons' => true, 'change_icon' => true, 'block_rude' => true,
        'max_players' => 200, 'advance' => 'host', 'leaderboard' => 'every', 'prize_places' => 3, 'hall_of_fame' => true,
        'current_index' => -1,
    ];

    protected function casts(): array
    {
        return [
            'give_icons' => 'boolean',
            'change_icon' => 'boolean',
            'block_rude' => 'boolean',
            'hall_of_fame' => 'boolean',
            'questions' => 'array',
            'current_index' => 'integer',
            'opens_at_ms' => 'integer',
            'closes_at_ms' => 'integer',
            'phase_at_ms' => 'integer',
            'started_at' => 'datetime',
            'finished_at' => 'datetime',
        ];
    }

    /* ---------------------------------------------------------------------
     | Relations
     * ------------------------------------------------------------------ */

    public function set(): BelongsTo
    {
        return $this->belongsTo(QuizSet::class, 'quiz_set_id');
    }

    public function players(): HasMany
    {
        return $this->hasMany(QuizPlayer::class);
    }

    /** Everybody still in it: a player the host removed is left out. */
    public function activePlayers(): HasMany
    {
        return $this->players()->whereNull('removed_at');
    }

    public function answers(): HasMany
    {
        return $this->hasMany(QuizAnswer::class);
    }

    /** Sessions the public may reach: everything but a draft. */
    public function scopeShown(Builder $query): Builder
    {
        return $query->where('status', '!=', self::DRAFT);
    }

    /* ---------------------------------------------------------------------
     | Questions about it
     * ------------------------------------------------------------------ */

    /** A code nobody else has: six digits, never starting with 0 so it reads the same typed or spoken. */
    public static function freshCode(): string
    {
        do {
            $code = (string) random_int(100000, 999999);
        } while (self::query()->where('code', $code)->exists());

        return $code;
    }

    /** "482 913": easier to read off a screen across a hall. */
    public function spacedCode(): string
    {
        return substr($this->code, 0, 3) . ' ' . substr($this->code, 3);
    }

    public function isOpen(): bool
    {
        return in_array($this->status, [self::LOBBY, self::PLAYING], true);
    }

    public function questionCount(): int
    {
        return count($this->questions ?? []);
    }

    /** The question being asked or just asked, or null before the first. */
    public function currentQuestion(): ?array
    {
        return $this->questions[$this->current_index] ?? null;
    }

    public function onLastQuestion(): bool
    {
        return $this->current_index >= $this->questionCount() - 1;
    }

    /** Where it is, in a few words, for the staff's list and the host. */
    public function stageText(): string
    {
        if ($this->status !== self::PLAYING) {
            return self::STATUS_NAMES[$this->status] ?? $this->status;
        }

        $number = sprintf('Question %d of %d', $this->current_index + 1, $this->questionCount());

        return match ($this->phase) {
            self::REVEAL => $number . ' · answer shown',
            self::SCORES => $number . ' · leaderboard',
            default => $number,
        };
    }
}
