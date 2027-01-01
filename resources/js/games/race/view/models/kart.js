import * as THREE from 'three';
import * as geo from './geo.js';
import { PAINTS, paintMaterial, M } from './materials.js';
import { animalHead } from './animals.js';

const Y = new THREE.Vector3(0, 1, 0);
const Z = new THREE.Vector3(0, 0, 1);
const v3 = (p) => new THREE.Vector3(p[0], p[1], p[2] ?? 0);

const K = {
    chrome: new THREE.MeshStandardMaterial({ color: 0xe6e9ee, metalness: 1, roughness: 0.1, side: THREE.DoubleSide }),
    frame: new THREE.MeshStandardMaterial({ color: 0x2b2e34, metalness: 1, roughness: 0.36 }),
    engine: new THREE.MeshStandardMaterial({ color: 0x9a9fa7, metalness: 1, roughness: 0.42 }),
    seat: new THREE.MeshPhysicalMaterial({ color: 0x121316, metalness: 0.2, roughness: 0.5, clearcoat: 0.5, clearcoatRoughness: 0.3 }),
    suit: new THREE.MeshStandardMaterial({ color: 0xeeeeea, metalness: 0, roughness: 0.78 }),
    glove: new THREE.MeshStandardMaterial({ color: 0x17181b, metalness: 0, roughness: 0.7 }),
    hole: new THREE.MeshStandardMaterial({ color: 0x040405, metalness: 0, roughness: 1 }),
    lens: new THREE.MeshStandardMaterial({ color: 0xf4f7ff, emissive: 0xdde8ff, emissiveIntensity: 0.9, metalness: 0.6, roughness: 0.08 }),
    clear: new THREE.MeshPhysicalMaterial({ color: 0x9fc0d8, metalness: 0.1, roughness: 0.04, transparent: true, opacity: 0.32, clearcoat: 1, side: THREE.DoubleSide }),
    tint: new THREE.MeshPhysicalMaterial({ color: 0x1c2733, metalness: 0.3, roughness: 0.04, transparent: true, opacity: 0.42, clearcoat: 1, depthWrite: false }),
    red: new THREE.MeshStandardMaterial({ color: 0x6a0707, emissive: 0xff1a12, emissiveIntensity: 1.3, metalness: 0.2, roughness: 0.2 }),
};

/** A smooth line through the given values, read off at any x. */
function interp(xs, vs) {
    const slope = (i) => {
        const a = Math.max(0, i - 1);
        const b = Math.min(xs.length - 1, i + 1);

        if (a !== i && b !== i && (vs[i] - vs[a]) * (vs[b] - vs[i]) <= 0) return 0;

        return (vs[b] - vs[a]) / (xs[b] - xs[a]);
    };

    return (x) => {
        let k = 0;

        while (k < xs.length - 2 && x > xs[k + 1]) k++;

        const h = xs[k + 1] - xs[k];
        const t = Math.min(1, Math.max(0, (x - xs[k]) / h));
        const t2 = t * t;
        const t3 = t2 * t;

        return (2 * t3 - 3 * t2 + 1) * vs[k] + (t3 - 2 * t2 + t) * h * slope(k) + (-2 * t3 + 3 * t2) * vs[k + 1] + (t3 - t2) * h * slope(k + 1);
    };
}

/** A rounded body drawn through cross-sections along the length: half-width w, bottom y0, top y1. p is how square it is. */
function loft(stations, material, p = 2.6, n = 56, m = 48) {
    n = geo.seg(n, 12);
    m = geo.seg(m, 10);

    const xs = stations.map((s) => s.x);
    const w = interp(xs, stations.map((s) => s.w));
    const y0 = interp(xs, stations.map((s) => s.y0));
    const y1 = interp(xs, stations.map((s) => s.y1));
    const positions = [];
    const index = [];
    const first = xs[0];
    const last = xs[xs.length - 1];

    for (let i = 0; i <= m; i++) {
        const x = first + (last - first) * (0.5 - 0.5 * Math.cos((Math.PI * i) / m));
        const half = Math.max(0.002, w(x));
        const low = y0(x);
        const high = Math.max(low + 0.004, y1(x));

        for (let j = 0; j < n; j++) {
            const a = (j / n) * Math.PI * 2;
            const c = Math.cos(a);
            const s = Math.sin(a);

            positions.push(x, (low + high) / 2 + ((high - low) / 2) * Math.sign(s) * Math.abs(s) ** (2 / p), half * Math.sign(c) * Math.abs(c) ** (2 / p));
        }
    }

    for (let i = 0; i < m; i++) for (let j = 0; j < n; j++) {
        const a = i * n + j;
        const b = i * n + ((j + 1) % n);

        index.push(a, a + n, b, a + n, b + n, b);
    }

    const c0 = positions.length / 3;

    positions.push(first, (y0(first) + y1(first)) / 2, 0, last, (y0(last) + y1(last)) / 2, 0);

    for (let j = 0; j < n; j++) {
        index.push(c0, j, (j + 1) % n, c0 + 1, m * n + ((j + 1) % n), m * n + j);
    }

    const geometry = new THREE.BufferGeometry();

    geometry.setAttribute('position', new THREE.Float32BufferAttribute(positions, 3));
    geometry.setIndex(index);
    geometry.computeVertexNormals();

    return new THREE.Mesh(geometry, material);
}

/** A box with rounded edges, w along x, h up, d across. */
function rbox(w, h, d, r, material, at = [0, 0, 0]) {
    const b = Math.min(r * 0.5, d / 2 - 0.001, w / 2 - 0.001, h / 2 - 0.001);
    const iw = w / 2 - b;
    const ih = h / 2 - b;
    const cr = Math.min(Math.max(r - b, 0.002), iw - 0.0005, ih - 0.0005);
    const shape = new THREE.Shape();

    shape.moveTo(-iw + cr, -ih);
    shape.lineTo(iw - cr, -ih);
    shape.absarc(iw - cr, -ih + cr, cr, -Math.PI / 2, 0);
    shape.lineTo(iw, ih - cr);
    shape.absarc(iw - cr, ih - cr, cr, 0, Math.PI / 2);
    shape.lineTo(-iw + cr, ih);
    shape.absarc(-iw + cr, ih - cr, cr, Math.PI / 2, Math.PI);
    shape.lineTo(-iw, -ih + cr);
    shape.absarc(-iw + cr, -ih + cr, cr, Math.PI, Math.PI * 1.5);

    const geometry = new THREE.ExtrudeGeometry(shape, { depth: d - 2 * b, bevelEnabled: true, bevelThickness: b, bevelSize: b, bevelSegments: geo.seg(5, 1), curveSegments: geo.seg(10, 3) });

    geometry.translate(0, 0, -(d - 2 * b) / 2);

    const mesh = new THREE.Mesh(geometry, material);

    mesh.position.set(...at);

    return mesh;
}

function limb(from, to, radius, material) {
    const a = v3(from);
    const b = v3(to);
    const dir = b.clone().sub(a);
    const mesh = new THREE.Mesh(geo.capsule(radius, dir.length(), 10, 24), material);

    mesh.position.copy(a).add(b).multiplyScalar(0.5);
    mesh.quaternion.setFromUnitVectors(Y, dir.normalize());

    return mesh;
}

function tube(points, radius, material, tension = 0.5) {
    return new THREE.Mesh(geo.tube(new THREE.CatmullRomCurve3(points.map(v3), false, 'catmullrom', tension), 80, radius, 16, false), material);
}

function ball(rx, ry, rz, material, at) {
    const mesh = new THREE.Mesh(geo.ball(), material);

    mesh.scale.set(rx, ry, rz);
    mesh.position.set(...at);

    return mesh;
}

/** A fat tyre on a small deep rim, its outer face towards +z. */
function wheel(R, W, rim) {
    const group = new THREE.Group();
    const h = W / 2;
    const rimR = R * 0.56;
    const v = (pairs) => pairs.map(([r, y]) => new THREE.Vector2(r, y));
    const tyre = new THREE.Mesh(geo.lathe(v([
        [rimR, -h * 0.9], [R * 0.8, -h], [R * 0.93, -h * 0.93], [R * 0.985, -h * 0.74], [R, -h * 0.45],
        [R, h * 0.45], [R * 0.985, h * 0.74], [R * 0.93, h * 0.93], [R * 0.8, h], [rimR, h * 0.9],
    ]), 72), M.tyre);
    const dish = new THREE.Mesh(geo.lathe(v([
        [0.0005, h * 0.42], [rimR * 0.3, h * 0.42], [rimR * 0.4, h * 0.3], [rimR * 0.82, h * 0.36], [rimR * 0.96, h * 0.86], [rimR * 1.04, h * 0.95], [rimR * 1.04, h * 0.86],
    ]), 64), rim);
    const back = new THREE.Mesh(geo.cylinder(rimR * 1.02, rimR * 1.02, 0.01, 40), K.hole);

    dish.material = bothSides(rim);
    back.position.y = -h * 0.6;
    group.add(tyre, dish, back);

    // Grooves cut round the tread.
    for (const y of [-0.5, 0, 0.5]) {
        const groove = new THREE.Mesh(geo.torus(R * 1.001, 0.006, 6, 72), K.hole);

        groove.rotation.x = Math.PI / 2;
        groove.position.y = y * h * 0.8;
        group.add(groove);
    }

    for (let i = 0; i < 5; i++) {
        const a = (i / 5) * Math.PI * 2;
        const nut = new THREE.Mesh(geo.cylinder(rimR * 0.055, rimR * 0.055, 0.02, 6), K.chrome);

        nut.position.set(Math.cos(a) * rimR * 0.2, h * 0.44, Math.sin(a) * rimR * 0.2);
        group.add(nut);
    }

    const cap = new THREE.Mesh(geo.sphere(rimR * 0.1, 20, 12), K.chrome);

    cap.position.y = h * 0.43;
    cap.scale.y = 0.6;
    group.add(cap);

    const turned = new THREE.Group();

    group.rotation.x = Math.PI / 2;
    turned.add(group);

    return turned;
}

const twoSided = new Map();

/** A rim is seen from inside as well; one two-sided copy of each rim material serves every wheel. */
function bothSides(material) {
    if (!twoSided.has(material)) {
        const copy = material.clone();

        copy.side = THREE.DoubleSide;
        twoSided.set(material, copy);
    }

    return twoSided.get(material);
}

function wheels(kart, axles, rim) {
    for (const { x, R, W, z } of axles) for (const side of [1, -1]) {
        const one = wheel(R, W, rim);

        one.position.set(x, R, side * z);
        if (side < 0) one.rotation.y = Math.PI;
        one.name = 'wheel';
        one.userData = { side, radius: R, along: x };
        kart.add(one);
    }
}

const plates = {};
const plateMaterials = {};

/** A white disc with the racing number on it. */
function roundel(number, radius) {
    if (!plates[number]) {
        const canvas = document.createElement('canvas');

        canvas.width = canvas.height = 256;

        const g = canvas.getContext('2d');

        g.fillStyle = '#f3f3ee';
        g.beginPath();
        g.arc(128, 128, 126, 0, Math.PI * 2);
        g.fill();
        g.fillStyle = '#101114';
        g.font = `800 ${String(number).length > 2 ? 112 : 168}px Arial`;
        g.textAlign = 'center';
        g.textBaseline = 'middle';
        g.fillText(String(number), 128, 140);
        plates[number] = new THREE.CanvasTexture(canvas);
        plates[number].colorSpace = THREE.SRGBColorSpace;
        plates[number].anisotropy = 8;
    }

    plateMaterials[number] ??= new THREE.MeshPhysicalMaterial({ map: plates[number], transparent: true, roughness: 0.35, clearcoat: 1, side: THREE.DoubleSide, polygonOffset: true, polygonOffsetFactor: -2 });

    const plate = new THREE.Mesh(geo.circle(radius, 48), plateMaterials[number]);

    plate.name = 'plate';

    return plate;
}

function steering(kart, base, centre, radius = 0.13) {
    const axis = v3(centre).sub(v3(base)).normalize();
    const rim = new THREE.Mesh(geo.torus(radius, 0.02, 14, 48), K.seat);
    const hub = new THREE.Mesh(geo.cylinder(0.04, 0.04, 0.03, 24), K.frame);

    rim.position.set(...centre);
    rim.quaternion.setFromUnitVectors(Z, axis);
    hub.position.set(...centre);
    hub.quaternion.setFromUnitVectors(Y, axis);
    kart.add(limb(base, centre, 0.018, K.frame), rim, hub);

    const bar = new THREE.Mesh(new THREE.BoxGeometry(0.02, 0.025, radius * 2), K.frame);

    bar.position.set(...centre);
    kart.add(bar);
}

/** The driver: an animal's head, a white suit with a collar in the kart's paint, hands on the wheel. sx, sy is where they sit. */
function driver(kart, paint, sx, sy, hands, legs = true, animal = 'singa') {
    const torso = limb([sx - 0.02, sy + 0.12, 0], [sx - 0.1, sy + 0.46, 0], 0.145, K.suit);
    const collar = new THREE.Mesh(geo.torus(0.085, 0.042, 14, 40), paint);
    const head = animalHead(animal);

    head.name = 'head';

    torso.scale.z = 1.22;
    collar.rotation.x = Math.PI / 2;
    collar.position.set(sx - 0.1, sy + 0.63, 0);
    head.position.set(sx - 0.08, sy + 0.84, 0);
    head.scale.setScalar(1.08);
    kart.add(torso, collar, head);

    for (const side of [1, -1]) {
        const shoulder = [sx - 0.1, sy + 0.5, side * 0.2];
        const elbow = [sx + 0.1, sy + 0.33, side * 0.25];
        const hand = [hands[0], hands[1], side * (hands[2] ?? 0.125)];

        kart.add(limb(shoulder, elbow, 0.058, K.suit), limb(elbow, hand, 0.05, K.suit), ball(0.06, 0.06, 0.06, K.glove, hand));

        if (legs === 'astride') {
            const hip = [sx + 0.02, sy + 0.05, side * 0.14];
            const knee = [sx + 0.3, sy - 0.02, side * 0.27];
            const foot = [sx + 0.22, sy - 0.32, side * 0.28];

            kart.add(limb(hip, knee, 0.07, K.suit), limb(knee, foot, 0.058, K.suit), ball(0.09, 0.05, 0.06, K.glove, [foot[0] + 0.04, foot[1] - 0.04, foot[2]]));
        } else if (legs) {
            const hip = [sx + 0.02, sy + 0.08, side * 0.1];
            const knee = [sx + 0.38, sy + 0.2, side * 0.15];
            const foot = [sx + 0.7, sy + 0.03, side * 0.13];

            kart.add(limb(hip, knee, 0.07, K.suit), limb(knee, foot, 0.058, K.suit));
        }
    }
}

/** For a closed cab: only the head and shoulders, seen through the glass. */
function headIn(kart, paint, animal, at, scale) {
    const head = animalHead(animal);

    head.name = 'head';
    const collar = new THREE.Mesh(geo.torus(0.085 * scale, 0.042 * scale, 14, 40), paint);

    head.position.set(...at);
    head.scale.setScalar(scale);
    collar.rotation.x = Math.PI / 2;
    collar.position.set(at[0] - 0.02, at[1] - 0.2 * scale, at[2]);
    kart.add(head, collar, ball(0.13 * scale, 0.13 * scale, 0.22 * scale, K.suit, [at[0] - 0.03, at[1] - 0.34 * scale, at[2]]));
}

function contact(kart, length, width) {
    const blob = document.createElement('canvas');

    blob.width = blob.height = 128;

    const ink = blob.getContext('2d');
    const fade = ink.createRadialGradient(64, 64, 8, 64, 64, 64);

    fade.addColorStop(0, 'rgba(0,0,0,0.7)');
    fade.addColorStop(0.6, 'rgba(0,0,0,0.38)');
    fade.addColorStop(1, 'rgba(0,0,0,0)');
    ink.fillStyle = fade;
    ink.fillRect(0, 0, 128, 128);

    const plane = new THREE.Mesh(new THREE.PlaneGeometry(length, width), new THREE.MeshBasicMaterial({ map: new THREE.CanvasTexture(blob), transparent: true, depthWrite: false }));

    plane.rotation.x = -Math.PI / 2;
    plane.position.y = 0.012;
    plane.renderOrder = 2;
    plane.name = 'contact';
    kart.add(plane);
}

const both = (kart, make) => { for (const side of [1, -1]) kart.add(make(side)); };

/* ---- 1. The open kart: low frame, nose fairing, side pods, engine behind the seat ---- */
function openKart(kart, paint, number, animal) {
    wheels(kart, [{ x: 0.62, R: 0.19, W: 0.2, z: 0.6 }, { x: -0.56, R: 0.22, W: 0.28, z: 0.63 }], M.alloy);

    kart.add(rbox(1.45, 0.035, 0.62, 0.02, M.carbon, [0.03, 0.09, 0]));
    both(kart, (s) => tube([[0.62, 0.13, s * 0.3], [0.05, 0.1, s * 0.34], [-0.56, 0.15, s * 0.3]], 0.022, K.frame));

    const axleRear = new THREE.Mesh(geo.cylinder(0.03, 0.03, 1.02, 20), K.chrome);
    const axleFront = new THREE.Mesh(geo.cylinder(0.022, 0.022, 1.02, 20), K.frame);

    axleRear.rotation.x = Math.PI / 2;
    axleRear.position.set(-0.56, 0.22, 0);
    axleFront.rotation.x = Math.PI / 2;
    axleFront.position.set(0.62, 0.19, 0);
    kart.add(axleRear, axleFront);

    // Nose, front wing, side pods and engine cover carry the paint.
    kart.add(loft([
        { x: 0.24, w: 0.03, y0: 0.11, y1: 0.15 }, { x: 0.3, w: 0.2, y0: 0.09, y1: 0.3 }, { x: 0.5, w: 0.245, y0: 0.08, y1: 0.335 },
        { x: 0.8, w: 0.2, y0: 0.08, y1: 0.265 }, { x: 0.98, w: 0.13, y0: 0.09, y1: 0.19 }, { x: 1.03, w: 0.03, y0: 0.11, y1: 0.15 },
    ], paint, 2.7));
    kart.add(loft([
        { x: 0.85, w: 0.58, y0: 0.09, y1: 0.12 }, { x: 0.9, w: 0.68, y0: 0.06, y1: 0.17 }, { x: 1.03, w: 0.65, y0: 0.06, y1: 0.16 }, { x: 1.1, w: 0.48, y0: 0.08, y1: 0.13 },
    ], paint, 5));
    both(kart, (s) => {
        const pod = loft([
            { x: -0.31, w: 0.03, y0: 0.12, y1: 0.16 }, { x: -0.26, w: 0.13, y0: 0.07, y1: 0.27 }, { x: 0.1, w: 0.14, y0: 0.07, y1: 0.25 },
            { x: 0.33, w: 0.12, y0: 0.07, y1: 0.2 }, { x: 0.39, w: 0.03, y0: 0.1, y1: 0.14 },
        ], paint, 3.2);

        pod.position.z = s * 0.5;

        return pod;
    });
    kart.add(loft([
        { x: -0.96, w: 0.04, y0: 0.38, y1: 0.42 }, { x: -0.91, w: 0.24, y0: 0.33, y1: 0.5 }, { x: -0.72, w: 0.27, y0: 0.32, y1: 0.54 }, { x: -0.56, w: 0.24, y0: 0.33, y1: 0.5 }, { x: -0.52, w: 0.04, y0: 0.38, y1: 0.42 },
    ], paint, 3));

    const plate = roundel(number, 0.095);

    plate.rotation.set(-Math.PI / 2, 0, -Math.PI / 2);
    plate.rotateOnWorldAxis(Z, -0.2);
    plate.position.set(0.66, 0.318, 0);
    kart.add(plate);

    // Seat.
    const back = rbox(0.06, 0.5, 0.44, 0.03, K.seat, [-0.43, 0.4, 0]);

    back.rotation.z = 0.22;
    kart.add(back, rbox(0.42, 0.05, 0.44, 0.025, K.seat, [-0.2, 0.135, 0]));
    both(kart, (s) => rbox(0.38, 0.17, 0.04, 0.02, K.seat, [-0.22, 0.22, s * 0.235]));

    // Engine, exhausts and bumper.
    kart.add(rbox(0.3, 0.22, 0.4, 0.03, K.engine, [-0.73, 0.24, 0]));

    for (let i = 0; i < 6; i++) kart.add(rbox(0.012, 0.16, 0.44, 0.004, K.frame, [-0.84 + i * 0.045, 0.25, 0]));

    both(kart, (s) => tube([[-0.74, 0.27, s * 0.2], [-0.93, 0.27, s * 0.24], [-1.04, 0.35, s * 0.25], [-1.09, 0.5, s * 0.25]], 0.046, K.chrome));
    kart.add(tube([[-0.7, 0.19, 0.36], [-0.99, 0.19, 0.4], [-1.09, 0.19, 0], [-0.99, 0.19, -0.4], [-0.7, 0.19, -0.36]], 0.028, K.chrome));

    steering(kart, [0.42, 0.31, 0], [0.16, 0.52, 0]);
    driver(kart, paint, -0.2, 0.16, [0.16, 0.52], true, animal);
    contact(kart, 2.7, 2.0);
}

/* ---- 2. The buggy: tall tyres, a tub body, roll hoop and lamps ---- */
function buggy(kart, paint, number, animal) {
    const axles = [{ x: 0.7, R: 0.26, W: 0.26, z: 0.68 }, { x: -0.64, R: 0.3, W: 0.32, z: 0.7 }];

    wheels(kart, axles, M.alloyDark);

    kart.add(loft([
        { x: -0.97, w: 0.05, y0: 0.32, y1: 0.42 }, { x: -0.91, w: 0.36, y0: 0.24, y1: 0.58 }, { x: -0.5, w: 0.43, y0: 0.21, y1: 0.62 }, { x: 0.2, w: 0.43, y0: 0.21, y1: 0.58 },
        { x: 0.7, w: 0.36, y0: 0.23, y1: 0.47 }, { x: 1.0, w: 0.27, y0: 0.26, y1: 0.4 }, { x: 1.06, w: 0.05, y0: 0.3, y1: 0.36 },
    ], paint, 3.2));
    kart.add(ball(0.37, 0.05, 0.31, K.hole, [-0.16, 0.6, 0]));

    // Arms that hold the wheels out from the body.
    for (const { x, R, z, W } of axles) both(kart, (s) => {
        const arms = new THREE.Group();

        arms.add(limb([x - 0.16, 0.32, s * 0.3], [x, R, s * (z - W / 2)], 0.022, K.frame), limb([x + 0.16, 0.32, s * 0.3], [x, R, s * (z - W / 2)], 0.022, K.frame), limb([x, 0.5, s * 0.3], [x, R + 0.05, s * (z - W / 2 - 0.04)], 0.03, K.chrome));

        return arms;
    });

    // Roll hoop with two stays to the tail.
    kart.add(tube([[-0.56, 0.55, 0.38], [-0.6, 1.16, 0.34], [-0.63, 1.38, 0.16], [-0.63, 1.38, -0.16], [-0.6, 1.16, -0.34], [-0.56, 0.55, -0.38]], 0.034, K.chrome, 0.3));
    both(kart, (s) => limb([-0.61, 1.2, s * 0.33], [-0.93, 0.52, s * 0.26], 0.026, K.chrome));

    // Lamps, bumper, small screen.
    both(kart, (s) => {
        const lamp = new THREE.Group();
        const shell = ball(0.085, 0.07, 0.07, K.chrome, [0, 0, 0]);
        const glass = new THREE.Mesh(geo.circle(0.056, 32), K.lens);

        glass.rotation.y = Math.PI / 2;
        glass.position.x = 0.071;
        lamp.add(shell, glass);
        lamp.position.set(0.95, 0.44, s * 0.17);

        return lamp;
    });
    kart.add(tube([[0.82, 0.3, 0.32], [1.1, 0.3, 0.27], [1.16, 0.3, 0], [1.1, 0.3, -0.27], [0.82, 0.3, -0.32]], 0.03, K.chrome));

    const screen = rbox(0.016, 0.2, 0.58, 0.007, K.clear, [0.31, 0.66, 0]);

    screen.rotation.z = 0.5;
    kart.add(screen);
    kart.add(tube([[0.36, 0.575, 0.3], [0.27, 0.74, 0.29], [0.26, 0.76, 0], [0.27, 0.74, -0.29], [0.36, 0.575, -0.3]], 0.013, K.chrome, 0.1));

    const plate = roundel(number, 0.11);

    plate.rotation.set(-Math.PI / 2, 0, -Math.PI / 2);
    plate.rotateOnWorldAxis(Z, -0.2);
    plate.position.set(0.62, 0.497, 0);
    kart.add(plate);

    // Engine and pipes at the back.
    kart.add(rbox(0.26, 0.2, 0.36, 0.03, K.engine, [-0.82, 0.66, 0]));

    for (let i = 0; i < 5; i++) kart.add(rbox(0.012, 0.15, 0.4, 0.004, K.frame, [-0.91 + i * 0.045, 0.67, 0]));

    both(kart, (s) => tube([[-0.84, 0.62, s * 0.14], [-1.0, 0.63, s * 0.17], [-1.09, 0.78, s * 0.17], [-1.12, 0.98, s * 0.17]], 0.05, K.chrome));

    steering(kart, [0.32, 0.5, 0], [0.1, 0.74, 0]);
    driver(kart, paint, -0.25, 0.34, [0.1, 0.74], false, animal);
    contact(kart, 3.0, 2.3);
}

/* ---- 3. The mini: a small closed car with a glass bubble and round lamps ---- */
function mini(kart, paint, number, animal) {
    const axles = [{ x: 0.62, R: 0.24, W: 0.22, z: 0.58 }, { x: -0.62, R: 0.24, W: 0.22, z: 0.58 }];

    wheels(kart, axles, M.alloy);

    kart.add(loft([
        { x: -0.99, w: 0.1, y0: 0.32, y1: 0.46 }, { x: -0.94, w: 0.5, y0: 0.23, y1: 0.62 }, { x: -0.5, w: 0.6, y0: 0.18, y1: 0.7 }, { x: 0.3, w: 0.6, y0: 0.18, y1: 0.67 },
        { x: 0.8, w: 0.54, y0: 0.2, y1: 0.58 }, { x: 0.98, w: 0.42, y0: 0.25, y1: 0.5 }, { x: 1.03, w: 0.1, y0: 0.31, y1: 0.43 },
    ], paint, 3.6));
    kart.add(loft([
        { x: -0.63, w: 0.05, y0: 0.6, y1: 0.7 }, { x: -0.56, w: 0.44, y0: 0.6, y1: 0.9 }, { x: -0.2, w: 0.5, y0: 0.6, y1: 1.04 }, { x: 0.15, w: 0.5, y0: 0.6, y1: 1.0 },
        { x: 0.42, w: 0.44, y0: 0.6, y1: 0.8 }, { x: 0.5, w: 0.05, y0: 0.6, y1: 0.68 },
    ], K.tint, 3));
    headIn(kart, paint, animal, [0.1, 0.83, 0], 0.74);
    kart.add(loft([
        { x: -0.53, w: 0.05, y0: 0.84, y1: 0.88 }, { x: -0.46, w: 0.37, y0: 0.8, y1: 0.965 }, { x: -0.2, w: 0.425, y0: 0.9, y1: 1.052 }, { x: 0.06, w: 0.415, y0: 0.89, y1: 1.035 }, { x: 0.15, w: 0.05, y0: 0.96, y1: 1.0 },
    ], paint, 3));
    kart.add(loft([
        { x: -0.2, w: 0.3, y0: 0.6, y1: 0.8 }, { x: -0.185, w: 0.506, y0: 0.58, y1: 1.047 }, { x: -0.125, w: 0.506, y0: 0.58, y1: 1.044 }, { x: -0.11, w: 0.3, y0: 0.6, y1: 0.8 },
    ], paint, 3, 56, 12));
    kart.add(ball(0.03, 0.055, 0.2, K.hole, [1.005, 0.37, 0]));

    for (const y of [0.35, 0.39]) kart.add(limb([1.03, y, -0.17], [1.03, y, 0.17], 0.008, K.chrome));

    // Dark arches and painted flares round each wheel.
    for (const { x, R } of axles) both(kart, (s) => {
        const arch = new THREE.Group();
        const dark = new THREE.Mesh(geo.cylinder(R + 0.035, R + 0.035, 0.02, 48), K.hole);
        const flare = new THREE.Mesh(geo.torus(R + 0.05, 0.034, 14, 40, Math.PI), paint);

        dark.rotation.x = Math.PI / 2;
        dark.position.set(x, R, s * 0.598);
        flare.position.set(x, R, s * 0.612);
        flare.scale.z = 1.5;
        arch.add(dark, flare);

        return arch;
    });

    both(kart, (s) => {
        const lamp = new THREE.Group();
        const ring = new THREE.Mesh(geo.torus(0.1, 0.022, 14, 40), K.chrome);
        const glass = ball(0.04, 0.095, 0.095, K.lens, [0, 0, 0]);

        ring.rotation.y = Math.PI / 2;
        lamp.add(ring, glass);
        lamp.position.set(0.965, 0.44, s * 0.3);

        return lamp;
    });
    both(kart, (s) => ball(0.04, 0.07, 0.1, K.red, [-0.955, 0.47, s * 0.32]));
    kart.add(tube([[0.8, 0.27, 0.52], [1.03, 0.27, 0.36], [1.085, 0.27, 0], [1.03, 0.27, -0.36], [0.8, 0.27, -0.52]], 0.034, K.chrome));
    kart.add(tube([[-0.8, 0.27, 0.52], [-1.0, 0.27, 0.36], [-1.05, 0.27, 0], [-1.0, 0.27, -0.36], [-0.8, 0.27, -0.52]], 0.034, K.chrome));
    kart.add(tube([[-0.8, 0.2, -0.3], [-1.0, 0.2, -0.3], [-1.1, 0.21, -0.3]], 0.04, K.chrome));
    kart.add(rbox(0.16, 0.022, 0.86, 0.01, paint, [-0.86, 0.8, 0]));
    both(kart, (s) => rbox(0.05, 0.16, 0.025, 0.01, K.frame, [-0.86, 0.72, s * 0.3]));

    both(kart, (s) => {
        const plate = roundel(number, 0.15);

        if (s < 0) plate.rotation.y = Math.PI;
        plate.position.set(-0.02, 0.44, s * 0.603);

        return plate;
    });
    contact(kart, 2.9, 2.1);
}

export const KART_TYPES = { kart: openKart, buggy, mini };
export const DRIVERS = { kart: 'singa', buggy: 'badak', mini: 'harimau' };

export function buildKart(type, paintKey, number = 7, animal = DRIVERS[type]) {
    const kart = new THREE.Group();
    const paint = paintMaterial(paintKey);

    KART_TYPES[type](kart, paint, number, animal);
    kart.traverse((part) => { if (part.isMesh && part.name !== 'contact') part.castShadow = true; });
    kart.userData = { type, animal, paint: PAINTS[paintKey] };

    return kart;
}

export { K, loft, rbox, limb, tube, ball, wheel, wheels, roundel, steering, driver, headIn, contact, both };
