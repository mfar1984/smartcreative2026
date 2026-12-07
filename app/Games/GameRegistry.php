<?php

namespace App\Games;

use App\Models\Game;
use RuntimeException;

/**
 * Finds the class that runs a game.
 *
 * The map is config/games.php, slug to class. It is the only place in the
 * platform that turns a catalogue row into behaviour, which is what lets every
 * other class take a GameDefinition and never ask which game it has.
 */
final class GameRegistry
{
    /** @var array<string, GameDefinition> */
    private static array $resolved = [];

    public static function for(Game $game): GameDefinition
    {
        return self::forSlug($game->slug);
    }

    /**
     * @throws RuntimeException when the slug has no class, or the class is not a game
     */
    public static function forSlug(string $slug): GameDefinition
    {
        if (isset(self::$resolved[$slug])) {
            return self::$resolved[$slug];
        }

        $class = config('games.definitions.' . $slug);

        if (! is_string($class) || $class === '') {
            throw new RuntimeException(sprintf(
                'The game "%s" is in the catalogue but has no class in config/games.php. Add it under "definitions", then run php artisan config:clear.',
                $slug,
            ));
        }

        if (! is_subclass_of($class, GameDefinition::class)) {
            throw new RuntimeException(sprintf(
                'config/games.php maps "%s" to %s, which does not implement %s.',
                $slug,
                $class,
                GameDefinition::class,
            ));
        }

        $definition = app($class);

        // A class filed under the wrong key would run one game's rules against
        // another game's results, and nothing else would notice.
        if ($definition->slug() !== $slug) {
            throw new RuntimeException(sprintf(
                'config/games.php maps "%s" to %s, but that class says its slug is "%s".',
                $slug,
                $class,
                $definition->slug(),
            ));
        }

        return self::$resolved[$slug] = $definition;
    }

    /** Whether a catalogue row has something to run it. Never throws. */
    public static function has(string $slug): bool
    {
        $class = config('games.definitions.' . $slug);

        return is_string($class) && is_subclass_of($class, GameDefinition::class);
    }

    /** Forget what was resolved, for tests that change the config. */
    public static function flush(): void
    {
        self::$resolved = [];
    }
}
