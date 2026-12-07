<?php

namespace App\Games;

use App\Models\GameChallenge;

/**
 * For a game that can be chosen and still not be playable as a challenge has it
 * set up.
 *
 * Optional. A game that implements this is asked before a challenge is opened,
 * and anything it answers stops the opening and is shown to staff as it is. A
 * game with nothing that can go wrong in its options does not implement it.
 */
interface ChecksReadiness
{
    /**
     * What is wrong with this game on this challenge, each as one sentence that
     * says what to do about it. Empty when nothing is.
     *
     * @param  array<string, mixed>  $options  as saved from optionFields()
     * @return array<int, string>
     */
    public function readinessProblems(GameChallenge $challenge, array $options): array;
}
