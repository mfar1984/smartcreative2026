<?php

namespace Tests\Unit\Games;

use App\Models\GameChallenge;
use App\Support\Games\GameSettings;
use App\Support\Games\PointsTable;
use PHPUnit\Framework\TestCase;

/**
 * Reading a points table somebody typed into a text box, and paying out from it.
 *
 * It is typed by a person, so it arrives with stray spaces and trailing commas,
 * and it decides who wins a prize, so a table that makes no sense has to be
 * refused rather than half understood.
 *
 * No value is written in the code that pays out: every number below comes from
 * the table it was handed.
 */
class PointsTableTest extends TestCase
{
    public function test_the_default_table_is_first_place_first(): void
    {
        $table = GameSettings::parsePointsTable(GameSettings::DEFAULTS['points_table']);

        $this->assertSame([1 => 25, 2 => 18, 3 => 15, 4 => 12, 5 => 10, 6 => 8, 7 => 6, 8 => 4, 9 => 2, 10 => 1], $table);
    }

    public function test_it_forgives_spacing_and_a_trailing_comma(): void
    {
        $this->assertSame([1 => 10, 2 => 5, 3 => 1], GameSettings::parsePointsTable(' 10,5 , 1, '));
    }

    public function test_places_may_be_worth_the_same(): void
    {
        $this->assertSame([1 => 5, 2 => 5, 3 => 0], GameSettings::parsePointsTable('5, 5, 0'));
    }

    public function test_a_table_that_rises_is_refused(): void
    {
        // Second place worth more than first rewards finishing behind somebody.
        $this->assertNull(GameSettings::parsePointsTable('10, 12, 8'));
    }

    public function test_anything_that_is_not_a_whole_number_is_refused(): void
    {
        $this->assertNull(GameSettings::parsePointsTable('25, 18.5, 15'));
        $this->assertNull(GameSettings::parsePointsTable('25, -3'));
        $this->assertNull(GameSettings::parsePointsTable('first, second'));
        $this->assertNull(GameSettings::parsePointsTable(''));
        $this->assertNull(GameSettings::parsePointsTable(' , , '));
    }

    /* ---------------------------------------------------------------------
     | What a place is worth
     * ------------------------------------------------------------------ */

    private function defaults(int $participation = 0): PointsTable
    {
        return new PointsTable(GameSettings::parsePointsTable(GameSettings::DEFAULTS['points_table']), $participation);
    }

    public function test_first_place_is_worth_the_top_of_the_table(): void
    {
        $this->assertSame(25, $this->defaults()->award(1));
        $this->assertSame(18, $this->defaults()->award(2));
        $this->assertSame(1, $this->defaults()->award(10));
    }

    public function test_a_place_beyond_the_table_is_worth_nothing(): void
    {
        $this->assertSame(0, $this->defaults()->award(11));
        $this->assertSame(0, $this->defaults()->award(300));
        $this->assertSame(0, $this->defaults()->award(0));
    }

    public function test_the_participation_points_go_to_every_place(): void
    {
        $table = $this->defaults(participation: 1);

        $this->assertSame(26, $table->award(1));
        $this->assertSame(2, $table->award(10));

        // Eleventh has no place points, and still took part.
        $this->assertSame(1, $table->award(11));
        $this->assertSame(0, $table->forPlace(11));
        $this->assertSame(1, $table->participation());
    }

    public function test_a_challenges_own_table_is_the_one_used(): void
    {
        // As a challenge stores it: read back from JSON, so the places are strings.
        $challenge = new GameChallenge(['points_table' => ['1' => 100, '2' => 40, '3' => 40], 'participation_points' => 5]);

        $table = PointsTable::of($challenge);

        $this->assertSame(105, $table->award(1));
        $this->assertSame(45, $table->award(2));
        $this->assertSame(45, $table->award(3));
        $this->assertSame(5, $table->award(4));
        $this->assertSame(3, $table->paidPlaces());
    }

    public function test_a_challenge_with_no_table_awards_only_for_taking_part(): void
    {
        $this->assertSame(0, PointsTable::of(new GameChallenge())->award(1));
        $this->assertSame(2, PointsTable::of(new GameChallenge(['participation_points' => 2]))->award(1));
    }

    public function test_nothing_in_it_can_take_points_away(): void
    {
        $table = new PointsTable([1 => -10, 2 => 5], -3);

        $this->assertSame(0, $table->award(1));
        $this->assertSame(5, $table->award(2));
    }
}
