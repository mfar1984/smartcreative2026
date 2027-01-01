import * as THREE from 'three';
import * as geo from './geo.js';

const Y = new THREE.Vector3(0, 1, 0);
const skin = (color, rough = 0.55) => new THREE.MeshPhysicalMaterial({ color, metalness: 0, roughness: rough, clearcoat: 0.4, clearcoatRoughness: 0.35 });
const WHITE = skin(0xf4f1e8, 0.35);
const BLACK = skin(0x0b0b0d, 0.3);
const IVORY = skin(0xe9dfc4, 0.3);
const MOUTH = skin(0x5a1014, 0.5);

function ball(g, rx, ry, rz, material, at, rot) {
    const mesh = new THREE.Mesh(geo.ball(), material);

    mesh.scale.set(rx, ry, rz);
    mesh.position.set(...at);
    if (rot) mesh.rotation.set(...rot);
    g.add(mesh);

    return mesh;
}

/** A cone that points up until it is turned. */
function cone(g, radius, height, material, at, rot = [0, 0, 0]) {
    const mesh = new THREE.Mesh(geo.cone(radius, height, 28), material);

    mesh.position.set(...at);
    mesh.rotation.set(...rot);
    g.add(mesh);

    return mesh;
}

function stick(g, from, to, radius, material) {
    const a = new THREE.Vector3(...from);
    const b = new THREE.Vector3(...to);
    const dir = b.clone().sub(a);
    const mesh = new THREE.Mesh(geo.capsule(radius, dir.length(), 8, 20), material);

    mesh.position.copy(a).add(b).multiplyScalar(0.5);
    mesh.quaternion.setFromUnitVectors(Y, dir.normalize());
    g.add(mesh);
}

/** Two eyes under brows that slope down towards the nose: an angry look. */
function eyes(g, x, y, z, r, brow = BLACK) {
    for (const s of [1, -1]) {
        ball(g, r, r, r, WHITE, [x, y, s * z]);
        ball(g, r * 0.55, r * 0.55, r * 0.55, BLACK, [x + r * 0.62, y - r * 0.05, s * z]);
        stick(g, [x + r * 0.8, y + r * 0.62, s * (z - r * 0.95)], [x + r * 0.25, y + r * 1.32, s * (z + r * 0.95)], r * 0.32, brow);
    }
}

const sides = (make) => { for (const s of [1, -1]) make(s); };

const HEADS = {
    singa(g) {
        const gold = skin(0xd8a23a);
        const mane = skin(0x6b3d14, 0.7);

        ball(g, 0.15, 0.2, 0.2, mane, [-0.09, 0, 0]);
        for (let i = 0; i < 14; i++) {
            const a = (i / 14) * Math.PI * 2;

            ball(g, 0.08, 0.085, 0.085, mane, [-0.04, Math.cos(a) * 0.17, Math.sin(a) * 0.17]);
        }
        ball(g, 0.165, 0.165, 0.16, gold, [0.01, 0, 0]);
        ball(g, 0.085, 0.07, 0.1, WHITE, [0.125, -0.055, 0]);
        ball(g, 0.03, 0.025, 0.042, BLACK, [0.2, -0.022, 0]);
        sides((s) => ball(g, 0.045, 0.05, 0.04, gold, [0.05, 0.17, s * 0.11]));
        eyes(g, 0.135, 0.045, 0.07, 0.032);
    },
    badak(g) {
        const grey = skin(0x878c95, 0.7);

        ball(g, 0.18, 0.16, 0.155, grey, [0, 0, 0]);
        ball(g, 0.13, 0.105, 0.12, grey, [0.15, -0.04, 0]);
        cone(g, 0.05, 0.19, IVORY, [0.255, 0.085, 0], [0, 0, -0.5]);
        cone(g, 0.033, 0.09, IVORY, [0.15, 0.105, 0], [0, 0, -0.3]);
        sides((s) => cone(g, 0.045, 0.11, grey, [-0.07, 0.17, s * 0.1], [s * 0.45, 0, 0.2]));
        sides((s) => ball(g, 0.016, 0.016, 0.016, BLACK, [0.27, -0.035, s * 0.05]));
        eyes(g, 0.1, 0.045, 0.118, 0.027);
    },
    harimau(g) {
        const orange = skin(0xe67a1c);

        ball(g, 0.168, 0.168, 0.162, orange, [0, 0, 0]);
        ball(g, 0.09, 0.08, 0.135, WHITE, [0.1, -0.06, 0]);
        ball(g, 0.07, 0.055, 0.08, WHITE, [0.155, -0.05, 0]);
        ball(g, 0.026, 0.02, 0.036, BLACK, [0.215, -0.025, 0]);
        sides((s) => { ball(g, 0.055, 0.055, 0.04, orange, [-0.02, 0.155, s * 0.115]); ball(g, 0.03, 0.03, 0.022, BLACK, [0.012, 0.16, s * 0.115]); });

        for (const x of [-0.08, -0.02, 0.04]) {
            const stripe = new THREE.Mesh(geo.torus(Math.sqrt(0.168 * 0.168 - x * x) + 0.001, 0.013, 8, 28, Math.PI * 0.55), BLACK);

            stripe.rotation.set(0, Math.PI / 2, Math.PI * 0.225);
            stripe.position.x = x;
            g.add(stripe);
        }

        sides((s) => stick(g, [0.02, -0.02, s * 0.16], [0.06, -0.04, s * 0.15], 0.011, BLACK));
        eyes(g, 0.135, 0.04, 0.068, 0.03);
    },
    buaya(g) {
        const green = skin(0x3f7a35, 0.6);

        ball(g, 0.15, 0.125, 0.15, green, [0, 0, 0]);
        ball(g, 0.2, 0.05, 0.1, green, [0.23, -0.005, 0]);
        ball(g, 0.17, 0.02, 0.078, MOUTH, [0.22, -0.05, 0]);
        ball(g, 0.18, 0.035, 0.085, skin(0xc9cf8a), [0.21, -0.09, 0], [0, 0, -0.16]);
        sides((s) => ball(g, 0.025, 0.02, 0.025, green, [0.4, 0.03, s * 0.035]));
        sides((s) => ball(g, 0.05, 0.05, 0.05, green, [0.06, 0.11, s * 0.075]));

        for (let i = 0; i < 6; i++) sides((s) => cone(g, 0.012, 0.038, WHITE, [0.13 + i * 0.05, -0.05, s * (0.088 - i * 0.008)], [Math.PI, 0, 0]));

        eyes(g, 0.085, 0.125, 0.075, 0.028);
    },
    seladang(g) {
        const brown = skin(0x4a2a17, 0.65);

        ball(g, 0.17, 0.17, 0.16, brown, [0, 0, 0]);
        ball(g, 0.1, 0.085, 0.115, skin(0xc9a27a), [0.13, -0.07, 0]);
        sides((s) => ball(g, 0.016, 0.02, 0.022, BLACK, [0.215, -0.06, s * 0.045]));
        sides((s) => ball(g, 0.04, 0.03, 0.06, brown, [-0.05, 0.05, s * 0.18]));
        sides((s) => {
            const path = new THREE.CatmullRomCurve3([[-0.02, 0.1, s * 0.12], [-0.02, 0.15, s * 0.24], [0.03, 0.25, s * 0.3], [0.09, 0.32, s * 0.26]].map((p) => new THREE.Vector3(...p)));

            g.add(new THREE.Mesh(geo.tube(path, 32, 0.03, 14), IVORY));
            cone(g, 0.03, 0.07, IVORY, [0.105, 0.345, s * 0.25], [s * -0.35, 0, -0.7]);
        });

        const ring = new THREE.Mesh(geo.torus(0.04, 0.009, 10, 32), new THREE.MeshStandardMaterial({ color: 0xffc24a, metalness: 1, roughness: 0.2 }));

        ring.rotation.y = Math.PI / 2;
        ring.position.set(0.225, -0.105, 0);
        g.add(ring);
        eyes(g, 0.128, 0.05, 0.075, 0.03);
    },
    jerung(g) {
        const top = skin(0x56728f, 0.4);

        ball(g, 0.2, 0.15, 0.15, top, [0.02, 0, 0]);
        cone(g, 0.125, 0.24, top, [0.21, 0.02, 0], [0, 0, -Math.PI / 2]);
        ball(g, 0.19, 0.09, 0.13, WHITE, [0.05, -0.075, 0]);
        ball(g, 0.1, 0.022, 0.1, MOUTH, [0.13, -0.125, 0]);

        for (let i = -3; i <= 3; i++) cone(g, 0.014, 0.042, WHITE, [0.12 + 0.09 * Math.cos(i * 0.36), -0.128, 0.095 * Math.sin(i * 0.36)], [Math.PI, 0, 0]);

        const fin = cone(g, 0.08, 0.22, top, [-0.07, 0.2, 0], [0, 0, 0.5]);

        fin.scale.z = 0.25;
        eyes(g, 0.125, 0.03, 0.115, 0.024);
    },
    helang(g) {
        const white = skin(0xf3f1ea, 0.5);
        const yellow = skin(0xf0b21a, 0.35);
        const brown = skin(0x4b2f1b, 0.6);

        ball(g, 0.165, 0.165, 0.15, white, [0, 0, 0]);
        ball(g, 0.16, 0.07, 0.155, brown, [-0.02, -0.16, 0]);
        cone(g, 0.068, 0.18, yellow, [0.2, -0.025, 0], [0, 0, -Math.PI / 2 - 0.25]);
        cone(g, 0.032, 0.075, yellow, [0.285, -0.082, 0], [0, 0, Math.PI]);

        for (const k of [-1, 0, 1]) cone(g, 0.04, 0.15, white, [-0.13, 0.1 - Math.abs(k) * 0.03, k * 0.065], [k * 0.3, 0, 1.15]);

        eyes(g, 0.122, 0.05, 0.078, 0.03, brown);
    },
    serigala(g) {
        const grey = skin(0x6f7680, 0.65);
        const light = skin(0xd9dbe0, 0.6);

        ball(g, 0.165, 0.16, 0.15, grey, [0, 0, 0]);
        ball(g, 0.14, 0.065, 0.075, light, [0.16, -0.04, 0]);
        ball(g, 0.028, 0.024, 0.032, BLACK, [0.295, -0.022, 0]);
        sides((s) => { cone(g, 0.058, 0.17, grey, [-0.04, 0.2, s * 0.1], [s * 0.25, 0, 0.1]); cone(g, 0.032, 0.1, BLACK, [-0.02, 0.195, s * 0.1], [s * 0.25, 0, 0.1]); });
        sides((s) => cone(g, 0.05, 0.13, light, [-0.02, -0.07, s * 0.15], [s * (Math.PI / 2 + 0.35), 0, 0]));
        sides((s) => cone(g, 0.012, 0.045, WHITE, [0.22, -0.095, s * 0.04], [Math.PI, 0, 0]));
        eyes(g, 0.125, 0.05, 0.07, 0.028);
    },
    gorila(g) {
        const black = skin(0x1b1b1e, 0.7);
        const face = skin(0x3c3c42, 0.55);

        ball(g, 0.175, 0.185, 0.165, black, [0, 0, 0]);
        ball(g, 0.11, 0.09, 0.1, black, [-0.03, 0.14, 0]);
        ball(g, 0.1, 0.12, 0.125, face, [0.09, -0.01, 0]);
        ball(g, 0.1, 0.075, 0.11, face, [0.13, -0.09, 0]);
        stick(g, [0.155, 0.06, -0.1], [0.155, 0.06, 0.1], 0.034, black);
        stick(g, [0.222, -0.115, -0.06], [0.222, -0.115, 0.06], 0.008, BLACK);
        sides((s) => ball(g, 0.014, 0.018, 0.02, BLACK, [0.2, -0.045, s * 0.03]));
        sides((s) => ball(g, 0.035, 0.045, 0.03, face, [0, 0, s * 0.17]));
        eyes(g, 0.16, 0.015, 0.06, 0.022, black);
    },
    beruang(g) {
        const brown = skin(0x6a4124, 0.7);
        const tan = skin(0xd2ad7c, 0.6);

        ball(g, 0.175, 0.165, 0.165, brown, [0, 0, 0]);
        sides((s) => { ball(g, 0.06, 0.06, 0.045, brown, [-0.02, 0.15, s * 0.125]); ball(g, 0.035, 0.035, 0.026, tan, [0.012, 0.155, s * 0.125]); });
        ball(g, 0.09, 0.075, 0.095, tan, [0.13, -0.05, 0]);
        ball(g, 0.035, 0.028, 0.045, BLACK, [0.21, -0.025, 0]);
        sides((s) => cone(g, 0.011, 0.035, WHITE, [0.19, -0.105, s * 0.035], [Math.PI, 0, 0]));
        eyes(g, 0.135, 0.05, 0.07, 0.027);
    },
};

export const ANIMALS = Object.keys(HEADS);

/** An animal's head, about the size of a helmet, looking along +x. */
export function animalHead(kind) {
    const g = new THREE.Group();

    HEADS[kind](g);
    g.traverse((part) => { if (part.isMesh) part.castShadow = true; });

    return g;
}
