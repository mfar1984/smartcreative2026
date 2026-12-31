<?php

namespace App\Games\Words;

use App\Games\GameDefinition;
use App\Games\RoundSetup;
use App\Games\Verdict;
use App\Games\WantsRunTime;
use App\Models\Game;
use App\Models\GameChallenge;
use App\Models\WordMatch;
use App\Support\Games\GameSettings;
use App\Support\Words\WordList;

/**
 * Smart Words against the computer: make words on the board for a set number
 * of turns, and the highest score wins.
 *
 * The player goes first and the computer answers every turn, so the board
 * fills up the way it does between two people. Only the player's points count;
 * the computer is there to play against, not to beat.
 *
 * The browser plays the game and the computer both. What the server decides
 * is the bag: everybody in a round draws their letters from the same shuffled
 * bag, in the same order. And when a result arrives, WordsTraceValidator plays
 * the recording through again: every letter has to have been in the hand that
 * played it, every word has to be in the word list, and the points have to add
 * up to what was reported.
 */
final class WordsGame implements GameDefinition, WantsRunTime
{
    public const LEVELS = [
        'easy' => 'Easy: plays short, low-scoring words',
        'medium' => 'Medium: plays a fair word, seldom the best one',
        'hard' => 'Hard: plays the highest-scoring word it can find',
    ];

    public const DEFAULT_LEVEL = 'medium';

    /** How many turns the player gets. */
    public const TURNS = [6, 8, 10, 12, 15];
    public const DEFAULT_TURNS = 10;

    /** How long one game may take, in minutes. */
    public const LIMITS = [10, 15, 20, 30];
    public const DEFAULT_LIMIT = 15;

    public function slug(): string
    {
        return 'words';
    }

    public function resultKind(): string
    {
        return Game::SCORE_DESC;
    }

    public function clientEntry(): string
    {
        return 'resources/js/games/words/main.js';
    }

    public function optionFields(): array
    {
        return [
            [
                'key' => 'language',
                'type' => 'radios',
                'label' => 'Language',
                'help' => 'Decides which words count and what each letter is worth. The word lists are kept in Games › Words › Word List.',
                'choices' => WordsRules::LANGUAGES,
                'default' => 'ms',
            ],
            [
                'key' => 'level',
                'type' => 'select',
                'label' => 'Computer Level',
                'help' => 'Everybody in a round plays the same computer. Only the player\'s own points count.',
                'choices' => self::LEVELS,
                'default' => self::DEFAULT_LEVEL,
            ],
            [
                'key' => 'turns',
                'type' => 'select',
                'label' => 'Turns',
                'help' => 'How many turns a player gets. The game ends after the last one.',
                'choices' => collect(self::TURNS)->mapWithKeys(fn (int $turns) => [(string) $turns => "{$turns} turns"])->all(),
                'default' => (string) self::DEFAULT_TURNS,
            ],
            [
                'key' => 'limit',
                'type' => 'select',
                'label' => 'Longest A Game May Take',
                'help' => 'A game that reaches this ends with the points made so far.',
                'choices' => collect(self::LIMITS)->mapWithKeys(fn (int $minutes) => [(string) $minutes => "{$minutes} minutes"])->all(),
                'default' => (string) self::DEFAULT_LIMIT,
                'note' => 'When you save, the entry cut-off above is raised to make room for a game this long if it is too short, and you are told the new figure. The round has to be longer than this.',
            ],
            [
                'key' => 'size',
                'type' => 'select',
                'label' => 'Board Size',
                'choices' => [11 => 'Quick · 11 × 11', 13 => 'Standard · 13 × 13', 15 => 'Long · 15 × 15'],
                'default' => (string) WordsRules::DEFAULT_SIZE,
            ],
            [
                'key' => 'look',
                'type' => 'select',
                'label' => 'Look',
                'help' => 'The colours of the board and the letters.',
                'choices' => WordMatch::LOOKS,
                'default' => 'paper',
            ],
        ];
    }

    /**
     * Language, board, level and the bag's seed for one round.
     *
     * The seed is taken from the challenge and the round, so everybody in a
     * round draws the same letters in the same order, and no two rounds have
     * the same bag.
     */
    public function setupFor(GameChallenge $challenge, int $sequence, array $options, ?array $previousSetup): RoundSetup
    {
        $language = WordsRules::language($options['language'] ?? null);
        $level = self::pick($options['level'] ?? null, self::LEVELS, self::DEFAULT_LEVEL);
        $turns = self::turns($options['turns'] ?? null);

        return new RoundSetup(
            [
                'language' => $language,
                'size' => WordsRules::size($options['size'] ?? null),
                'look' => self::pick($options['look'] ?? null, WordMatch::LOOKS, 'paper'),
                'level' => $level,
                'turns' => $turns,
                'bonus' => WordMatch::DEFAULT_BONUS,
                'seed' => crc32('words:' . (int) $challenge->getKey() . ':' . $sequence) & 0x7FFFFFFF,
                'label' => sprintf('%s · %d turns · Computer %s', WordsRules::LANGUAGES[$language], $turns, ucfirst($level)),
            ],
            // A score has no quickest: the platform asks this only of a game timed by the clock.
            1,
            min($this->wantedRunMs($options), $challenge->runLimitMs()),
        );
    }

    public function clientPayload(RoundSetup $setup): array
    {
        $language = WordsRules::language($setup->setup['language'] ?? null);

        return [
            'language' => $language,
            'size' => WordsRules::size($setup->setup['size'] ?? null),
            'look' => self::pick($setup->setup['look'] ?? null, WordMatch::LOOKS, 'paper'),
            'level' => self::pick($setup->setup['level'] ?? null, self::LEVELS, self::DEFAULT_LEVEL),
            'turns' => self::turns($setup->setup['turns'] ?? null),
            'bonus' => (int) ($setup->setup['bonus'] ?? WordMatch::DEFAULT_BONUS),
            'seed' => (int) ($setup->setup['seed'] ?? 0),
            'limit_ms' => $setup->limitValue,
            // The computer needs the whole list; the browser fetches it once and keeps it.
            'words_url' => route('games.words.list', ['language' => $language, 'v' => WordList::version($language)]),
        ];
    }

    public function verify(RoundSetup $setup, array $payload, int $serverElapsedMs): Verdict
    {
        $validator = new WordsTraceValidator(
            WordsRules::language($setup->setup['language'] ?? null),
            WordsRules::size($setup->setup['size'] ?? null),
            (int) ($setup->setup['seed'] ?? 0),
            self::turns($setup->setup['turns'] ?? null),
            (int) ($setup->setup['bonus'] ?? WordMatch::DEFAULT_BONUS),
            GameSettings::flagClockGapSeconds(),
        );

        return $validator->check(
            is_array($payload['trace'] ?? null) ? $payload['trace'] : [],
            is_int($payload['result'] ?? null) ? $payload['result'] : (int) ($payload['result'] ?? 0),
            $serverElapsedMs,
        );
    }

    public function formatResult(int $value): string
    {
        return max(0, $value) . ' points';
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

    private static function turns(mixed $asked): int
    {
        return in_array((int) $asked, self::TURNS, true) ? (int) $asked : self::DEFAULT_TURNS;
    }

    /**
     * @param  array<string, string>  $choices
     */
    private static function pick(mixed $chosen, array $choices, string $default): string
    {
        return is_string($chosen) && array_key_exists($chosen, $choices) ? $chosen : $default;
    }
}
