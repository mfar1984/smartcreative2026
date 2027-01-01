import { BOOST_TOP, G, LATERAL, clamp, forwardSpeedOf, wrapAngle } from './kart.js';

/*
 | The computer's drivers.
 |
 | Each one keeps to a line of its own across the road, cuts to the inside of
 | a bend, slows in time for it, moves over for a car, a puddle or a mine in
 | its way, goes for a crate when it has nothing to fire, and uses what it
 | picks up with a little sense and no more. They are there to be raced and
 | fought, not to be unbeatable.
 |
 | The three levels change how much of the car's speed and of the road's grip
 | a driver is willing to use, and how quick it is with a weapon.
 */

const LEVELS = {
    easy: { pace: 0.85, nerve: 0.7, trigger: 2.6 },
    medium: { pace: 0.91, nerve: 0.8, trigger: 1.5 },
    hard: { pace: 0.96, nerve: 0.9, trigger: 0.7 },
};

const BRAKING = 10;

/**
 | @returns a function taking the race and the car and giving its input for the next step
 */
export function createAi(race, kart, level) {
    const { circuit, rng } = race;
    const tuned = LEVELS[level] || LEVELS.medium;
    const curvature = circuit.curvatures();
    const pace = tuned.pace + (rng.next() - 0.5) * 0.05;
    const own = (rng.next() - 0.5) * 24; // the line this driver likes
    const trigger = tuned.trigger * (0.7 + rng.next() * 0.6);

    let lane = kart.lateral;
    let held = 0; // steps it has been carrying its item
    let stuck = 0;
    let backing = 0;

    const bendAt = (distance) => curvature[Math.floor(circuit.wrap(distance) / circuit.step) % circuit.count];

    return function drive(current, me) {
        const car = me.car;
        const speed = Math.max(forwardSpeedOf(car), 0);

        /* ---- Where across the road to be ---- */
        const bend = bendAt(me.distance + 25 + speed);
        // A bend to the left is taken on the left, which is the positive side.
        let wanted = own * 0.55 + Math.sign(bend) * Math.min(Math.abs(bend) * 900, 12);

        if (me.item === null) {
            // A row of crates coming up: take the nearest one still there.
            for (const crate of current.crates) {
                const ahead = circuit.wrap(crate.metres - me.distance);

                if (ahead < 55 && ahead > 4 && crate.back <= current.step + 30 && Math.abs(crate.across - lane) < 3) {
                    wanted = crate.across;

                    break;
                }
            }
        }

        // Something in the way: go round it on whichever side is nearer.
        const dodge = (metres, across, reach, width) => {
            const ahead = circuit.wrap(metres - me.distance);

            if (ahead < reach && ahead > 0.5 && Math.abs(across - wanted) < width) {
                wanted = across + (wanted >= across ? width : -width);
            }
        };

        for (const puddle of current.puddles) {
            dodge(puddle.metres, puddle.across, 38, puddle.halfWidth + 1.4);
        }

        for (const mine of current.mines) {
            const spot = circuit.project(mine.x, mine.z, me.index);

            dodge(spot.distance, spot.lateral, 34, 2.8);
        }

        for (const other of current.karts) {
            if (other !== me) {
                dodge(other.distance, other.lateral, 6 + speed * 0.5, 2.6);
            }
        }

        wanted = clamp(wanted, -circuit.half + 2.5, circuit.half - 2.5);
        lane += clamp(wanted - lane, -0.11, 0.11);

        /* ---- Steering ---- */
        const aim = circuit.pointAt(me.distance + 7 + speed * 0.45, lane);
        const turn = wrapAngle(Math.atan2(aim.x - car.x, aim.z - car.z) - car.heading);
        let steer = clamp(turn * 2.4, -1, 1);

        /* ---- How fast ---- */
        const hold = G * LATERAL * car.spec.grip * tuned.nerve;
        let target = car.spec.top * pace * (me.nitro > 0 ? BOOST_TOP : 1);

        for (let ahead = 0; ahead <= 70; ahead += 7) {
            const here = bendAt(me.distance + ahead);
            // Further from the inside of a bend, the bend is gentler.
            const felt = Math.abs(here / (1 - here * lane));

            if (felt > 1e-4) {
                target = Math.min(target, Math.sqrt(hold / felt + 2 * BRAKING * tuned.nerve * ahead));
            }
        }

        let throttle = 0;
        let brake = 0;

        if (speed > target + 1) {
            brake = clamp((speed - target) / 5, 0.2, 1);
        } else if (speed < target - 0.4) {
            throttle = 1;
        } else {
            throttle = 0.4;
        }

        /* ---- Nose against the barrier: back off it ---- */
        if (backing > 0) {
            backing--;

            return { steer: -steer, throttle: 0, brake: 1, use: false };
        }

        stuck = speed < 1.5 && me.spin === 0 && current.step > 180 ? stuck + 1 : 0;

        if (stuck > 70) {
            stuck = 0;
            backing = 50;
        }

        /* ---- What it is carrying ---- */
        let use = false;

        if (me.item === null) {
            held = 0;
        } else {
            held++;

            const ready = held > trigger * 60;

            if (me.item === 'boost') {
                use = ready && Math.abs(bendAt(me.distance + 40)) < 0.004 && speed > 12;
            } else if (me.item === 'shield') {
                use = held > 6 * 60 || current.shots.some((shot) => shot.owner !== me.id && Math.hypot(shot.x - car.x, shot.z - car.z) < 26);
            } else if (me.item === 'mine') {
                use = ready && (held > 7 * 60 || current.karts.some((other) => other !== me && behind(circuit, me, other) < 14));
            } else if (me.item === 'homing') {
                use = ready && me.place > 1;
            } else {
                // A rocket flies straight: only with somebody in front of the nose.
                use = ready && (held > 9 * 60 || current.karts.some((other) => other !== me && inSights(car, other.car)));
            }
        }

        return { steer, throttle, brake, use };
    };
}

/** How far behind `me` another car is along the road; a big number when it is not behind. */
function behind(circuit, me, other) {
    const gap = circuit.wrap(me.distance - other.distance);

    return gap < circuit.length / 2 && Math.abs(me.lateral - other.lateral) < 3 ? gap : Infinity;
}

function inSights(car, other) {
    const dx = other.x - car.x;
    const dz = other.z - car.z;
    const range = Math.hypot(dx, dz);

    return range > 4 && range < 70 && Math.abs(wrapAngle(Math.atan2(dx, dz) - car.heading)) < 0.035 + 1.2 / range;
}
