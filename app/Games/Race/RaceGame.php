<?php

namespace App\Games\Race;

use App\Games\GameDefinition;
use App\Games\RoundSetup;
use App\Games\Verdict;
use App\Games\WantsRunTime;
use App\Models\Game;
use App\Models\GameChallenge;
use App\Support\Games\GameSettings;

/**
 * The racing game: a grid of cars, weapons on the road, a number of laps.
 *
 * The player starts at the back of a grid of cars the computer drives and
 * races them round the circuit. What is scored is the player's TIME over the
 * laps, so a round's table is every player's best time, the same as any other
 * time game here. Where a player finished among the computer's cars is shown
 * to them and is not scored: those cars are the same for everybody in a round
 * and are there to be raced, rammed and shot at.
 *
 * The racing itself happens in the browser (resources/js/games/race); what is
 * here is the part that must not be left to the browser: what a round is made
 * of, how fast the laps can possibly be driven, and whether a reported race is
 * believable. How a recording is checked is RaceTraceValidator's.
 */
final class RaceGame implements GameDefinition, WantsRunTime
{
    public const LAPS = [1, 2, 3, 4];

    public const DEFAULT_LAPS = 2;

    /** How many cars the computer drives. With the player, a grid of four to sixteen. */
    public const OPPONENTS = [3, 5, 7, 9, 11, 15];

    public const DEFAULT_OPPONENTS = 7;

    public const LEVELS = ['easy' => 'Easy', 'medium' => 'Medium', 'hard' => 'Hard'];

    public const TIMES = ['day' => 'Day', 'dusk' => 'Dusk', 'night' => 'Night'];

    /** A lap is about a minute and a half driven well. This is what a first-time player is given for each. */
    private const WANTED_LAP_MS = 150_000;

    /** And this where the round has room for it. */
    private const ROOMY_LAP_MS = 180_000;

    public function __construct(private readonly CircuitCatalogue $circuits)
    {
    }

    public function slug(): string
    {
        return 'race';
    }

    public function resultKind(): string
    {
        return Game::TIME_ASC;
    }

    public function clientEntry(): string
    {
        return 'resources/js/games/race/main.js';
    }

    public function optionFields(): array
    {
        return [
            [
                'key' => 'laps',
                'type' => 'select',
                'label' => 'Laps',
                'help' => 'One lap is 2.2 km and takes about a minute and a half.',
                'choices' => collect(self::LAPS)->mapWithKeys(fn (int $laps) => [(string) $laps => $laps === 1 ? '1 lap' : "{$laps} laps"])->all(),
                'default' => (string) self::DEFAULT_LAPS,
                'note' => 'When you save, the entry cut-off above is raised to make room for a race this long if it is too short, and you are told the new figure.',
            ],
            [
                'key' => 'opponents',
                'type' => 'select',
                'label' => 'Cars Against The Player',
                'help' => 'Driven by the computer. The player starts behind all of them.',
                'choices' => collect(self::OPPONENTS)->mapWithKeys(fn (int $cars) => [(string) $cars => "{$cars} cars"])->all(),
                'default' => (string) self::DEFAULT_OPPONENTS,
                'note' => 'More cars is a busier race and asks more of a phone. Seven suits most phones.',
            ],
            [
                'key' => 'level',
                'type' => 'select',
                'label' => 'Computer Level',
                'help' => 'How hard the computer\'s cars push and how quick they are with a weapon. Everybody in a round races the same cars.',
                'choices' => self::LEVELS,
                'default' => 'medium',
            ],
            [
                'key' => 'times',
                'type' => 'checkboxes',
                'label' => 'Time Of Day',
                'help' => 'Rounds take these in turn. Tick only one to keep every round the same.',
                'choices' => self::TIMES,
                'default' => ['day'],
            ],
        ];
    }

    /**
     * Laps, cars, level, time of day and seed for one round.
     *
     * The seed is taken from the challenge and the round, so everybody in a
     * round meets the same grid of cars, and no two rounds quite the same one.
     */
    public function setupFor(GameChallenge $challenge, int $sequence, array $options, ?array $previousSetup): RoundSetup
    {
        $circuit = $this->circuits->defaultId();
        $laps = self::lapsIn($options);
        $opponents = self::among($options['opponents'] ?? null, self::OPPONENTS, self::DEFAULT_OPPONENTS);
        $level = is_string($options['level'] ?? null) && isset(self::LEVELS[$options['level']]) ? $options['level'] : 'medium';

        $times = array_values(array_intersect(array_keys(self::TIMES), is_array($options['times'] ?? null) ? $options['times'] : []));
        $times = $times === [] ? ['day'] : $times;
        $time = $times[($sequence - 1) % count($times)];

        return new RoundSetup(
            [
                'circuit' => $circuit,
                'laps' => $laps,
                'opponents' => $opponents,
                'level' => $level,
                'time' => $time,
                'seed' => (crc32('race:' . (int) $challenge->getKey() . ':' . $sequence) % 2147483646) + 1,
                // One line for staff. The platform shows it and reads nothing else.
                'label' => sprintf(
                    '%s · %s · %d cars · %s · %s',
                    $this->circuits->name($circuit),
                    $laps === 1 ? '1 lap' : "{$laps} laps",
                    $opponents,
                    self::LEVELS[$level],
                    self::TIMES[$time],
                ),
            ],
            // Nobody gets round quicker than every metre at the fastest a car may move.
            $this->circuits->floorMs($circuit, $laps),
            // As long as lets a slow player finish too, where the round has
            // the room, and never past the end of the round.
            min($this->roomyRunMs($options), $challenge->runLimitMs()),
        );
    }

    /**
     * What the browser needs to race the round. The circuit goes by name: the
     * road itself is in the game's own bundle, and there is one.
     */
    public function clientPayload(RoundSetup $setup): array
    {
        $told = $setup->setup;

        return [
            'circuit' => (string) ($told['circuit'] ?? ''),
            'laps' => (int) ($told['laps'] ?? self::DEFAULT_LAPS),
            'opponents' => (int) ($told['opponents'] ?? self::DEFAULT_OPPONENTS),
            'level' => (string) ($told['level'] ?? 'medium'),
            'time' => (string) ($told['time'] ?? 'day'),
            'seed' => (int) ($told['seed'] ?? 1),
            'limit_ms' => $setup->limitValue,
        ];
    }

    /**
     * Whether the recording of a race is a race that could have been driven.
     *
     * The platform has already held the reported time against the server's
     * clock and the floor. What is asked here is whether the car in the
     * recording started from the player's place on the grid, stayed between
     * the barriers, went no faster than a car can, and went round every lap.
     */
    public function verify(RoundSetup $setup, array $payload, int $serverElapsedMs): Verdict
    {
        $id = (string) ($setup->setup['circuit'] ?? '');

        if (! $this->circuits->has($id)) {
            return Verdict::rejected(RaceTraceValidator::MALFORMED);
        }

        $validator = new RaceTraceValidator(
            $this->circuits->circuit($id),
            GameSettings::flagNearFloorPercent(),
            GameSettings::flagClockGapSeconds(),
        );

        return $validator->check(
            is_array($payload['trace'] ?? null) ? $payload['trace'] : [],
            is_int($payload['result'] ?? null) ? $payload['result'] : (int) ($payload['result'] ?? 0),
            is_array($payload['splits'] ?? null) ? $payload['splits'] : [],
            (int) ($setup->setup['laps'] ?? self::DEFAULT_LAPS),
            (int) ($setup->setup['opponents'] ?? self::DEFAULT_OPPONENTS),
            $setup->floorValue,
            $serverElapsedMs,
        );
    }

    /** Milliseconds as a race time: 173243 becomes "2:53.243". */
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
        return self::lapsIn($options) * self::WANTED_LAP_MS;
    }

    public function roomyRunMs(array $options): int
    {
        return self::lapsIn($options) * self::ROOMY_LAP_MS;
    }

    /** @param  array<string, mixed>  $options */
    private static function lapsIn(array $options): int
    {
        return self::among($options['laps'] ?? null, self::LAPS, self::DEFAULT_LAPS);
    }

    /**
     * A number from a form, which arrives as text, held to the ones offered.
     *
     * @param  array<int, int>  $offered
     */
    private static function among(mixed $chosen, array $offered, int $default): int
    {
        return is_numeric($chosen) && in_array((int) $chosen, $offered, true) ? (int) $chosen : $default;
    }
}
