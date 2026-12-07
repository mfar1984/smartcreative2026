import { TOP_SPEED, clamp, wrapAngle } from './sim/car.js';

/*
 | Reading a recording back: where the car was at any moment of a run.
 |
 | A recording is ten samples a second of position and heading (see trace.js).
 | Between two samples the car is put part of the way from one to the next. No
 | driving model is run: what is shown is the recording the server checked, not
 | a new run that might come out differently.
 |
 | What a recording does not hold (speed, how far the wheels are turned) is
 | worked out from how far and how sharply the car moved between samples. That
 | is for the picture only.
 |
 | Nothing here touches the browser, so it is tested in Node beside the
 | recorder.
 */

/** Faster than this between two samples is not driving: the car was lifted back onto the road. */
const JUMP_SPEED = TOP_SPEED * 1.6;

// The steering geometry of sim/car.js, to turn a rate of turn back into a wheel angle.
const WHEELBASE = 2.6;
const LOCK_LOW = 0.6;
const LOCK_HIGH = 0.14;

/**
 | @param trace  { v, samples: [[ms, xCm, zCm, headingTenthsOfDegree]], resets, splits, total }
 | @returns {{ duration: number, total: number, splits: number[], resets: number, at: (ms: number) => object }}
 | @throws Error when there is nothing in it that can be played
 */
export function createPlayback(trace) {
    const raw = Array.isArray(trace?.samples) ? trace.samples : [];

    const samples = raw
        .filter((sample) => Array.isArray(sample) && sample.length >= 4 && sample.every(Number.isFinite))
        .map(([ms, x, z, heading]) => ({ ms, x: x / 100, z: z / 100, heading: (heading * Math.PI) / 1800 }));

    if (samples.length < 2) {
        throw new Error('This recording has too few samples to play back.');
    }

    // Each step between two samples, with how fast it went and whether it was a jump.
    const legs = [];

    for (let index = 0; index + 1 < samples.length; index++) {
        const a = samples[index];
        const b = samples[index + 1];
        const seconds = Math.max(b.ms - a.ms, 1) / 1000;
        const speed = Math.hypot(b.x - a.x, b.z - a.z) / seconds;

        legs.push({ speed, yaw: wrapAngle(b.heading - a.heading) / seconds, jump: speed > JUMP_SPEED });
    }

    const last = samples[samples.length - 1];
    const total = Number.isFinite(trace.total) ? trace.total : last.ms;

    return {
        duration: last.ms,
        total,
        splits: Array.isArray(trace.splits) ? trace.splits.filter(Number.isFinite) : [],
        resets: Array.isArray(trace.resets) ? trace.resets.length : 0,

        /**
         | The car at `ms` into the run.
         |
         | @returns {{ x, z, heading, speed, steer, leg, jump }}
         |          leg is the index of the step it is in; a new leg that is a
         |          jump means the picture should not slide the car across it.
         */
        at(ms) {
            const time = clamp(ms, samples[0].ms, last.ms);
            const index = legAt(samples, time);
            const a = samples[index];
            const b = samples[index + 1];
            const leg = legs[index];

            // A jump is shown as one: the car stays where it was until the
            // sample after it, and then is simply there.
            const t = leg.jump ? 0 : (time - a.ms) / Math.max(b.ms - a.ms, 1);

            return {
                x: a.x + (b.x - a.x) * t,
                z: a.z + (b.z - a.z) * t,
                heading: wrapAngle(a.heading + wrapAngle(b.heading - a.heading) * t),
                speed: leg.jump ? 0 : leg.speed,
                steer: leg.jump ? 0 : steerFor(leg.yaw, leg.speed),
                leg: index,
                jump: leg.jump,
            };
        },
    };
}

/** The last sample at or before `ms`, never the final one (a leg needs an end). */
function legAt(samples, ms) {
    let low = 0;
    let high = samples.length - 2;

    while (low < high) {
        const middle = (low + high + 1) >> 1;

        if (samples[middle].ms <= ms) {
            low = middle;
        } else {
            high = middle - 1;
        }
    }

    return low;
}

/** How far the wheels would have been turned to go round at this rate, -1..1. */
function steerFor(yaw, speed) {
    if (speed < 1) {
        return 0;
    }

    const lock = LOCK_LOW + (LOCK_HIGH - LOCK_LOW) * Math.sqrt(Math.min(speed / TOP_SPEED, 1));

    return clamp(Math.atan((yaw * WHEELBASE) / speed) / lock, -1, 1);
}
