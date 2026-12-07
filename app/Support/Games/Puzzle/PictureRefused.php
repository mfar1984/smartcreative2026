<?php

namespace App\Support\Games\Puzzle;

use App\Models\GamePuzzlePicture;
use RuntimeException;

/**
 * An uploaded picture that cannot be used as a puzzle.
 *
 * The message is written for the person who uploaded it and is shown to them as
 * it is.
 */
final class PictureRefused extends RuntimeException
{
    /**
     * @param  GamePuzzlePicture|null  $existing  set when the only thing wrong is that the library already has this picture
     */
    public function __construct(string $message, public readonly ?GamePuzzlePicture $existing = null)
    {
        parent::__construct($message);
    }
}
