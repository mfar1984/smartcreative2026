<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Storage;

/**
 * One picture the puzzle game can cut up.
 *
 * The file on disk is already the one players are sent: small enough for a
 * phone, the right way up, and with nothing in it but the picture. Where it came
 * from is not kept.
 */
class GamePuzzlePicture extends Model
{
    protected $fillable = [
        'name',
        'path',
        'thumb_path',
        'width',
        'height',
        'bytes',
        'flat_from',
        'rights_confirmed_by',
        'retired_at',
        'created_by',
    ];

    protected function casts(): array
    {
        return [
            'width' => 'integer',
            'height' => 'integer',
            'bytes' => 'integer',
            'flat_from' => 'integer',
            'retired_at' => 'datetime',
        ];
    }

    /** What a challenge's options call this picture. Never a bare number. */
    public function optionKey(): string
    {
        return 'p' . $this->getKey();
    }

    /** The id inside an option key, or null when it is not one. */
    public static function idFromOptionKey(mixed $key): ?int
    {
        return is_string($key) && preg_match('/^p([1-9][0-9]{0,9})$/', $key, $found) === 1
            ? (int) $found[1]
            : null;
    }

    public function scopeAvailable(Builder $query): Builder
    {
        return $query->whereNull('retired_at');
    }

    /**
     * Whether the picture is smaller than a phone wants. It is still playable:
     * it is stretched to fit, and looks soft.
     */
    public function isSmall(): bool
    {
        return min($this->width, $this->height) < \App\Support\Games\Puzzle\PictureStore::SHORT_SIDE_WANTED;
    }

    public function isRetired(): bool
    {
        return $this->retired_at !== null;
    }

    public function url(): string
    {
        return Storage::disk('public')->url($this->path);
    }

    public function thumbUrl(): string
    {
        return Storage::disk('public')->url($this->thumb_path);
    }

    /** The file's own name, which is all Test Drive is given. */
    public function fileName(): string
    {
        return basename($this->path);
    }

    public function confirmedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'rights_confirmed_by');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * The challenges that have this picture among their choices.
     *
     * Read in PHP: the choices are JSON on the row that joins a challenge to a
     * game, and there are never many of those.
     *
     * @return Collection<int, GameChallenge>
     */
    public function challenges(): Collection
    {
        $key = $this->optionKey();

        $ids = GameChallengeGame::query()
            ->get(['game_challenge_id', 'options'])
            ->filter(function (GameChallengeGame $row) use ($key) {
                $pictures = is_array($row->options) ? ($row->options['pictures'] ?? null) : null;

                return is_array($pictures) && in_array($key, $pictures, true);
            })
            ->pluck('game_challenge_id')
            ->unique();

        return $ids->isEmpty()
            ? collect()
            : GameChallenge::query()->whereIn('id', $ids)->orderBy('name')->get();
    }

    /**
     * Whether any round was ever set up to play this picture.
     *
     * A round keeps the file's path. Taking the file away would leave that
     * round, and every replay of a run in it, with nothing to draw.
     */
    public function hasBeenPlayedFrom(): bool
    {
        $id = (int) $this->getKey();

        return GameRoundSetup::query()
            ->get(['setup'])
            ->contains(fn (GameRoundSetup $row) => is_array($row->setup)
                && (int) ($row->setup['picture'] ?? 0) === $id
                && ($row->setup['path'] ?? null) === $this->path);
    }
}
