/*
 | Turning a handful of hand-placed points into a finished stage.
 |
 | Shared by build-stages.mjs, which writes the catalogue, and by anything that
 | wants to try a stage out before it goes in the list. Nothing here writes a
 | file.
 */
import { TOP_SPEED } from '../sim/car.js';
import { createDriver } from '../sim/driver.js';
import { Stage } from '../sim/stage.js';
import { STEPS_PER_SECOND, createRun, elapsedMs, stepRun } from '../sim/step.js';
import { WEATHERS, gripFor } from '../sim/surface.js';
import { makeTerrain } from '../sim/terrain.js';

export const STEP = 5; // metres between centreline points
export const WIDTH = 7; // metres of road
export const SECTORS = 5;

/** A tidy human run is a little slower than the automatic driver. */
export const PAR_MARGIN = 1.06;

/** Tighter than this and the car cannot get round without stopping. */
export const TIGHTEST_RADIUS = 14;

/**
 | Two stretches of the same road may not come closer than this, unless they
 | are within SAME_STRETCH of each other along it.
 |
 | Closer and the trees, the verges and the flattened ground of one leg land on
 | the other, and a car that slides off one road arrives on the next.
 */
export const CLEARANCE = 40;
const SAME_STRETCH = 90;

/** The shortest and longest par a stage may have, in milliseconds. */
export const PAR_RANGE = [60000, 90000];

/**
 | Build one stage from its spec.
 |
 | @param spec  { id, name, surface, seed, length, path }
 | @returns     { data, report }  data is what is written; report is for people
 | @throws      when the stage cannot be raced: too tight, crossing itself, or
 |              not finishable by the automatic driver in every weather
 */
export function buildStage(spec) {
    // Twice: once to see how long the path comes out, once at the right scale.
    const rough = sample(spec.path, 1);
    const scale = spec.length / ((rough.length - 1) * STEP);
    const flat = sample(spec.path, scale);
    const heightAt = makeTerrain(spec.seed);

    const centreline = flat.map(([x, z]) => [round(x), round(z), round(heightAt(x, z))]);
    const length = (centreline.length - 1) * STEP;

    const sectors = [];

    for (let sector = 1; sector <= SECTORS; sector++) {
        sectors.push(sector === SECTORS ? length : Math.round((length * sector) / SECTORS / STEP) * STEP);
    }

    const data = {
        id: spec.id,
        name: spec.name,
        surface: spec.surface,
        length_m: length,
        width_m: WIDTH,
        step_m: STEP,
        sectors,
        par_ms: 0,
        scenery_seed: spec.seed,
        centreline,
    };

    const stage = new Stage(data);
    const tightest = 1 / Math.max(...stage.curvatures().map(Math.abs));

    if (tightest < TIGHTEST_RADIUS) {
        throw new Error(`${spec.id}: tightest bend is ${tightest.toFixed(1)} m, under ${TIGHTEST_RADIUS} m.`);
    }

    const closest = closestApproach(centreline);

    if (closest.distance < CLEARANCE) {
        throw new Error(
            `${spec.id}: the road passes within ${closest.distance.toFixed(0)} m of itself ` +
                `(at ${closest.a * STEP} m and ${closest.b * STEP} m), under ${CLEARANCE} m.`,
        );
    }

    const times = {};

    for (const weather of WEATHERS) {
        const driven = drive(stage, weather);

        if (driven.status !== 'finished') {
            throw new Error(`${spec.id}: the automatic driver did not finish in ${weather} (${driven.status}).`);
        }

        times[weather] = driven;
    }

    data.par_ms = Math.round((times.clear.ms * PAR_MARGIN) / 100) * 100;

    // A round's time limit is twice par. The slowest weather must fit inside it
    // with room for a person to be slower than the automatic driver.
    const slowest = Math.max(...Object.values(times).map((time) => time.ms));

    if (slowest > data.par_ms * 1.7) {
        throw new Error(`${spec.id}: the automatic driver needs ${seconds(slowest)} in its slowest weather, too close to twice par.`);
    }

    return {
        data,
        report: {
            length,
            tightest,
            closest: closest.distance,
            grade: steepest(centreline),
            par: data.par_ms,
            floor: Math.round((length / TOP_SPEED) * 1000),
            times: Object.fromEntries(Object.entries(times).map(([weather, time]) => [weather, time.ms])),
            resets: times.clear.resets,
            inRange: data.par_ms >= PAR_RANGE[0] && data.par_ms <= PAR_RANGE[1],
        },
    };
}

/** One line about a built stage, for the console. */
export function describe(data, report) {
    const weathers = Object.entries(report.times)
        .map(([weather, ms]) => `${weather} ${seconds(ms)}`)
        .join(', ');

    return (
        `${data.id}  ${data.name.padEnd(16)} ${data.surface.padEnd(6)} ${report.length} m  ` +
        `tightest ${report.tightest.toFixed(0)} m  apart ${report.closest.toFixed(0)} m  ` +
        `grade ${(report.grade * 100).toFixed(0)}%  par ${seconds(report.par)}  floor ${seconds(report.floor)}  ` +
        `(${weathers})`
    );
}

export function drive(stage, weather = 'clear') {
    const grip = gripFor(stage.surface, weather);
    const run = createRun(stage, { weather, limitMs: 10 * 60 * 1000 });
    const driver = createDriver(stage, grip);

    while (run.status === 'running' && run.step < 10 * 60 * STEPS_PER_SECOND) {
        stepRun(run, driver(run));
    }

    return { status: run.status, ms: elapsedMs(run), resets: run.resets.length };
}

/**
 | Where the road comes closest to itself, leaving out the stretch either side
 | of each point that is simply the same piece of road.
 */
export function closestApproach(centreline) {
    const skip = Math.ceil(SAME_STRETCH / STEP);
    let best = { distance: Infinity, a: 0, b: 0 };

    for (let a = 0; a < centreline.length; a += 2) {
        for (let b = a + skip; b < centreline.length; b += 2) {
            const distance = Math.hypot(centreline[a][0] - centreline[b][0], centreline[a][1] - centreline[b][1]);

            if (distance < best.distance) {
                best = { distance, a, b };
            }
        }
    }

    return best;
}

/** The steepest rise or fall over twenty metres, as a fraction. */
function steepest(centreline) {
    const span = 4;
    let most = 0;

    for (let index = span; index < centreline.length; index++) {
        most = Math.max(most, Math.abs(centreline[index][2] - centreline[index - span][2]) / (span * STEP));
    }

    return most;
}

/**
 | A smooth line through the hand-placed points, cut into equal pieces.
 |
 | Catmull-Rom, because it passes through every point it is given: where a point
 | is put is where the road goes.
 */
export function sample(path, scale) {
    const points = path.map(([x, z]) => [x * scale, z * scale]);
    const fine = [];

    for (let index = 0; index < points.length - 1; index++) {
        const p0 = points[Math.max(index - 1, 0)];
        const p1 = points[index];
        const p2 = points[index + 1];
        const p3 = points[Math.min(index + 2, points.length - 1)];

        for (let part = 0; part < 64; part++) {
            const t = part / 64;

            fine.push([spline(p0[0], p1[0], p2[0], p3[0], t), spline(p0[1], p1[1], p2[1], p3[1], t)]);
        }
    }

    fine.push(points[points.length - 1]);

    // Walk the fine line and drop a point every STEP metres.
    const even = [fine[0]];
    let carried = 0;

    for (let index = 1; index < fine.length; index++) {
        let [ax, az] = fine[index - 1];
        const [bx, bz] = fine[index];
        let span = Math.hypot(bx - ax, bz - az);

        while (carried + span >= STEP) {
            const along = (STEP - carried) / span;

            ax += (bx - ax) * along;
            az += (bz - az) * along;
            even.push([ax, az]);

            span = Math.hypot(bx - ax, bz - az);
            carried = 0;
        }

        carried += span;
    }

    return even;
}

function spline(a, b, c, d, t) {
    return 0.5 * (2 * b + (c - a) * t + (2 * a - 5 * b + 4 * c - d) * t * t + (3 * b - a - 3 * c + d) * t * t * t);
}

function round(value) {
    return Math.round(value * 100) / 100;
}

export function seconds(ms) {
    return (ms / 1000).toFixed(1) + ' s';
}
