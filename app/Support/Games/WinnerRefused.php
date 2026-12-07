<?php

namespace App\Support\Games;

use RuntimeException;

/**
 * Winners could not be confirmed or withdrawn, or a prize could not be marked as
 * claimed. The message is a sentence for the staff member who tried.
 */
final class WinnerRefused extends RuntimeException
{
}
