import { G, LATERAL, TOP_SPEED, clamp, forwardSpeedOf, wrapAngle } from './car.js';

/*
 | A driver that is not a person.
 |
 | It exists for two jobs. The stage builder sends it down every new stage to
 | find out how long a tidy run takes, which becomes the par time. And the tests
 | use it to prove a stage can be finished at all, so a stage with a bend the car
 | cannot take is caught before anybody is asked to race on it.
 |
 | It is deliberately plain: aim at a point further down the road, and slow down
 | in time for the corners. It does not cut bends and it does not slide. A person
 | who does both will beat it, and that is the point of a par time.
 */

/** How much of the grip the driver is willing to use. */
const CAUTION = 0.8;

const BRAKING = 9; // m/s² the driver plans to brake at, on grip 1.0

/**
 | The fastest safe speed at every point of a stage.
 |
 | First the speed each bend allows on its own, then a pass backwards so that
 | every fast stretch ends slowly enough for the bend after it.
 */
export function speedProfile(stage, grip, caution = CAUTION) {
    const curvature = stage.curvatures();
    const profile = new Float32Array(curvature.length);
    const hold = grip * G * LATERAL * caution;

    for (let index = 0; index < profile.length; index++) {
        const bend = Math.abs(curvature[index]);

        profile[index] = bend < 1e-5 ? TOP_SPEED : Math.min(TOP_SPEED, Math.sqrt(hold / bend));
    }

    const braking = BRAKING * grip * caution;

    for (let index = profile.length - 2; index >= 0; index--) {
        const reachable = Math.sqrt(profile[index + 1] ** 2 + 2 * braking * stage.step);

        profile[index] = Math.min(profile[index], reachable);
    }

    return profile;
}

/**
 | @returns a function taking a run and giving the input for its next step
 */
export function createDriver(stage, grip, caution = CAUTION) {
    const profile = speedProfile(stage, grip, caution);

    return function drive(run) {
        const car = run.car;
        const speed = Math.max(forwardSpeedOf(car), 0);

        // Look further ahead the faster the car is going.
        const aim = stage.pointAt(run.distance + 7 + speed * 0.45);
        const wanted = Math.atan2(aim.x - car.x, aim.z - car.z);
        const steer = clamp(wrapAngle(wanted - car.heading) * 2.2, -1, 1);

        const ahead = Math.round((run.distance + speed * 0.25) / stage.step);
        const target = profile[clamp(ahead, 0, profile.length - 1)];

        let throttle = 0;
        let brake = 0;

        if (speed > target + 0.6) {
            brake = clamp((speed - target) / 4, 0.15, 1);
        } else if (speed < target - 0.3) {
            throttle = 1;
        } else {
            throttle = 0.35;
        }

        return { steer, throttle, brake, handbrake: false };
    };
}
