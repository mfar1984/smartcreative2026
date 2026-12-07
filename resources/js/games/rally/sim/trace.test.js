/*
 | Tests for the recording of a run.
 |
 |     npm run test:sim
 |
 | The recorder lives beside the game, not in sim/, but it is as free of the
 | browser as anything in here, and the server's check of a recording depends on
 | exactly the shape these tests pin down.
 */
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { test } from 'node:test';

import { TRACE_HZ, TRACE_VERSION, createTrace } from '../trace.js';
import { createDriver } from './driver.js';
import { Stage } from './stage.js';
import { HOLD_STEPS, STEPS_PER_SECOND, createRun, stepRun } from './step.js';
import { gripFor } from './surface.js';

const stageData = JSON.parse(
    readFileSync(new URL('../../../../games/rally/stages/s01.json', import.meta.url), 'utf8'),
);

const INTERVAL = 1000 / TRACE_HZ;

function recordedRun(inputFor = null) {
    const stage = new Stage(stageData);
    const run = createRun(stage, { weather: 'clear', limitMs: 10 * 60 * 1000 });
    const driver = createDriver(stage, gripFor(stage.surface, 'clear'));
    const trace = createTrace(run);

    while (run.status === 'running') {
        stepRun(run, (inputFor && inputFor(run)) || driver(run));
        trace.record(run);
    }

    return { stage, run, trace: trace.finish(run) };
}

test('a trace starts on the start line at zero and ends at the finishing time', () => {
    const { stage, run, trace } = recordedRun();
    const start = stage.pointAt(0);
    const first = trace.samples[0];
    const last = trace.samples[trace.samples.length - 1];

    assert.equal(trace.v, TRACE_VERSION);
    assert.deepEqual(first.slice(0, 3), [0, Math.round(start.x * 100), Math.round(start.z * 100)]);
    assert.equal(last[0], run.finishMs);
    assert.equal(trace.total, run.finishMs);
    assert.deepEqual(trace.splits, run.splits);
});

test('samples are a tenth of a second apart, and only the last one is not', () => {
    const { trace } = recordedRun();
    const { samples, total } = trace;

    for (let index = 0; index < samples.length - 1; index++) {
        assert.equal(samples[index][0], index * INTERVAL);
    }

    const gap = total - samples[samples.length - 2][0];

    assert.ok(gap > 0 && gap <= INTERVAL, `the last gap was ${gap} ms`);

    // One for every tenth of a second before the finish, and the finish itself.
    assert.equal(samples.length, Math.ceil(total / INTERVAL) + 1);
});

test('every number in a trace is a whole number', () => {
    const { trace } = recordedRun();

    for (const sample of trace.samples) {
        assert.equal(sample.length, 4);
        sample.forEach((value) => assert.ok(Number.isInteger(value)));
    }

    trace.splits.forEach((value) => assert.ok(Number.isInteger(value)));
});

test('heading stays within half a turn either way', () => {
    const { trace } = recordedRun();

    for (const sample of trace.samples) {
        assert.ok(sample[3] >= -1800 && sample[3] <= 1800);
    }
});

test('a return to the road is in the trace, and the car stands still after it', () => {
    const { trace } = recordedRun((run) =>
        run.step >= 14 * STEPS_PER_SECOND && run.resets.length === 0
            ? { steer: 1, throttle: 1, brake: 0, handbrake: false }
            : null,
    );

    assert.equal(trace.resets.length, 1);

    const [resetMs] = trace.resets[0];
    const held = trace.samples.filter(
        (sample) => sample[0] >= resetMs && sample[0] < resetMs + (HOLD_STEPS * 1000) / STEPS_PER_SECOND,
    );

    assert.ok(held.length >= 19, `only ${held.length} samples fell inside the hold`);

    for (const sample of held) {
        assert.deepEqual(sample.slice(1, 3), held[0].slice(1, 3));
    }
});

test('a run that did not finish has no trace to send', () => {
    const stage = new Stage(stageData);
    const run = createRun(stage, { limitMs: 1000 });
    const trace = createTrace(run);

    while (run.status === 'running') {
        stepRun(run, { steer: 0, throttle: 0, brake: 0, handbrake: false });
        trace.record(run);
    }

    assert.equal(run.status, 'timeout');
    assert.throws(() => trace.finish(run));
});
