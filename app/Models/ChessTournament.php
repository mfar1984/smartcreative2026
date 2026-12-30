<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Storage;

/**
 * A chess tournament: player against player.
 *
 * Three shapes. A league (everybody plays a number of rounds, paired each
 * round against somebody on about the same points), a bracket, or a league
 * whose top places go on into Upper and Lower brackets: lose in Upper and you
 * drop to Lower, lose in Lower and you are out.
 *
 * What happens in one is decided by App\Support\Chess\TournamentDirector. This
 * model holds the settings and answers questions about them.
 */
class ChessTournament extends Model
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

    /** Ready-made times: key => [name, minutes, seconds added a move]. */
    public const TIMES = [
        'bullet-1-0' => ['Bullet 1+0', 1, 0],
        'blitz-3-2' => ['Blitz 3+2', 3, 2],
        'blitz-5-0' => ['Blitz 5+0', 5, 0],
        'blitz-5-3' => ['Blitz 5+3', 5, 3],
        'rapid-10-0' => ['Rapid 10+0', 10, 0],
        'rapid-15-10' => ['Rapid 15+10', 15, 10],
        'classical-30-0' => ['Classical 30+0', 30, 0],
    ];

    /** The looks a tournament chooses from. The names match resources/js/games/chess/view/look.js. */
    public const BOARDS = [
        'carbon' => 'Carbon Steel', 'blue' => 'Blue Steel', 'bronze' => 'Bronze',
        'marble' => 'Marble', 'walnut' => 'Walnut', 'green' => 'Tournament Green',
    ];

    public const LIGHT_PIECES = ['silver' => 'Silver', 'pearl' => 'Pearl White', 'ice' => 'Ice Blue'];

    public const DARK_PIECES = ['gold' => 'Gold', 'black' => 'Black', 'navy' => 'Dark Blue', 'bronze' => 'Bronze', 'red' => 'Dark Red'];

    public const BACKGROUNDS = ['arena' => 'Arena', 'carbon' => 'Carbon', 'gold' => 'Gold', 'blue' => 'Blue', 'emerald' => 'Emerald'];

    /** Words a tournament's address may not be: they are pages of their own. */
    public const RESERVED_SLUGS = ['state', 'live', 'play', 'join'];

    protected $fillable = [
        'name', 'slug', 'status', 'format', 'league_rounds', 'current_round', 'upper_size', 'lower_size', 'max_players',
        'minutes', 'increment', 'replay_minutes', 'prize_places', 'rules_note', 'board', 'light_pieces', 'dark_pieces',
        'background', 'background_path', 'sponsors', 'started_at', 'finished_at',
    ];

    /** The same as the table's own defaults, so a tournament just created already has them. */
    protected $attributes = [
        'status' => self::DRAFT, 'format' => 'league_bracket', 'league_rounds' => 5, 'current_round' => 0,
        'upper_size' => 4, 'lower_size' => 4, 'max_players' => 16, 'minutes' => 5, 'increment' => 0,
        'replay_minutes' => 3, 'prize_places' => 3, 'board' => 'carbon', 'background' => 'arena',
    ];

    protected function casts(): array
    {
        return [
            'light_pieces' => 'array',
            'dark_pieces' => 'array',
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
        return $this->hasMany(ChessTournamentPlayer::class);
    }

    public function players(): BelongsToMany
    {
        return $this->belongsToMany(GamePlayer::class, 'chess_tournament_players')
            ->withPivot(['seed', 'place', 'light', 'dark'])->withTimestamps();
    }

    public function pairings(): HasMany
    {
        return $this->hasMany(ChessPairing::class);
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
        return sprintf('%d+%d', $this->minutes, $this->increment);
    }

    /** "League · Round 3 of 5", "Bracket", and so on: where the tournament is. */
    public function stageText(): string
    {
        return match ($this->status) {
            self::LEAGUE => sprintf('League · Round %d of %d', $this->current_round, $this->league_rounds),
            default => self::STATUS_NAMES[$this->status] ?? '',
        };
    }

    /** The light colour a player gets: the one asked for if it is allowed, else the first allowed. */
    public function lightFor(?string $asked): string
    {
        $allowed = array_values(array_intersect(array_keys(self::LIGHT_PIECES), $this->light_pieces ?? []));

        return in_array($asked, $allowed, true) ? $asked : ($allowed[0] ?? 'silver');
    }

    public function darkFor(?string $asked): string
    {
        $allowed = array_values(array_intersect(array_keys(self::DARK_PIECES), $this->dark_pieces ?? []));

        return in_array($asked, $allowed, true) ? $asked : ($allowed[0] ?? 'gold');
    }

    public function backgroundUrl(): ?string
    {
        return $this->background_path ? Storage::disk('public')->url($this->background_path) : null;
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

    /** What the chess client is told about the look of a game here. */
    public function look(?string $light = null, ?string $dark = null): array
    {
        return [
            'board' => $this->board,
            'light' => $this->lightFor($light),
            'dark' => $this->darkFor($dark),
            'background' => $this->background,
        ];
    }
}
