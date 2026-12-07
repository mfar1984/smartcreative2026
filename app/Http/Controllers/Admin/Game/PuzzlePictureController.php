<?php

namespace App\Http\Controllers\Admin\Game;

use App\Games\Puzzle\PuzzleGrid;
use App\Http\Controllers\Admin\Game\Concerns\ChecksGamePermission;
use App\Http\Controllers\Controller;
use App\Models\Game;
use App\Models\GamePuzzlePicture;
use App\Services\AdminLogger;
use App\Support\Games\GameSettings;
use App\Support\Games\Puzzle\PictureRefused;
use App\Support\Games\Puzzle\PictureStore;
use Illuminate\Http\Request;

/**
 * The pictures the puzzle game cuts up.
 *
 * A picture is uploaded once and can then be chosen on any number of
 * challenges. It is never edited: a different picture is a different upload.
 * It can be renamed, retired so that no new challenge chooses it, and deleted
 * only while nothing has ever used it.
 */
class PuzzlePictureController extends Controller
{
    use ChecksGamePermission;

    /** What the form accepts, in kilobytes. The picture is shrunk before it is kept. */
    private const MOST_KILOBYTES = 15 * 1024;

    public function index(Request $request)
    {
        $this->need($request, 'games.pictures.view');

        $pictures = GamePuzzlePicture::query()
            ->orderByRaw('retired_at is not null')
            ->orderBy('name')
            ->get();

        return view('admin.game.pictures.index', [
            'pictures' => $pictures,

            // Which challenges have each picture among their choices. Shown on
            // the card, and the reason a picture cannot be deleted.
            'usedBy' => $pictures->mapWithKeys(fn (GamePuzzlePicture $picture) => [
                $picture->id => $picture->challenges()->pluck('name')->all(),
            ])->all(),

            'puzzle' => Game::query()->where('slug', 'puzzle')->first(),
            'counts' => PuzzleGrid::COUNTS,
            'mostMegabytes' => intdiv(self::MOST_KILOBYTES, 1024),
            'enabled' => GameSettings::enabled(),
            'canSeeSettings' => $request->user()->hasPermission('games.settings.view'),
            'canManage' => $request->user()->hasPermission('games.pictures.manage'),
            'canTry' => $request->user()->hasPermission('games.catalogue.view'),
        ]);
    }

    public function store(Request $request, PictureStore $store)
    {
        $this->need($request, 'games.pictures.manage');

        $data = $request->validate([
            'name' => ['required', 'string', 'max:80'],
            'picture' => ['required', 'file', 'max:' . self::MOST_KILOBYTES],
            'rights' => ['accepted'],
        ], [
            'picture.required' => 'Choose the picture to upload.',
            'picture.max' => sprintf('The file is larger than %d MB. Export the picture smaller and upload that.', intdiv(self::MOST_KILOBYTES, 1024)),
            'picture.uploaded' => 'The file did not arrive. It may be larger than this server accepts in one upload.',
            'rights.accepted' => 'Confirm that the organiser may use this picture before uploading it.',
        ]);

        try {
            $picture = $store->store($request->file('picture'), trim($data['name']), $request->user()->id);
        } catch (PictureRefused $refused) {
            return back()->withInput()->withErrors(['picture' => $refused->getMessage()]);
        }

        AdminLogger::activity('games.pictures.manage', sprintf('Uploaded the puzzle picture "%s".', $picture->name));
        AdminLogger::audit($picture, 'puzzle_picture.created', null, $this->snapshot($picture));

        $status = sprintf('"%s" is in the library at %d × %d pixels.', $picture->name, $picture->width, $picture->height);

        if ($picture->isSmall()) {
            $status .= sprintf(
                ' It is a small picture and will look soft on a phone: keep it to %d pieces or fewer, or upload one with at least %d pixels on its shorter side.',
                PictureStore::SMALL_PICTURE_PIECES,
                PictureStore::SHORT_SIDE_WANTED,
            );
        }

        if ($picture->flat_from !== null) {
            $status .= sprintf(
                ' Large parts of it are plain: from about %d pieces up, many pieces will look alike.',
                $picture->flat_from,
            );
        }

        return redirect()->route('admin.games.pictures.index')->with('status', $status);
    }

    public function update(Request $request, GamePuzzlePicture $picture)
    {
        $this->need($request, 'games.pictures.manage');

        $data = $request->validate([
            'name' => ['required', 'string', 'max:80'],
        ]);

        $before = $this->snapshot($picture);

        $picture->update(['name' => trim($data['name'])]);

        if ($picture->wasChanged()) {
            AdminLogger::activity('games.pictures.manage', sprintf('Renamed the puzzle picture "%s" to "%s".', $before['name'], $picture->name));
            AdminLogger::audit($picture, 'puzzle_picture.updated', $before, $this->snapshot($picture));
        }

        return redirect()->route('admin.games.pictures.index')->with('status', sprintf('The picture is now called "%s".', $picture->name));
    }

    /** Off the list a challenge chooses from. Challenges that have it keep it. */
    public function retire(Request $request, GamePuzzlePicture $picture)
    {
        $this->need($request, 'games.pictures.manage');

        if (! $picture->isRetired()) {
            $before = $this->snapshot($picture);

            $picture->update(['retired_at' => now()]);

            AdminLogger::activity('games.pictures.manage', sprintf('Retired the puzzle picture "%s".', $picture->name));
            AdminLogger::audit($picture, 'puzzle_picture.retired', $before, $this->snapshot($picture));
        }

        return redirect()->route('admin.games.pictures.index')
            ->with('status', sprintf('"%s" is retired. Challenges that already have it keep it; it is not offered to new ones.', $picture->name));
    }

    public function restore(Request $request, GamePuzzlePicture $picture)
    {
        $this->need($request, 'games.pictures.manage');

        if ($picture->isRetired()) {
            $before = $this->snapshot($picture);

            $picture->update(['retired_at' => null]);

            AdminLogger::activity('games.pictures.manage', sprintf('Brought back the puzzle picture "%s".', $picture->name));
            AdminLogger::audit($picture, 'puzzle_picture.restored', $before, $this->snapshot($picture));
        }

        return redirect()->route('admin.games.pictures.index')
            ->with('status', sprintf('"%s" can be chosen on a challenge again.', $picture->name));
    }

    /**
     * Gone for good, file and all.
     *
     * Only while nothing has used the picture. A round keeps the address of the
     * file it plays, and so does every replay of a run in that round.
     */
    public function destroy(Request $request, GamePuzzlePicture $picture)
    {
        $this->need($request, 'games.pictures.manage');

        $challenges = $picture->challenges()->pluck('name');

        if ($challenges->isNotEmpty() || $picture->hasBeenPlayedFrom()) {
            return back()->withErrors(['picture' => sprintf(
                '"%s" cannot be deleted: %s. Retire it instead, and it will not be offered to new challenges.',
                $picture->name,
                $challenges->isNotEmpty()
                    ? 'it is chosen on ' . $challenges->implode(', ')
                    : 'rounds have been played with it',
            )]);
        }

        $before = $this->snapshot($picture);
        $name = $picture->name;

        app(PictureStore::class)->forget($picture);
        $picture->delete();

        AdminLogger::activity('games.pictures.manage', sprintf('Deleted the puzzle picture "%s".', $name));
        AdminLogger::audit($picture, 'puzzle_picture.deleted', $before, null);

        return redirect()->route('admin.games.pictures.index')->with('status', sprintf('"%s" has been deleted.', $name));
    }

    /**
     * @return array<string, mixed>
     */
    private function snapshot(GamePuzzlePicture $picture): array
    {
        return [
            'name' => $picture->name,
            'path' => $picture->path,
            'width' => $picture->width,
            'height' => $picture->height,
            'bytes' => $picture->bytes,
            'retired' => $picture->isRetired(),
        ];
    }
}
