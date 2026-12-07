<?php

namespace App\Services\Games;

use App\Models\GameLoginCode;

/**
 * What issuing a code hands back.
 *
 * `$digits` is null for a code that was e-mailed: the caller has no business
 * with it. It is filled only for a booth pass, where the whole point is that a
 * staff member reads it out, and it is meant to be shown once and dropped.
 */
final class IssuedLoginCode
{
    public function __construct(
        public readonly GameLoginCode $code,
        public readonly ?string $digits = null,
    ) {
    }
}
