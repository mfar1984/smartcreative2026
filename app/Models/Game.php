<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * One game in the Games catalogue.
 *
 * This row is what staff can change about a game. What the game DOES lives in a
 * class under app/Games, found through App\Games\GameRegistry by this row's slug.
 * Nothing here knows which game it is, and nothing outside app/Games should ask.
 */
class Game extends Model
{
    /** Lower is better: a lap time, a stage time. Stored in milliseconds. */
    public const TIME_ASC = 'time_asc';

    /** Higher is better: points. */
    public const SCORE_DESC = 'score_desc';

    /** @var array<string, string> */
    public const RESULT_KINDS = [
        self::TIME_ASC => 'Fastest time wins',
        self::SCORE_DESC => 'Highest score wins',
    ];

    protected $fillable = [
        'slug',
        'name',
        'description',
        'result_kind',
        'is_active',
        'sort_order',
    ];

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
            'sort_order' => 'integer',
        ];
    }

    /** Catalogue links carry the slug, never the id. */
    public function getRouteKeyName(): string
    {
        return 'slug';
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }

    /** The order every list of games is shown in. */
    public function scopeOrdered(Builder $query): Builder
    {
        return $query->orderBy('sort_order')->orderBy('name');
    }

    public function resultKindLabel(): string
    {
        return self::RESULT_KINDS[$this->result_kind] ?? $this->result_kind;
    }

    /** The challenges this game has been put on. */
    public function challenges(): \Illuminate\Database\Eloquent\Relations\BelongsToMany
    {
        return $this->belongsToMany(GameChallenge::class, 'game_challenge_game')
            ->using(GameChallengeGame::class)
            ->withPivot(['sort_order', 'options']);
    }
}
