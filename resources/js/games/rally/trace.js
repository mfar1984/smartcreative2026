import { STEPS_PER_SECOND } from './sim/step.js';

/*
 | The recording of a run.
 |
 | Ten times a second, where the car is and which way it points. That is all. It
 | is sent with the result, and the server reads it to decide whether the result
 | is a run that could have been driven: on this stage, no faster than the car
 | goes, across the sectors when the splits say.
 |
 | POSITIONS, NOT INPUTS. A recording of the steering would be smaller and could
 | be played back exactly, but only if the driving model gave the same answer to
 | the last bit on every phone, and Math.sin does not promise that between one
 | browser and the next. A list of positions can be read by anything, including
 | PHP, without driving the car again.
 |
 | Whole numbers throughout: centimetres, tenths of a degree, milliseconds. A
 | ninety second run is about nine hundred samples and twenty kilobytes.
 |
 | Nothing here touches the browser. The same file records a run in Node, which
 | is how the recordings the server's tests check against are made.
 */

export const TRACE_VERSION = 1;

/** Samples a second. */
export const TRACE_HZ = 10;

/** Steps of the driving model between one sample and the next. */
const EVERY = STEPS_PER_SECOND / TRACE_HZ;

if (!Number.isInteger(EVERY)) {
    throw new Error('The trace rate must divide the step rate, or samples would drift off the tenth of a second.');
}

/**
 | Start recording a run. Call it before the first step: the first sample is
 | the car standing on the start line at zero.
 |
 | @returns {{ record: (run) => void, finish: (run) => object, size: () => number }}
 */
export function createTrace(run) {
    const samples = [sampleOf(run, 0)];
    let closed = false;

    return {
        /**
         | Call once after every step of the run.
         |
         | The step that ends the run is not sampled here. finish() writes that
         | one, stamped with the finishing time instead of the end of the step.
         */
        record(current) {
            if (closed || current.status !== 'running' || current.step % EVERY !== 0) {
                return;
            }

            samples.push(sampleOf(current, Math.round((current.step * 1000) / STEPS_PER_SECOND)));
        },

        /**
         | Close the recording of a run that crossed the finish line.
         |
         | @returns the trace, ready to be sent
         */
        finish(current) {
            if (current.status !== 'finished') {
                throw new Error('Only a run that finished has a trace to send.');
            }

            if (!closed) {
                samples.push(sampleOf(current, current.finishMs));
                closed = true;
            }

            return {
                v: TRACE_VERSION,
                samples,
                resets: current.resets.map(([ms, distance]) => [ms, distance]),
                splits: [...current.splits],
                total: current.finishMs,
            };
        },

        size() {
            return samples.length;
        },
    };
}

/** [ms, x in cm, z in cm, heading in tenths of a degree] */
function sampleOf(run, ms) {
    const { car } = run;

    return [ms, Math.round(car.x * 100), Math.round(car.z * 100), Math.round((car.heading * 1800) / Math.PI)];
}
