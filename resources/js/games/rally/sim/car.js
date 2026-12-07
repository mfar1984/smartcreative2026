/*
 | The driving model.
 |
 | Arcade, not simulation: one rigid body, no suspension, no gears. It is a
 | bicycle model for turning, a grip circle split into "along" and "across", and
 | a handbrake that lets go of the rear. That is enough for a car that slides
 | when it is asked for more than the road gives and recovers when it is not.
 |
 | Nothing in this file may touch the browser, the clock or Math.random. The same
 | inputs must give the same run on every device, because a result is checked
 | against the run that produced it. Time only ever enters as `dt`.
 |
 | Heading is measured so that forward is (sin h, cos h): zero points along +z
 | and a positive change turns the car to its right.
 */

/** One step of the model, in seconds. The game always steps by exactly this. */
export const DT = 1 / 60;

/**
 | The fastest the car can travel, in metres a second. 180 km/h.
 |
 | Shared with the server through stages.json: the quickest time a stage can be
 | driven in is its length divided by this, and anything faster is refused.
 */
export const TOP_SPEED = 50;

export const G = 9.81;

const ENGINE = 8.5; // m/s² from rest, falling away towards top speed
const BRAKE = 13; // m/s² on grip 1.0
const REVERSE = 4;
const REVERSE_TOP = 8;
const ROLLING = 0.3;
const AERO = 0.0004;

/** Cornering grip, as a multiple of g, on grip 1.0. */
export const LATERAL = 1.2;

const WHEELBASE = 2.6;
const LOCK_LOW = 0.6; // steering angle at walking pace, radians
const LOCK_HIGH = 0.14; // and at top speed
const STEER_RATE = 3.4; // how fast the wheel is wound on, per second
const STEER_RETURN = 6; // and how fast it comes back

/**
 | How far past the grip limit full steering asks the car to turn.
 |
 | Above 1 so that holding full lock at speed produces a slide instead of a
 | perfect arc; not far above it, or the same input produces a spin.
 */
const YAW_OVERDRIVE = 1.5;

/** How strongly a sliding car swings its nose back towards where it is going. */
const ALIGN = 1.4;

const HANDBRAKE_GRIP = 0.45;
const HANDBRAKE_YAW = 1.5;
const HANDBRAKE_DRAG = 4;

/** Speed scrubbed off by travelling sideways, per m/s of slide. */
const SLIDE_DRAG = 0.35;

export function createCar(x = 0, z = 0, heading = 0) {
    return { x, z, heading, vx: 0, vz: 0, steer: 0, slip: 0 };
}

export function speedOf(car) {
    return Math.hypot(car.vx, car.vz);
}

/** Speed along the way the car is pointing. Negative in reverse. */
export function forwardSpeedOf(car) {
    return car.vx * Math.sin(car.heading) + car.vz * Math.cos(car.heading);
}

/**
 | Advance the car by one step.
 |
 | @param car    mutated in place
 | @param input  { steer: -1..1, throttle: 0..1, brake: 0..1, handbrake: bool }
 | @param grip   what the tyres have to work with, from surface.js
 */
export function stepCar(car, input, grip, dt = DT) {
    const steerTarget = clamp(input.steer || 0, -1, 1);
    const throttle = clamp(input.throttle || 0, 0, 1);
    const brake = clamp(input.brake || 0, 0, 1);
    const handbrake = Boolean(input.handbrake);

    // The wheel is wound on, not snapped, so a tapped key and a held key differ.
    const unwinding = Math.abs(steerTarget) < Math.abs(car.steer) || steerTarget * car.steer < 0;
    car.steer = approach(car.steer, steerTarget, (unwinding ? STEER_RETURN : STEER_RATE) * dt);

    let sin = Math.sin(car.heading);
    let cos = Math.cos(car.heading);
    let forward = car.vx * sin + car.vz * cos;
    let lateral = car.vx * cos - car.vz * sin;

    /*
     | Turning. The bicycle model says how fast the car would rotate if the tyres
     | held; the cap says how fast they can actually be asked to.
     */
    const lateralLimit = grip * G * LATERAL;
    const speedFraction = clamp(Math.abs(forward) / TOP_SPEED, 0, 1);
    const lock = LOCK_LOW + (LOCK_HIGH - LOCK_LOW) * Math.sqrt(speedFraction);

    let yaw = (forward * Math.tan(car.steer * lock)) / WHEELBASE;
    const yawLimit = (YAW_OVERDRIVE * lateralLimit) / Math.max(Math.abs(forward), 4);
    yaw = clamp(yaw, -yawLimit, yawLimit);

    if (handbrake) {
        yaw *= HANDBRAKE_YAW;
    }

    // A car travelling sideways turns into its own slide.
    yaw += (ALIGN * lateral) / (Math.abs(forward) + 5);

    car.heading = wrapAngle(car.heading + yaw * dt);

    // The body has turned and the velocity has not, so read it again in the new frame.
    sin = Math.sin(car.heading);
    cos = Math.cos(car.heading);
    forward = car.vx * sin + car.vz * cos;
    lateral = car.vx * cos - car.vz * sin;

    /*
     | Along the car. Engine and brake are both capped by what the tyres can put
     | down, which is the whole of the difference between tarmac and snow on a
     | straight.
     */
    const traction = grip * G;
    let acceleration = 0;

    if (throttle > 0 && forward >= -0.5) {
        acceleration += Math.min(throttle * ENGINE * Math.max(0, 1 - forward / TOP_SPEED), traction * 0.9);
    }

    if (brake > 0) {
        if (forward > 0.5) {
            acceleration -= Math.min(brake * BRAKE, traction * 1.35);
        } else if (throttle === 0 && forward > -REVERSE_TOP) {
            // Brake held at a standstill backs the car up, so nobody is left
            // stuck nose-first against a bank.
            acceleration -= brake * REVERSE;
        }
    }

    if (handbrake && forward > 0) {
        acceleration -= HANDBRAKE_DRAG * grip;
    }

    const resistance = ROLLING + AERO * forward * forward + SLIDE_DRAG * Math.min(Math.abs(lateral), 12);

    forward += acceleration * dt;
    forward = approach(forward, 0, resistance * dt);

    // Across the car. The tyres pull the slide back in, as hard as they can and no harder.
    const hold = lateralLimit * (handbrake ? HANDBRAKE_GRIP : 1) * dt;
    lateral = approach(lateral, 0, hold);

    car.vx = forward * sin + lateral * cos;
    car.vz = forward * cos - lateral * sin;

    const speed = Math.hypot(car.vx, car.vz);

    if (speed > TOP_SPEED) {
        car.vx *= TOP_SPEED / speed;
        car.vz *= TOP_SPEED / speed;
    }

    car.x += car.vx * dt;
    car.z += car.vz * dt;
    car.slip = lateral;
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
