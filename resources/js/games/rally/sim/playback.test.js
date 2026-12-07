/*
 | Tests for reading a recording back (Replay on the Leaderboard screen).
 |
 |     npm run test:sim
 |
 | The recordings here are made the way a real one is: by the recorder, from a
 | run driven by the automatic driver.
 */
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { test } from 'node:test';

import { createPlayback } from '../playback.js';
import { createTrace } from '../trace.js';
import { createDriver } from './driver.js';
import { Stage } from './stage.js';
import { createRun, stepRun } from './step.js';

const stageData = JSON.parse(
    readFileSync(new URL('../../../../games/rally/stages/s01.json', import.meta.url), 'utf8'),
);

function recordedRun() {
    const stage = new Stage(stageData);
    const run = createRun(stage, { weather: 'clear' });
    const driver = createDriver(stage, run.grip);
    const trace = createTrace(run);

    while (run.status === 'running') {
        stepRun(run, driver(run));
        trace.record(run);
    }

    assert.equal(run.status, 'finished', 'the automatic driver should finish the stage');

    return { run, trace: trace.finish(run) };
}

test('the car is where the recording says at each sample', () => {
    const { trace } = recordedRun();
    const playback = createPlayback(trace);

    for (const [ms, x, z] of trace.samples.slice(0, -1)) {
        const at = playback.at(ms);

        assert.ok(Math.abs(at.x - x / 100) < 1e-9);
        assert.ok(Math.abs(at.z - z / 100) < 1e-9);
    }
});

test('between two samples the car is part of the way from one to the next', () => {
    const playback = createPlayback({ samples: [[0, 0, 0, 0], [100, 200, 0, 0]], total: 100 });
    const halfway = playback.at(50);

    assert.equal(halfway.x, 1);
    assert.equal(halfway.z, 0);
    assert.equal(halfway.speed, 20);
});

test('it lasts as long as the run, and ends on the finishing sample', () => {
    const { run, trace } = recordedRun();
    const playback = createPlayback(trace);

    assert.equal(playback.duration, run.finishMs);
    assert.equal(playback.total, run.finishMs);
    assert.deepEqual(playback.splits, run.splits);

    const end = trace.samples[trace.samples.length - 1];
    const after = playback.at(run.finishMs + 5000);

    assert.ok(Math.abs(after.x - end[1] / 100) < 1e-9);
});

test('a car lifted back onto the road jumps, it does not slide across the grass', () => {
    const playback = createPlayback({
        samples: [[0, 0, 0, 0], [100, 100, 0, 0], [200, 5000, 3000, 0], [300, 5100, 3000, 0]],
        resets: [[150, 40]],
        total: 300,
    });

    const during = playback.at(150);

    assert.equal(during.jump, true);
    assert.equal(during.x, 1, 'held where it was until the sample after the jump');
    assert.equal(playback.at(200).x, 50);
    assert.equal(playback.resets, 1);
});

test('a turn shows as the wheels turned the same way', () => {
    const left = createPlayback({ samples: [[0, 0, 0, 0], [100, 200, 0, 50]], total: 100 }).at(50);
    const right = createPlayback({ samples: [[0, 0, 0, 0], [100, 200, 0, -50]], total: 100 }).at(50);

    assert.ok(left.steer > 0);
    assert.ok(right.steer < 0);
});

test('a recording with nothing in it is refused', () => {
    assert.throws(() => createPlayback(null));
    assert.throws(() => createPlayback({ samples: [[0, 0, 0, 0]] }));
    assert.throws(() => createPlayback({ samples: [['a', 0, 0, 0], [1, 2, 'x', 4]] }));
});
