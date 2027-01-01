import * as THREE from 'three';
import * as geo from './geo.js';
import { M } from './materials.js';
import { KART_TYPES, DRIVERS, K, loft, rbox, limb, tube, ball, wheel, wheels, roundel, steering, driver, headIn, contact, both } from './kart.js';

const Z = new THREE.Vector3(0, 0, 1);

function lamp(x, y, z, r = 0.07) {
    const g = new THREE.Group();
    const glass = new THREE.Mesh(geo.circle(r * 0.82, 32), K.lens);

    glass.rotation.y = Math.PI / 2;
    glass.position.x = r * 0.86;
    g.add(ball(r * 1.2, r, r, K.chrome, [0, 0, 0]), glass);
    g.position.set(x, y, z);

    return g;
}

function cross(x, y, length, radius, material) {
    const bar = new THREE.Mesh(geo.cylinder(radius, radius, length, 20), material);

    bar.rotation.x = Math.PI / 2;
    bar.position.set(x, y, 0);

    return bar;
}

/** A number plate lying on top of the body, read from behind. */
function plateOnTop(kart, number, radius, x, y, slope = 0) {
    const plate = roundel(number, radius);

    plate.rotation.set(-Math.PI / 2, 0, -Math.PI / 2);
    plate.rotateOnWorldAxis(Z, slope);
    plate.position.set(x, y, 0);
    kart.add(plate);
}

function plateOnSides(kart, number, radius, x, y, z) {
    both(kart, (s) => {
        const plate = roundel(number, radius);

        if (s < 0) plate.rotation.y = Math.PI;
        plate.position.set(x, y, s * z);

        return plate;
    });
}

function group(...parts) {
    const g = new THREE.Group();

    g.add(...parts);

    return g;
}

function arches(kart, axles, paint, z, flare = true) {
    for (const { x, R } of axles) both(kart, (s) => {
        const dark = new THREE.Mesh(geo.cylinder(R + 0.035, R + 0.035, 0.02, 48), K.hole);

        dark.rotation.x = Math.PI / 2;
        dark.position.set(x, R, s * z);

        if (!flare) return dark;

        const rim = new THREE.Mesh(geo.torus(R + 0.05, 0.034, 14, 40, Math.PI), paint);

        rim.position.set(x, R, s * (z + 0.014));
        rim.scale.z = 1.5;

        return group(dark, rim);
    });
}

/* ---- 4. Hot rod: the engine out in front, huge rear tyres ---- */
function hotrod(kart, paint, number, animal) {
    wheels(kart, [{ x: 0.8, R: 0.18, W: 0.15, z: 0.56 }, { x: -0.58, R: 0.3, W: 0.34, z: 0.66 }], M.alloy);
    kart.add(loft([
        { x: -0.98, w: 0.05, y0: 0.34, y1: 0.44 }, { x: -0.9, w: 0.3, y0: 0.26, y1: 0.6 }, { x: -0.4, w: 0.36, y0: 0.22, y1: 0.62 }, { x: 0.1, w: 0.34, y0: 0.22, y1: 0.56 },
        { x: 0.3, w: 0.3, y0: 0.24, y1: 0.5 }, { x: 0.36, w: 0.05, y0: 0.3, y1: 0.4 },
    ], paint, 3.4));
    kart.add(ball(0.3, 0.05, 0.27, K.hole, [-0.3, 0.61, 0]));
    both(kart, (s) => limb([-0.5, 0.24, s * 0.2], [0.95, 0.2, s * 0.2], 0.03, K.frame));
    kart.add(rbox(0.42, 0.26, 0.3, 0.03, K.engine, [0.58, 0.4, 0]), rbox(0.26, 0.1, 0.2, 0.03, K.chrome, [0.58, 0.58, 0]), rbox(0.2, 0.09, 0.16, 0.03, K.chrome, [0.6, 0.67, 0]));
    both(kart, (s) => {
        const pipes = new THREE.Group();

        for (let i = 0; i < 4; i++) pipes.add(tube([[0.42 + i * 0.1, 0.45, s * 0.15], [0.42 + i * 0.1, 0.38, s * 0.26], [0.3 + i * 0.1, 0.3, s * 0.31]], 0.022, K.chrome));

        return pipes;
    });
    kart.add(rbox(0.07, 0.34, 0.34, 0.03, paint, [0.86, 0.4, 0]), rbox(0.02, 0.26, 0.26, 0.01, K.chrome, [0.9, 0.4, 0]), cross(0.8, 0.18, 1.0, 0.022, K.frame), cross(-0.58, 0.3, 1.0, 0.035, K.chrome));
    both(kart, (s) => lamp(0.84, 0.5, s * 0.27, 0.06));
    kart.add(cross(-0.99, 0.38, 0.5, 0.09, K.chrome));
    both(kart, (s) => ball(0.03, 0.045, 0.045, K.red, [-0.93, 0.52, s * 0.22]));

    const screen = rbox(0.016, 0.16, 0.5, 0.007, K.clear, [0.12, 0.66, 0]);

    screen.rotation.z = 0.35;
    kart.add(screen);
    plateOnSides(kart, number, 0.1, -0.58, 0.44, 0.362);
    steering(kart, [0.2, 0.5, 0], [-0.02, 0.74, 0]);
    driver(kart, paint, -0.35, 0.34, [-0.02, 0.74], false, animal);
    contact(kart, 3.0, 2.2);
}

/* ---- 5. Formula: a slim single-seater with wings ---- */
function formula(kart, paint, number, animal) {
    const axles = [{ x: 0.74, R: 0.22, W: 0.22, z: 0.66 }, { x: -0.62, R: 0.24, W: 0.3, z: 0.67 }];

    wheels(kart, axles, M.alloyDark);
    kart.add(loft([
        { x: -0.95, w: 0.04, y0: 0.2, y1: 0.26 }, { x: -0.88, w: 0.16, y0: 0.14, y1: 0.4 }, { x: -0.5, w: 0.26, y0: 0.1, y1: 0.48 }, { x: 0, w: 0.28, y0: 0.1, y1: 0.44 },
        { x: 0.5, w: 0.16, y0: 0.12, y1: 0.32 }, { x: 1.0, w: 0.09, y0: 0.14, y1: 0.24 }, { x: 1.2, w: 0.05, y0: 0.15, y1: 0.2 }, { x: 1.24, w: 0.02, y0: 0.16, y1: 0.19 },
    ], paint, 2.8));
    kart.add(ball(0.24, 0.04, 0.19, K.hole, [-0.1, 0.45, 0]));
    kart.add(loft([{ x: -0.75, w: 0.03, y0: 0.5, y1: 0.54 }, { x: -0.68, w: 0.1, y0: 0.42, y1: 0.7 }, { x: -0.45, w: 0.11, y0: 0.42, y1: 0.78 }, { x: -0.38, w: 0.03, y0: 0.5, y1: 0.7 }], paint, 2.6));
    both(kart, (s) => {
        const pod = loft([
            { x: -0.55, w: 0.03, y0: 0.16, y1: 0.2 }, { x: -0.5, w: 0.13, y0: 0.1, y1: 0.34 }, { x: 0.1, w: 0.13, y0: 0.1, y1: 0.32 }, { x: 0.32, w: 0.08, y0: 0.12, y1: 0.26 }, { x: 0.36, w: 0.02, y0: 0.16, y1: 0.2 },
        ], paint, 3.4);

        pod.position.z = s * 0.38;

        return pod;
    });
    kart.add(rbox(0.22, 0.025, 1.3, 0.01, paint, [1.12, 0.09, 0]), rbox(0.26, 0.025, 0.96, 0.01, paint, [-0.92, 0.78, 0]), rbox(0.2, 0.02, 0.96, 0.008, M.carbon, [-0.92, 0.6, 0]));
    both(kart, (s) => group(rbox(0.26, 0.14, 0.02, 0.008, M.carbon, [1.12, 0.14, s * 0.66]), rbox(0.3, 0.34, 0.02, 0.008, paint, [-0.92, 0.66, s * 0.49]), limb([-0.88, 0.4, s * 0.1], [-0.92, 0.6, s * 0.1], 0.018, K.frame)));

    for (const { x, R, z, W } of axles) both(kart, (s) => group(limb([x - 0.12, 0.3, s * 0.14], [x, R, s * (z - W / 2)], 0.014, K.frame), limb([x + 0.12, 0.3, s * 0.14], [x, R, s * (z - W / 2)], 0.014, K.frame)));

    kart.add(tube([[-0.8, 0.3, 0], [-0.98, 0.3, 0], [-1.06, 0.32, 0]], 0.045, K.chrome));
    plateOnTop(kart, number, 0.07, 0.62, 0.31, -0.14);
    steering(kart, [0.2, 0.4, 0], [0.06, 0.52, 0], 0.1);
    driver(kart, paint, -0.22, 0.2, [0.06, 0.52, 0.1], false, animal);
    contact(kart, 3.1, 2.2);
}

/* ---- 6. Monster pickup: tall on very big tyres ---- */
function pikap(kart, paint, number, animal) {
    const axles = [{ x: 0.68, R: 0.34, W: 0.34, z: 0.7 }, { x: -0.68, R: 0.34, W: 0.34, z: 0.7 }];

    wheels(kart, axles, M.alloyDark);
    kart.add(loft([
        { x: -1.04, w: 0.1, y0: 0.6, y1: 0.74 }, { x: -0.99, w: 0.5, y0: 0.5, y1: 0.9 }, { x: -0.3, w: 0.54, y0: 0.48, y1: 0.92 }, { x: 0.5, w: 0.54, y0: 0.48, y1: 0.9 },
        { x: 0.95, w: 0.5, y0: 0.5, y1: 0.84 }, { x: 1.03, w: 0.1, y0: 0.58, y1: 0.74 },
    ], paint, 5));
    headIn(kart, paint, animal, [0.14, 1.08, 0], 0.76);
    kart.add(loft([{ x: -0.22, w: 0.05, y0: 0.88, y1: 0.96 }, { x: -0.16, w: 0.46, y0: 0.88, y1: 1.26 }, { x: 0.2, w: 0.47, y0: 0.88, y1: 1.28 }, { x: 0.48, w: 0.44, y0: 0.88, y1: 1.08 }, { x: 0.56, w: 0.05, y0: 0.88, y1: 0.94 }], K.tint, 4));
    kart.add(loft([{ x: -0.2, w: 0.05, y0: 1.2, y1: 1.24 }, { x: -0.14, w: 0.42, y0: 1.14, y1: 1.285 }, { x: 0.16, w: 0.43, y0: 1.16, y1: 1.3 }, { x: 0.26, w: 0.05, y0: 1.22, y1: 1.27 }], paint, 4));
    kart.add(rbox(0.6, 0.04, 0.8, 0.02, K.hole, [-0.62, 0.915, 0]), limb([-0.95, 0.96, -0.46], [-0.95, 0.96, 0.46], 0.025, K.chrome));
    both(kart, (s) => limb([-0.95, 0.96, s * 0.46], [-0.3, 0.96, s * 0.46], 0.025, K.chrome));
    kart.add(tube([[-0.28, 0.9, 0.44], [-0.3, 1.3, 0.4], [-0.3, 1.37, 0.2], [-0.3, 1.37, -0.2], [-0.3, 1.3, -0.4], [-0.28, 0.9, -0.44]], 0.03, K.chrome, 0.2));

    for (const z of [-0.24, -0.08, 0.08, 0.24]) kart.add(lamp(-0.28, 1.44, z, 0.05));

    kart.add(rbox(1.5, 0.1, 0.5, 0.03, K.frame, [0, 0.42, 0]));

    for (const { x } of axles) {
        kart.add(cross(x, 0.34, 1.1, 0.04, K.frame));
        both(kart, (s) => limb([x * 0.8, 0.52, s * 0.38], [x, 0.36, s * 0.5], 0.035, K.chrome));
    }

    kart.add(tube([[0.9, 0.56, 0.4], [1.1, 0.56, 0.34], [1.15, 0.56, 0], [1.1, 0.56, -0.34], [0.9, 0.56, -0.4]], 0.035, K.chrome));
    kart.add(tube([[1.0, 0.6, 0.2], [1.13, 0.74, 0.2], [1.13, 0.74, -0.2], [1.0, 0.6, -0.2]], 0.025, K.chrome, 0.1));
    kart.add(ball(0.03, 0.07, 0.22, K.hole, [1.0, 0.72, 0]));
    both(kart, (s) => group(lamp(0.98, 0.74, s * 0.36, 0.07), ball(0.03, 0.06, 0.06, K.red, [-1.0, 0.74, s * 0.4])));
    plateOnSides(kart, number, 0.13, 0.16, 0.7, 0.545);
    contact(kart, 3.2, 2.4);
}

/* ---- 7. Open jeep: square body, slotted grille, spare wheel on the back ---- */
function jip(kart, paint, number, animal) {
    const axles = [{ x: 0.66, R: 0.27, W: 0.24, z: 0.62 }, { x: -0.64, R: 0.27, W: 0.24, z: 0.62 }];

    wheels(kart, axles, M.alloy);
    kart.add(loft([
        { x: -0.95, w: 0.1, y0: 0.4, y1: 0.5 }, { x: -0.9, w: 0.46, y0: 0.3, y1: 0.66 }, { x: -0.2, w: 0.48, y0: 0.28, y1: 0.66 }, { x: 0.3, w: 0.48, y0: 0.28, y1: 0.64 },
        { x: 0.92, w: 0.44, y0: 0.3, y1: 0.6 }, { x: 0.99, w: 0.1, y0: 0.38, y1: 0.5 },
    ], paint, 6));
    kart.add(ball(0.42, 0.05, 0.4, K.hole, [-0.3, 0.655, 0]));

    for (const { x } of axles) both(kart, (s) => rbox(0.64, 0.04, 0.22, 0.02, paint, [x, 0.585, s * 0.6]));

    kart.add(rbox(0.03, 0.24, 0.5, 0.01, K.hole, [0.975, 0.46, 0]));

    for (let i = -3; i <= 3; i++) kart.add(rbox(0.035, 0.2, 0.03, 0.008, paint, [0.985, 0.46, i * 0.065]));

    both(kart, (s) => group(lamp(0.95, 0.47, s * 0.34, 0.06), ball(0.03, 0.05, 0.05, K.red, [-0.93, 0.52, s * 0.36])));
    kart.add(rbox(0.08, 0.07, 1.0, 0.02, K.frame, [1.04, 0.3, 0]), rbox(0.08, 0.07, 1.0, 0.02, K.frame, [-0.99, 0.3, 0]));

    const screen = rbox(0.016, 0.3, 0.88, 0.007, K.clear, [0.2, 0.82, 0]);

    screen.rotation.z = 0.2;
    kart.add(screen, tube([[0.23, 0.66, 0.45], [0.17, 0.97, 0.45], [0.17, 0.97, -0.45], [0.23, 0.66, -0.45]], 0.018, K.frame, 0.05));
    kart.add(tube([[-0.55, 0.64, 0.44], [-0.57, 1.18, 0.42], [-0.57, 1.24, 0.2], [-0.57, 1.24, -0.2], [-0.57, 1.18, -0.42], [-0.55, 0.64, -0.44]], 0.03, K.frame, 0.2));
    kart.add(rbox(0.08, 0.36, 0.36, 0.03, K.seat, [-0.48, 0.8, 0]));

    const spare = wheel(0.25, 0.2, M.alloy);

    spare.rotation.y = -Math.PI / 2;
    spare.position.set(-1.03, 0.6, 0);
    kart.add(spare);
    plateOnTop(kart, number, 0.12, 0.62, 0.627, -0.06);
    steering(kart, [0.14, 0.6, 0], [-0.02, 0.82, 0]);
    driver(kart, paint, -0.3, 0.42, [-0.02, 0.82], false, animal);
    contact(kart, 3.0, 2.2);
}

/* ---- 8. Microvan: a tall box with windows all round ---- */
function van(kart, paint, number, animal) {
    const axles = [{ x: 0.62, R: 0.21, W: 0.2, z: 0.55 }, { x: -0.62, R: 0.21, W: 0.2, z: 0.55 }];

    wheels(kart, axles, M.alloy);
    kart.add(loft([
        { x: -1.0, w: 0.1, y0: 0.3, y1: 0.5 }, { x: -0.96, w: 0.52, y0: 0.2, y1: 0.74 }, { x: -0.3, w: 0.56, y0: 0.16, y1: 0.76 }, { x: 0.5, w: 0.56, y0: 0.16, y1: 0.76 },
        { x: 0.95, w: 0.52, y0: 0.2, y1: 0.72 }, { x: 1.0, w: 0.1, y0: 0.3, y1: 0.5 },
    ], paint, 6));
    headIn(kart, paint, animal, [0.48, 0.99, 0], 0.8);
    kart.add(loft([
        { x: -0.97, w: 0.05, y0: 0.7, y1: 0.8 }, { x: -0.92, w: 0.5, y0: 0.7, y1: 1.2 }, { x: -0.3, w: 0.53, y0: 0.7, y1: 1.24 }, { x: 0.5, w: 0.53, y0: 0.7, y1: 1.22 },
        { x: 0.86, w: 0.48, y0: 0.7, y1: 1.0 }, { x: 0.95, w: 0.05, y0: 0.7, y1: 0.78 },
    ], K.tint, 5));
    kart.add(loft([{ x: -0.95, w: 0.05, y0: 1.14, y1: 1.18 }, { x: -0.9, w: 0.47, y0: 1.08, y1: 1.225 }, { x: -0.3, w: 0.5, y0: 1.1, y1: 1.262 }, { x: 0.45, w: 0.5, y0: 1.1, y1: 1.245 }, { x: 0.62, w: 0.05, y0: 1.16, y1: 1.2 }], paint, 5));

    for (const x of [-0.62, -0.02]) kart.add(loft([{ x: x - 0.04, w: 0.3, y0: 0.7, y1: 0.9 }, { x: x - 0.025, w: 0.536, y0: 0.68, y1: 1.248 }, { x: x + 0.025, w: 0.536, y0: 0.68, y1: 1.248 }, { x: x + 0.04, w: 0.3, y0: 0.7, y1: 0.9 }], paint, 5, 56, 12));

    arches(kart, axles, paint, 0.558);
    both(kart, (s) => group(lamp(0.97, 0.5, s * 0.34, 0.075), ball(0.03, 0.09, 0.05, K.red, [-0.975, 0.55, s * 0.42])));

    for (const y of [0.36, 0.4]) kart.add(limb([1.0, y, -0.2], [1.0, y, 0.2], 0.008, K.chrome));

    kart.add(tube([[0.85, 0.24, 0.5], [1.02, 0.24, 0.4], [1.055, 0.24, 0], [1.02, 0.24, -0.4], [0.85, 0.24, -0.5]], 0.035, K.chrome));
    kart.add(tube([[-0.85, 0.24, 0.5], [-1.02, 0.24, 0.4], [-1.055, 0.24, 0], [-1.02, 0.24, -0.4], [-0.85, 0.24, -0.5]], 0.035, K.chrome));
    both(kart, (s) => limb([-0.7, 1.31, s * 0.36], [0.3, 1.31, s * 0.36], 0.018, K.chrome));

    for (const x of [-0.7, -0.2, 0.3]) {
        kart.add(limb([x, 1.31, -0.36], [x, 1.31, 0.36], 0.014, K.chrome));
        both(kart, (s) => limb([x, 1.24, s * 0.36], [x, 1.31, s * 0.36], 0.012, K.chrome));
    }

    plateOnSides(kart, number, 0.15, -0.33, 0.48, 0.565);
    contact(kart, 2.9, 2.1);
}

/* ---- 9. Quad bike: the rider sits astride ---- */
function atv(kart, paint, number, animal) {
    const axles = [{ x: 0.56, R: 0.26, W: 0.26, z: 0.56 }, { x: -0.56, R: 0.26, W: 0.28, z: 0.58 }];

    wheels(kart, axles, M.alloyDark);
    kart.add(loft([
        { x: -0.78, w: 0.04, y0: 0.46, y1: 0.52 }, { x: -0.7, w: 0.2, y0: 0.36, y1: 0.62 }, { x: -0.25, w: 0.2, y0: 0.3, y1: 0.64 }, { x: 0.2, w: 0.23, y0: 0.3, y1: 0.72 },
        { x: 0.6, w: 0.2, y0: 0.34, y1: 0.62 }, { x: 0.82, w: 0.12, y0: 0.4, y1: 0.54 }, { x: 0.86, w: 0.03, y0: 0.44, y1: 0.5 },
    ], paint, 3));
    kart.add(rbox(0.6, 0.08, 0.3, 0.035, K.seat, [-0.32, 0.67, 0]), rbox(0.4, 0.2, 0.3, 0.03, K.engine, [0, 0.26, 0]));

    for (const { x } of axles) {
        both(kart, (s) => ball(0.33, 0.045, 0.2, paint, [x, 0.575, s * 0.52]));
        kart.add(cross(x, 0.26, 1.0, 0.03, K.frame));
    }

    kart.add(tube([[-0.1, 0.24, -0.16], [-0.5, 0.26, -0.2], [-0.86, 0.4, -0.2]], 0.04, K.chrome));
    kart.add(tube([[0.5, 0.67, 0.25], [0.86, 0.67, 0.22], [0.86, 0.67, -0.22], [0.5, 0.67, -0.25]], 0.016, K.chrome, 0.1));
    kart.add(tube([[-0.58, 0.68, 0.25], [-0.9, 0.68, 0.22], [-0.9, 0.68, -0.22], [-0.58, 0.68, -0.25]], 0.016, K.chrome, 0.1));
    kart.add(tube([[0.7, 0.36, 0.24], [0.92, 0.36, 0.2], [0.92, 0.36, -0.2], [0.7, 0.36, -0.24]], 0.022, K.frame, 0.1));
    kart.add(lamp(0.82, 0.5, 0, 0.075), limb([0.34, 0.7, 0], [0.24, 0.92, 0], 0.02, K.frame), limb([0.24, 0.92, -0.3], [0.24, 0.92, 0.3], 0.018, K.frame));
    both(kart, (s) => group(limb([0.24, 0.92, s * 0.24], [0.24, 0.92, s * 0.32], 0.026, K.seat), ball(0.03, 0.04, 0.04, K.red, [-0.74, 0.5, s * 0.12])));
    plateOnSides(kart, number, 0.085, 0.24, 0.5, 0.236);
    driver(kart, paint, -0.3, 0.66, [0.24, 0.92, 0.27], 'astride', animal);
    contact(kart, 2.8, 2.1);
}

/* ---- 10. Vintage roadster: long bonnet, upright radiator, sweeping wings ---- */
function roadster(kart, paint, number, animal) {
    const axles = [{ x: 0.8, R: 0.25, W: 0.14, z: 0.6 }, { x: -0.62, R: 0.25, W: 0.14, z: 0.6 }];

    wheels(kart, axles, M.alloy);
    kart.add(loft([
        { x: -1.12, w: 0.03, y0: 0.42, y1: 0.48 }, { x: -1.0, w: 0.14, y0: 0.34, y1: 0.56 }, { x: -0.6, w: 0.32, y0: 0.26, y1: 0.64 }, { x: -0.1, w: 0.36, y0: 0.24, y1: 0.64 },
        { x: 0.5, w: 0.3, y0: 0.26, y1: 0.6 }, { x: 0.95, w: 0.24, y0: 0.28, y1: 0.58 }, { x: 1.0, w: 0.05, y0: 0.34, y1: 0.5 },
    ], paint, 3));
    kart.add(rbox(0.07, 0.36, 0.4, 0.04, K.chrome, [0.99, 0.45, 0]), rbox(0.02, 0.28, 0.3, 0.01, K.hole, [1.03, 0.45, 0]), ball(0.025, 0.03, 0.025, K.chrome, [0.99, 0.65, 0]));
    kart.add(ball(0.3, 0.04, 0.28, K.hole, [-0.32, 0.635, 0]));

    for (const { x, R } of axles) both(kart, (s) => {
        const wing = new THREE.Mesh(geo.torus(R + 0.06, 0.03, 14, 40, Math.PI * 1.05), paint);

        wing.position.set(x, R, s * 0.6);
        wing.scale.z = 2.6;

        return wing;
    });
    both(kart, (s) => group(
        rbox(0.82, 0.03, 0.16, 0.012, paint, [0.09, 0.235, s * 0.58]),
        lamp(0.93, 0.62, s * 0.3, 0.085),
        limb([0.9, 0.5, s * 0.24], [0.93, 0.58, s * 0.3], 0.015, K.chrome),
    ));
    kart.add(cross(0.8, 0.25, 1.1, 0.02, K.frame), cross(-0.62, 0.25, 1.1, 0.025, K.frame));

    const screen = rbox(0.016, 0.22, 0.62, 0.007, K.clear, [0.02, 0.74, 0]);

    screen.rotation.z = 0.3;
    kart.add(screen, tube([[0.05, 0.63, 0.31], [-0.02, 0.85, 0.31], [-0.02, 0.85, -0.31], [0.05, 0.63, -0.31]], 0.014, K.chrome, 0.05));
    kart.add(limb([0.5, 0.32, -0.36], [-0.95, 0.32, -0.36], 0.035, K.chrome), ball(0.03, 0.04, 0.04, K.red, [-1.1, 0.46, 0]));
    plateOnSides(kart, number, 0.1, -0.72, 0.45, 0.302);
    steering(kart, [-0.02, 0.56, 0], [-0.2, 0.76, 0]);
    driver(kart, paint, -0.5, 0.36, [-0.2, 0.76], false, animal);
    contact(kart, 3.2, 2.1);
}

Object.assign(KART_TYPES, { hotrod, formula, pikap, jip, van, atv, roadster });
Object.assign(DRIVERS, { hotrod: 'seladang', formula: 'helang', pikap: 'gorila', jip: 'buaya', van: 'beruang', atv: 'serigala', roadster: 'jerung' });
