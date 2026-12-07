<?php

namespace App\Games;

use App\Models\User;

/**
 * For a game whose options on a challenge can include files uploaded on the
 * challenge form itself.
 *
 * Optional. A game says it wants a file by returning an option field of type
 * `upload` from optionFields(). The form draws a file input for it, and when the
 * form is saved the files are handed to the game here, before its options are
 * checked. The game keeps the files wherever it keeps such things and answers
 * with the options as they should now be read: for the puzzle, the pictures
 * that were ticked plus the ones just uploaded.
 *
 * The platform stores nothing about the files. An `upload` field has no value
 * of its own among a challenge's options.
 */
interface TakesUploads
{
    /**
     * @param  array<string, mixed>  $posted  this game's options as the form sent them
     * @param  array<string, mixed>  $files  this game's uploaded files, keyed by field
     * @return array{0: array<string, mixed>, 1: array<string, string>}
     *                                                                   the options to go on with, then anything that went wrong, keyed by field
     */
    public function receiveUploads(array $posted, array $files, ?User $by): array;
}
