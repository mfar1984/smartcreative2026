<?php

namespace App\Games\Rally;

use App\Games\Verdict;

/**
 * Reads the recording of a run and decides whether it could have been driven.
 *
 * It does not drive the car again. The driving model runs in the browser, and
 * its answers are not promised to be the same to the last bit from one browser
 * to the next, so a second run here would disagree with honest phones. What can
 * be checked without it is geometry and arithmetic: is every sample on this
 * stage, is each one within reach of the one before, do the sector times match
 * where the samples say the car was.
 *
 * WHAT THIS DOES NOT CATCH, so nobody reads more into "accepted" than is there:
 * a recording that is slow enough, smooth enough and on the road passes, whoever
 * or whatever produced it. The floor, the top speed and the flags below make an
 * impossible time impossible to send and an improbable one visible to staff.
 * They do not prove a person held the wheel.
 *
 * A recording comes from the open internet. Nothing in this class may trust its
 * shape: every value is checked to be the kind of thing it should be before it
 * is used, and anything that is not is `trace_malformed`, never an error.
 */
final class TraceValidator
{
    /* Why a run is rejected. One each; the first to fail is the answer. */
    public const MALFORMED = 'trace_malformed';
    public const TIMING = 'trace_timing';
    public const START = 'trace_start';
    public const FINISH = 'trace_finish';
    public const SPEED = 'trace_speed';
    public const PROGRESS = 'trace_progress';
    public const OFF_ROAD = 'trace_off_road';
    public const RESET = 'trace_reset';
    public const SPLITS = 'trace_splits';

    /* Why a run is flagged. It still counts; staff are asked to look. */
    public const ACCELERATION = 'acceleration';
    public const NEAR_FLOOR = 'near_floor';
    public const CLOCK_GAP = 'clock_gap';

    private const VERSION = 1;

    /** Milliseconds between samples. Ten a second. */
    private const INTERVAL_MS = 100;

    /** One step of the driving model, rounded up. The last sample can be this stale. */
    private const STEP_MS = 17;

    /** More samples than any run allowed here could hold: forty minutes' worth. */
    private const MOST_SAMPLES = 24000;

    private const MOST_RESETS = 400;

    /**
     * How far over top speed a pair of samples may suggest before it is refused.
     * The slack is for rounding to the centimetre, not for a faster car.
     */
    private const SPEED_SLACK = 1.15;

    /** Metres. The same distance the game puts the car back at (sim/step.js). */
    private const RESET_DISTANCE = 12.0;

    /** How far past that a sample may read. Positions are sampled after the car has been put back, so: barely. */
    private const OFF_ROAD_MARGIN = 1.5;

    /** How long the car is held after being put back (sim/step.js HOLD_STEPS). */
    private const HOLD_MS = 2000;

    /** Metres from the start line the first sample may be. */
    private const START_MARGIN = 1.0;

    /** Metres short of the finish the last sample may be. Rounding only. */
    private const FINISH_MARGIN = 1.0;

    /**
     * The most distance along the road one sample may gain on the last, in
     * metres.
     *
     * Far more than the car moves in a tenth of a second, deliberately. Distance
     * along the road is measured on its centreline, and a car on the inside of
     * the tightest hairpin gains several metres of centreline for each metre it
     * actually travels. The speed check is what limits how far the car moved;
     * this one only refuses a recording that leaps along the road.
     */
    private const PROGRESS_JUMP = 40.0;

    /** Milliseconds a sector time may be from where the samples put the crossing. */
    private const SPLIT_TOLERANCE_MS = 150;

    /**
     * Speed gained from one tenth of a second to the next, in metres a second,
     * beyond which a run is flagged. The engine gives 0.85 at its very best.
     */
    private const MOST_GAIN = 1.6;

    /** @var array<int, array{0: float, 1: float}> the centreline, x and z */
    private readonly array $points;

    private readonly int $last;

    private readonly float $step;

    private readonly float $length;

    /** @var array<int, int> distance of each sector mark */
    private readonly array $sectors;

    /**
     * @param  array<string, mixed>  $stage  a stage file, as StageCatalogue::stage() reads it
     */
    public function __construct(
        array $stage,
        private readonly float $topSpeed,
        private readonly int $nearFloorPercent,
        private readonly int $clockGapSeconds,
    ) {
        $this->points = array_map(
            static fn (array $point): array => [(float) $point[0], (float) $point[1]],
            $stage['centreline'],
        );
        $this->last = count($this->points) - 1;
        $this->step = (float) $stage['step_m'];
        $this->length = (float) $stage['length_m'];
        $this->sectors = array_map('intval', $stage['sectors']);
    }

    /**
     * @param  array<mixed>  $trace          as the browser sent it
     * @param  int           $result         the time claimed, in milliseconds
     * @param  array<mixed>  $splits         the sector times claimed
     * @param  int           $floorMs        the quickest this stage can be driven
     * @param  int           $serverElapsed  what the server's clock measured from start to finish
     */
    public function check(array $trace, int $result, array $splits, int $floorMs, int $serverElapsed): Verdict
    {
        if (($problem = $this->shape($trace)) !== null) {
            return Verdict::rejected($problem);
        }

        /** @var array<int, array{0: int, 1: int, 2: int, 3: int}> $samples */
        $samples = $trace['samples'];

        /** @var array<int, array{0: int, 1: int}> $resets */
        $resets = $trace['resets'];

        if (($problem = $this->timing($samples, $trace['total'], $result)) !== null) {
            return Verdict::rejected($problem);
        }

        if (($problem = $this->splitsAgree($trace['splits'], $splits, $trace['total'])) !== null) {
            return Verdict::rejected($problem);
        }

        if (! $this->resetsAreOrdered($resets, $trace['total'])) {
            return Verdict::rejected(self::RESET);
        }

        $flags = [];

        if (($problem = $this->walk($samples, $resets, $trace['splits'], $flags)) !== null) {
            return Verdict::rejected($problem);
        }

        if ($this->nearFloorPercent > 0 && $result * 100 <= $floorMs * (100 + $this->nearFloorPercent)) {
            $flags[] = self::NEAR_FLOOR;
        }

        // A run reported long after it could have ended. Slowed down, perhaps,
        // or only a bad connection: which is why it is a flag and not a refusal.
        if ($serverElapsed - $result > $this->clockGapSeconds * 1000) {
            $flags[] = self::CLOCK_GAP;
        }

        return Verdict::fromFlags($flags);
    }

    /* ---------------------------------------------------------------------
     | The shape of what was sent
     * ------------------------------------------------------------------ */

    private function shape(array $trace): ?string
    {
        if (($trace['v'] ?? null) !== self::VERSION) {
            return self::MALFORMED;
        }

        $samples = $trace['samples'] ?? null;
        $resets = $trace['resets'] ?? null;
        $splits = $trace['splits'] ?? null;
        $total = $trace['total'] ?? null;

        if (! is_array($samples) || ! array_is_list($samples) || count($samples) < 2 || count($samples) > self::MOST_SAMPLES) {
            return self::MALFORMED;
        }

        if (! is_array($resets) || ! array_is_list($resets) || count($resets) > self::MOST_RESETS) {
            return self::MALFORMED;
        }

        if (! self::wholeNumbers($splits, count($this->sectors)) || ! is_int($total) || $total < 1) {
            return self::MALFORMED;
        }

        foreach ($samples as $sample) {
            if (! self::wholeNumbers($sample, 4)) {
                return self::MALFORMED;
            }
        }

        foreach ($resets as $reset) {
            if (! self::wholeNumbers($reset, 2)) {
                return self::MALFORMED;
            }
        }

        return null;
    }

    /** A list of exactly this many integers, and nothing else. */
    private static function wholeNumbers(mixed $values, int $count): bool
    {
        if (! is_array($values) || ! array_is_list($values) || count($values) !== $count) {
            return false;
        }

        foreach ($values as $value) {
            // Bounded as well: a centimetre count past this is not on any stage,
            // and squaring it below should never be asked of a float.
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

    /** The sector times in the recording are the ones claimed, rise, and end at the total. */
    private function splitsAgree(array $recorded, array $claimed, int $total): ?string
    {
        if ($recorded !== array_values($claimed)) {
            return self::SPLITS;
        }

        $before = 0;

        foreach ($recorded as $split) {
            if ($split <= $before) {
                return self::SPLITS;
            }

            $before = $split;
        }

        return $before === $total ? null : self::SPLITS;
    }

    /** Returns to the road are in order, inside the run, and no closer together than the hold allows. */
    private function resetsAreOrdered(array $resets, int $total): bool
    {
        $earliest = 1;

        foreach ($resets as [$ms]) {
            if ($ms < $earliest || $ms >= $total) {
                return false;
            }

            $earliest = $ms + self::HOLD_MS;
        }

        return true;
    }

    /* ---------------------------------------------------------------------
     | Down the road, one sample at a time
     * ------------------------------------------------------------------ */

    /**
     * @param  array<int, string>  $flags  added to, never emptied
     */
    private function walk(array $samples, array $resets, array $splits, array &$flags): ?string
    {
        $final = count($samples) - 1;
        $reach = $this->topSpeed * self::SPEED_SLACK;

        [$time, $x, $z] = self::metres($samples[0]);

        if (hypot($x - $this->points[0][0], $z - $this->points[0][1]) > self::START_MARGIN) {
            return self::START;
        }

        $place = $this->project($x, $z, 0);

        if (abs($place['lateral']) > self::START_MARGIN) {
            return self::START;
        }

        $progress = $place['distance'];
        $index = $place['index'];

        $sector = 0;
        $nextReset = 0;

        // While the car is being held after a return to the road: where it
        // stands, and until when.
        $heldAt = null;
        $heldUntil = 0;

        // Speed over the interval before this one; null when that interval was
        // not an ordinary tenth of a second of driving.
        $speedBefore = null;
        $gained = false;

        for ($i = 1; $i <= $final; $i++) {
            [$now, $nx, $nz] = self::metres($samples[$i]);

            $elapsed = $now - $time;
            $moved = hypot($nx - $x, $nz - $z);

            $reset = $nextReset < count($resets) && $resets[$nextReset][0] > $time && $resets[$nextReset][0] <= $now
                ? $resets[$nextReset]
                : null;

            $place = $this->project($nx, $nz, $index);
            $gain = $place['distance'] - $progress;

            if (abs($place['lateral']) > self::RESET_DISTANCE + self::OFF_ROAD_MARGIN) {
                return self::OFF_ROAD;
            }

            if ($reset !== null) {
                /*
                 | The one place a position may jump: from wherever the car left
                 | the road, to the middle of it. It has to land ON the middle,
                 | where the recording says it did, and no further along than
                 | the car could have got on its own. A "return to the road"
                 | that moved the car forwards would be a teleport with a label.
                 */
                $travel = $reach * ($elapsed / 1000);

                if (abs($place['lateral']) > 1.0
                    || abs($place['distance'] - $reset[1]) > 3.0
                    || $gain > $travel + 2.0
                    || $moved > self::RESET_DISTANCE + self::OFF_ROAD_MARGIN + $travel) {
                    return self::RESET;
                }

                $heldAt = [$nx, $nz];
                $heldUntil = $reset[0] + self::HOLD_MS;
                $nextReset++;
                $speedBefore = null;
            } else {
                // The last sample is stamped with the finishing time but taken
                // at the end of the step it fell in, so it gets that step too.
                $window = $elapsed + ($i === $final ? self::STEP_MS : 0);

                if ($moved > $reach * ($window / 1000) + 0.05) {
                    return self::SPEED;
                }

                if ($gain > self::PROGRESS_JUMP) {
                    return self::PROGRESS;
                }

                // Put back and then not held is a penalty not served.
                if ($heldAt !== null && $now < $heldUntil) {
                    if (hypot($nx - $heldAt[0], $nz - $heldAt[1]) > 0.3) {
                        return self::RESET;
                    }
                } else {
                    $heldAt = null;
                }

                if ($elapsed === self::INTERVAL_MS) {
                    $speed = $moved / ($elapsed / 1000);

                    if ($speedBefore !== null && $speed - $speedBefore > self::MOST_GAIN) {
                        $gained = true;
                    }

                    $speedBefore = $speed;
                } else {
                    $speedBefore = null;
                }
            }

            /*
             | Sector marks passed in this interval. The time claimed for each
             | has to fall between the two samples either side of the mark.
             */
            while ($sector < count($this->sectors) && $place['distance'] >= $this->sectors[$sector]) {
                $split = $splits[$sector];

                if ($split < $time - self::SPLIT_TOLERANCE_MS || $split > $now + self::SPLIT_TOLERANCE_MS) {
                    return self::SPLITS;
                }

                $sector++;
            }

            [$time, $x, $z] = [$now, $nx, $nz];
            $progress = $place['distance'];
            $index = $place['index'];
        }

        // A return to the road the samples never reached is not one.
        if ($nextReset !== count($resets)) {
            return self::RESET;
        }

        if ($sector !== count($this->sectors) || $progress < $this->length - self::FINISH_MARGIN) {
            return self::FINISH;
        }

        if ($gained) {
            $flags[] = self::ACCELERATION;
        }

        return null;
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
     * Where a position is relative to the road.
     *
     * THE SAME ARITHMETIC AS Stage.project IN sim/stage.js, on purpose, window
     * and all. Only a few segments either side of where the car last was are
     * searched, and further ahead than behind. Where the road doubles back, the
     * nearest tarmac can be the far leg of the hairpin; searching the whole
     * stage would let a recording hop across to it, and searching differently
     * from the game would call an honest run off the road.
     *
     * @return array{distance: float, lateral: float, index: int}
     */
    private function project(float $x, float $z, int $hint): array
    {
        $from = max(0, $hint - 4);
        $to = min($this->last - 1, $hint + 14);

        $best = INF;
        $bestIndex = $from;
        $bestAlong = 0.0;
        $bestLateral = 0.0;

        for ($index = $from; $index <= $to; $index++) {
            [$ax, $az] = $this->points[$index];
            [$bx, $bz] = $this->points[$index + 1];

            $dx = $bx - $ax;
            $dz = $bz - $az;
            $lengthSquared = $dx * $dx + $dz * $dz;

            if ($lengthSquared <= 0.0) {
                continue;
            }

            $along = (($x - $ax) * $dx + ($z - $az) * $dz) / $lengthSquared;

            // The two end segments are left open, so a car past the finish
            // reads as further than the length. Every one between is closed.
            if ($index > 0 && $along < 0) {
                $along = 0.0;
            }

            if ($index < $this->last - 1 && $along > 1) {
                $along = 1.0;
            }

            $px = $ax + $dx * $along;
            $pz = $az + $dz * $along;
            $distanceSquared = ($x - $px) ** 2 + ($z - $pz) ** 2;

            if ($distanceSquared < $best) {
                $best = $distanceSquared;
                $bestIndex = $index;
                $bestAlong = $along;
                $bestLateral = sqrt($distanceSquared) * ($dz * ($x - $px) - $dx * ($z - $pz) >= 0 ? 1 : -1);
            }
        }

        return [
            'distance' => ($bestIndex + $bestAlong) * $this->step,
            'lateral' => $bestLateral,
            'index' => $bestIndex,
        ];
    }
}
