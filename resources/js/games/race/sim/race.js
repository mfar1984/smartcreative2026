import { createAi } from './ai.js';
import { DT, clamp, createKart, speedOf, stepKart } from './kart.js';
import { createRng } from './rng.js';
import { CARS, CAR_KEYS, DRIVER_KEYS, ITEMS, ITEM_KEYS, PAINTS } from './specs.js';

/*
 | One race, advanced a step at a time.
 |
 | Holds everything the rules care about: where every car is, how many laps it
 | has done, what it is carrying, what is flying through the air and lying on
 | the road, and whether the race is over. The view reads this and draws it; it
 | never decides any of it.
 |
 | The clock is a count of steps, not a reading of the time of day. A phone
 | that drops frames takes longer to show the race and no longer to drive it.
 |
 | Car 0 is always the player. The race ends when the player has done the laps,
 | and the player's time is the result; the computer's cars are what is raced
 | against, and where the player finished among them is told but not scored.
 */

export const STEPS_PER_SECOND = Math.round(1 / DT);

/** How close two cars' middles come before they are touching. */
export const CAR_RADIUS = 1.05;

export const LEVELS = ['easy', 'medium', 'hard'];

const CRATE_REACH = 2.0;
const CRATE_BACK_STEPS = 5 * STEPS_PER_SECOND;

const PAD_HALF_WIDTH = 1.7;
const PAD_HALF_LENGTH = 3.5;
const PAD_STEPS = Math.round(1.2 * STEPS_PER_SECOND);

const NITRO_STEPS = Math.round(2.6 * STEPS_PER_SECOND);
const SHIELD_STEPS = 6 * STEPS_PER_SECOND;

/** How long a car that has been hit is out of its driver's hands. */
export const SPIN_STEPS = Math.round(1.4 * STEPS_PER_SECOND);
export const WOBBLE_STEPS = Math.round(0.6 * STEPS_PER_SECOND);

/** After a spin nothing can spin the same car again for this long. */
const SAFE_STEPS = Math.round(1.5 * STEPS_PER_SECOND);

const ROCKET_SPEED = 64;
const ROCKET_STEPS = Math.round(2.4 * STEPS_PER_SECOND);
const HOMING_SPEED = 46;
const HOMING_STEPS = 8 * STEPS_PER_SECOND;
const HOMING_TURN = 2.6; // radians a second
const SHOT_REACH = 1.5;

const MINE_ARM_STEPS = Math.round(0.5 * STEPS_PER_SECOND);
const MINE_STEPS = 40 * STEPS_PER_SECOND;
const MINE_REACH = 1.7;
const MOST_MINES = 24;

/*
 | A collision is judged by how much speed it takes from a car in one go.
 | Less than a bump and the two only rub. A bump unsettles the car for a
 | moment; a crash spins it.
 */
const BUMP = 3.2;
const CRASH = 8.5;
const BOUNCE = 0.3;

/** The car doing the ramming feels this much of what it would otherwise. */
const RAMMER = 0.45;

const WET_GRIP = 0.5;
const WET_TOP = 0.62;

const AFTER_FINISH = { steer: 0, throttle: 0, brake: 0.5, use: false };
const SPINNING = { steer: 0, throttle: 0, brake: 0.55, use: false };

/**
 | @param circuit  a Circuit
 | @param options  { laps, limitMs, seed, level, opponents, player: { car, driver, paint } }
 */
export function createRace(circuit, options = {}) {
    const laps = options.laps || 3;
    const level = LEVELS.includes(options.level) ? options.level : 'medium';
    const opponents = clamp(Math.round(options.opponents ?? 7), 1, 15);
    const rng = createRng(options.seed || 1);
    const chosen = options.player || {};
    const playerCar = CARS[chosen.car] ? chosen.car : 'kart';
    const playerDriver = DRIVER_KEYS.includes(chosen.driver) ? chosen.driver : 'singa';
    const playerPaint = PAINTS.includes(chosen.paint) ? chosen.paint : 'merah';

    const race = {
        circuit,
        laps,
        level,
        rng,
        status: 'running', // running | finished | timeout
        step: 0,
        finishMs: null,
        limitSteps: Math.round(((options.limitMs || 600000) / 1000) * STEPS_PER_SECOND),
        karts: [],
        crates: circuit.crates.map(([metres, across]) => ({ ...circuit.pointAt(metres, across), metres, across, back: 0 })),
        pads: circuit.pads.map(([metres, across]) => ({ ...circuit.pointAt(metres, across), metres, across })),
        puddles: circuit.puddles.map(([metres, across, halfWidth, halfLength]) => ({ ...circuit.pointAt(metres, across), metres, across, halfWidth, halfLength })),
        shots: [],
        mines: [],
        // What happened in the steps since somebody last looked: for the
        // picture and the sound, never for the rules.
        events: [],
        // When the player crossed the line at the end of each lap, in ms.
        lapTimes: [],
        nextShot: 1,
    };

    // The grid: rows of four, every other car set back, the player last.
    const total = opponents + 1;

    for (let slot = 0; slot < total; slot++) {
        const isPlayer = slot === total - 1;
        const row = Math.floor(slot / 4);
        const column = slot % 4;
        const back = 6 + row * 8 + (column % 2 ? 3 : 0);
        const across = (1.5 - column) * 7;
        const place = circuit.pointAt(-back, across);

        // The computer's cars go through the ten models and the ten drivers
        // in turn, starting somewhere the seed chooses, so a grid is a mix.
        const carKey = isPlayer ? playerCar : CAR_KEYS[(slot * 3 + (options.seed || 0)) % CAR_KEYS.length];
        const driver = isPlayer ? playerDriver : DRIVER_KEYS[(slot * 7 + (options.seed || 0)) % DRIVER_KEYS.length];
        const paint = isPlayer ? playerPaint : PAINTS[(slot * 5 + 1) % PAINTS.length];
        const projected = circuit.project(place.x, place.z, -1);

        const kart = {
            id: isPlayer ? 0 : slot + 1,
            isPlayer,
            carKey,
            driver,
            paint,
            number: isPlayer ? 1 : slot + 2,
            car: createKart(CARS[carKey], place.x, place.z, place.heading),
            distance: projected.distance,
            lateral: projected.lateral,
            index: projected.index,
            // Metres from the start line, counting every lap: negative on the grid.
            travel: -back,
            lap: 0,
            item: null,
            shield: 0,
            nitro: 0,
            spin: 0,
            wobble: 0,
            safe: 0,
            wet: false,
            onPad: false,
            finishMs: null,
            place: slot + 1,
            ai: null,
        };

        if (isPlayer) {
            race.karts.unshift(kart);
        } else {
            race.karts.push(kart);
        }
    }

    for (const kart of race.karts) {
        if (!kart.isPlayer) {
            kart.ai = createAi(race, kart, level);
        }
    }

    rank(race);

    return race;
}

/** Elapsed time of the race so far, in milliseconds. */
export function elapsedMs(race) {
    return race.finishMs !== null ? race.finishMs : Math.round((race.step * 1000) / STEPS_PER_SECOND);
}

/**
 | @param input  the player's: { steer, throttle, brake, use }. `use` is true
 |               for the one step the button went down, not while it is held.
 */
export function stepRace(race, input) {
    // A race the player has finished goes on being stepped, so the cars
    // behind still come home; its clock stopped at the line (elapsedMs).
    if (race.status === 'timeout') {
        return;
    }

    const { circuit, karts } = race;

    race.step++;

    for (const kart of karts) {
        const before = kart.distance;
        let driving = kart.isPlayer ? input : kart.ai(race, kart);

        if (kart.finishMs !== null) {
            driving = AFTER_FINISH;
        } else if (kart.spin > 0) {
            driving = SPINNING;
        }

        if (driving.use && kart.item !== null) {
            useItem(race, kart);
        }

        stepKart(kart.car, driving, {
            grip: (kart.wet ? WET_GRIP : 1) * (kart.wobble > 0 ? 0.55 : 1) * (kart.spin > 0 ? 0.35 : 1),
            top: kart.wet ? WET_TOP : 1,
            boost: kart.nitro > 0,
        });

        kart.nitro = Math.max(0, kart.nitro - 1);
        kart.shield = Math.max(0, kart.shield - 1);
        kart.wobble = Math.max(0, kart.wobble - 1);
        kart.spin = Math.max(0, kart.spin - 1);
        kart.safe = Math.max(0, kart.safe - 1);

        hold(race, kart);

        // How far round it went this step, the short way.
        let gained = kart.distance - before;

        if (gained < -circuit.length / 2) {
            gained += circuit.length;
        } else if (gained > circuit.length / 2) {
            gained -= circuit.length;
        }

        const travelBefore = kart.travel;

        kart.travel += gained;
        cross(race, kart, travelBefore);
    }

    for (let a = 0; a < karts.length; a++) {
        for (let b = a + 1; b < karts.length; b++) {
            collide(race, karts[a], karts[b]);
        }
    }

    for (const kart of karts) {
        if (kart.finishMs === null || kart.isPlayer) {
            onTheRoad(race, kart);
        }
    }

    flyShots(race);
    watchMines(race);
    capSpeeds(race);
    rank(race);

    if (race.status === 'running' && race.step >= race.limitSteps) {
        race.status = 'timeout';
    }
}

/** Keep a car between the barriers, and say where on the road it now is. */
function hold(race, kart) {
    const { circuit } = race;
    const car = kart.car;
    let place = circuit.project(car.x, car.z, kart.index);

    if (Math.abs(place.lateral) > circuit.wall) {
        const road = circuit.pointAt(place.distance);
        // The way to the left of the road, which is the way `lateral` counts.
        const leftX = Math.cos(road.heading);
        const leftZ = -Math.sin(road.heading);
        const side = place.lateral > 0 ? 1 : -1;
        const past = Math.abs(place.lateral) - circuit.wall;

        car.x -= leftX * side * past;
        car.z -= leftZ * side * past;

        const into = (car.vx * leftX + car.vz * leftZ) * side;

        if (into > 0) {
            car.vx -= leftX * side * into * (1 + BOUNCE);
            car.vz -= leftZ * side * into * (1 + BOUNCE);
            car.vx *= 0.93;
            car.vz *= 0.93;

            if (into > 4) {
                race.events.push({ type: 'wall', kart: kart.id, hard: into > 9 });
            }
        }

        place = circuit.project(car.x, car.z, place.index);
    }

    kart.distance = place.distance;
    kart.lateral = place.lateral;
    kart.index = place.index;
}

/** The start line: a lap done, and for the last of them, the finish. */
function cross(race, kart, travelBefore) {
    const { circuit } = race;

    while (kart.finishMs === null && kart.travel >= (kart.lap + 1) * circuit.length) {
        const line = (kart.lap + 1) * circuit.length;
        const gained = kart.travel - travelBefore;
        // The line is crossed somewhere inside a step, not on its edge.
        const through = gained > 0 ? clamp((line - travelBefore) / gained, 0, 1) : 1;
        const moment = Math.round(((race.step - 1 + through) * 1000) / STEPS_PER_SECOND);

        kart.lap++;

        if (kart.isPlayer) {
            race.lapTimes.push(moment);
        }

        if (kart.lap >= race.laps) {
            kart.finishMs = moment;

            if (kart.isPlayer) {
                race.status = 'finished';
                race.finishMs = moment;
            }

            race.events.push({ type: 'finish', kart: kart.id });
        } else {
            race.events.push({ type: 'lap', kart: kart.id, lap: kart.lap + 1, last: kart.lap + 1 === race.laps });
        }
    }
}

/** Two cars that have come together. */
function collide(race, a, b) {
    const dx = b.car.x - a.car.x;
    const dz = b.car.z - a.car.z;
    const gap = Math.hypot(dx, dz);

    if (gap >= CAR_RADIUS * 2 || gap < 1e-6) {
        return;
    }

    const nx = dx / gap;
    const nz = dz / gap;
    const massA = a.car.spec.mass;
    const massB = b.car.spec.mass;
    const overlap = CAR_RADIUS * 2 - gap;

    // Pushed apart, the lighter one further.
    a.car.x -= nx * overlap * (massB / (massA + massB));
    a.car.z -= nz * overlap * (massB / (massA + massB));
    b.car.x += nx * overlap * (massA / (massA + massB));
    b.car.z += nz * overlap * (massA / (massA + massB));

    const alongA = a.car.vx * nx + a.car.vz * nz;
    const alongB = b.car.vx * nx + b.car.vz * nz;
    const closing = alongA - alongB;

    if (closing <= 0) {
        return;
    }

    const impulse = ((1 + BOUNCE) * closing) / (1 / massA + 1 / massB);

    a.car.vx -= (impulse / massA) * nx;
    a.car.vz -= (impulse / massA) * nz;
    b.car.vx += (impulse / massB) * nx;
    b.car.vz += (impulse / massB) * nz;

    // Whichever was travelling harder into the other did the ramming, and
    // comes off better for it. How much better is a matter of weight.
    const aRams = alongA >= -alongB;

    shaken(race, a, (impulse / massA) * (aRams ? RAMMER : 1), b);
    shaken(race, b, (impulse / massB) * (aRams ? 1 : RAMMER), a);
}

/** What losing `lost` metres a second in one go does to a car. */
function shaken(race, kart, lost, by) {
    if (lost < BUMP || kart.safe > 0 || kart.spin > 0) {
        return;
    }

    if (kart.shield > 0) {
        race.events.push({ type: 'bump', kart: kart.id, by: by.id, shielded: true });

        return;
    }

    if (lost >= CRASH) {
        kart.spin = SPIN_STEPS;
        kart.safe = SPIN_STEPS + SAFE_STEPS;
        kart.nitro = 0;
        race.events.push({ type: 'crash', kart: kart.id, by: by.id });

        return;
    }

    kart.wobble = WOBBLE_STEPS;
    race.events.push({ type: 'bump', kart: kart.id, by: by.id });
}

/** Crates, arrows and puddles under one car. */
function onTheRoad(race, kart) {
    const car = kart.car;

    if (kart.item === null && kart.finishMs === null) {
        for (const crate of race.crates) {
            if (crate.back <= race.step && Math.hypot(crate.x - car.x, crate.z - car.z) < CRATE_REACH) {
                crate.back = race.step + CRATE_BACK_STEPS;
                kart.item = race.rng.pick(ITEM_KEYS.map((key) => [key, ITEMS[key].weight]));
                race.events.push({ type: 'pickup', kart: kart.id, item: kart.item });

                break;
            }
        }
    }

    let onPad = false;

    for (const pad of race.pads) {
        const [across, along] = local(pad, car);

        if (Math.abs(across) < PAD_HALF_WIDTH && Math.abs(along) < PAD_HALF_LENGTH) {
            onPad = true;
        }
    }

    if (onPad && !kart.onPad && kart.spin === 0) {
        kart.nitro = Math.max(kart.nitro, PAD_STEPS);
        race.events.push({ type: 'boost', kart: kart.id, pad: true });
    }

    kart.onPad = onPad;

    let wet = false;

    for (const puddle of race.puddles) {
        const [across, along] = local(puddle, car);

        if ((across / puddle.halfWidth) ** 2 + (along / puddle.halfLength) ** 2 < 1) {
            wet = true;
        }
    }

    if (wet && !kart.wet) {
        const speed = speedOf(car);

        if (speed > 12) {
            // Water under one side before the other: the car is tugged
            // sideways, the way it happened to be drifting or, going dead
            // straight, a way that is at least always the same.
            const sideways = car.slip !== 0 ? Math.sign(car.slip) : (kart.id + kart.lap) % 2 ? 1 : -1;
            const kick = Math.min(speed * 0.11, 3.4) * sideways;

            car.vx += Math.cos(car.heading) * kick;
            car.vz -= Math.sin(car.heading) * kick;
            kart.wobble = Math.max(kart.wobble, WOBBLE_STEPS);
        }

        race.events.push({ type: 'splash', kart: kart.id });
    }

    kart.wet = wet;
}

/** A position seen from something lying on the road: [to its left, ahead of it]. */
function local(thing, car) {
    const dx = car.x - thing.x;
    const dz = car.z - thing.z;
    const sin = Math.sin(thing.heading);
    const cos = Math.cos(thing.heading);

    return [dx * cos - dz * sin, dx * sin + dz * cos];
}

function useItem(race, kart) {
    const car = kart.car;
    const item = kart.item;
    const sin = Math.sin(car.heading);
    const cos = Math.cos(car.heading);

    kart.item = null;

    if (item === 'boost') {
        kart.nitro = Math.max(kart.nitro, NITRO_STEPS);
        race.events.push({ type: 'boost', kart: kart.id });
    } else if (item === 'shield') {
        kart.shield = SHIELD_STEPS;
        race.events.push({ type: 'shield', kart: kart.id });
    } else if (item === 'mine') {
        if (race.mines.length >= MOST_MINES) {
            race.mines.shift();
        }

        race.mines.push({ id: race.nextShot++, x: car.x - sin * 2.3, z: car.z - cos * 2.3, owner: kart.id, born: race.step });
        race.events.push({ type: 'mine', kart: kart.id });
    } else {
        const homing = item === 'homing';
        const ahead = homing ? targetOf(race, kart) : null;

        race.shots.push({
            id: race.nextShot++,
            kind: item,
            owner: kart.id,
            target: ahead ? ahead.id : null,
            x: car.x + sin * 1.9,
            z: car.z + cos * 1.9,
            heading: car.heading,
            speed: Math.max(homing ? HOMING_SPEED : ROCKET_SPEED, speedOf(car) + 14),
            index: kart.index,
            left: homing ? HOMING_STEPS : ROCKET_STEPS,
        });
        race.events.push({ type: 'fire', kart: kart.id, item });
    }
}

/** The car a homing missile goes for: the one just ahead in the race. */
function targetOf(race, kart) {
    let best = null;

    for (const other of race.karts) {
        if (other !== kart && other.finishMs === null && other.travel > kart.travel && (best === null || other.travel < best.travel)) {
            best = other;
        }
    }

    return best;
}

function flyShots(race) {
    const { circuit } = race;

    race.shots = race.shots.filter((shot) => {
        shot.left--;

        if (shot.left <= 0) {
            return false;
        }

        if (shot.kind === 'homing' && shot.target !== null) {
            const target = race.karts.find((kart) => kart.id === shot.target);

            if (target && target.finishMs === null) {
                const here = circuit.project(shot.x, shot.z, shot.index);
                let gap = target.distance - here.distance;

                if (gap < 0) {
                    gap += circuit.length;
                }

                // Far behind, it follows the road towards the car; close, it goes straight at it.
                const aim = gap > 30 && gap < circuit.length / 2
                    ? circuit.pointAt(here.distance + 16, here.lateral + clamp(target.lateral - here.lateral, -6, 6))
                    : target.car;
                const wanted = Math.atan2(aim.x - shot.x, aim.z - shot.z);
                let turn = wanted - shot.heading;

                while (turn > Math.PI) {
                    turn -= Math.PI * 2;
                }

                while (turn < -Math.PI) {
                    turn += Math.PI * 2;
                }

                shot.heading += clamp(turn, -HOMING_TURN * DT, HOMING_TURN * DT);
            }
        }

        shot.x += Math.sin(shot.heading) * shot.speed * DT;
        shot.z += Math.cos(shot.heading) * shot.speed * DT;

        const place = circuit.project(shot.x, shot.z, shot.index);

        shot.index = place.index;

        if (Math.abs(place.lateral) > circuit.wall + 0.6) {
            race.events.push({ type: 'burst', x: shot.x, z: shot.z });

            return false;
        }

        for (const kart of race.karts) {
            if (kart.id !== shot.owner && Math.hypot(kart.car.x - shot.x, kart.car.z - shot.z) < SHOT_REACH) {
                strike(race, kart, shot.owner, shot.kind);
                race.events.push({ type: 'burst', x: shot.x, z: shot.z });

                return false;
            }
        }

        return true;
    });
}

function watchMines(race) {
    race.mines = race.mines.filter((mine) => {
        const age = race.step - mine.born;

        if (age > MINE_STEPS) {
            return false;
        }

        if (age < MINE_ARM_STEPS) {
            return true;
        }

        for (const kart of race.karts) {
            if (Math.hypot(kart.car.x - mine.x, kart.car.z - mine.z) < MINE_REACH) {
                strike(race, kart, mine.owner, 'mine');
                race.events.push({ type: 'burst', x: mine.x, z: mine.z });

                return false;
            }
        }

        return true;
    });
}

/** A weapon has reached a car. */
function strike(race, kart, by, weapon) {
    if (kart.shield > 0) {
        kart.shield = 0;
        race.events.push({ type: 'blocked', kart: kart.id, by, weapon });

        return;
    }

    if (kart.safe > 0) {
        return;
    }

    kart.spin = SPIN_STEPS;
    kart.safe = SPIN_STEPS + SAFE_STEPS;
    kart.nitro = 0;
    kart.car.vx *= 0.45;
    kart.car.vz *= 0.45;
    race.events.push({ type: 'hit', kart: kart.id, by, weapon });
}

/** Whatever has happened to a car, it is never moving faster than the circuit allows. */
function capSpeeds(race) {
    const most = race.circuit.fastest - 1;

    for (const { car } of race.karts) {
        const speed = Math.hypot(car.vx, car.vz);

        if (speed > most) {
            car.vx *= most / speed;
            car.vz *= most / speed;
        }
    }
}

/** Who is where: finished cars in the order they finished, then by how far round. */
function rank(race) {
    const order = [...race.karts].sort((a, b) => {
        if (a.finishMs !== null || b.finishMs !== null) {
            return (a.finishMs ?? Infinity) - (b.finishMs ?? Infinity);
        }

        // Level on the grid, the player is the one behind.
        return b.travel - a.travel || Number(a.isPlayer) - Number(b.isPlayer);
    });

    order.forEach((kart, index) => {
        kart.place = index + 1;
    });
}
