import { DT, createCar, stepCar } from './car.js';
import { OFF_ROAD_GRIP, gripFor } from './surface.js';

/*
 | One run of a stage, advanced a step at a time.
 |
 | Holds everything the rules care about: where the car is along the road, which
 | sectors it has crossed and when, whether it has left the road, and whether the
 | run is over. The view reads this and draws it; it never decides any of it.
 |
 | The clock is a count of steps, not a reading of the time of day. A phone that
 | drops frames takes longer to show the run and no longer to drive it.
 */

/** How far from the middle of the road before the car is put back on it. */
export const RESET_DISTANCE = 12;

/** How far past the edge of the tarmac before the ground starts slowing the car. */
const VERGE = 0.6;

/** How long the car is held still after being put back. Two seconds. */
export const HOLD_STEPS = 120;

/** Speed lost each second on the grass, as a fraction, above walking pace. */
const OFF_ROAD_DRAG = 0.9;

export const STEPS_PER_SECOND = Math.round(1 / DT);

const NO_INPUT = { steer: 0, throttle: 0, brake: 0, handbrake: true };

/**
 | @param stage    a Stage
 | @param options  { weather, limitMs }
 */
export function createRun(stage, options = {}) {
    const start = stage.pointAt(0);
    const weather = options.weather || 'clear';
    const limitMs = options.limitMs || stage.parMs * 2;

    return {
        stage,
        weather,
        grip: gripFor(stage.surface, weather),
        car: createCar(start.x, start.z, start.heading),
        status: 'running', // running | finished | timeout
        step: 0,
        distance: 0,
        lateral: 0,
        index: 0,
        offRoad: false,
        hold: 0,
        resets: [],
        sector: 0,
        splits: [],
        finishMs: null,
        limitSteps: Math.round((limitMs / 1000) * STEPS_PER_SECOND),
    };
}

/** Elapsed time of the run so far, in milliseconds. */
export function elapsedMs(run) {
    return run.finishMs !== null ? run.finishMs : Math.round((run.step * 1000) / STEPS_PER_SECOND);
}

export function stepRun(run, input) {
    if (run.status !== 'running') {
        return;
    }

    const { stage, car } = run;
    const before = run.distance;

    run.step++;

    // Held after a reset: the clock runs and the car does not. The lost time is
    // the penalty.
    let driving = input;

    if (run.hold > 0) {
        run.hold--;
        driving = NO_INPUT;
    }

    stepCar(car, driving, run.grip * (run.offRoad ? OFF_ROAD_GRIP : 1));

    if (run.offRoad) {
        const speed = Math.hypot(car.vx, car.vz);

        if (speed > 8) {
            const keep = 1 - OFF_ROAD_DRAG * DT;
            car.vx *= keep;
            car.vz *= keep;
        }
    }

    const place = stage.project(car.x, car.z, run.index);

    run.distance = place.distance;
    run.lateral = place.lateral;
    run.index = place.index;
    run.offRoad = Math.abs(place.lateral) > stage.width / 2 + VERGE;

    if (Math.abs(place.lateral) > RESET_DISTANCE) {
        putBack(run);
    }

    /*
     | Sectors. A mark is crossed somewhere inside a step, not on its edge, so the
     | moment is worked out by how far through the step the car was when it got
     | there. Without that every time would be a multiple of a sixtieth of a
     | second, and a leaderboard decided by thousandths would be full of ties.
     */
    while (run.sector < stage.sectors.length && run.distance >= stage.sectors[run.sector]) {
        const mark = stage.sectors[run.sector];
        const travelled = run.distance - before;
        const through = travelled > 0 ? (mark - before) / travelled : 1;
        const moment = ((run.step - 1 + clamp01(through)) * 1000) / STEPS_PER_SECOND;

        run.splits.push(Math.round(moment));
        run.sector++;
    }

    if (run.sector === stage.sectors.length) {
        run.status = 'finished';
        run.finishMs = run.splits[run.splits.length - 1];

        return;
    }

    if (run.step >= run.limitSteps) {
        run.status = 'timeout';
    }
}

/** Stand the car on the middle of the road, where it left it, pointing the right way. */
function putBack(run) {
    const { stage, car } = run;
    const distance = Math.min(Math.max(run.distance, 0), stage.length - 1);
    const road = stage.pointAt(distance);

    car.x = road.x;
    car.z = road.z;
    car.heading = road.heading;
    car.vx = 0;
    car.vz = 0;
    car.steer = 0;
    car.slip = 0;

    run.distance = distance;
    run.lateral = 0;
    run.offRoad = false;
    run.hold = HOLD_STEPS;
    run.resets.push([elapsedMs(run), Math.round(distance)]);
}

function clamp01(value) {
    return value < 0 ? 0 : value > 1 ? 1 : value;
}
