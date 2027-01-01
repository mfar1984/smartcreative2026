/*
 | How one car drives.
 |
 | Arcade, not simulation: one rigid body, a bicycle model for turning and a
 | grip limit across the car, so it slides when asked for more than the road
 | gives. The same model drives the player and the computer's cars.
 |
 | Nothing in this file may touch the browser, the clock or Math.random. Time
 | only ever enters as `dt`.
 */

/** One step of the model, in seconds. The game always steps by exactly this. */
export const DT = 1 / 60;

export const G = 9.81;

/** Cornering grip, as a multiple of g, for a car whose own grip is 1.0. */
export const LATERAL = 0.95;

/** How much faster than flat out a car goes on nitro. */
export const BOOST_TOP = 1.32;

const BOOST_ENGINE = 2.2;
const BRAKE = 14;
const REVERSE = 5;
const REVERSE_TOP = 7;
const ROLLING = 0.4;
const AERO = 0.0011;
const WHEELBASE = 1.25;
const LOCK_LOW = 0.5;
const LOCK_HIGH = 0.085;
const STEER_RATE = 4.2;
const STEER_RETURN = 7;
const YAW_OVERDRIVE = 1.35;
const ALIGN = 1.6;
const SLIDE_DRAG = 0.4;

/**
 | @param spec  one of CARS (specs.js)
 */
export function createKart(spec, x = 0, z = 0, heading = 0) {
    return { spec, x, z, heading, vx: 0, vz: 0, steer: 0, slip: 0 };
}

export function speedOf(kart) {
    return Math.hypot(kart.vx, kart.vz);
}

/** Speed along the way the car is pointing. Negative in reverse. */
export function forwardSpeedOf(kart) {
    return kart.vx * Math.sin(kart.heading) + kart.vz * Math.cos(kart.heading);
}

/**
 | Advance a car by one step.
 |
 | @param kart   mutated in place
 | @param input  { steer: -1..1 (positive turns LEFT, the way across the road is
 |                 counted), throttle: 0..1, brake: 0..1 }
 | @param road   { grip: what the surface under it gives, 1 on dry road,
 |                 top: how much of its top speed it may use, 1 normally,
 |                 boost: true while nitro is burning }
 */
export function stepKart(kart, input, road, dt = DT) {
    const spec = kart.spec;
    const steerTarget = clamp(input.steer || 0, -1, 1);
    const throttle = clamp(input.throttle || 0, 0, 1);
    const brake = clamp(input.brake || 0, 0, 1);
    const grip = road.grip * spec.grip;
    const top = spec.top * road.top * (road.boost ? BOOST_TOP : 1);

    // The wheel is wound on, not snapped, so a tapped key and a held key differ.
    const unwinding = Math.abs(steerTarget) < Math.abs(kart.steer) || steerTarget * kart.steer < 0;

    kart.steer = approach(kart.steer, steerTarget, (unwinding ? STEER_RETURN : STEER_RATE) * dt);

    let sin = Math.sin(kart.heading);
    let cos = Math.cos(kart.heading);
    let forward = kart.vx * sin + kart.vz * cos;
    let lateral = kart.vx * cos - kart.vz * sin;

    // Turning: how fast the car would rotate if the tyres held, capped by how
    // fast they can be asked to.
    const lateralLimit = grip * G * LATERAL;
    const fraction = clamp(Math.abs(forward) / spec.top, 0, 1);
    const lock = LOCK_LOW + (LOCK_HIGH - LOCK_LOW) * Math.sqrt(fraction);

    let yaw = (forward * Math.tan(kart.steer * lock)) / WHEELBASE;
    const yawLimit = (YAW_OVERDRIVE * lateralLimit) / Math.max(Math.abs(forward), 4);

    yaw = clamp(yaw, -yawLimit, yawLimit);

    // A car travelling sideways turns into its own slide.
    yaw += (ALIGN * lateral) / (Math.abs(forward) + 5);
    kart.heading = wrapAngle(kart.heading + yaw * dt);

    sin = Math.sin(kart.heading);
    cos = Math.cos(kart.heading);
    forward = kart.vx * sin + kart.vz * cos;
    lateral = kart.vx * cos - kart.vz * sin;

    // Along the car.
    const traction = road.grip * G * 1.1;
    let acceleration = 0;

    if (throttle > 0 && forward >= -0.5) {
        const engine = spec.engine * (road.boost ? BOOST_ENGINE : 1);

        acceleration += Math.min(throttle * engine * Math.max(0, 1 - forward / top), traction * (road.boost ? 2 : 1));
    }

    if (brake > 0) {
        if (forward > 0.5) {
            acceleration -= Math.min(brake * BRAKE, traction * 1.4);
        } else if (throttle === 0 && forward > -REVERSE_TOP) {
            // Brake held at a standstill backs the car up, so nobody is left
            // stuck nose-first against the barrier.
            acceleration -= brake * REVERSE;
        }
    }

    // Over what the road lets it do (a puddle, the end of a burst of nitro),
    // the car is pulled back down and not snapped.
    const over = forward > top ? (forward - top) * 1.8 : 0;
    const resistance = ROLLING + AERO * forward * forward + SLIDE_DRAG * Math.min(Math.abs(lateral), 10) + over;

    forward += acceleration * dt;
    forward = approach(forward, 0, resistance * dt);
    lateral = approach(lateral, 0, lateralLimit * dt);

    kart.vx = forward * sin + lateral * cos;
    kart.vz = forward * cos - lateral * sin;
    kart.x += kart.vx * dt;
    kart.z += kart.vz * dt;
    kart.slip = lateral;
}

export function clamp(value, low, high) {
    return value < low ? low : value > high ? high : value;
}

/** Move a value towards a target by at most `step`, never past it. */
export function approach(value, target, step) {
    if (value < target) {
        return Math.min(value + step, target);
    }

    return Math.max(value - step, target);
}

/** Bring an angle back into -PI..PI. */
export function wrapAngle(angle) {
    while (angle > Math.PI) {
        angle -= Math.PI * 2;
    }

    while (angle < -Math.PI) {
        angle += Math.PI * 2;
    }

    return angle;
}
