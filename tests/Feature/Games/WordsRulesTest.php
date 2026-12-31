<?php

namespace Tests\Feature\Games;

use App\Games\Words\WordsRules;
use Tests\TestCase;

/**
 * The server's rules of Smart Words against the browser's.
 *
 * tests/Fixtures/words/rules.json holds the browser's own answers (see
 * resources/js/games/words/tools/build-fixtures.mjs): the bag for a seed, where
 * the bonus squares are, and what a turn makes. The server has to give the
 * same answer to each, or a game played fairly in the browser is refused.
 */
class WordsRulesTest extends TestCase
{
    private static function fixture(): array
    {
        return json_decode((string) file_get_contents(base_path('tests/Fixtures/words/rules.json')), true);
    }

    public function test_a_seed_gives_the_same_bag_as_in_the_browser(): void
    {
        $bags = self::fixture()['bags'];

        $this->assertCount(18, $bags);

        foreach ($bags as $one) {
            $this->assertSame($one['bag'], WordsRules::bag($one['language'], $one['size'], $one['seed']), "{$one['language']} {$one['size']} seed {$one['seed']}");
        }
    }

    public function test_a_bag_holds_exactly_what_the_board_size_says(): void
    {
        foreach (array_keys(WordsRules::LANGUAGES) as $language) {
            foreach (WordsRules::TILES as $size => $tiles) {
                $this->assertSame($tiles, array_sum(WordsRules::counts($language, $size)), "{$language} {$size}");
                $this->assertSame($tiles, strlen(WordsRules::bag($language, $size, 99)));
            }
        }

        // Bahasa Melayu is played without Q and X.
        $this->assertArrayNotHasKey('Q', WordsRules::counts('ms', 15));
        $this->assertArrayNotHasKey('X', WordsRules::counts('ms', 15));
        $this->assertArrayHasKey('Q', WordsRules::counts('en', 15));
    }

    public function test_the_bonus_squares_are_where_the_browser_draws_them(): void
    {
        foreach (self::fixture()['layouts'] as $size => $squares) {
            $layout = WordsRules::layout((int) $size);
            $mine = [];

            for ($square = 0; $square < $size * $size; $square++) {
                $mine[] = $layout[$square] ?? '-';
            }

            $this->assertSame($squares, implode(',', $mine), "{$size} × {$size}");
        }
    }

    public function test_a_turn_makes_the_same_words_and_points_as_in_the_browser(): void
    {
        $turns = self::fixture()['turns'];
        $refused = 0;

        $this->assertGreaterThan(30, count($turns));

        foreach ($turns as $index => $turn) {
            $mine = WordsRules::judge($turn['board'], $turn['size'], $turn['tiles'], $turn['language'], $turn['bonus']);

            if (isset($turn['answer']['error'])) {
                $refused++;
                $this->assertSame($turn['answer']['error'], $mine['error'] ?? null, "turn {$index}");

                continue;
            }

            $this->assertArrayNotHasKey('error', $mine, "turn {$index}");
            $this->assertSame($turn['answer']['words'], $mine['words'], "turn {$index}");
            $this->assertSame($turn['answer']['score'], $mine['score'], "turn {$index}");
            $this->assertSame($turn['answer']['board'], $mine['board'], "turn {$index}");
        }

        $this->assertGreaterThanOrEqual(5, $refused);
    }

    public function test_what_is_sent_as_a_turn_is_tidied_or_refused(): void
    {
        $this->assertSame([[6, 6, 'A'], [6, 7, 'B']], WordsRules::tiles([[6, 6, 'A'], [6, 7, 'B']], 13));

        foreach ([null, 'AB', [], [[6, 6]], [[6, 6, 'AB']], [[6, 6, 'a']], [[6, 6, '1']], [[13, 0, 'A']], [[-1, 0, 'A']], [['6', 6, 'A']], array_fill(0, 8, [6, 6, 'A'])] as $given) {
            $this->assertNull(WordsRules::tiles($given, 13), json_encode($given));
        }

        // Two letters on one square is a turn the board refuses.
        $this->assertArrayHasKey('error', WordsRules::judge(WordsRules::emptyBoard(13), 13, [[6, 6, 'A'], [6, 6, 'B']], 'ms', 40));
    }
}
