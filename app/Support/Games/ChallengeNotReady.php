<?php

namespace App\Support\Games;

use DomainException;

/**
 * A change of state that a challenge is not in a position to make, with the
 * reason in words that can be shown to whoever asked for it.
 */
class ChallengeNotReady extends DomainException
{
}
