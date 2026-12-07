<?php

namespace App\Support\Games\Puzzle;

use App\Games\Puzzle\PuzzleGrid;
use App\Models\GamePuzzlePicture;
use GdImage;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

/**
 * Turns an uploaded picture into the one the puzzle game uses.
 *
 * What a person uploads is a poster off a designer's machine: anything from a
 * phone photo to a print file of forty megabytes, sideways as often as not,
 * carrying where it was taken and on what. What is kept is none of that. The
 * picture is decoded, turned the right way up, shrunk to what a phone needs and
 * written out again from the pixels alone, so nothing that was in the file
 * besides the picture survives, and nothing that is not a picture can be stored
 * at all.
 *
 * The file is named after its own contents. The same picture uploaded twice is
 * one file, and its address says nothing about how many there are.
 */
final class PictureStore
{
    public const DIRECTORY = 'games/puzzle';
    public const THUMBS = 'games/puzzle/thumbs';

    /** The most a phone is asked to hold, on the longer side. */
    public const LONG_SIDE = 1600;

    /** Below this on the shorter side there is not enough picture to cut up at all. */
    public const SHORT_SIDE_AT_LEAST = 480;

    /**
     * Below this on the shorter side the picture is kept, with a warning: it is
     * stretched to fill a phone, and the pieces of a large puzzle are a blur.
     */
    public const SHORT_SIDE_WANTED = 800;

    /** The most pieces a picture under the wanted size is good for. */
    public const SMALL_PICTURE_PIECES = 30;

    /** Refused before decoding: decoding is what costs the memory. */
    public const MOST_PIXELS = 20_000_000;

    /** What the stored file should come in under. */
    public const TARGET_BYTES = 500_000;

    private const THUMB_SIDE = 320;

    private const TYPES = [IMAGETYPE_JPEG, IMAGETYPE_PNG, IMAGETYPE_WEBP];

    /**
     * @throws PictureRefused when the file cannot be used, with words for the person who uploaded it
     */
    public function store(UploadedFile $file, string $name, ?int $userId): GamePuzzlePicture
    {
        $image = $this->decode($file);

        try {
            $image = $this->fitted($image);

            $width = imagesx($image);
            $height = imagesy($image);

            [$bytes, $extension] = $this->encode($image);
            $thumb = $this->encodeThumb($image);
            $flatFrom = PictureFlatness::flatFrom($image, PuzzleGrid::COUNTS);
        } finally {
            unset($image);
        }

        $hash = sha1($bytes);
        $path = sprintf('%s/%s.%s', self::DIRECTORY, $hash, $extension);
        $thumbPath = sprintf('%s/%s.jpg', self::THUMBS, $hash);

        $existing = GamePuzzlePicture::query()->where('path', $path)->first();

        if ($existing !== null) {
            throw new PictureRefused(sprintf('This picture is already in the library as "%s".', $existing->name), $existing);
        }

        $disk = Storage::disk('public');

        if (! $disk->put($path, $bytes) || ! $disk->put($thumbPath, $thumb)) {
            $disk->delete([$path, $thumbPath]);

            throw new RuntimeException('The puzzle picture could not be written to storage.');
        }

        return GamePuzzlePicture::create([
            'name' => $name,
            'path' => $path,
            'thumb_path' => $thumbPath,
            'width' => $width,
            'height' => $height,
            'bytes' => strlen($bytes),
            'flat_from' => $flatFrom,
            'rights_confirmed_by' => $userId,
            'created_by' => $userId,
        ]);
    }

    /** Takes a picture's files away. The row is the caller's to delete. */
    public function forget(GamePuzzlePicture $picture): void
    {
        Storage::disk('public')->delete([$picture->path, $picture->thumb_path]);
    }

    /**
     * The picture, decoded and the right way up.
     *
     * The type is read from the file itself. Its name and what the browser said
     * it was are not looked at.
     */
    private function decode(UploadedFile $file): GdImage
    {
        $source = $file->getRealPath();
        $size = $source === false ? false : @getimagesize($source);

        if ($size === false || ! in_array($size[2], self::TYPES, true)) {
            throw new PictureRefused('The file is not a JPEG, PNG or WebP picture.');
        }

        [$width, $height, $type] = $size;

        if ($width < 1 || $height < 1 || $width * $height > self::MOST_PIXELS) {
            throw new PictureRefused(sprintf(
                'The picture is %s × %s pixels, which is too large to open. Export it at 4000 pixels or less on its longer side.',
                number_format($width),
                number_format($height),
            ));
        }

        if (min($width, $height) < self::SHORT_SIDE_AT_LEAST) {
            throw new PictureRefused(sprintf(
                'The picture is %d × %d pixels. It needs at least %d pixels on its shorter side to be cut into a puzzle.',
                $width,
                $height,
                self::SHORT_SIDE_AT_LEAST,
            ));
        }

        $longer = max($width, $height);
        $shorter = min($width, $height);

        if ($longer > 3 * $shorter) {
            throw new PictureRefused('The picture is more than three times as long as it is wide. A puzzle that shape does not fit a phone.');
        }

        $image = match ($type) {
            IMAGETYPE_JPEG => @imagecreatefromjpeg($source),
            IMAGETYPE_PNG => @imagecreatefrompng($source),
            IMAGETYPE_WEBP => function_exists('imagecreatefromwebp') ? @imagecreatefromwebp($source) : false,
        };

        if (! $image instanceof GdImage) {
            throw new PictureRefused('The picture could not be opened. Save it again as a JPEG or PNG and upload that.');
        }

        return $type === IMAGETYPE_JPEG ? $this->upright($image, $source) : $image;
    }

    /** A phone photo says which way up it is instead of being that way up. */
    private function upright(GdImage $image, string $source): GdImage
    {
        if (! function_exists('exif_read_data')) {
            return $image;
        }

        $exif = @exif_read_data($source);
        $turn = match (is_array($exif) ? (int) ($exif['Orientation'] ?? 1) : 1) {
            3, 4 => 180,
            5, 6 => 270,
            7, 8 => 90,
            default => 0,
        };

        if ($turn === 0) {
            return $image;
        }

        $turned = imagerotate($image, $turn, 0);

        return $turned instanceof GdImage ? $turned : $image;
    }

    /**
     * On a white ground, in full colour, no longer than a phone needs.
     *
     * A see-through poster is put on white, which is what it was designed
     * against far more often than black.
     */
    private function fitted(GdImage $image): GdImage
    {
        $width = imagesx($image);
        $height = imagesy($image);
        $scale = min(1, self::LONG_SIDE / max($width, $height));

        $toWidth = max(1, (int) round($width * $scale));
        $toHeight = max(1, (int) round($height * $scale));

        $canvas = imagecreatetruecolor($toWidth, $toHeight);

        if (! $canvas instanceof GdImage) {
            throw new RuntimeException('No memory for the puzzle picture.');
        }

        imagefill($canvas, 0, 0, imagecolorallocate($canvas, 255, 255, 255));
        imagealphablending($canvas, true);
        imagecopyresampled($canvas, $image, 0, 0, 0, 0, $toWidth, $toHeight, $width, $height);

        return $canvas;
    }

    /**
     * The picture as bytes, and the extension that goes with them.
     *
     * WebP where the server can write it, since a poster is half the size that
     * way. Quality steps down until the file is under the target; a poster that
     * is still over at the lowest step is kept as it is, because a slightly
     * large file is better than a smeared picture.
     *
     * @return array{0: string, 1: string}
     */
    private function encode(GdImage $image): array
    {
        $webp = function_exists('imagewebp');
        $bytes = '';

        foreach ([82, 74, 66, 60] as $quality) {
            $bytes = $this->bytes(fn () => $webp ? imagewebp($image, null, $quality) : imagejpeg($image, null, $quality));

            if (strlen($bytes) <= self::TARGET_BYTES) {
                break;
            }
        }

        if ($bytes === '') {
            throw new RuntimeException('The puzzle picture could not be encoded.');
        }

        return [$bytes, $webp ? 'webp' : 'jpg'];
    }

    private function encodeThumb(GdImage $image): string
    {
        $width = imagesx($image);
        $height = imagesy($image);
        $scale = min(1, self::THUMB_SIDE / max($width, $height));

        $thumb = imagescale($image, max(1, (int) round($width * $scale)), max(1, (int) round($height * $scale)));

        if (! $thumb instanceof GdImage) {
            throw new RuntimeException('The puzzle picture could not be made smaller.');
        }

        return $this->bytes(fn () => imagejpeg($thumb, null, 78));
    }

    private function bytes(callable $write): string
    {
        ob_start();

        try {
            $write();
        } finally {
            $bytes = (string) ob_get_clean();
        }

        return $bytes;
    }
}
