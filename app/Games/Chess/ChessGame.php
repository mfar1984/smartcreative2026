<?php

namespace App\Games\Chess;

use App\Games\GameDefinition;
use App\Games\RoundSetup;
use App\Games\Verdict;
use App\Games\WantsRunTime;
use App\Models\Game;
use App\Models\GameChallenge;
use App\Support\Games\GameSettings;

/**
 * Chess against the computer: checkmate it, and the fastest to do so wins.
 *
 * The player is White and moves first; the computer is Black. The clock runs
 * from the moment the board is handed over to the mating move. A game that is
 * lost, drawn or runs out of time has no result, the way a rally run that never reaches the finish
 * has none.
 *
 * The browser plays the game and the computer both. What the server keeps to
 * itself is the level and the seed a round is played on, and whether a
 * recorded game is one the computer really lost (ChessTraceValidator plays it
 * again to see).
 *
 * How the game looks, the board, the two sets of pieces and what is behind
 * them, is chosen on the challenge. The player's pieces are always from the
 * light colours and the computer's from the dark ones, so the two sides can
 * never be mistaken for each other.
 */
final class ChessGame implements GameDefinition, WantsRunTime
{
    public const LEVELS = [
        'easy' => 'Easy: plays a careless move about one time in three',
        'medium' => 'Medium: looks two moves ahead, careless now and then',
        'hard' => 'Hard: looks three moves ahead and is never careless',
    ];

    /** How long one game may take, in minutes. */
    public const LIMITS = [5, 10, 15];
    public const DEFAULT_LIMIT = 10;

    public const BOARDS = [
        'carbon' => 'Carbon Steel',
        'blue' => 'Blue Steel',
        'bronze' => 'Bronze',
        'marble' => 'Marble',
        'walnut' => 'Walnut',
        'green' => 'Tournament Green',
    ];

    /** The colours White plays in, and so the player. */
    public const LIGHT_PIECES = [
        'silver' => 'Silver',
        'pearl' => 'Pearl White',
        'ice' => 'Ice Blue',
    ];

    /** The colours Black plays in, and so the computer. */
    public const DARK_PIECES = [
        'gold' => 'Gold',
        'black' => 'Black',
        'navy' => 'Dark Blue',
        'bronze' => 'Bronze',
        'red' => 'Dark Red',
    ];

    public const BACKGROUNDS = [
        'arena' => 'Arena',
        'carbon' => 'Carbon',
        'gold' => 'Gold Spotlight',
        'blue' => 'Blue Spotlight',
        'emerald' => 'Emerald',
    ];

    /**
     * Quicker than this nobody mates anything: four moves are the least a mate
     * takes against a side that defends at all, and the computer's replies are
     * shown for most of half a second each.
     */
    private const FLOOR_MS = 2500;

    public function slug(): string
    {
        return 'chess';
    }

    public function resultKind(): string
    {
        return Game::TIME_ASC;
    }

    public function clientEntry(): string
    {
        return 'resources/js/games/chess/main.js';
    }

    public function optionFields(): array
    {
        $pictures = fn (string $kind, array $choices): array => collect($choices)
            ->mapWithKeys(fn (string $name, string $key) => [$key => asset("images/games/chess/{$kind}-{$key}.webp")])
            ->all();

        return [
            [
                'key' => 'level',
                'type' => 'select',
                'label' => 'Computer Level',
                'help' => 'Everybody in a round plays the same computer. Easy lets most people win; Hard is for people who play.',
                'choices' => self::LEVELS,
                'default' => ChessEngine::DEFAULT_LEVEL,
            ],
            [
                'key' => 'limit',
                'type' => 'select',
                'label' => 'Longest A Game May Take',
                'help' => 'A game that reaches this is ended and has no result.',
                'choices' => collect(self::LIMITS)->mapWithKeys(fn (int $minutes) => [(string) $minutes => "{$minutes} minutes"])->all(),
                'default' => (string) self::DEFAULT_LIMIT,
                'note' => 'When you save, the entry cut-off above is raised to make room for a game this long if it is too short, and you are told the new figure. The round has to be longer than this.',
            ],
            [
                'key' => 'board',
                'type' => 'radios',
                'label' => 'Board',
                'choices' => self::BOARDS,
                'images' => $pictures('board', self::BOARDS),
                'default' => 'carbon',
            ],
            [
                'key' => 'light',
                'type' => 'radios',
                'label' => "The Player's Pieces",
                'help' => 'The player is White and moves first. White plays in a light colour.',
                'choices' => self::LIGHT_PIECES,
                'images' => $pictures('pieces', self::LIGHT_PIECES),
                'default' => 'silver',
            ],
            [
                'key' => 'dark',
                'type' => 'radios',
                'label' => "The Computer's Pieces",
                'help' => 'Black plays in a dark colour, so the two sides can never look alike.',
                'choices' => self::DARK_PIECES,
                'images' => $pictures('pieces', self::DARK_PIECES),
                'default' => 'gold',
            ],
            [
                'key' => 'background',
                'type' => 'select',
                'label' => 'Background',
                'help' => 'What is behind the board.',
                'choices' => self::BACKGROUNDS,
                'default' => 'arena',
            ],
        ];
    }

    /**
     * Level, seed and looks for one round.
     *
     * The seed is taken from the challenge and the round, so everybody in a
     * round meets the same computer, careless at the same moments, and no two
     * rounds meet quite the same one.
     */
    public function setupFor(GameChallenge $challenge, int $sequence, array $options, ?array $previousSetup): RoundSetup
    {
        $level = self::pick($options['level'] ?? null, self::LEVELS, ChessEngine::DEFAULT_LEVEL);

        return new RoundSetup(
            [
                'level' => $level,
                'seed' => crc32('chess:' . (int) $challenge->getKey() . ':' . $sequence) & 0x7FFFFFFF,
                'board' => self::pick($options['board'] ?? null, self::BOARDS, 'carbon'),
                'light' => self::pick($options['light'] ?? null, self::LIGHT_PIECES, 'silver'),
                'dark' => self::pick($options['dark'] ?? null, self::DARK_PIECES, 'gold'),
                'background' => self::pick($options['background'] ?? null, self::BACKGROUNDS, 'arena'),
                'label' => sprintf('Against the computer · %s', ucfirst($level)),
            ],
            self::FLOOR_MS,
            // What staff chose, and never past the end of the round.
            min($this->wantedRunMs($options), $challenge->runLimitMs()),
        );
    }

    public function clientPayload(RoundSetup $setup): array
    {
        return [
            'level' => self::pick($setup->setup['level'] ?? null, self::LEVELS, ChessEngine::DEFAULT_LEVEL),
            'seed' => (int) ($setup->setup['seed'] ?? 0),
            'board' => self::pick($setup->setup['board'] ?? null, self::BOARDS, 'carbon'),
            'light' => self::pick($setup->setup['light'] ?? null, self::LIGHT_PIECES, 'silver'),
            'dark' => self::pick($setup->setup['dark'] ?? null, self::DARK_PIECES, 'gold'),
            'background' => self::pick($setup->setup['background'] ?? null, self::BACKGROUNDS, 'arena'),
            'limit_ms' => $setup->limitValue,
        ];
    }

    public function verify(RoundSetup $setup, array $payload, int $serverElapsedMs): Verdict
    {
        $validator = new ChessTraceValidator(
            self::pick($setup->setup['level'] ?? null, self::LEVELS, ChessEngine::DEFAULT_LEVEL),
            (int) ($setup->setup['seed'] ?? 0),
            GameSettings::flagNearFloorPercent(),
            GameSettings::flagClockGapSeconds(),
        );

        return $validator->check(
            is_array($payload['trace'] ?? null) ? $payload['trace'] : [],
            is_int($payload['result'] ?? null) ? $payload['result'] : (int) ($payload['result'] ?? 0),
            $setup->floorValue,
            $serverElapsedMs,
        );
    }

    public function formatResult(int $value): string
    {
        $value = max(0, $value);

        return sprintf(
            '%d:%02d.%03d',
            intdiv($value, 60000),
            intdiv($value % 60000, 1000),
            $value % 1000,
        );
    }

    public function wantedRunMs(array $options): int
    {
        $minutes = (int) ($options['limit'] ?? 0);

        return (in_array($minutes, self::LIMITS, true) ? $minutes : self::DEFAULT_LIMIT) * 60000;
    }

    /** The limit is what staff chose. There is no longer one to stretch to. */
    public function roomyRunMs(array $options): int
    {
        return $this->wantedRunMs($options);
    }

    /**
     * @param  array<string, string>  $choices
     */
    private static function pick(mixed $chosen, array $choices, string $default): string
    {
        return is_string($chosen) && array_key_exists($chosen, $choices) ? $chosen : $default;
    }
}
