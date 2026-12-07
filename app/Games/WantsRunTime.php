<?php

namespace App\Games;

/**
 * For a game whose runs need more or less time depending on how a challenge has
 * it set up.
 *
 * Optional. A rally stage takes what it takes and the default suits it. A puzzle
 * of a hundred pieces does not fit in the time a puzzle of twenty does, and
 * nobody setting a challenge up should have to work out by how much. A game that
 * implements this is asked when the challenge is saved, and the challenge's
 * entry cut-off is raised to make room if it is too short.
 */
interface WantsRunTime
{
    /**
     * How long one run should be allowed, in milliseconds, for a first-time
     * player to have a fair chance. 0 when the options leave nothing to play.
     *
     * @param  array<string, mixed>  $options  as saved from optionFields()
     */
    public function wantedRunMs(array $options): int;
}
