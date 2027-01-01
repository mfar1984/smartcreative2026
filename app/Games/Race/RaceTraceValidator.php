<?php

namespace App\Games\Race;

use App\Games\Verdict;

/**
 * Reads the recording of a race and decides whether it could have been driven.
 *
 * It does not run the race again. The driving model runs in the browser, and
 * its answers are not promised to be the same to the last bit from one browser
 * to the next, so a second run here would disagree with honest phones. What can
 * be checked without it is geometry and arithmetic: did the car start from the
 * player's place on the grid, is every sample between the barriers and within
 * reach of the one before, did the car go round every lap, and do the lap
 * times match where the samples say it was.
 *
 * WHAT THIS DOES NOT CATCH, so nobody reads more into "accepted" than is there:
 * the computer's cars and the weapons are not in the recording, so nothing
 * here knows whether the player was hit, or by what. A recording that is slow
 * enough, smooth enough and on the road passes, whoever or whatever produced
 * it. The floor, the fastest speed and the flags make an impossible time
 * impossible to send and an improbable one visible to staff. They do not prove
 * a person held the wheel.
 *
 * A recording comes from the open internet. Nothing in this class may trust
 * its shape: every value is checked to be the kind of thing it should be before
 * it is used, and anything that is not is `trace_malformed`, never an error.
 */
final class RaceTraceValidator
{
    /* Why a race is rejected. One each; the first to fail is the answer. */
    public const MALFORMED = 'trace_malformed';
    public const TIMING = 'trace_timing';
    public const START = 'trace_start';
    public const FINISH = 'trace_finish';
    public const SPEED = 'trace_speed';
    public const PROGRESS = 'trace_progress';
    public const OFF_ROAD = 'trace_off_road';
    public const LAPS = 'trace_laps';

    /* Why a race is flagged. It still counts; staff are asked to look. */
    public const NEAR_FLOOR = 'near_floor';
    public const CLOCK_GAP = 'clock_gap';

    private const VERSION = 1;

    /** Milliseconds between samples. Ten a second. */
    private const INTERVAL_MS = 100;

    /** One step of the driving model, rounded up. The last sample can be this stale. */
    private const STEP_MS = 17;

    /** More samples than any race allowed here could hold: twenty minutes' worth. */
    private const MOST_SAMPLES = 12000;

    /**
     * How far over the fastest speed a pair of samples may suggest before it is
     * refused. The slack is for rounding to the centimetre and for the shove of
     * a collision, which moves a car without its having driven there.
     */
    private const SPEED_SLACK = 1.15;

    /** Metres past the barrier a sample may read. The game holds the car at the barrier, so: rounding. */
    private const WALL_MARGIN = 0.6;

    /** Metres from the player's place on the grid the first sample may be. */
    private const START_MARGIN = 1.0;

    /** Metres short of the last line the last sample may be. Rounding only. */
    private const FINISH_MARGIN = 1.0;

    /**
     * The most distance along the road one sample may gain on the last, in
     * metres. Far more than a car moves in a tenth of a second, deliberately:
     * distance is measured on the middle of a road forty metres wide, and a car
     * on the inside of a bend gains more of it than it travels. The speed check
     * is what limits how far the car moved; this one only refuses a recording
     * that leaps along the road.
     */
    private const PROGRESS_JUMP = 40.0;

    /** Milliseconds a lap time may be from where the samples put the crossing. */
    private const LAP_TOLERANCE_MS = 150;

    /* The grid, as sim/race.js lays it out: rows of four, every other car set back. */
    private const GRID_FIRST_ROW = 6.0;
    private const GRID_ROW = 8.0;
    private const GRID_STAGGER = 3.0;
    private const GRID_LANE = 7.0;

    /** @var array<int, array{0: float, 1: float}> the middle of the road, x and z */
    private readonly array $points;

    private readonly int $count;

    private readonly float $step;

    private readonly float $length;

    private readonly float $wall;

    private readonly float $fastest;

    /**
     * @param  array<string, mixed>  $circuit  the circuit file, as CircuitCatalogue::circuit() reads it
     */
    public function __construct(
        array $circuit,
        private readonly int $nearFloorPercent,
        private readonly int $clockGapSeconds,
    ) {
        $this->points = array_map(
            static fn (array $point): array => [(float) $point[0], (float) $point[1]],
            $circuit['centreline'],
        );
        $this->count = count($this->points);
        $this->step = (float) $circuit['step_m'];
        $this->length = (float) $circuit['length_m'];
        $this->wall = (float) $circuit['wall_m'];
        $this->fastest = (float) $circuit['fastest_mps'];
    }

    /**
     * @param  array<mixed>  $trace          as the browser sent it
     * @param  int           $result         the time claimed, in milliseconds
     * @param  array<mixed>  $splits         the lap times claimed
     * @param  int           $laps           how many laps the round is
     * @param  int           $opponents      how many cars the computer drives in the round
     * @param  int           $floorMs        the quickest the laps can be driven
     * @param  int           $serverElapsed  what the server's clock measured from start to finish
     */
    public function check(array $trace, int $result, array $splits, int $laps, int $opponents, int $floorMs, int $serverElapsed): Verdict
    {
        if ($laps < 1 || ($problem = $this->shape($trace, $laps)) !== null) {
            return Verdict::rejected($problem ?? self::MALFORMED);
        }

        /** @var array<int, array{0: int, 1: int, 2: int, 3: int}> $samples */
        $samples = $trace['samples'];

        if (($problem = $this->timing($samples, $trace['total'], $result)) !== null) {
            return Verdict::rejected($problem);
        }

        if (($problem = $this->lapsAgree($trace['laps'], $splits, $trace['total'])) !== null) {
            return Verdict::rejected($problem);
        }

        if (($problem = $this->walk($samples, $trace['laps'], $opponents)) !== null) {
            return Verdict::rejected($problem);
        }

        $flags = [];

        if ($this->nearFloorPercent > 0 && $result * 100 <= $floorMs * (100 + $this->nearFloorPercent)) {
            $flags[] = self::NEAR_FLOOR;
        }

        // A race reported long after it could have ended. Slowed down, perhaps,
        // or only a bad connection: which is why it is a flag and not a refusal.
        if ($serverElapsed - $result > $this->clockGapSeconds * 1000) {
            $flags[] = self::CLOCK_GAP;
        }

        return Verdict::fromFlags($flags);
    }

    /* ---------------------------------------------------------------------
     | The shape of what was sent
     * ------------------------------------------------------------------ */

    private function shape(array $trace, int $laps): ?string
    {
        if (($trace['v'] ?? null) !== self::VERSION) {
            return self::MALFORMED;
        }

        $samples = $trace['samples'] ?? null;
        $total = $trace['total'] ?? null;

        if (! is_array($samples) || ! array_is_list($samples) || count($samples) < 2 || count($samples) > self::MOST_SAMPLES) {
            return self::MALFORMED;
        }

        if (! self::wholeNumbers($trace['laps'] ?? null, $laps) || ! is_int($total) || $total < 1) {
            return self::MALFORMED;
        }

        foreach ($samples as $sample) {
            if (! self::wholeNumbers($sample, 4)) {
                return self::MALFORMED;
            }
        }

        // The car, the driver and the place among the computer's cars ride
        // along in the recording for staff to read. They are told, not checked,
        // and nothing here looks at them.
        return null;
    }

    /** A list of exactly this many integers, and nothing else. */
    private static function wholeNumbers(mixed $values, int $count): bool
    {
        if (! is_array($values) || ! array_is_list($values) || count($values) !== $count) {
            return false;
        }

        foreach ($values as $value) {
            // Bounded as well: a centimetre count past this is not on any
            // circuit, and squaring it below should never be asked of a float.
            if (! is_int($value) || $value < -100_000_000 || $value > 100_000_000) {
                return false;
            }
        }

        return true;
    }

    /* ---------------------------------------------------------------------
     | Time
     * ------------------------------------------------------------------ */

    /**
     * A sample every tenth of a second from zero, then one at the finish.
     *
     * Checked exactly, not roughly. The recorder is a count of steps, so an
     * honest recording has these times to the millisecond; and with the times
     * fixed, the number of samples is fixed by the total, which is the check
     * that a recording has not had a slow stretch cut out of the middle.
     */
    private function timing(array $samples, int $total, int $result): ?string
    {
        if ($total !== $result) {
            return self::TIMING;
        }

        $final = count($samples) - 1;

        for ($index = 0; $index < $final; $index++) {
            if ($samples[$index][0] !== $index * self::INTERVAL_MS) {
                return self::TIMING;
            }
        }

        $gap = $total - $samples[$final - 1][0];

        if ($samples[$final][0] !== $total || $gap < 1 || $gap > self::INTERVAL_MS) {
            return self::TIMING;
        }

        return null;
    }

    /** The lap times in the recording are the ones claimed, rise, and end at the total. */
    private function lapsAgree(array $recorded, array $claimed, int $total): ?string
    {
        if ($recorded !== array_values($claimed)) {
            return self::LAPS;
        }

        $before = 0;

        foreach ($recorded as $moment) {
            if ($moment <= $before) {
                return self::LAPS;
            }

            $before = $moment;
        }

        return $before === $total ? null : self::LAPS;
    }

    /* ---------------------------------------------------------------------
     | Round the circuit, one sample at a time
     * ------------------------------------------------------------------ */

    private function walk(array $samples, array $lapTimes, int $opponents): ?string
    {
        $final = count($samples) - 1;
        $reach = $this->fastest * self::SPEED_SLACK;
        $laps = count($lapTimes);

        [$time, $x, $z] = self::metres($samples[0]);

        // The player's place: last on a grid of the computer's cars and them.
        [$back, $across] = self::gridPlace($opponents);
        [$gridX, $gridZ] = $this->pointAt(-$back, $across);

        if (hypot($x - $gridX, $z - $gridZ) > self::START_MARGIN) {
            return self::START;
        }

        $place = $this->project($x, $z, -1);
        $index = $place['index'];
        $progress = $place['distance'];

        // Metres from the start line, counting every lap. Negative on the grid.
        $travel = $progress > $this->length / 2 ? $progress - $this->length : $progress;
        $lap = 0;

        for ($i = 1; $i <= $final; $i++) {
            [$now, $nx, $nz] = self::metres($samples[$i]);

            $elapsed = $now - $time;
            $moved = hypot($nx - $x, $nz - $z);

            // The last sample is stamped with the finishing time but taken at
            // the end of the step it fell in, so it gets that step too.
            $window = $elapsed + ($i === $final ? self::STEP_MS : 0);

            if ($moved > $reach * ($window / 1000) + 0.05) {
                return self::SPEED;
            }

            $place = $this->project($nx, $nz, $index);

            if (abs($place['lateral']) > $this->wall + self::WALL_MARGIN) {
                return self::OFF_ROAD;
            }

            // How far round it went, the short way. Backwards counts backwards:
            // a car that reverses over the line and drives over it again has
            // gone nowhere.
            $gain = $place['distance'] - $progress;

            if ($gain < -$this->length / 2) {
                $gain += $this->length;
            } elseif ($gain > $this->length / 2) {
                $gain -= $this->length;
            }

            if (abs($gain) > self::PROGRESS_JUMP) {
                return self::PROGRESS;
            }

            $travel += $gain;

            // Lines crossed in this interval. The time claimed for each has to
            // fall between the two samples either side of the line.
            while ($lap < $laps && $travel >= ($lap + 1) * $this->length) {
                $moment = $lapTimes[$lap];

                if ($moment < $time - self::LAP_TOLERANCE_MS || $moment > $now + self::LAP_TOLERANCE_MS) {
                    return self::LAPS;
                }

                $lap++;
            }

            [$time, $x, $z] = [$now, $nx, $nz];
            $progress = $place['distance'];
            $index = $place['index'];
        }

        // The last sample is the car at the line, give or take the rounding
        // of a position to the centimetre. Its time was checked to be the
        // total, which is the last lap's time.
        if ($lap === $laps - 1 && $travel >= $laps * $this->length - self::FINISH_MARGIN) {
            $lap++;
        }

        return $lap === $laps ? null : self::FINISH;
    }

    /**
     * Where the player starts: how far behind the line, and how far to the left
     * of the middle of the road. The same arithmetic as createRace() in
     * sim/race.js.
     *
     * @return array{0: float, 1: float}
     */
    private static function gridPlace(int $opponents): array
    {
        $slot = max(1, min(15, $opponents));
        $row = intdiv($slot, 4);
        $column = $slot % 4;

        return [
            self::GRID_FIRST_ROW + $row * self::GRID_ROW + ($column % 2 === 1 ? self::GRID_STAGGER : 0.0),
            (1.5 - $column) * self::GRID_LANE,
        ];
    }

    /**
     * @param  array{0: int, 1: int, 2: int, 3: int}  $sample
     * @return array{0: int, 1: float, 2: float}  milliseconds, x and z in metres
     */
    private static function metres(array $sample): array
    {
        return [$sample[0], $sample[1] / 100, $sample[2] / 100];
    }

    /**
     * The road at a distance round from the start line, and a number of metres
     * to the left of its middle. The same arithmetic as Circuit.pointAt.
     *
     * @return array{0: float, 1: float}
     */
    private function pointAt(float $distance, float $across): array
    {
        $wrapped = fmod($distance, $this->length);
        $wrapped = $wrapped < 0 ? $wrapped + $this->length : $wrapped;

        $along = $wrapped / $this->step;
        $index = min((int) floor($along), $this->count - 1);
        [$ax, $az] = $this->points[$index];
        [$bx, $bz] = $this->points[($index + 1) % $this->count];
        $t = $along - $index;
        $dx = $bx - $ax;
        $dz = $bz - $az;
        $span = hypot($dx, $dz);

        return [
            $ax + $dx * $t + ($dz / $span) * $across,
            $az + $dz * $t - ($dx / $span) * $across,
        ];
    }

    /**
     * Where a position is relative to the road.
     *
     * THE SAME ARITHMETIC AS Circuit.project IN sim/circuit.js, on purpose,
     * window and all. Only a few pieces of the line either side of where the
     * car last was are searched, and further ahead than behind: the nearest
     * tarmac to a car is not always the tarmac it is on, and searching the
     * whole circuit would let a recording hop across to another part of it.
     *
     * @param  int  $hint  the piece the car was on last; -1 to search everything
     * @return array{distance: float, lateral: float, index: int}
     */
    private function project(float $x, float $z, int $hint): array
    {
        $from = $hint < 0 ? 0 : $hint - 5;
        $to = $hint < 0 ? $this->count - 1 : $hint + 16;

        $best = INF;
        $bestIndex = 0;
        $bestAlong = 0.0;
        $bestLateral = 0.0;

        for ($raw = $from; $raw <= $to; $raw++) {
            $index = (($raw % $this->count) + $this->count) % $this->count;
            [$ax, $az] = $this->points[$index];
            [$bx, $bz] = $this->points[($index + 1) % $this->count];

            $dx = $bx - $ax;
            $dz = $bz - $az;
            $lengthSquared = $dx * $dx + $dz * $dz;

            if ($lengthSquared <= 0.0) {
                continue;
            }

            $along = max(0.0, min(1.0, (($x - $ax) * $dx + ($z - $az) * $dz) / $lengthSquared));
            $px = $ax + $dx * $along;
            $pz = $az + $dz * $along;
            $distanceSquared = ($x - $px) ** 2 + ($z - $pz) ** 2;

            if ($distanceSquared < $best) {
                $best = $distanceSquared;
                $bestIndex = $index;
                $bestAlong = $along;
                $bestLateral = sqrt($distanceSquared) * (($x - $px) * $dz - ($z - $pz) * $dx >= 0 ? 1 : -1);
            }
        }

        return [
            'distance' => ($bestIndex + $bestAlong) * $this->step,
            'lateral' => $bestLateral,
            'index' => $bestIndex,
        ];
    }
}
