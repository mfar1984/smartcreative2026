<?php

namespace App\Games\Puzzle;

use App\Games\ChecksReadiness;
use App\Games\GameDefinition;
use App\Games\RoundSetup;
use App\Games\TakesUploads;
use App\Games\Verdict;
use App\Games\WantsRunTime;
use App\Models\Game;
use App\Models\GameChallenge;
use App\Models\GamePuzzlePicture;
use App\Models\User;
use App\Services\AdminLogger;
use App\Support\Games\GameSettings;
use App\Support\Games\Puzzle\PictureRefused;
use App\Support\Games\Puzzle\PictureStore;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * The puzzle game: one picture cut into pieces, put back together against the
 * clock.
 *
 * The picture is one staff uploaded (Games, Puzzle Pictures). The browser cuts
 * it, from the grid and the seed a round is given, so everybody in a round gets
 * the same pieces in the same order in the tray.
 *
 * What the server keeps to itself is which picture a round plays, how many
 * pieces it is in, how fast that can possibly be done, and whether a recording
 * of a run is one a person could have made.
 */
final class PuzzleGame implements GameDefinition, ChecksReadiness, TakesUploads, WantsRunTime
{
    /** What survives of a file name when it becomes a picture's name. */
    private const LETTERS = '\p{L}\p{N}';

    public const GUIDES = [
        'outline' => 'Outlines of the pieces only',
        'none' => 'Empty board',
        'faint' => 'Faint picture on the board (easier)',
    ];

    /** The upload field on the challenge form, and the tick that goes with it. */
    public const UPLOAD = 'new_pictures';
    public const RIGHTS = 'rights';

    /** The most one uploaded file may weigh. It is shrunk before it is kept. */
    public const MOST_UPLOAD_BYTES = 15 * 1024 * 1024;

    /** The most files taken in one save. */
    private const MOST_UPLOADS = 10;

    public function slug(): string
    {
        return 'puzzle';
    }

    public function resultKind(): string
    {
        return Game::TIME_ASC;
    }

    public function clientEntry(): string
    {
        return 'resources/js/games/puzzle/main.js';
    }

    public function optionFields(): array
    {
        $pictures = GamePuzzlePicture::query()->available()->orderBy('name')->get();

        // Who is looking at the form. Uploading is its own permission, and the
        // form does not offer what the save would refuse.
        $user = Auth::user();
        $user = $user instanceof User ? $user : null;

        return [
            [
                'key' => 'pictures',
                'type' => 'checkboxes',
                'label' => 'Pictures',
                'help' => 'Rounds take these in turn. Tick only one to play the same picture every round.',
                'choices' => $pictures->mapWithKeys(fn (GamePuzzlePicture $picture) => [
                    $picture->optionKey() => sprintf('%s (%d × %d)', $picture->name, $picture->width, $picture->height),
                ])->all(),
                'images' => $pictures->mapWithKeys(fn (GamePuzzlePicture $picture) => [
                    $picture->optionKey() => asset('storage/' . $picture->thumb_path),
                ])->all(),
                'default' => [],
                'note' => $pictures->isEmpty()
                    ? 'There are no pictures yet. Upload one just below; it is ticked for this challenge when you save.'
                    : null,
                'link' => $pictures->isNotEmpty() && $user?->hasPermission('games.pictures.view')
                    ? ['label' => 'Rename, retire or delete pictures', 'url' => route('admin.games.pictures.index')]
                    : null,
            ],
            ...($user?->hasPermission('games.pictures.manage') ? [[
                'key' => self::UPLOAD,
                'type' => 'upload',
                'label' => 'Upload Pictures',
                'help' => sprintf(
                    'A poster, for instance. JPEG, PNG or WebP, up to %d MB each, best at 800 pixels or more on the shorter side. Saved when you save the challenge, and ticked for it.',
                    intdiv(self::MOST_UPLOAD_BYTES, 1024 * 1024),
                ),
                'accept' => 'image/jpeg,image/png,image/webp',
                'multiple' => true,
                'confirm' => [
                    'key' => self::RIGHTS,
                    'label' => 'The organiser owns these pictures or has permission to use them, and they may be shown to the public.',
                ],
            ]] : []),
            [
                'key' => 'pieces',
                'type' => 'select',
                'label' => 'Pieces',
                'help' => 'About this many. The exact number follows the shape of the picture.',
                'choices' => collect(PuzzleGrid::COUNTS)->mapWithKeys(fn (int $count) => [
                    (string) $count => sprintf('%d pieces, about %s to finish', $count, self::roughly(PuzzleGrid::wantedMs($count))),
                ])->all(),
                'default' => (string) PuzzleGrid::DEFAULT_COUNT,
                'note' => 'A larger puzzle needs longer runs. When you save, the entry cut-off above is raised to make room if it is too short, and you are told the new figure. The round has to be longer than the time shown here.',
            ],
            [
                'key' => 'guide',
                'type' => 'select',
                'label' => 'Guide',
                'help' => 'What the empty board shows the player.',
                'choices' => self::GUIDES,
                'default' => 'outline',
                'note' => 'With the faint picture a player can see where every piece goes, which makes the puzzle a good deal easier and the times closer together.',
            ],
        ];
    }

    /**
     * Pictures uploaded on the challenge form go into the library and are
     * ticked for the challenge being saved.
     *
     * A picture the library already has is not an error here: it is simply
     * ticked, and brought back if it had been retired. Uploading the same
     * poster for a second challenge is the ordinary thing to do.
     */
    public function receiveUploads(array $posted, array $files, ?User $by): array
    {
        $uploads = array_values(array_filter(
            Arr::wrap($files[self::UPLOAD] ?? []),
            fn ($file) => $file instanceof UploadedFile,
        ));

        if ($uploads === []) {
            return [$posted, []];
        }

        if (! $by?->hasPermission('games.pictures.manage')) {
            return [$posted, [self::UPLOAD => 'Uploading a puzzle picture needs the "Upload, rename, retire and delete puzzle pictures" permission.']];
        }

        if (empty($posted[self::RIGHTS])) {
            return [$posted, [self::UPLOAD => 'Nothing was uploaded. Tick the box under the file to confirm the organiser may use the pictures, then choose the files again.']];
        }

        if (count($uploads) > self::MOST_UPLOADS) {
            return [$posted, [self::UPLOAD => sprintf('Upload %d pictures at most in one go.', self::MOST_UPLOADS)]];
        }

        $store = app(PictureStore::class);
        $ticked = is_array($posted['pictures'] ?? null) ? $posted['pictures'] : [];
        $problems = [];

        foreach ($uploads as $file) {
            $called = $file->getClientOriginalName();

            if (! $file->isValid()) {
                $problems[] = sprintf('%s did not arrive. It may be larger than this server accepts in one upload.', $called);

                continue;
            }

            if ($file->getSize() > self::MOST_UPLOAD_BYTES) {
                $problems[] = sprintf('%s is larger than %d MB.', $called, intdiv(self::MOST_UPLOAD_BYTES, 1024 * 1024));

                continue;
            }

            try {
                $picture = $store->store($file, self::nameFrom($called), $by->id);

                AdminLogger::activity('games.pictures.manage', sprintf('Uploaded the puzzle picture "%s" on a challenge form.', $picture->name));
            } catch (PictureRefused $refused) {
                if ($refused->existing === null) {
                    $problems[] = sprintf('%s: %s', $called, $refused->getMessage());

                    continue;
                }

                $picture = $refused->existing;

                if ($picture->isRetired()) {
                    $picture->update(['retired_at' => null]);
                }
            }

            $ticked[] = $picture->optionKey();
        }

        $posted['pictures'] = array_values(array_unique($ticked));

        return [$posted, $problems === [] ? [] : [self::UPLOAD => implode(' ', $problems)]];
    }

    /** "expo_poster-2026 FINAL.jpg" becomes "expo poster 2026 FINAL". */
    private static function nameFrom(string $fileName): string
    {
        $name = pathinfo($fileName, PATHINFO_FILENAME);
        $name = preg_replace('/[^' . self::LETTERS . ' ]+/u', ' ', $name) ?? '';
        $name = trim(preg_replace('/ +/', ' ', $name) ?? '');

        return $name === '' ? 'Picture' : Str::limit($name, 80, '');
    }

    /**
     * Picture, grid and seed for one round.
     *
     * Pictures come round in the order of the library, starting from a place
     * taken from the challenge, so two challenges with the same pictures do not
     * both open on the same one. With more than one picture, no two rounds
     * running are the same.
     */
    public function setupFor(GameChallenge $challenge, int $sequence, array $options, ?array $previousSetup): RoundSetup
    {
        $pictures = $this->chosen($options)->values();

        if ($pictures->isEmpty()) {
            throw new RuntimeException('The puzzle game has no picture to play on this challenge.');
        }

        $id = (int) $challenge->getKey();
        $start = crc32("puzzle:{$id}") % $pictures->count();
        $picture = $pictures[($start + $sequence - 1) % $pictures->count()];

        [$cols, $rows] = PuzzleGrid::for(PuzzleGrid::count($options['pieces'] ?? null), $picture->width, $picture->height);
        $count = $cols * $rows;
        $guide = self::guide($options['guide'] ?? null);

        return new RoundSetup(
            [
                'picture' => (int) $picture->getKey(),
                'path' => $picture->path,
                'width' => $picture->width,
                'height' => $picture->height,
                'cols' => $cols,
                'rows' => $rows,
                'guide' => $guide,
                'seed' => crc32("puzzle:{$id}:{$sequence}") & 0x7FFFFFFF,
                'label' => sprintf('%s · %d × %d (%d pieces)', $picture->name, $cols, $rows, $count),
            ],
            PuzzleGrid::floorMs($count),
            // As long as the round allows, and no shorter. The limit is not what
            // decides who wins; it is only there so every run ends before its
            // round does.
            $challenge->runLimitMs(),
        );
    }

    /**
     * What the browser needs: where the picture is, how to cut it and how long
     * there is.
     *
     * The address is relative on purpose. The page and the picture then always
     * come from the same place, whatever APP_URL says.
     */
    public function clientPayload(RoundSetup $setup): array
    {
        return [
            'picture' => '/storage/' . ltrim((string) ($setup->setup['path'] ?? ''), '/'),
            'width' => (int) ($setup->setup['width'] ?? 0),
            'height' => (int) ($setup->setup['height'] ?? 0),
            'cols' => (int) ($setup->setup['cols'] ?? 0),
            'rows' => (int) ($setup->setup['rows'] ?? 0),
            'guide' => self::guide($setup->setup['guide'] ?? null),
            'seed' => (int) ($setup->setup['seed'] ?? 0),
            'limit_ms' => $setup->limitValue,
        ];
    }

    public function verify(RoundSetup $setup, array $payload, int $serverElapsedMs): Verdict
    {
        $count = (int) ($setup->setup['cols'] ?? 0) * (int) ($setup->setup['rows'] ?? 0);

        if ($count < 4) {
            return Verdict::rejected(PuzzleTraceValidator::MALFORMED);
        }

        $validator = new PuzzleTraceValidator(
            $count,
            GameSettings::flagNearFloorPercent(),
            GameSettings::flagClockGapSeconds(),
        );

        return $validator->check(
            is_array($payload['trace'] ?? null) ? $payload['trace'] : [],
            is_int($payload['result'] ?? null) ? $payload['result'] : (int) ($payload['result'] ?? 0),
            $setup->floorValue,
            $serverElapsedMs,
        );
    }

    public function formatResult(int $value): string
    {
        $value = max(0, $value);

        return sprintf(
            '%d:%02d.%03d',
            intdiv($value, 60000),
            intdiv($value % 60000, 1000),
            $value % 1000,
        );
    }

    /**
     * Whether the challenge has a picture to play and gives a run long enough
     * to finish it.
     */
    public function readinessProblems(GameChallenge $challenge, array $options): array
    {
        $problems = [];
        $ticked = collect(is_array($options['pictures'] ?? null) ? $options['pictures'] : []);
        $pictures = $this->chosen($options);

        if ($pictures->isEmpty()) {
            return ['The puzzle has no picture. Edit the challenge and tick at least one under Pictures.'];
        }

        if ($pictures->count() < $ticked->count()) {
            $problems[] = 'A picture chosen for the puzzle has since been deleted. Edit the challenge and save it again to drop it.';
        }

        $disk = Storage::disk('public');

        foreach ($pictures as $picture) {
            if (! $disk->exists($picture->path)) {
                $problems[] = sprintf('The file for the picture "%s" is missing from storage. Upload it again, or untick it.', $picture->name);
            }
        }

        // Saving the challenge makes room for the puzzle by itself. This is for
        // the challenge saved before that, or changed by hand since.
        $most = $this->mostPieces($options);
        $wanted = PuzzleGrid::wantedMs($most);
        $given = $challenge->runLimitMs();

        if ($given < $wanted) {
            $problems[] = sprintf(
                'A puzzle of %d pieces needs about %s, and a run on this challenge is cut off after %s. Edit the challenge and save it again: the entry cut-off is then set to what the puzzle needs.',
                $most,
                self::roughly($wanted),
                self::roughly($given),
            );
        }

        return $problems;
    }

    public function wantedRunMs(array $options): int
    {
        return PuzzleGrid::wantedMs($this->mostPieces($options));
    }

    public function roomyRunMs(array $options): int
    {
        return PuzzleGrid::roomyMs($this->mostPieces($options));
    }

    /**
     * How many pieces the largest puzzle on a challenge comes to.
     *
     * The picture that cuts into most decides: the number of pieces follows
     * each picture's shape, so 60 pieces of one picture are 63 of another.
     */
    private function mostPieces(array $options): int
    {
        $asked = PuzzleGrid::count($options['pieces'] ?? null);

        return (int) $this->chosen($options)
            ->map(function (GamePuzzlePicture $picture) use ($asked) {
                [$cols, $rows] = PuzzleGrid::for($asked, $picture->width, $picture->height);

                return $cols * $rows;
            })
            ->max();
    }

    /**
     * The pictures a challenge's options name that still exist, in the order of
     * the library. A retired picture a challenge already has stays playable.
     *
     * @return Collection<int, GamePuzzlePicture>
     */
    private function chosen(array $options): Collection
    {
        $ids = collect(is_array($options['pictures'] ?? null) ? $options['pictures'] : [])
            ->map(fn ($key) => GamePuzzlePicture::idFromOptionKey($key))
            ->filter()
            ->unique()
            ->values();

        return $ids->isEmpty()
            ? collect()
            : GamePuzzlePicture::query()->whereIn('id', $ids)->orderBy('id')->get();
    }

    private static function guide(mixed $chosen): string
    {
        return is_string($chosen) && array_key_exists($chosen, self::GUIDES) ? $chosen : 'outline';
    }

    /** 240000 becomes "4 minutes"; 160000 becomes "2 minutes 40 seconds". */
    private static function roughly(int $ms): string
    {
        $seconds = intdiv(max(0, $ms), 1000);
        $minutes = intdiv($seconds, 60);
        $rest = $seconds % 60;

        $parts = [];

        if ($minutes > 0) {
            $parts[] = $minutes . ($minutes === 1 ? ' minute' : ' minutes');
        }

        if ($rest > 0 || $minutes === 0) {
            $parts[] = $rest . ($rest === 1 ? ' second' : ' seconds');
        }

        return implode(' ', $parts);
    }
}
