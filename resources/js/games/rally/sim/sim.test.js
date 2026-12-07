/*
 | Tests for the driving model, with nothing but Node.
 |
 |     npm run test:sim
 |
 | Everything under sim/ is free of the browser precisely so it can be run here.
 */
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { test } from 'node:test';

import { DT, TOP_SPEED, createCar, forwardSpeedOf, speedOf, stepCar } from './car.js';
import { createDriver } from './driver.js';
import { Stage } from './stage.js';
import { HOLD_STEPS, RESET_DISTANCE, STEPS_PER_SECOND, createRun, elapsedMs, stepRun } from './step.js';
import { gripFor } from './surface.js';
import { makeTerrain } from './terrain.js';

const stageData = JSON.parse(
    readFileSync(new URL('../../../../games/rally/stages/s01.json', import.meta.url), 'utf8'),
);

const FLAT_OUT = { steer: 0, throttle: 1, brake: 0, handbrake: false };
const BRAKING = { steer: 0, throttle: 0, brake: 1, handbrake: false };
const NOTHING = { steer: 0, throttle: 0, brake: 0, handbrake: false };

function driveWholeStage(weather = 'clear') {
    const stage = new Stage(stageData);
    const run = createRun(stage, { weather, limitMs: 10 * 60 * 1000 });
    const driver = createDriver(stage, gripFor(stage.surface, weather));

    while (run.status === 'running') {
        stepRun(run, driver(run));
    }

    return run;
}

function brakingDistance(grip) {
    const car = createCar();

    car.vz = 30;

    while (forwardSpeedOf(car) > 0.5) {
        stepCar(car, BRAKING, grip);
    }

    return car.z;
}

/* ------------------------------------------------------------------------
 | The car
 * --------------------------------------------------------------------- */

test('the same inputs give the same run', () => {
    const first = driveWholeStage();
    const second = driveWholeStage();

    assert.equal(first.finishMs, second.finishMs);
    assert.deepEqual(first.splits, second.splits);
    assert.deepEqual(first.car, second.car);
});

test('the car never exceeds its top speed', () => {
    const car = createCar();
    let fastest = 0;

    for (let step = 0; step < 60 * STEPS_PER_SECOND; step++) {
        stepCar(car, FLAT_OUT, 1);
        fastest = Math.max(fastest, speedOf(car));
    }

    assert.ok(fastest <= TOP_SPEED, `reached ${fastest}`);
    assert.ok(fastest > TOP_SPEED * 0.85, `only reached ${fastest}`);
});

test('a car flat out in a straight line stays on that line', () => {
    const car = createCar();

    for (let step = 0; step < 10 * STEPS_PER_SECOND; step++) {
        stepCar(car, FLAT_OUT, 1);
    }

    assert.ok(Math.abs(car.x) < 1e-9);
    assert.equal(car.heading, 0);
});

test('less grip means a longer stop', () => {
    const dry = brakingDistance(gripFor('tarmac', 'clear'));
    const wet = brakingDistance(gripFor('tarmac', 'rain'));
    const snow = brakingDistance(gripFor('tarmac', 'snow'));

    assert.ok(wet > dry * 1.1, `dry ${dry}, wet ${wet}`);
    assert.ok(snow > wet * 1.1, `wet ${wet}, snow ${snow}`);
});

test('less grip means a wider turn', () => {
    const radius = (grip) => {
        const car = createCar();

        car.vz = 25;

        let widest = 0;

        // Hold full right lock and the throttle for a few seconds.
        for (let step = 0; step < 4 * STEPS_PER_SECOND; step++) {
            stepCar(car, { steer: 1, throttle: 1, brake: 0, handbrake: false }, grip);
            widest = Math.max(widest, car.z);
        }

        return widest;
    };

    assert.ok(radius(0.45) > radius(1) * 1.2);
});

test('steering right turns the car right', () => {
    const car = createCar();

    car.vz = 15;

    for (let step = 0; step < STEPS_PER_SECOND; step++) {
        stepCar(car, { steer: 1, throttle: 0.5, brake: 0, handbrake: false }, 1);
    }

    assert.ok(car.heading > 0.2);
    assert.ok(car.x > 1);
});

test('a car left alone rolls to a stop and stays there', () => {
    const car = createCar();

    car.vz = 10;

    for (let step = 0; step < 60 * STEPS_PER_SECOND; step++) {
        stepCar(car, NOTHING, 1);
    }

    assert.equal(speedOf(car), 0);
});

test('an unknown surface or weather is refused', () => {
    assert.throws(() => gripFor('sand', 'clear'));
    assert.throws(() => gripFor('tarmac', 'hail'));
});

/* ------------------------------------------------------------------------
 | The stage
 * --------------------------------------------------------------------- */

test('a point on the centreline projects onto itself', () => {
    const stage = new Stage(stageData);

    for (const index of [0, 37, 180, stage.last - 1]) {
        const [x, z] = stage.points[index];
        const place = stage.project(x, z, index);

        assert.ok(Math.abs(place.lateral) < 0.01, `lateral ${place.lateral} at ${index}`);
        assert.ok(Math.abs(place.distance - index * stage.step) < 0.01);
    }
});

test('distance along the road only goes up as the road is followed', () => {
    const stage = new Stage(stageData);
    let hint = 0;
    let before = -1;

    for (let distance = 0; distance <= stage.length; distance += 2.5) {
        const road = stage.pointAt(distance);
        const place = stage.project(road.x, road.z, hint);

        assert.ok(place.distance > before - 0.01, `went back at ${distance}`);

        before = place.distance;
        hint = place.index;
    }
});

test('a position to the right of the road has a positive offset', () => {
    const stage = new Stage(stageData);
    const road = stage.pointAt(400);
    const rightX = Math.cos(road.heading);
    const rightZ = -Math.sin(road.heading);
    const place = stage.project(road.x + rightX * 3, road.z + rightZ * 3, 80);

    assert.ok(Math.abs(place.lateral - 3) < 0.2, `lateral ${place.lateral}`);
});

test('the road runs straight on past both ends', () => {
    const stage = new Stage(stageData);
    const behind = stage.pointAt(-20);
    const beyond = stage.pointAt(stage.length + 20);

    assert.ok(stage.project(behind.x, behind.z, 0).distance < 0);
    assert.ok(stage.project(beyond.x, beyond.z, stage.last - 1).distance > stage.length);
});

test('the stage has five sectors ending at its length, and a par inside 60 to 90 seconds', () => {
    const stage = new Stage(stageData);

    assert.equal(stage.sectors.length, 5);
    assert.equal(stage.sectors[4], stage.length);
    assert.ok(stage.parMs >= 60000 && stage.parMs <= 90000, `par ${stage.parMs}`);
});

test('the road lies on the terrain it was built on', () => {
    const heightAt = makeTerrain(stageData.scenery_seed);

    for (const [x, z, y] of stageData.centreline) {
        assert.ok(Math.abs(heightAt(x, z) - y) < 0.02);
    }
});

/* ------------------------------------------------------------------------
 | A run
 * --------------------------------------------------------------------- */

test('the automatic driver finishes the stage without leaving the road', () => {
    const run = driveWholeStage();

    assert.equal(run.status, 'finished');
    assert.equal(run.resets.length, 0);
    assert.equal(run.splits.length, 5);
    assert.ok(run.finishMs < run.stage.parMs, 'par should be slower than the automatic driver');
});

test('splits rise, and the last one is the finish time', () => {
    const run = driveWholeStage();

    for (let index = 1; index < run.splits.length; index++) {
        assert.ok(run.splits[index] > run.splits[index - 1]);
    }

    assert.equal(run.splits[4], run.finishMs);
    assert.equal(elapsedMs(run), run.finishMs);
});

test('no run beats the floor the server will hold it to', () => {
    const run = driveWholeStage();
    const floor = (run.stage.length / TOP_SPEED) * 1000;

    assert.ok(run.finishMs > floor);
});

test('the stage takes longer in the snow, and can still be finished', () => {
    const dry = driveWholeStage('clear');
    const snow = driveWholeStage('snow');

    assert.equal(snow.status, 'finished');
    assert.ok(snow.finishMs > dry.finishMs * 1.15, `dry ${dry.finishMs}, snow ${snow.finishMs}`);
});

test('a finish time is not a multiple of a whole step', () => {
    // Sector marks are crossed inside a step. If every time landed on a step
    // boundary, times would only ever differ by a sixtieth of a second.
    const run = driveWholeStage();
    const onBoundary = run.splits.filter((split) => Math.abs((split * 60) / 1000 - Math.round((split * 60) / 1000)) < 1e-6);

    assert.ok(onBoundary.length < run.splits.length);
});

test('driving off the road puts the car back and holds it', () => {
    const stage = new Stage(stageData);
    const run = createRun(stage);

    // Flat out with no steering: the first bend does the rest.
    while (run.resets.length === 0 && run.status === 'running') {
        stepRun(run, FLAT_OUT);
    }

    assert.equal(run.resets.length, 1);
    assert.equal(run.hold, HOLD_STEPS);
    assert.equal(speedOf(run.car), 0);
    assert.ok(Math.abs(run.lateral) < RESET_DISTANCE);

    const stoppedAt = { x: run.car.x, z: run.car.z };
    const clock = run.step;

    for (let step = 0; step < HOLD_STEPS; step++) {
        stepRun(run, FLAT_OUT);
    }

    assert.deepEqual({ x: run.car.x, z: run.car.z }, stoppedAt, 'the car moved while held');
    assert.equal(run.step, clock + HOLD_STEPS, 'the clock stopped while the car was held');

    stepRun(run, FLAT_OUT);

    assert.ok(speedOf(run.car) > 0, 'the car was not released');
});

test('a run that is never finished ends at the time limit', () => {
    const stage = new Stage(stageData);
    const run = createRun(stage, { limitMs: 5000 });

    for (let step = 0; step < 10 * STEPS_PER_SECOND; step++) {
        stepRun(run, NOTHING);
    }

    assert.equal(run.status, 'timeout');
    assert.equal(run.step, 5 * STEPS_PER_SECOND);
    assert.equal(run.finishMs, null);
});

test('one step is a sixtieth of a second', () => {
    assert.equal(DT, 1 / 60);
    assert.equal(STEPS_PER_SECOND, 60);
});
