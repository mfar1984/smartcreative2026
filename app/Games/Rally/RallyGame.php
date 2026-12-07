<?php

namespace App\Games\Rally;

use App\Games\GameDefinition;
use App\Games\RoundSetup;
use App\Games\Verdict;
use App\Models\Game;
use App\Models\GameChallenge;
use App\Support\Games\GameSettings;

/**
 * The rally game: one car, one stage, against the clock.
 *
 * Everything the server knows about rallying is in this folder. The driving
 * itself happens in the browser (resources/js/games/rally); what is here is the
 * part that must not be left to the browser: which stage a round uses, how fast
 * a run can possibly be, and whether a reported run is believable.
 *
 * How a recording is checked is TraceValidator's; this class only hands it the
 * stage and the thresholds staff have set.
 */
final class RallyGame implements GameDefinition
{
    public const TIMES = ['day' => 'Day', 'dusk' => 'Dusk', 'night' => 'Night'];

    public const WEATHERS = ['clear' => 'Clear', 'rain' => 'Rain', 'fog' => 'Fog', 'snow' => 'Snow'];

    public function __construct(private readonly StageCatalogue $stages)
    {
    }

    public function slug(): string
    {
        return 'rally';
    }

    public function resultKind(): string
    {
        return Game::TIME_ASC;
    }

    public function clientEntry(): string
    {
        return 'resources/js/games/rally/main.js';
    }

    /**
     * Which times of day and which weather a challenge's rounds go through.
     *
     * Ticking exactly one of each is how a challenge is held to one combination:
     * with nothing to rotate through, every round gets the same.
     */
    public function optionFields(): array
    {
        return [
            [
                'key' => 'times',
                'type' => 'checkboxes',
                'label' => 'Time Of Day',
                'help' => 'Rounds take these in turn. Tick only one to keep every round the same.',
                'choices' => self::TIMES,
                'default' => ['day'],
                'note' => 'At dusk and at night the car drives on its headlights, and the marker posts on the bends carry reflectors.',
            ],
            [
                'key' => 'weathers',
                'type' => 'checkboxes',
                'label' => 'Weather',
                'help' => 'Rounds take these in turn as well, out of step with the time of day so the pairs keep changing.',
                'choices' => self::WEATHERS,
                'default' => ['clear'],
                'note' => 'Rain, fog and snow all take grip away, snow most of all, and fog hides the road beyond a few dozen metres. Every stage can be finished in every weather inside a round\'s time limit.',
            ],
        ];
    }

    /**
     * Stage, time of day and weather for one round.
     *
     * The stage comes round in an order shuffled from the challenge, never the
     * same stage twice running. Time and weather each step through what the
     * challenge allows; the weather also moves on by one every time the times
     * have all been used, so day is not always clear and night not always snow.
     */
    public function setupFor(GameChallenge $challenge, int $sequence, array $options, ?array $previousSetup): RoundSetup
    {
        $stage = $this->stages->find(
            $this->stages->pick((int) $challenge->getKey(), $sequence, $previousSetup['stage'] ?? null),
        );

        $times = $this->allowed($options['times'] ?? null, self::TIMES, 'day');
        $weathers = $this->allowed($options['weathers'] ?? null, self::WEATHERS, 'clear');

        $step = $sequence - 1;
        $time = $times[$step % count($times)];
        $weather = $weathers[($step + intdiv($step, count($times))) % count($weathers)];

        return new RoundSetup(
            [
                'stage' => $stage['id'],
                'time' => $time,
                'weather' => $weather,
                // One line for staff. The platform shows it and reads nothing else.
                'label' => sprintf('%s · %s · %s', $stage['name'], self::TIMES[$time], self::WEATHERS[$weather]),
            ],
            // Nobody finishes a stage quicker than driving all of it flat out.
            $this->stages->floorMs($stage['id']),
            // Twice par is generous for a first try; the challenge's own limit is
            // what guarantees a late run still ends inside its round.
            min(2 * (int) $stage['par_ms'], $challenge->runLimitMs()),
        );
    }

    /**
     * What was ticked, in the catalogue's own order, with anything unknown
     * dropped; the fallback when that leaves nothing.
     *
     * @param  array<string, string>  $known
     * @return array<int, string>
     */
    private function allowed(mixed $ticked, array $known, string $fallback): array
    {
        $kept = array_values(array_intersect(array_keys($known), is_array($ticked) ? $ticked : []));

        return $kept === [] ? [$fallback] : $kept;
    }

    /**
     * Everything the browser needs to drive the round: the stage itself, the
     * conditions, and how long a run may take.
     *
     * The stage goes out whole, centreline and all. The browser does not choose
     * a stage from a list of its own, so there is no stage it can be talked into
     * driving other than the one the round is on.
     */
    public function clientPayload(RoundSetup $setup): array
    {
        return [
            'stage' => $this->stages->stage((string) ($setup->setup['stage'] ?? '')),
            'time' => (string) ($setup->setup['time'] ?? 'day'),
            'weather' => (string) ($setup->setup['weather'] ?? 'clear'),
            'limit_ms' => $setup->limitValue,
        ];
    }

    /**
     * Whether the recording of a run is a run that could have been driven.
     *
     * The platform has already held the reported time against the server's
     * clock and the stage's floor. What is asked here is whether the car in the
     * recording stayed on this stage, went no faster than the car can, and
     * crossed the sectors when it says it did.
     */
    public function verify(RoundSetup $setup, array $payload, int $serverElapsedMs): Verdict
    {
        $id = (string) ($setup->setup['stage'] ?? '');

        if ($this->stages->find($id) === null) {
            return Verdict::rejected(TraceValidator::MALFORMED);
        }

        $validator = new TraceValidator(
            $this->stages->stage($id),
            $this->stages->topSpeed(),
            GameSettings::flagNearFloorPercent(),
            GameSettings::flagClockGapSeconds(),
        );

        return $validator->check(
            is_array($payload['trace'] ?? null) ? $payload['trace'] : [],
            is_int($payload['result'] ?? null) ? $payload['result'] : (int) ($payload['result'] ?? 0),
            is_array($payload['splits'] ?? null) ? $payload['splits'] : [],
            $setup->floorValue,
            $serverElapsedMs,
        );
    }

    /**
     * Milliseconds as a stage time: 99243 becomes "1:39.243".
     *
     * Minutes are not padded and are not rolled into hours. A run is cut off
     * long before an hour, and "0:59.900" reads as a time where "59.900" reads
     * as a score.
     */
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
}
