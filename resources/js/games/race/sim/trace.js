import { STEPS_PER_SECOND } from './race.js';

/*
 | The recording of a race: where the player's car was, ten times a second.
 |
 | It is sent with the result, and the server reads it to decide whether the
 | result is a race that could have been driven: on this circuit, between the
 | barriers, no faster than a car can go, round the whole of every lap, across
 | the line when the lap times say (app/Games/Race/RaceTraceValidator.php).
 |
 | POSITIONS, NOT INPUTS, for the reason the rally game gives: a list of
 | positions can be read by anything, PHP included, without driving the race
 | again, and driving it again would not give the same answer to the last bit
 | on every phone.
 |
 | Whole numbers throughout: centimetres, tenths of a degree, milliseconds.
 */

export const TRACE_VERSION = 1;

/** Samples a second. */
export const TRACE_HZ = 10;

const EVERY = STEPS_PER_SECOND / TRACE_HZ;

/**
 | Start recording. Call it before the first step: the first sample is the car
 | standing on the grid at zero.
 */
export function createTrace(race) {
    const samples = [sampleOf(race, 0)];
    let closed = false;

    return {
        /** Call once after every step of the race. */
        record(current) {
            if (closed || current.status !== 'running' || current.step % EVERY !== 0) {
                return;
            }

            samples.push(sampleOf(current, Math.round((current.step * 1000) / STEPS_PER_SECOND)));
        },

        /** Close the recording of a race the player finished. */
        finish(current) {
            if (current.status !== 'finished') {
                throw new Error('Only a race that was finished has a trace to send.');
            }

            if (!closed) {
                samples.push(sampleOf(current, current.finishMs));
                closed = true;
            }

            const player = current.karts[0];

            return {
                v: TRACE_VERSION,
                samples,
                laps: [...current.lapTimes],
                total: current.finishMs,
                // Told, not checked: what the player drove and where they came.
                car: player.carKey,
                driver: player.driver,
                place: player.place,
                field: current.karts.length,
            };
        },

        size: () => samples.length,
    };
}

/** [ms, x in cm, z in cm, heading in tenths of a degree] */
function sampleOf(race, ms) {
    const { car } = race.karts[0];

    return [ms, Math.round(car.x * 100), Math.round(car.z * 100), Math.round((car.heading * 1800) / Math.PI)];
}
