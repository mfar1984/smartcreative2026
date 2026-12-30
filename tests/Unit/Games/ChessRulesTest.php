<?php

namespace Tests\Unit\Games;

use App\Games\Chess\ChessEngine;
use App\Games\Chess\ChessRules;
use PHPUnit\Framework\TestCase;

/**
 * The server's chess against the browser's.
 *
 * A recorded game is believed only if the server, playing it again, finds
 * every move legal and every reply of the computer's the same. So the two
 * copies of the rules and of the computer have to agree exactly, down to the
 * order moves are listed in.
 *
 * tests/Fixtures/chess/positions.json was written by the JavaScript the
 * browser runs (npm run build:chess-fixtures). Everything in it is asked of
 * the PHP here.
 */
class ChessRulesTest extends TestCase
{
    /** @return array<int, array<string, mixed>> */
    private static function positions(): array
    {
        return json_decode((string) file_get_contents(dirname(__DIR__, 3) . '/tests/Fixtures/chess/positions.json'), true);
    }

    public function test_there_are_positions_to_check(): void
    {
        $positions = self::positions();

        $this->assertGreaterThan(100, count($positions));
        $this->assertNotEmpty(array_filter($positions, fn (array $one) => $one['status'] !== ChessRules::PLAYING), 'some of them are games that have ended');
    }

    public function test_a_position_goes_to_a_fen_and_back(): void
    {
        foreach (self::positions() as $one) {
            $this->assertSame($one['fen'], ChessRules::toFen(ChessRules::fromFen($one['fen'])));
        }

        $this->assertNull(ChessRules::fromFen('not a position'));
        $this->assertNull(ChessRules::fromFen('8/8/8/8 w - - 0 1'));
    }

    public function test_the_legal_moves_are_the_same_and_in_the_same_order(): void
    {
        foreach (self::positions() as $one) {
            $this->assertSame($one['moves'], ChessRules::legalMoves(ChessRules::fromFen($one['fen'])), $one['fen']);
        }
    }

    public function test_the_number_of_games_from_known_positions_is_the_known_number(): void
    {
        $checked = 0;

        foreach (self::positions() as $one) {
            foreach ($one['counts'] ?? [] as $index => $count) {
                $this->assertSame($count, ChessRules::countGames(ChessRules::fromFen($one['fen']), $index + 1), $one['fen']);
                $checked++;
            }
        }

        $this->assertSame(15, $checked);
    }

    public function test_a_position_is_valued_the_same_and_stands_the_same(): void
    {
        foreach (self::positions() as $one) {
            $position = ChessRules::fromFen($one['fen']);

            $this->assertSame($one['value'], ChessEngine::evaluate($position), $one['fen']);
            $this->assertSame($one['status'], ChessRules::status($position), $one['fen']);
        }
    }

    public function test_the_computer_replies_the_same_on_every_level(): void
    {
        foreach (self::positions() as $one) {
            $position = ChessRules::fromFen($one['fen']);

            foreach ($one['replies'] as $level => $reply) {
                $this->assertSame($reply, ChessEngine::chooseMove($position, $level, $one['seed'], $one['ply']), "{$level}: {$one['fen']}");
            }
        }
    }

    public function test_the_same_three_numbers_always_mix_to_the_same_one(): void
    {
        // The figures core.test.js holds the browser to.
        $this->assertSame(168010121, ChessEngine::mix(12345, 7, 0));
        $this->assertSame(1969953684, ChessEngine::mix(2147483647, 599, 1));
    }

    public function test_the_same_position_three_times_is_a_draw(): void
    {
        $position = ChessRules::start();
        $seen = [ChessRules::key($position) => 1];
        $square = fn (string $name): int => strpos('abcdefgh', $name[0]) + (8 - (int) $name[1]) * 8;

        // Knights out and back twice.
        foreach (explode(' ', 'g1f3 g8f6 f3g1 f6g8 g1f3 g8f6 f3g1 f6g8') as $text) {
            $position = ChessRules::play($position, $square(substr($text, 0, 2)) + $square(substr($text, 2, 2)) * 64);
            $seen[ChessRules::key($position)] = ($seen[ChessRules::key($position)] ?? 0) + 1;
        }

        $this->assertSame(ChessRules::DRAW_REPETITION, ChessRules::status($position, $seen));
        $this->assertSame(ChessRules::PLAYING, ChessRules::status($position));
    }
}
