import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { test } from 'node:test';

import { closestApproach, drive } from '../tools/stage-lib.mjs';
import { createCar, stepCar } from './car.js';
import { Stage } from './stage.js';
import { WEATHERS, gripFor } from './surface.js';

/*
 | The committed catalogue, as the server and the game read it.
 |
 | build-stages.mjs refuses to write a stage that fails these. They are here as
 | well so that a change to the driving model that makes a stage impossible is
 | caught by the tests, not by the next person to rebuild the stages.
 */

const ROOT = new URL('../../../../games/rally/', import.meta.url);
const manifest = JSON.parse(readFileSync(new URL('stages.json', ROOT), 'utf8'));
const stages = manifest.stages.map((summary) => new Stage(JSON.parse(readFileSync(new URL(`stages/${summary.id}.json`, ROOT), 'utf8'))));

test('there are twelve stages with names of their own, on both surfaces', () => {
    assert.equal(stages.length, 12);
    assert.equal(new Set(stages.map((stage) => stage.name)).size, 12);
    assert.equal(new Set(stages.map((stage) => stage.id)).size, 12);
    assert.deepEqual([...new Set(stages.map((stage) => stage.surface))].sort(), ['gravel', 'tarmac']);
    assert.ok(stages.filter((stage) => stage.surface === 'gravel').length >= 4);
    assert.ok(stages.filter((stage) => stage.surface === 'tarmac').length >= 4);
});

test('every par is between a minute and a minute and a half', () => {
    for (const stage of stages) {
        assert.ok(stage.parMs >= 60000 && stage.parMs <= 90000, `${stage.id} par ${stage.parMs}`);
    }
});

test('the manifest agrees with every stage file', () => {
    manifest.stages.forEach((summary, index) => {
        assert.equal(summary.length_m, stages[index].length);
        assert.equal(summary.par_ms, stages[index].parMs);
        assert.equal(summary.surface, stages[index].surface);
    });
});

test('no stage runs back across itself', () => {
    for (const stage of stages) {
        assert.ok(closestApproach(stage.points).distance >= 40, stage.id);
    }
});

test('every stage can be finished in every weather inside a round limit of twice par', () => {
    for (const stage of stages) {
        for (const weather of WEATHERS) {
            const driven = drive(stage, weather);

            assert.equal(driven.status, 'finished', `${stage.id} in ${weather}`);
            assert.ok(driven.ms < stage.parMs * 2, `${stage.id} in ${weather}: ${driven.ms} ms`);
        }
    }
});

test('the weathers the server rotates through are the ones the car knows', () => {
    assert.deepEqual(WEATHERS, ['clear', 'rain', 'fog', 'snow']);
});

test('a car stops in a longer distance on snow than on a dry road, on either surface', () => {
    const stop = (grip) => {
        const car = createCar();

        car.vz = 30;

        let travelled = 0;

        for (let step = 0; step < 60 * 20 && car.vz > 0.05; step++) {
            const before = car.z;

            stepCar(car, { steer: 0, throttle: 0, brake: 1, handbrake: false }, grip);
            travelled += car.z - before;
        }

        return travelled;
    };

    for (const surface of ['tarmac', 'gravel']) {
        const dry = stop(gripFor(surface, 'clear'));
        const fog = stop(gripFor(surface, 'fog'));
        const snow = stop(gripFor(surface, 'snow'));

        assert.ok(snow > dry * 1.3, `${surface}: snow ${snow.toFixed(1)} m against dry ${dry.toFixed(1)} m`);
        assert.ok(fog >= dry && fog < snow, `${surface}: fog ${fog.toFixed(1)} m`);
    }
});
