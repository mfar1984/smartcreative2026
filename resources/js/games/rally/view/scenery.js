import * as THREE from 'three';
import { mergeGeometries, mergeVertices } from 'three/addons/utils/BufferGeometryUtils.js';

import { mulberry32 } from '../sim/terrain.js';

/*
 | Everything beside the road: trees, bushes, rocks, marker posts on the bends,
 | straw bales on the tight ones, people watching, and the arches over the start
 | and the finish.
 |
 | All of it is built in code from cones, cylinders and balls pushed out of
 | shape. There is not one model or image file in the game, which is why there is
 | nothing to license and nothing to download before the first run.
 |
 | Placed from the stage's seed, never Math.random: on a stage people drive more
 | than once, the tree on the outside of the third bend is how they learn it.
 */

const TREE_CLEARANCE = 9; // metres from any road before a tree may stand
const BEND = 1 / 110; // a bend tighter than this radius gets marker posts
const TIGHT = 1 / 45; // and one tighter than this gets bales as well
const CROWDS = 7; // groups of people along a stage, at most

// The leaf texture is multiplied in and is darker than it is light.
const LEAF_GAIN = 1.7;

export function buildScenery(stage, survey, ground, textures, conditions = {}) {
    const group = new THREE.Group();
    const random = mulberry32(stage.seed ^ 0x7ee5);

    for (const mesh of trees(survey, ground, random, textures, conditions)) {
        group.add(mesh);
    }

    // Under snow the bushes are buried and the rocks are white humps.
    if (!conditions.snow) {
        group.add(bushes(survey, ground, random, textures));
    }

    group.add(rocks(survey, ground, random, textures, conditions));
    group.add(markers(stage, conditions));
    group.add(bales(stage, survey, ground));

    // Their own generator, so adding them moved none of the trees people
    // have learned the stage by.
    group.add(crowds(stage, survey, ground, mulberry32(stage.seed ^ 0xc40d)));
    // A little way down the road: on the line itself it would be over the
    // waiting car and fill the screen.
    group.add(arch(stage, 22, 'START', 0x1e3a8a));
    group.add(arch(stage, stage.length, 'FINISH', 0xf5a524));

    return group;
}

function trees(survey, ground, random, textures, conditions) {
    const firs = [];
    const oaks = [];

    // Along both sides of the road, thinning with distance from it.
    for (const [x, z, , heading] of survey.samples) {
        for (const side of [-1, 1]) {
            if (random() > 0.62) {
                continue;
            }

            const out = TREE_CLEARANCE + 2 + random() * random() * 70;
            const along = (random() - 0.5) * 8;
            const tx = x + Math.cos(heading) * out * side + Math.sin(heading) * along;
            const tz = z - Math.sin(heading) * out * side + Math.cos(heading) * along;

            // Checked against every road, not just this one: the far leg of a
            // bend is a road too, and a tree must not land on it.
            if (survey.nearest(tx, tz).distance < TREE_CLEARANCE) {
                continue;
            }

            // In stands rather than shuffled: a wood is mostly one kind of tree
            // for a while and then mostly another.
            const stand = Math.sin(tx * 0.021 + 0.7) * Math.cos(tz * 0.017 - 1.1);

            (stand + (random() - 0.5) * 0.7 > 0.18 ? oaks : firs).push([tx, tz]);
        }
    }

    const material = new THREE.MeshLambertMaterial({ vertexColors: true, map: textures.leaves });

    // In snow nothing has turned, and everything is a little paler with frost.
    const frost = conditions.snow ? { autumn: 0, pale: 1.18 } : null;

    return [
        scatter(firGeometry(), material, firs, ground, random, { low: 0.8, high: 1.7, tall: 0.4, autumn: 0.05, ...frost }),
        scatter(oakGeometry(), material, oaks, ground, random, { low: 0.75, high: 1.5, tall: 0.25, autumn: 0.16, ...frost }),
    ];
}

/** One mesh drawn at every spot, each a little different in size, turn and shade. */
function scatter(geometry, material, spots, ground, random, vary) {
    const mesh = new THREE.InstancedMesh(geometry, material, spots.length);
    const matrix = new THREE.Matrix4();
    const turn = new THREE.Quaternion();
    const lean = new THREE.Euler();
    const size = new THREE.Vector3();
    const place = new THREE.Vector3();
    const tint = new THREE.Color();

    spots.forEach(([x, z], index) => {
        const scale = vary.low + random() * (vary.high - vary.low);

        place.set(x, ground.groundAt(x, z) - 0.2, z);
        // Nothing that grows stands dead upright.
        lean.set((random() - 0.5) * 0.09, random() * Math.PI * 2, (random() - 0.5) * 0.09);
        turn.setFromEuler(lean);
        size.set(scale, scale * (1 - vary.tall / 2 + random() * vary.tall), scale);
        matrix.compose(place, turn, size);
        mesh.setMatrixAt(index, matrix);

        // Most are the same green; a few have turned, so the wall of trees
        // does not read as wallpaper.
        tint.setHex(random() < vary.autumn ? 0xe0a94a : 0xffffff).multiplyScalar((0.78 + random() * 0.34) * (vary.pale || 1));
        mesh.setColorAt(index, tint);
    });

    mesh.instanceMatrix.needsUpdate = true;

    if (mesh.instanceColor) {
        mesh.instanceColor.needsUpdate = true;
    }

    // Instances are spread over the whole stage, so the mesh's own bounding
    // sphere (one tree at the origin) would have the lot culled.
    mesh.frustumCulled = false;
    mesh.castShadow = true;

    return mesh;
}

/** A fir: a trunk and five skirts of branches, each drooping over the one below. */
function firGeometry() {
    const pieces = [shaded(new THREE.CylinderGeometry(0.16, 0.3, 2.2, 6).translate(0, 1.1, 0), 0x5a4230, 0x6e5238, 0, 2.2, 1)];
    const tiers = [
        [1.9, 2.3, 1.3],
        [1.6, 2.1, 2.5],
        [1.25, 1.9, 3.6],
        [0.9, 1.7, 4.6],
        [0.55, 1.5, 5.5],
    ];

    tiers.forEach(([radius, height, base], tier) => {
        const skirt = new THREE.ConeGeometry(radius, height, 9, 1, true);
        const position = skirt.getAttribute('position');
        const uv = skirt.getAttribute('uv');

        // An uneven hem. Worked out from the angle and not at random, because a
        // cone has two copies of the vertices along its seam and they must move
        // together or the seam opens.
        for (let index = 0; index < position.count; index++) {
            const x = position.getX(index);
            const z = position.getZ(index);
            const angle = Math.atan2(z, x);
            const wobble = 1 + 0.16 * Math.sin(angle * 3 + tier * 1.9) + 0.08 * Math.sin(angle * 7 + tier);

            position.setX(index, x * wobble);
            position.setZ(index, z * wobble);
            uv.setXY(index, uv.getX(index) * 3, uv.getY(index) * 1.5 + tier * 0.37);
        }

        skirt.translate(0, base + height / 2, 0);
        // Dark in under the branches, lighter out at the tips of the tier above.
        pieces.push(shaded(skirt, 0x27573a, 0x55934f, base, base + height, LEAF_GAIN));
    });

    return mergeGeometries(pieces);
}

/** A broadleaf: a trunk and three lumps of crown. */
function oakGeometry() {
    return mergeGeometries([
        shaded(new THREE.CylinderGeometry(0.2, 0.34, 2.6, 6).translate(0, 1.3, 0), 0x51402f, 0x6a543c, 0, 2.6, 1),
        lump(2.1, 0.85, 0, 4.1, 0, 1),
        lump(1.35, 0.9, 1.3, 3.5, 0.5, 2),
        lump(1.2, 0.9, -1.1, 3.4, -0.8, 3),
    ]);
}

/**
 | A rounded mass of leaves: a ball, pushed in and out until it is not a ball.
 |
 | @param radius, squash  its size, and how much shorter than wide
 | @param x, y, z         where its middle is
 | @param seed            so no two lumps are the same shape
 */
function lump(radius, squash, x, y, z, seed, low = 0x275a2f, high = 0x6aa04d) {
    const ball = mergeVertices(stripped(new THREE.IcosahedronGeometry(1, 1)));
    const position = ball.getAttribute('position');
    const uvs = new Float32Array(position.count * 2);

    for (let index = 0; index < position.count; index++) {
        const px = position.getX(index);
        const py = position.getY(index);
        const pz = position.getZ(index);
        const push = 1 + 0.2 * Math.sin(px * 3.1 + seed * 2.3) * Math.cos(pz * 2.7 - seed) + 0.14 * Math.sin(py * 4.3 + seed * 1.7);

        position.setXYZ(index, px * push * radius, py * push * radius * squash, pz * push * radius);

        uvs[index * 2] = (Math.atan2(pz, px) / Math.PI) * 1.5 + seed * 0.31;
        uvs[index * 2 + 1] = py * 0.9 + seed * 0.17;
    }

    ball.setAttribute('uv', new THREE.BufferAttribute(uvs, 2));
    ball.computeVertexNormals();
    ball.translate(x, y, z);

    return shaded(ball, low, high, y - radius * squash, y + radius * squash, LEAF_GAIN);
}

function bushes(survey, ground, random, textures) {
    const spots = [];

    for (const [x, z, , heading] of survey.samples) {
        if (random() > 0.5) {
            continue;
        }

        const side = random() < 0.5 ? -1 : 1;
        const out = 7.5 + random() * random() * 34;
        const along = (random() - 0.5) * 5;
        const bx = x + Math.cos(heading) * out * side + Math.sin(heading) * along;
        const bz = z - Math.sin(heading) * out * side + Math.cos(heading) * along;

        if (survey.nearest(bx, bz).distance >= 7) {
            spots.push([bx, bz]);
        }
    }

    const mesh = scatter(
        lump(1, 0.7, 0, 0.45, 0, 5, 0x2c5a2a, 0x7fa650),
        new THREE.MeshLambertMaterial({ vertexColors: true, map: textures.leaves }),
        spots,
        ground,
        random,
        { low: 0.5, high: 1.5, tall: 0.5, autumn: 0.1 },
    );

    // Too low and too many to be worth a place in the shadow map.
    mesh.castShadow = false;

    return mesh;
}

function rocks(survey, ground, random, textures, conditions) {
    const spots = [];

    for (const [x, z, , heading] of survey.samples) {
        if (random() > 0.07) {
            continue;
        }

        const side = random() < 0.5 ? -1 : 1;
        const out = 7 + random() * 30;
        const rx = x + Math.cos(heading) * out * side;
        const rz = z - Math.sin(heading) * out * side;

        if (survey.nearest(rx, rz).distance >= 6.5) {
            spots.push([rx, rz]);
        }
    }

    const mesh = new THREE.InstancedMesh(
        new THREE.DodecahedronGeometry(1, 0),
        new THREE.MeshLambertMaterial({ color: conditions.snow ? 0xe9eef2 : 0xaeb0aa, flatShading: true, map: textures.stone }),
        spots.length,
    );

    const matrix = new THREE.Matrix4();
    const turn = new THREE.Quaternion();
    const euler = new THREE.Euler();
    const size = new THREE.Vector3();
    const place = new THREE.Vector3();

    spots.forEach(([x, z], index) => {
        const scale = 0.5 + random() * 1.4;

        place.set(x, ground.groundAt(x, z) + scale * 0.15, z);
        euler.set(random() * 3, random() * 3, random() * 3);
        turn.setFromEuler(euler);
        size.set(scale, scale * 0.7, scale);
        matrix.compose(place, turn, size);
        mesh.setMatrixAt(index, matrix);
    });

    mesh.instanceMatrix.needsUpdate = true;
    mesh.frustumCulled = false;
    mesh.castShadow = true;

    return mesh;
}

/**
 | Red and white posts on the outside of every real bend.
 |
 | They are the one piece of scenery that is also information: at speed, and at
 | night, a line of posts is how a bend is read before the road itself can be.
 | Each carries a reflector, which is drawn unlit: in the dark it is the
 | brightest thing ahead, as a real one is in a car's lamps.
 */
function markers(stage, conditions) {
    const curvature = stage.curvatures();
    const spots = [];
    const edge = stage.width / 2 + 1.4;

    for (let index = 2; index < stage.last; index += 2) {
        if (Math.abs(curvature[index]) < BEND) {
            continue;
        }

        const road = stage.pointAt(index * stage.step);
        const outside = curvature[index] > 0 ? -1 : 1; // bends right, so the outside is the left

        spots.push([
            road.x + Math.cos(road.heading) * edge * outside,
            road.y,
            road.z - Math.sin(road.heading) * edge * outside,
        ]);
    }

    const mesh = new THREE.InstancedMesh(
        new THREE.BoxGeometry(0.22, 1.1, 0.22).translate(0, 0.45, 0),
        new THREE.MeshLambertMaterial({ flatShading: true }),
        spots.length,
    );

    const matrix = new THREE.Matrix4();
    const colour = new THREE.Color();

    spots.forEach(([x, y, z], index) => {
        matrix.makeTranslation(x, y, z);
        mesh.setMatrixAt(index, matrix);
        mesh.setColorAt(index, colour.setHex(index % 2 === 0 ? 0xd7342f : 0xf4f1e6));
    });

    mesh.instanceMatrix.needsUpdate = true;

    if (mesh.instanceColor) {
        mesh.instanceColor.needsUpdate = true;
    }

    mesh.frustumCulled = false;
    mesh.castShadow = true;

    const shine = conditions.lamps > 0 ? 1 + conditions.lamps * 0.9 : 0.8;
    const reflectors = new THREE.InstancedMesh(
        new THREE.BoxGeometry(0.16, 0.14, 0.26).translate(0, 0.86, 0),
        new THREE.MeshBasicMaterial({ color: new THREE.Color(1, 0.86, 0.55).multiplyScalar(shine) }),
        spots.length,
    );

    spots.forEach(([x, y, z], index) => {
        matrix.makeTranslation(x, y, z);
        reflectors.setMatrixAt(index, matrix);
    });

    reflectors.instanceMatrix.needsUpdate = true;
    reflectors.frustumCulled = false;

    const both = new THREE.Group();

    both.add(mesh, reflectors);

    return both;
}

/**
 | Straw bales along the outside of the tightest bends, where a car that runs
 | wide would go.
 |
 | Out past the shoulder, so they are seen and not hit: the car is put back on
 | the road before it would reach them.
 */
function bales(stage, survey, ground) {
    const curvature = stage.curvatures();
    const spots = [];
    const out = stage.width / 2 + 5.5;

    for (let index = 1; index < stage.last; index++) {
        if (Math.abs(curvature[index]) < TIGHT) {
            continue;
        }

        const road = stage.pointAt(index * stage.step);
        const outside = curvature[index] > 0 ? -1 : 1;
        const x = road.x + Math.cos(road.heading) * out * outside;
        const z = road.z - Math.sin(road.heading) * out * outside;

        // Not on the far leg of a hairpin.
        if (survey.nearest(x, z).distance < out - 0.5) {
            continue;
        }

        spots.push([x, z, road.heading]);
    }

    const mesh = new THREE.InstancedMesh(
        new THREE.BoxGeometry(0.75, 0.6, 1.25).translate(0, 0.3, 0),
        new THREE.MeshLambertMaterial({ color: 0xd8b860, flatShading: true }),
        spots.length,
    );

    const matrix = new THREE.Matrix4();
    const turn = new THREE.Quaternion();
    const up = new THREE.Vector3(0, 1, 0);
    const place = new THREE.Vector3();
    const size = new THREE.Vector3(1, 1, 1);

    spots.forEach(([x, z, heading], index) => {
        place.set(x, ground.groundAt(x, z), z);
        turn.setFromAxisAngle(up, heading);
        matrix.compose(place, turn, size);
        mesh.setMatrixAt(index, matrix);
    });

    mesh.instanceMatrix.needsUpdate = true;
    mesh.frustumCulled = false;
    mesh.castShadow = true;

    return mesh;
}

/**
 | People watching: a crowd either side of the start and the finish, and a few
 | groups on the inside of bends along the way, all facing the road.
 |
 | A body, legs and a head, built from three plain shapes. The shirts take a
 | colour each, so a crowd reads as people and not as a fence.
 */
function crowds(stage, survey, ground, random) {
    const curvature = stage.curvatures();
    const places = [];

    // Either side of both ends: just past the start arch, where the car is
    // first seen to go, and around the finish.
    for (const distance of [36, stage.length + 18]) {
        places.push({ distance, side: -1, size: 14 });
        places.push({ distance, side: 1, size: 14 });
    }

    // The inside of a bend, well apart from one another.
    let lastAt = 0;

    for (let index = 0; index < stage.last && places.length < CROWDS + 4; index++) {
        const distance = index * stage.step;

        if (Math.abs(curvature[index]) < 1 / 60 || distance < 200 || distance > stage.length - 150 || distance - lastAt < 260) {
            continue;
        }

        if (random() < 0.45) {
            continue;
        }

        places.push({ distance, side: curvature[index] > 0 ? 1 : -1, size: 6 + Math.floor(random() * 9) });
        lastAt = distance;
    }

    const people = [];

    for (const { distance, side, size } of places) {
        const road = stage.pointAt(distance);

        for (let person = 0; person < size; person++) {
            const out = 13 + random() * 6;
            const along = (random() - 0.5) * 16;
            const x = road.x + Math.cos(road.heading) * out * side + Math.sin(road.heading) * along;
            const z = road.z - Math.sin(road.heading) * out * side + Math.cos(road.heading) * along;
            const nearest = survey.nearest(x, z);

            if (nearest.distance < 11) {
                continue;
            }

            // Looking at the road, give or take.
            const facing = Math.atan2(road.x - x, road.z - z) + (random() - 0.5) * 0.8;

            people.push([x, z, facing, 0.92 + random() * 0.16]);
        }
    }

    const shirts = [0xd7342f, 0x1e3a8a, 0xf5a524, 0xf4f1e6, 0x2f7d4f, 0x222831, 0x7b4fb0, 0x3fa7d6];
    const bodies = new THREE.InstancedMesh(
        new THREE.CylinderGeometry(0.2, 0.25, 0.72, 7).translate(0, 1.08, 0),
        new THREE.MeshLambertMaterial({ color: 0xffffff }),
        people.length,
    );
    const rest = new THREE.InstancedMesh(
        mergeGeometries([
            colour(new THREE.CylinderGeometry(0.17, 0.15, 0.74, 6).translate(0, 0.37, 0), 0x2b2f3a),
            colour(new THREE.SphereGeometry(0.14, 8, 6).translate(0, 1.6, 0), 0xc89a76),
        ]),
        new THREE.MeshLambertMaterial({ vertexColors: true }),
        people.length,
    );

    const matrix = new THREE.Matrix4();
    const turn = new THREE.Quaternion();
    const up = new THREE.Vector3(0, 1, 0);
    const place = new THREE.Vector3();
    const size = new THREE.Vector3();
    const shirt = new THREE.Color();

    people.forEach(([x, z, facing, height], index) => {
        place.set(x, ground.groundAt(x, z), z);
        turn.setFromAxisAngle(up, facing);
        size.set(1, height, 1);
        matrix.compose(place, turn, size);
        bodies.setMatrixAt(index, matrix);
        rest.setMatrixAt(index, matrix);
        bodies.setColorAt(index, shirt.setHex(shirts[Math.floor(random() * shirts.length)]));
    });

    const group = new THREE.Group();

    for (const mesh of [bodies, rest]) {
        mesh.instanceMatrix.needsUpdate = true;
        mesh.frustumCulled = false;
        mesh.castShadow = true;
        group.add(mesh);
    }

    if (bodies.instanceColor) {
        bodies.instanceColor.needsUpdate = true;
    }

    return group;
}

/** One flat colour on every vertex, so pieces of different colours can be merged. */
function colour(geometry, hex) {
    const tone = new THREE.Color(hex);
    const position = geometry.getAttribute('position');
    const colours = new Float32Array(position.count * 3);

    for (let index = 0; index < position.count; index++) {
        colours.set([tone.r, tone.g, tone.b], index * 3);
    }

    geometry.setAttribute('color', new THREE.BufferAttribute(colours, 3));

    return geometry;
}

/** Two posts and a banner across the road. */
function arch(stage, distance, label, hex) {
    const road = stage.pointAt(distance);
    const group = new THREE.Group();
    const span = stage.width + 3;
    const post = new THREE.MeshLambertMaterial({ color: hex, flatShading: true });

    for (const side of [-1, 1]) {
        const leg = new THREE.Mesh(new THREE.BoxGeometry(0.6, 6, 0.6), post);

        leg.position.set((side * span) / 2, 3, 0);
        leg.castShadow = true;
        group.add(leg);
    }

    const banner = new THREE.Mesh(
        new THREE.BoxGeometry(span + 0.6, 1.5, 0.5),
        // The label is only on the faces looking down the road; the ends, top
        // and bottom are plain.
        [post, post, post, post, lettering(label, hex), lettering(label, hex)],
    );

    banner.position.set(0, 5.6, 0);
    banner.castShadow = true;
    group.add(banner);

    group.position.set(road.x, road.y, road.z);
    group.rotation.y = road.heading;

    return group;
}

/** The word on an arch, drawn onto a canvas so no image file is needed. */
function lettering(label, hex) {
    const canvas = document.createElement('canvas');

    canvas.width = 512;
    canvas.height = 64;

    const context = canvas.getContext('2d');

    context.fillStyle = '#' + hex.toString(16).padStart(6, '0');
    context.fillRect(0, 0, canvas.width, canvas.height);
    context.fillStyle = '#ffffff';
    context.font = '800 44px system-ui, sans-serif';
    context.textAlign = 'center';
    context.textBaseline = 'middle';

    // Written backwards on purpose. The world is drawn mirrored (see scene.js),
    // which turns this the right way round again.
    context.translate(canvas.width, 0);
    context.scale(-1, 1);
    context.fillText(label, canvas.width / 2, canvas.height / 2 + 2);

    const texture = new THREE.CanvasTexture(canvas);

    texture.colorSpace = THREE.SRGBColorSpace;

    return new THREE.MeshBasicMaterial({ map: texture });
}

/**
 | Colour a geometry by height: `low` at the bottom, `high` at the top.
 |
 | That one gradient does most of the work of making a tree look like it has a
 | shaded inside and a sunlit outside, with no light calculated for it at all.
 */
function shaded(geometry, low, high, from, to, gain) {
    const bottom = new THREE.Color(low);
    const top = new THREE.Color(high);
    const mixed = new THREE.Color();
    const position = geometry.getAttribute('position');
    const colours = new Float32Array(position.count * 3);

    for (let index = 0; index < position.count; index++) {
        const t = Math.min(Math.max((position.getY(index) - from) / (to - from), 0), 1);

        mixed.copy(bottom).lerp(top, t);
        colours[index * 3] = mixed.r * gain;
        colours[index * 3 + 1] = mixed.g * gain;
        colours[index * 3 + 2] = mixed.b * gain;
    }

    geometry.setAttribute('color', new THREE.BufferAttribute(colours, 3));

    return geometry;
}

/** Positions only, so vertices that share a place can be joined into one. */
function stripped(geometry) {
    geometry.deleteAttribute('normal');
    geometry.deleteAttribute('uv');

    return geometry;
}
