<?php

namespace App\Models;

use App\Games\Words\WordsRules;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Storage;

/**
 * A Smart Words tournament: player against player.
 *
 * The same three shapes as a chess tournament: a league (paired round by round
 * against somebody on about the same points), a bracket, or a league whose top
 * places go on into Upper and Lower brackets.
 *
 * What happens in one is decided by App\Support\Words\WordTournamentDirector.
 * This model holds the settings and answers questions about them.
 */
class WordTournament extends Model
{
    public const DRAFT = 'draft';
    public const REGISTRATION = 'registration';
    public const LEAGUE = 'league';
    public const BRACKET = 'bracket';
    public const FINISHED = 'finished';

    public const FORMATS = [
        'league' => 'League only',
        'bracket' => 'Bracket only',
        'league_bracket' => 'League, then Upper and Lower brackets',
    ];

    public const STATUS_NAMES = [
        self::DRAFT => 'Draft',
        self::REGISTRATION => 'Open for players',
        self::LEAGUE => 'League',
        self::BRACKET => 'Bracket',
        self::FINISHED => 'Finished',
    ];

    /** What a board size is called on the form, with about how long a game on it takes. */
    public const SIZE_NAMES = [
        11 => ['Quick · 11 × 11', 'About 10 minutes a game.'],
        13 => ['Standard · 13 × 13', 'About 20 minutes a game.'],
        15 => ['Long · 15 × 15', 'About 30 minutes a game.'],
    ];

    /** Words a tournament's address may not be: they are pages of their own. */
    public const RESERVED_SLUGS = ['open', 'games', 'list', 'state', 'live', 'play', 'join'];

    protected $fillable = [
        'name', 'slug', 'status', 'format', 'league_rounds', 'current_round', 'upper_size', 'lower_size', 'max_players',
        'language', 'wrong_word', 'size', 'look', 'minutes', 'replay_minutes', 'bonus', 'prize_places', 'hall_of_fame',
        'rules_note', 'sponsors', 'started_at', 'finished_at',
    ];

    /** The same as the table's own defaults, so a tournament just created already has them. */
    protected $attributes = [
        'status' => self::DRAFT, 'format' => 'league_bracket', 'league_rounds' => 5, 'current_round' => 0,
        'upper_size' => 4, 'lower_size' => 4, 'max_players' => 16, 'language' => 'ms', 'wrong_word' => 'keep',
        'size' => 13, 'look' => 'paper', 'minutes' => 10, 'replay_minutes' => 5, 'bonus' => 40, 'prize_places' => 3,
        'hall_of_fame' => true,
    ];

    protected function casts(): array
    {
        return [
            'size' => 'integer',
            'minutes' => 'integer',
            'replay_minutes' => 'integer',
            'bonus' => 'integer',
            'hall_of_fame' => 'boolean',
            'sponsors' => 'array',
            'started_at' => 'datetime',
            'finished_at' => 'datetime',
        ];
    }

    public function getRouteKeyName(): string
    {
        return 'slug';
    }

    /* ---------------------------------------------------------------------
     | Relations
     * ------------------------------------------------------------------ */

    public function entries(): HasMany
    {
        return $this->hasMany(WordTournamentPlayer::class);
    }

    public function players(): BelongsToMany
    {
        return $this->belongsToMany(GamePlayer::class, 'word_tournament_players')
            ->withPivot(['seed', 'place'])->withTimestamps();
    }

    public function pairings(): HasMany
    {
        return $this->hasMany(WordPairing::class);
    }

    /** Tournaments the public may see: everything but a draft. */
    public function scopeShown(Builder $query): Builder
    {
        return $query->where('status', '!=', self::DRAFT);
    }

    /* ---------------------------------------------------------------------
     | State
     * ------------------------------------------------------------------ */

    public function isRunning(): bool
    {
        return in_array($this->status, [self::LEAGUE, self::BRACKET], true);
    }

    public function hasLeague(): bool
    {
        return $this->format !== 'bracket';
    }

    public function hasBracket(): bool
    {
        return $this->format !== 'league';
    }

    public function timeText(): string
    {
        return $this->minutes > 0 ? sprintf('%d minutes each', $this->minutes) : 'No clock';
    }

    public function languageText(): string
    {
        return WordsRules::LANGUAGES[$this->language] ?? $this->language;
    }

    public function boardText(): string
    {
        return sprintf('%d × %d', $this->size, $this->size);
    }

    /** "League · Round 3 of 5", "Bracket", and so on: where the tournament is. */
    public function stageText(): string
    {
        return match ($this->status) {
            self::LEAGUE => sprintf('League · Round %d of %d', $this->current_round, $this->league_rounds),
            default => self::STATUS_NAMES[$this->status] ?? '',
        };
    }

    /**
     * The sponsor logos, as the big screen needs them.
     *
     * @return array<int, array{name: string, url: string}>
     */
    public function sponsorList(): array
    {
        return array_map(
            fn (array $one) => ['name' => (string) ($one['name'] ?? ''), 'url' => Storage::disk('public')->url($one['path'])],
            array_values(array_filter($this->sponsors ?? [], fn ($one) => is_array($one) && ! empty($one['path']))),
        );
    }
}
