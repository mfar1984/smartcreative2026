<?php

namespace App\Support\Games;

use RuntimeException;

/**
 * A result could not be struck out or put back. The message is a sentence for
 * the staff member who tried.
 */
final class VoidRefused extends RuntimeException
{
}
