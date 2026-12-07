import * as THREE from 'three';
import { mergeGeometries, toCreasedNormals } from 'three/addons/utils/BufferGeometryUtils.js';

/*
 | The car.
 |
 | A rally hatchback in white with a blue band and amber detail: SmartCreative's
 | own colours, on a car that is nobody's but ours. It is drawn here, in code,
 | from a side view pushed out to the car's width and rounded at the edges, so
 | there is still no model file.
 |
 | Everything of one material is welded into one mesh. The car is forty-odd
 | pieces and is drawn twice a frame, once for the picture and once for its
 | shadow; as separate meshes that is eighty draw calls for one car.
 |
 | The body leans and dips with what the car is doing and the wheels turn at the
 | speed of the road. None of that feeds back into the driving model; it is there
 | because a car that slides without leaning looks like it is on rails.
 */

const WHITE = 0xf3f5f8;
const BLUE = 0x1e3a8a;
const AMBER = 0xf5a524;
const GLASS = 0x1b2733;
const TRIM = 0x17191d;
const TYRE = 0x131416;
const FLAP = 0xc22a26;

const WHEEL = 0.34; // radius, metres
const AXLE = WHEEL;
const TRACK = 0.79; // half the distance between the wheels of one axle
const FRONT = 1.3;
const REAR = -1.28;

/**
 | @param sky  what the paint and glass reflect, from sky.js; may be null
 */
/**
 | @param sky         what the paint and glass reflect
 | @param conditions  from conditions.js; at dusk and at night the lamps are lit
 */
export function buildCar(sky, conditions = {}) {
    const group = new THREE.Group();
    const body = new THREE.Group();

    const gloss = (hex, roughness, metalness) =>
        new THREE.MeshStandardMaterial({ color: hex, roughness, metalness, envMap: sky, envMapIntensity: 1 });

    const materials = {
        white: gloss(WHITE, 0.3, 0.2),
        blue: gloss(BLUE, 0.32, 0.25),
        amber: gloss(AMBER, 0.35, 0.15),
        trim: gloss(TRIM, 0.7, 0),
        flap: gloss(FLAP, 0.8, 0),
        glass: gloss(GLASS, 0.06, 0.85),
        lamp: new THREE.MeshBasicMaterial({ color: 0xfff4d0 }),
    };

    materials.glass.side = THREE.DoubleSide;

    const parts = { white: [], blue: [], amber: [], trim: [], flap: [], glass: [], lamp: [] };

    const box = (into, width, height, length, x, y, z) => {
        parts[into].push(new THREE.BoxGeometry(width, height, length).translate(x, y, z));
    };

    // Forward is +z. The two big pieces first: everything below the windows,
    // and the cabin above them.
    parts.white.push(pushedOut(shell(), 1.78, 0.07));
    parts.white.push(pushedOut(cabin(), 1.56, 0.06));

    // Glass, a hair proud of the cabin it sits on.
    parts.glass.push(pane(0.86, 0.88, 0.22, 1.36, 0.6, 0.8, 0.66, 0.12, 0.9)); // windscreen
    parts.glass.push(pane(-1.42, 1.28, -1.78, 0.9, -0.726, 0.688, 0.62, 0.1, 0.84)); // rear window

    for (const side of [-1, 1]) {
        parts.glass.push(sideWindow([[0.62, 0.98], [0.2, 1.3], [-0.3, 1.32], [-0.3, 0.98]], side * 0.786));
        parts.glass.push(sideWindow([[-0.4, 0.98], [-0.4, 1.32], [-1.1, 1.3], [-1.46, 0.98]], side * 0.786));
    }

    // Livery.
    for (const side of [-1, 1]) {
        box('blue', 0.03, 0.2, 1.46, side * 0.885, 0.5, 0.01); // band along the sills
        box('amber', 0.03, 0.04, 1.46, side * 0.885, 0.63, 0.01);
        box('blue', 0.03, 0.34, 0.5, side * 0.885, 0.74, -1.5); // rear quarter
        box('trim', 0.16, 0.1, 0.09, side * 0.93, 1.0, 0.6); // door mirror
        box('flap', 0.3, 0.26, 0.03, side * 0.76, 0.24, REAR - 0.5); // mud flaps
        box('flap', 0.3, 0.22, 0.03, side * 0.76, 0.26, FRONT - 0.5);
        box('blue', 0.06, 0.18, 0.2, side * 0.56, 1.44, -1.5); // wing stands
    }

    box('amber', 0.44, 0.02, 1.1, 0, 1.487, -0.5); // stripe over the roof
    box('trim', 0.3, 0.06, 0.32, 0, 1.51, 0.02); // roof vent
    box('blue', 1.52, 0.05, 0.3, 0, 1.55, -1.52); // rear wing
    box('trim', 1.7, 0.07, 0.32, 0, 0.27, 1.84); // front splitter
    box('trim', 1.06, 0.15, 0.06, 0, 0.5, 2.02); // grille
    box('trim', 1.7, 0.14, 0.08, 0, 0.4, -2.02); // rear bumper insert
    box('blue', 0.74, 0.14, 0.05, 0, 0.78, -2.01); // band across the tailgate, between the lights
    box('lamp', 0.38, 0.12, 0.06, -0.62, 0.7, 2.0); // headlights
    box('lamp', 0.38, 0.12, 0.06, 0.62, 0.7, 2.0);

    // A pod of four round lamps on the bonnet, as a night stage needs.
    for (const x of [-0.5, -0.17, 0.17, 0.5]) {
        parts.trim.push(new THREE.CylinderGeometry(0.13, 0.12, 0.12, 12).rotateX(Math.PI / 2).translate(x, 0.92, 1.66));
        parts.lamp.push(new THREE.CylinderGeometry(0.105, 0.105, 0.02, 12).rotateX(Math.PI / 2).translate(x, 0.92, 1.725));
    }

    parts.trim.push(new THREE.CylinderGeometry(0.05, 0.05, 0.2, 8).rotateX(Math.PI / 2).translate(0.5, 0.3, -1.98)); // exhaust

    for (const [name, pieces] of Object.entries(parts)) {
        const mesh = new THREE.Mesh(weld(pieces), materials[name]);

        mesh.castShadow = name !== 'lamp';
        body.add(mesh);
    }

    // Tail lights are on their own so they can brighten under braking.
    const tail = new THREE.MeshBasicMaterial({ color: 0x8a1414 });
    const tailLights = new THREE.Mesh(
        weld([
            new THREE.BoxGeometry(0.42, 0.14, 0.06).translate(-0.6, 0.78, -2.0),
            new THREE.BoxGeometry(0.42, 0.14, 0.06).translate(0.6, 0.78, -2.0),
            new THREE.BoxGeometry(0.5, 0.04, 0.04).translate(0, 1.36, -1.5),
        ]),
        tail,
    );

    body.add(tailLights);
    group.add(body);

    /*
     | Headlights: one light for the pair and the bonnet pod together. Two would
     | cost twice as much in every pixel of the road for a difference nobody
     | sees from behind the car. Not a shadow caster, for the same reason.
     |
     | Made only when it is dark enough to need them. A light added or taken
     | away later would rebuild every material in the scene mid-run.
     */
    if (conditions.lamps > 0) {
        const beam = new THREE.SpotLight(0xfff1d6, 1400 * conditions.lamps, 0, 0.52, 0.55, 2);

        beam.position.set(0, 1.0, 1.7);
        beam.target.position.set(0, -0.6, 26);
        group.add(beam, beam.target);

        // The road just in front, which the beam passes over.
        const spill = new THREE.PointLight(0xfff1d6, 18 * conditions.lamps, 14, 2);

        spill.position.set(0, 1.2, 3.6);
        group.add(spill);
    }

    const wheels = buildWheels(group, materials);

    // A dark patch under the car. With real shadows on it is only the darkness
    // right under the floor that a shadow map is too coarse to give; with them
    // off it is the whole shadow.
    const patch = new THREE.MeshBasicMaterial({ color: 0x000000, transparent: true, opacity: 0.3, depthWrite: false });
    const blob = new THREE.Mesh(new THREE.CircleGeometry(2.3, 18).rotateX(-Math.PI / 2).scale(0.54, 1, 1), patch);

    blob.position.y = 0.04;
    group.add(blob);

    let roll = 0;
    let dip = 0;
    let spin = 0;
    let brake = 0;

    /**
     | @param pose     { x, y, z, heading, pitch, steer, lean, dip, forward, braking }
     | @param seconds  since the last frame, for easing the lean
     */
    function update(pose, seconds) {
        group.position.set(pose.x, pose.y, pose.z);
        group.rotation.set(0, 0, 0);
        group.rotateY(pose.heading);
        group.rotateX(-pose.pitch);

        const ease = Math.min(1, seconds * 8);

        roll += (clamp(pose.lean || 0, -0.14, 0.14) - roll) * ease;
        dip += (clamp(pose.dip || 0, -0.05, 0.05) - dip) * ease;
        body.rotation.set(dip, 0, roll);

        // Kept within one turn: a float that only ever grows loses the small
        // angles after a long enough run.
        spin = (spin + ((pose.forward || 0) / WHEEL) * seconds) % (Math.PI * 2);

        for (const { pivot, roller, steers } of wheels) {
            pivot.rotation.y = steers ? pose.steer * 0.45 : 0;
            roller.rotation.x = spin;
        }

        brake += ((pose.braking ? 1 : 0) - brake) * Math.min(1, seconds * 18);
        tail.color.setRGB(0.25 + brake * 0.75, 0.012 + brake * 0.05, 0.012 + brake * 0.03);
    }

    /** Real shadows on or off; the patch under the car makes up the difference. */
    function shadows(on) {
        patch.opacity = on ? 0.2 : 0.3;
        blob.scale.setScalar(on ? 0.82 : 1);
    }

    return { group, update, shadows };
}

/* -------------------------------------------------------------------------
 | Body
 * ---------------------------------------------------------------------- */

/** Side view of everything below the windows, with the wheel arches cut out. */
function shell() {
    const floor = 0.3;
    const arch = 0.48;
    const dip = Math.asin((AXLE - floor) / arch);
    const reach = Math.cos(dip) * arch;
    const side = new THREE.Shape();

    side.moveTo(-1.93, floor);

    for (const axle of [REAR, FRONT]) {
        side.lineTo(axle - reach, floor);
        side.absarc(axle, AXLE, arch, Math.PI + dip, -dip, true);
    }

    side.lineTo(1.84, floor);
    side.quadraticCurveTo(1.97, 0.32, 1.96, 0.52); // front bumper
    side.lineTo(1.93, 0.7);
    side.quadraticCurveTo(1.5, 0.87, 0.78, 0.9); // bonnet
    side.lineTo(-1.5, 0.94);
    side.quadraticCurveTo(-1.93, 0.94, -1.95, 0.8); // tail
    side.lineTo(-1.96, 0.45);
    side.quadraticCurveTo(-1.97, floor, -1.93, floor);

    return side;
}

/** Side view of the cabin: raked screen, a roof that falls a little, a hatch. */
function cabin() {
    const side = new THREE.Shape();

    side.moveTo(0.86, 0.88);
    side.lineTo(0.22, 1.36);
    side.quadraticCurveTo(0.1, 1.42, -0.1, 1.43);
    side.lineTo(-1.15, 1.4);
    side.quadraticCurveTo(-1.32, 1.39, -1.42, 1.28);
    side.lineTo(-1.78, 0.9);
    side.closePath();

    return side;
}

/**
 | A side view pushed out to a width, with its edges rounded.
 |
 | The side view is drawn with the car's length across and its height up; pushing
 | it out gives it a depth, which is then turned to lie across the car.
 */
function pushedOut(side, width, round) {
    const depth = width - round * 2;
    const solid = new THREE.ExtrudeGeometry(side, {
        depth,
        bevelEnabled: true,
        bevelThickness: round,
        bevelSize: round,
        bevelSegments: 3,
        curveSegments: 10,
    });

    solid.translate(0, 0, -depth / 2);
    solid.rotateY(-Math.PI / 2);

    // Rounded where two faces meet at a shallow angle, sharp where they do not:
    // the bonnet rolls into the wing, the bottom of a door stays an edge.
    return toCreasedNormals(solid, (40 * Math.PI) / 180);
}

/**
 | A flat piece of glass across the car, lying on a sloping part of the cabin.
 |
 | @param z0,y0,z1,y1  the slope, bottom to top, as drawn in cabin()
 | @param nz,ny        which way that slope faces
 | @param half         half the width of the glass
 | @param from,to      how far along the slope the glass starts and stops, 0 to 1
 */
function pane(z0, y0, z1, y1, nz, ny, half, from, to) {
    const proud = 0.068;
    const at = (t, x) => [x, y0 + (y1 - y0) * t + ny * proud, z0 + (z1 - z0) * t + nz * proud];

    return quad(at(from, -half), at(from, half), at(to, half * 0.92), at(to, -half * 0.92), [0, ny, nz]);
}

/** A side window, from its corners in the side view. */
function sideWindow(corners, x) {
    const [a, b, c, d] = corners.map(([z, y]) => [x, y, z]);

    return quad(a, b, c, d, [Math.sign(x), 0, 0]);
}

function quad(a, b, c, d, normal) {
    const geometry = new THREE.BufferGeometry();

    // Wound so its front is the side `normal` points out of, whichever order the
    // corners came in. Glass is lit from both sides, and a pane wound backwards
    // is lit as if the sun were inside the car.
    const facing =
        ((b[1] - a[1]) * (c[2] - a[2]) - (b[2] - a[2]) * (c[1] - a[1])) * normal[0] +
        ((b[2] - a[2]) * (c[0] - a[0]) - (b[0] - a[0]) * (c[2] - a[2])) * normal[1] +
        ((b[0] - a[0]) * (c[1] - a[1]) - (b[1] - a[1]) * (c[0] - a[0])) * normal[2];

    if (facing < 0) {
        [b, d] = [d, b];
    }

    geometry.setAttribute('position', new THREE.Float32BufferAttribute([...a, ...b, ...c, ...a, ...c, ...d], 3));
    geometry.setAttribute('normal', new THREE.Float32BufferAttribute(Array(6).fill(normal).flat(), 3));
    geometry.setAttribute('uv', new THREE.Float32BufferAttribute([0, 0, 1, 0, 1, 1, 0, 0, 1, 1, 0, 1], 2));

    return geometry;
}

/** Several pieces as one geometry. They must agree on what they carry, so each is unpacked first. */
function weld(pieces) {
    return mergeGeometries(
        pieces.map((piece) => {
            const loose = piece.index ? piece.toNonIndexed() : piece;

            for (const name of Object.keys(loose.attributes)) {
                if (name !== 'position' && name !== 'normal' && name !== 'uv') {
                    loose.deleteAttribute(name);
                }
            }

            return loose;
        }),
    );
}

/* -------------------------------------------------------------------------
 | Wheels
 * ---------------------------------------------------------------------- */

function buildWheels(group, materials) {
    const tyre = new THREE.MeshStandardMaterial({ color: TYRE, roughness: 0.92, metalness: 0 });
    const rim = new THREE.MeshStandardMaterial({ map: alloy(), roughness: 0.4, metalness: 0.5, envMap: materials.white.envMap });

    const tread = new THREE.CylinderGeometry(WHEEL, WHEEL, 0.25, 20).rotateZ(Math.PI / 2);
    const face = new THREE.CircleGeometry(0.235, 20);
    const wheels = [];

    for (const [x, z, steers] of [[-TRACK, FRONT, true], [TRACK, FRONT, true], [-TRACK, REAR, false], [TRACK, REAR, false]]) {
        const pivot = new THREE.Group();
        const roller = new THREE.Group();
        const rubber = new THREE.Mesh(tread, tyre);

        rubber.castShadow = true;
        roller.add(rubber);

        // The same alloy on both faces: the inner one is seen through the arch
        // from across the car.
        for (const side of [-1, 1]) {
            const disc = new THREE.Mesh(face, rim);

            disc.rotation.y = (side * Math.PI) / 2;
            disc.position.x = side * 0.128;
            roller.add(disc);
        }

        pivot.position.set(x, AXLE, z);
        pivot.add(roller);
        group.add(pivot);
        wheels.push({ pivot, roller, steers });
    }

    return wheels;
}

/** A five-spoke alloy, drawn once and stuck on all eight wheel faces. */
function alloy() {
    const size = 128;
    const canvas = document.createElement('canvas');

    canvas.width = size;
    canvas.height = size;

    const context = canvas.getContext('2d');
    const middle = size / 2;

    context.fillStyle = '#0c0d0f';
    context.fillRect(0, 0, size, size);

    context.strokeStyle = '#c9ced6';
    context.lineWidth = 9;
    context.beginPath();
    context.arc(middle, middle, middle - 6, 0, Math.PI * 2);
    context.stroke();

    context.lineCap = 'round';
    context.lineWidth = 15;

    for (let spoke = 0; spoke < 5; spoke++) {
        const angle = (spoke / 5) * Math.PI * 2;

        context.beginPath();
        context.moveTo(middle, middle);
        context.lineTo(middle + Math.cos(angle) * (middle - 10), middle + Math.sin(angle) * (middle - 10));
        context.stroke();
    }

    context.fillStyle = '#e3e7ec';
    context.beginPath();
    context.arc(middle, middle, 15, 0, Math.PI * 2);
    context.fill();

    context.fillStyle = '#1e3a8a';
    context.beginPath();
    context.arc(middle, middle, 7, 0, Math.PI * 2);
    context.fill();

    const texture = new THREE.CanvasTexture(canvas);

    texture.colorSpace = THREE.SRGBColorSpace;

    return texture;
}

function clamp(value, low, high) {
    return value < low ? low : value > high ? high : value;
}
