import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { test } from 'node:test';

import { createAi } from './ai.js';
import { Circuit } from './circuit.js';
import { DT, createKart, speedOf, stepKart } from './kart.js';
import { CAR_RADIUS, SPIN_STEPS, createRace, elapsedMs, stepRace } from './race.js';
import { createRng } from './rng.js';
import { CARS } from './specs.js';
import { TRACE_HZ, createTrace } from './trace.js';

/*
 | The race as the rules see it, with no browser: run with `npm run test:sim`.
 */

const circuit = new Circuit(JSON.parse(readFileSync(new URL('../../../../games/race/circuit.json', import.meta.url), 'utf8')));
const STILL = { steer: 0, throttle: 0, brake: 0, use: false };

/** A whole race with the automatic driver at the player's wheel. */
function drive(options, each = () => {}) {
    const race = createRace(circuit, { laps: 1, opponents: 7, seed: 11, level: 'medium', limitMs: 400000, ...options });
    const driver = createAi(race, race.karts[0], 'hard');
    const seen = {};

    while (race.status === 'running') {
        stepRace(race, driver(race, race.karts[0]));

        for (const event of race.events) {
            seen[event.type] = (seen[event.type] || 0) + 1;
        }

        each(race);
        race.events.length = 0;
    }

    return { race, seen };
}

test('the circuit closes on itself and knows where things are', () => {
    assert.ok(Math.abs(circuit.count * circuit.step - circuit.length) < 0.01);

    const start = circuit.pointAt(0);
    const again = circuit.pointAt(circuit.length);

    assert.ok(Math.hypot(start.x - again.x, start.z - again.z) < 1e-6);

    // Seven metres to the left of a point 300 m round reads as exactly that.
    const place = circuit.pointAt(300, 7);
    const found = circuit.project(place.x, place.z, -1);

    assert.ok(Math.abs(found.distance - 300) < 0.2, `distance ${found.distance}`);
    assert.ok(Math.abs(found.lateral - 7) < 0.05, `lateral ${found.lateral}`);
});

test('positive steering turns towards the positive side of the road', () => {
    const at = circuit.pointAt(100);
    const car = createKart(CARS.kart, at.x, at.z, at.heading);

    for (let step = 0; step < 120; step++) {
        stepKart(car, { steer: 1, throttle: 1, brake: 0 }, { grip: 1, top: 1, boost: false }, DT);
    }

    assert.ok(circuit.project(car.x, car.z, -1).lateral > 1);
});

test('the grid puts the player last, behind the line, and nobody on top of anybody', () => {
    for (const opponents of [1, 3, 7, 11, 15]) {
        const race = createRace(circuit, { opponents, seed: 3 });

        assert.equal(race.karts.length, opponents + 1);
        assert.equal(race.karts[0].isPlayer, true);
        assert.equal(race.karts[0].id, 0);
        assert.equal(race.karts[0].place, opponents + 1);

        for (const kart of race.karts) {
            assert.ok(kart.travel < 0);
            assert.ok(kart.travel >= race.karts[0].travel);
        }

        for (let a = 0; a < race.karts.length; a++) {
            for (let b = a + 1; b < race.karts.length; b++) {
                assert.ok(Math.hypot(race.karts[a].car.x - race.karts[b].car.x, race.karts[a].car.z - race.karts[b].car.z) > CAR_RADIUS * 2 + 1);
            }
        }
    }
});

test('a whole race is finished, inside the barriers and inside the speed the circuit allows', () => {
    let fastest = 0;
    let widest = 0;

    const { race, seen } = drive({ laps: 2, opponents: 11 }, (current) => {
        for (const kart of current.karts) {
            fastest = Math.max(fastest, speedOf(kart.car));
            widest = Math.max(widest, Math.abs(kart.lateral));
        }
    });

    assert.equal(race.status, 'finished');
    assert.equal(race.lapTimes.length, 2);
    assert.equal(race.lapTimes[1], race.finishMs);
    assert.ok(race.lapTimes[0] > 60000 && race.lapTimes[0] < 120000, `first lap ${race.lapTimes[0]}`);
    assert.ok(fastest <= circuit.fastest, `fastest ${fastest}`);
    assert.ok(widest <= circuit.wall + 0.01, `widest ${widest}`);
    assert.ok(race.finishMs > (2 * circuit.length * 1000) / circuit.fastest);

    // It was a race: things were picked up, fired, and hit.
    for (const kind of ['pickup', 'fire', 'burst', 'boost', 'splash', 'lap']) {
        assert.ok(seen[kind] > 0, `no ${kind}`);
    }
});

test('the same seed gives the same race, and another seed another', () => {
    const first = drive({ seed: 42 }).race.finishMs;

    assert.equal(drive({ seed: 42 }).race.finishMs, first);
    assert.notEqual(drive({ seed: 43 }).race.finishMs, first);
});

test('a race nobody drives runs out of time', () => {
    const race = createRace(circuit, { laps: 1, opponents: 3, seed: 5, limitMs: 5000 });

    while (race.status === 'running') {
        stepRace(race, STILL);
    }

    assert.equal(race.status, 'timeout');
    assert.equal(elapsedMs(race), 5000);
});

test('a crate hands out one thing, and is gone until it comes back', () => {
    const race = createRace(circuit, { opponents: 1, seed: 9 });
    const me = race.karts[0];
    const crate = race.crates[4];

    me.car.x = crate.x;
    me.car.z = crate.z;
    // Put there by hand, so where it was on the road before means nothing.
    me.index = -1;
    stepRace(race, STILL);

    assert.ok(me.item !== null);
    assert.ok(crate.back > race.step);
    assert.ok(race.events.some((event) => event.type === 'pickup' && event.kart === 0));
});

test('a rocket spins the car it reaches, and a shield stops one', () => {
    for (const shielded of [false, true]) {
        const race = createRace(circuit, { opponents: 1, seed: 9 });
        const [me, other] = race.karts;
        const ahead = circuit.pointAt(420);

        // The other car dead ahead of the player's nose, thirty metres off.
        Object.assign(me.car, { x: ahead.x, z: ahead.z, heading: ahead.heading });
        Object.assign(other.car, { x: ahead.x + Math.sin(ahead.heading) * 30, z: ahead.z + Math.cos(ahead.heading) * 30, heading: ahead.heading });
        me.index = other.index = -1;
        me.item = 'rocket';
        other.shield = shielded ? 600 : 0;

        stepRace(race, { ...STILL, use: true });

        let landed = false;

        for (let step = 0; step < 90 && !landed; step++) {
            race.events.length = 0;
            stepRace(race, STILL);
            landed = race.events.some((event) => (event.type === 'hit' || event.type === 'blocked') && event.kart === other.id);
        }

        assert.equal(me.item, null);
        assert.ok(landed, 'the rocket never arrived');

        if (shielded) {
            assert.equal(other.spin, 0);
            assert.equal(other.shield, 0);
        } else {
            assert.ok(other.spin > 0 && other.spin <= SPIN_STEPS);
        }
    }
});

test('in a collision the lighter car comes off worse', () => {
    const race = createRace(circuit, { opponents: 1, seed: 9 });
    const [light, heavy] = race.karts;
    const a = circuit.pointAt(500, 0);
    const b = circuit.pointAt(500, 2.4);

    light.car = createKart(CARS.atv, a.x, a.z, a.heading);
    heavy.car = createKart(CARS.pikap, b.x, b.z, b.heading);
    light.index = heavy.index = -1;

    // The pickup drives sideways into the quad bike.
    const left = { x: Math.cos(a.heading), z: -Math.sin(a.heading) };

    heavy.car.vx = -left.x * 14;
    heavy.car.vz = -left.z * 14;

    for (let step = 0; step < 20; step++) {
        stepRace(race, STILL);
    }

    assert.ok(light.spin > 0 || light.wobble > 0, 'the quad bike felt nothing');
    assert.equal(heavy.spin, 0);
});

test('a puddle slows the car that drives through it', () => {
    const [metres, across] = circuit.puddles[0];
    const speedAfter = (through) => {
        const race = createRace(circuit, { opponents: 1, seed: 9 });
        const me = race.karts[0];
        const at = circuit.pointAt(metres - 30, through ? across : across + 14);

        me.car = createKart(CARS.kart, at.x, at.z, at.heading);
        me.car.vx = Math.sin(at.heading) * 30;
        me.car.vz = Math.cos(at.heading) * 30;
        me.index = -1;

        let splashed = false;

        for (let step = 0; step < 100; step++) {
            stepRace(race, { steer: 0, throttle: 1, brake: 0, use: false });
            splashed ||= race.events.some((event) => event.type === 'splash' && event.kart === 0);
        }

        assert.equal(splashed, through);

        return speedOf(me.car);
    };

    assert.ok(speedAfter(true) < speedAfter(false) - 2);
});

test('the recording is ten samples a second, whole numbers, ending at the finish', () => {
    let trace;
    const race = createRace(circuit, { laps: 1, opponents: 3, seed: 21, limitMs: 400000 });
    const driver = createAi(race, race.karts[0], 'hard');

    trace = createTrace(race);

    while (race.status === 'running') {
        stepRace(race, driver(race, race.karts[0]));
        trace.record(race);
        race.events.length = 0;
    }

    const sent = trace.finish(race);

    assert.equal(sent.total, race.finishMs);
    assert.deepEqual(sent.laps, race.lapTimes);
    assert.equal(sent.samples.length, Math.ceil(race.finishMs / (1000 / TRACE_HZ)) + 1);
    assert.ok(sent.samples.every((sample) => sample.length === 4 && sample.every(Number.isInteger)));
    sent.samples.slice(0, -1).forEach((sample, index) => assert.equal(sample[0], index * 100));
    assert.equal(sent.samples.at(-1)[0], race.finishMs);
});

test('the dice are the same every time', () => {
    const a = createRng(5);
    const b = createRng(5);

    for (let i = 0; i < 20; i++) {
        assert.equal(a.next(), b.next());
    }
});
