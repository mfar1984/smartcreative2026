import * as THREE from 'three';
import { joined } from './merge.js';
import { arrows, asphalt, canvasTexture, chequers, glow, grain, gridSlot, kerbStripes, puddleShape, rand, reseed, roughGround, words } from './textures.js';

/*
 | The circuit as it is drawn: sky, ground, far hills, the road and everything
 | that stands beside it.
 |
 | All of it is built once, when the page opens, from the same circuit the
 | driving model uses, so what is seen is where things are. Nothing here moves
 | except what scene.js moves.
 */

export const TIMES = ['day', 'dusk', 'night'];

const LOOKS = {
    day: {
        zenith: '#2a6cc6', horizon: '#cfe0ee', haze: '#c9d8e6', ground: '#a48f6d', groundDark: 'rgba(60,40,20,0.05)', groundLight: 'rgba(255,240,210,0.04)',
        sun: [-0.5, 0.6, -0.62], sunColour: 0xfff2dd, sunPower: 3.3, skyLight: [0xbfd6f2, 0x8f7c60, 0.85], fog: 0.00055, exposure: 0.95, hills: ['#7f93ad', '#9fb1c6', '#b9c8d8'],
    },
    dusk: {
        zenith: '#1d2c57', horizon: '#f6a45a', haze: '#e7a474', ground: '#8a6a4c', groundDark: 'rgba(40,20,10,0.06)', groundLight: 'rgba(255,200,150,0.04)',
        sun: [-0.62, 0.2, -0.76], sunColour: 0xffa65c, sunPower: 3.4, skyLight: [0x8090c8, 0x6a4a36, 0.55], fog: 0.0008, exposure: 1.05, hills: ['#5b4a66', '#8a6272', '#c58a78'],
    },
    night: {
        zenith: '#02040b', horizon: '#0f1d36', haze: '#0a1424', ground: '#3b352d', groundDark: 'rgba(0,0,0,0.08)', groundLight: 'rgba(255,255,255,0.03)',
        sun: [-0.45, 0.62, 0.64], sunColour: 0x9db4e6, sunPower: 1.5, skyLight: [0x5468a0, 0x2a2620, 1.5], fog: 0.0011, exposure: 1.45, hills: ['#070c17', '#0a1120', '#0d172a'], night: true,
    },
};

const UP = new THREE.Vector3(0, 1, 0);
const TILE = 48; // metres of road one picture of the surface covers, near enough

/**
 | @param options  { time: 'day' | 'dusk' | 'night', sharp: bool (a finer road picture) }
 | @returns {{ scene, sun, sunDirection, night: bool, puddles: THREE.Mesh[] }}
 */
export function buildTrack(circuit, renderer, options = {}) {
    const look = LOOKS[options.time] || LOOKS.day;
    const scene = new THREE.Scene();
    const sunDirection = new THREE.Vector3(...look.sun).normalize();
    const half = circuit.half;
    const length = circuit.length;

    reseed(11);

    /* ---- Sky, and what the paint and the steel reflect ---- */
    const skyTexture = canvasTexture(16, 512, (g, w, h) => {
        const fade = g.createLinearGradient(0, 0, 0, h);

        fade.addColorStop(0, look.zenith);
        fade.addColorStop(0.36, look.zenith);
        fade.addColorStop(0.497, look.horizon);
        fade.addColorStop(0.503, look.haze);
        fade.addColorStop(1, look.ground);
        g.fillStyle = fade;
        g.fillRect(0, 0, w, h);
    }, { repeat: false });
    const sky = new THREE.Mesh(new THREE.SphereGeometry(6000, 24, 24), new THREE.MeshBasicMaterial({ map: skyTexture, side: THREE.BackSide, fog: false }));
    const sunColour = new THREE.Color(look.sunColour);
    const sunGlow = new THREE.Mesh(
        new THREE.PlaneGeometry(2600, 2600),
        new THREE.MeshBasicMaterial({
            map: glow(`${Math.round(sunColour.r * 255)},${Math.round(sunColour.g * 255)},${Math.round(sunColour.b * 255)}`),
            transparent: true, depthWrite: false, fog: false, blending: THREE.AdditiveBlending, opacity: look.night ? 0.5 : 1,
        }),
    );

    sunGlow.position.copy(sunDirection).multiplyScalar(5200);
    sunGlow.lookAt(0, 0, 0);

    const skyOnly = new THREE.Scene();
    const hot = new THREE.Mesh(new THREE.SphereGeometry(look.night ? 160 : 260, 12, 12), new THREE.MeshBasicMaterial({ color: sunColour.clone().multiplyScalar(look.night ? 6 : 60) }));

    hot.position.copy(sunDirection).multiplyScalar(5000);
    skyOnly.add(sky.clone(), hot);

    const pmrem = new THREE.PMREMGenerator(renderer);

    scene.environment = pmrem.fromScene(skyOnly, 0, 1, 7000).texture;
    scene.environmentIntensity = look.night ? 0.8 : 1;
    pmrem.dispose();
    scene.add(sky, sunGlow);
    scene.fog = new THREE.FogExp2(new THREE.Color(look.haze), look.fog);
    renderer.toneMappingExposure = look.exposure;

    if (look.night) {
        const stars = [];

        for (let i = 0; i < 900; i++) {
            const v = new THREE.Vector3(rand() - 0.5, rand() * 0.5 + 0.03, rand() - 0.5).normalize().multiplyScalar(5500);

            stars.push(v.x, v.y, v.z);
        }

        const geometry = new THREE.BufferGeometry();

        geometry.setAttribute('position', new THREE.Float32BufferAttribute(stars, 3));
        scene.add(new THREE.Points(geometry, new THREE.PointsMaterial({ color: 0xdfe8ff, size: 9, sizeAttenuation: true, fog: false })));
    }

    /* ---- Light ---- */
    const sun = new THREE.DirectionalLight(look.sunColour, look.sunPower);

    scene.add(sun, sun.target, new THREE.HemisphereLight(...look.skyLight));

    /* ---- Ground and far hills ---- */
    const groundTexture = roughGround(look.ground, look.groundDark, look.groundLight);

    groundTexture.repeat.set(220, 220);

    const groundShape = new THREE.PlaneGeometry(9000, 9000, 90, 90);
    const tones = [];
    const spot = groundShape.attributes.position;

    // Broad patches of lighter and darker ground, so it does not repeat as far as the eye can see.
    for (let i = 0; i < spot.count; i++) {
        const x = spot.getX(i) / 100;
        const y = spot.getY(i) / 100;
        const tone = 0.9 + 0.16 * Math.sin(x * 1.3 + Math.sin(y * 0.9) * 2) * Math.cos(y * 1.1 + Math.sin(x * 0.7) * 2) + 0.06 * Math.sin(x * 3.7 + y * 2.9) + 0.05 * (rand() - 0.5);

        tones.push(tone, tone * (0.98 + 0.03 * Math.sin(x * 2.1)), tone * 0.97);
    }

    groundShape.setAttribute('color', new THREE.Float32BufferAttribute(tones, 3));

    const ground = new THREE.Mesh(groundShape, new THREE.MeshStandardMaterial({ map: groundTexture, roughness: 1, metalness: 0, vertexColors: true }));

    ground.rotation.x = -Math.PI / 2;
    ground.receiveShadow = true;
    scene.add(ground);

    look.hills.forEach((colour, layer) => {
        const radius = 1700 + layer * 750;
        const points = [];
        const index = [];
        const steps = 160;
        const phase = rand() * 100;

        for (let i = 0; i <= steps; i++) {
            const a = (i / steps) * Math.PI * 2;
            const height = (70 + layer * 70) * (1 + 0.55 * Math.sin(a * 3 + phase) + 0.35 * Math.sin(a * 7 + phase * 2) + 0.22 * Math.sin(a * 17 + phase * 3) + 0.1 * Math.sin(a * 41 + phase));

            points.push(Math.cos(a) * radius, -5, Math.sin(a) * radius, Math.cos(a) * radius, Math.max(8, height), Math.sin(a) * radius);

            if (i < steps) {
                index.push(i * 2, i * 2 + 1, i * 2 + 2, i * 2 + 1, i * 2 + 3, i * 2 + 2);
            }
        }

        const geometry = new THREE.BufferGeometry();

        geometry.setAttribute('position', new THREE.Float32BufferAttribute(points, 3));
        geometry.setIndex(index);
        scene.add(new THREE.Mesh(geometry, new THREE.MeshBasicMaterial({ color: colour, side: THREE.DoubleSide, fog: false })));
    });

    /* ---- The road, swept round the circuit ---- */
    const rings = circuit.count;
    const frames = [];

    for (let i = 0; i <= rings; i++) {
        const at = circuit.pointAt(i * circuit.step);

        frames.push({ x: at.x, z: at.z, leftX: Math.cos(at.heading), leftZ: -Math.sin(at.heading), at: i * circuit.step });
    }

    // Where the road bends enough to be given a kerb, with a little either side.
    const bend = circuit.curvatures();
    const curved = frames.map((_, i) => {
        let most = 0;

        for (let k = -8; k <= 8; k++) {
            most = Math.max(most, Math.abs(bend[((i + k) % rings + rings) % rings]));
        }

        return most > 1 / 260;
    });

    /** A strip laid along the whole road: a cross-section of [to the left, up] swept round it. */
    const sweep = (profile, material, { tile = TILE, keep = null, cast = false } = {}) => {
        const positions = [];
        const uvs = [];
        const index = [];
        const m = profile.length;
        // A whole number of pictures to the lap, so there is no seam where it closes.
        const exact = length / Math.max(1, Math.round(length / tile));

        frames.forEach((frame, i) => {
            profile.forEach(([across, up], j) => {
                positions.push(frame.x + frame.leftX * across, up, frame.z + frame.leftZ * across);
                uvs.push(j / (m - 1), frame.at / exact);
            });

            if (i < rings && (!keep || keep(i))) {
                for (let j = 0; j < m - 1; j++) {
                    const a = i * m + j;

                    index.push(a, a + m, a + 1, a + 1, a + m, a + m + 1);
                }
            }
        });

        const geometry = new THREE.BufferGeometry();

        geometry.setAttribute('position', new THREE.Float32BufferAttribute(positions, 3));
        geometry.setAttribute('uv', new THREE.Float32BufferAttribute(uvs, 2));
        geometry.setIndex(index);
        geometry.computeVertexNormals();

        const mesh = new THREE.Mesh(geometry, material);

        mesh.receiveShadow = true;
        mesh.castShadow = cast;
        scene.add(mesh);

        return mesh;
    };

    const bump = canvasTexture(128, 128, (g, w, h) => {
        g.fillStyle = '#808080';
        g.fillRect(0, 0, w, h);
        grain(g, w, h, 150);
    }, { srgb: false });

    bump.repeat.set(32, 40);

    // Laid from the left edge to the right, so the picture reads the right way round.
    sweep([[half, 0.03], [-half, 0.03]], new THREE.MeshStandardMaterial({ map: asphalt(half * 2, TILE, options.sharp ? 4096 : 2048), bumpMap: bump, bumpScale: 0.6, roughness: 0.86, metalness: 0, side: THREE.DoubleSide }));

    const verge = new THREE.MeshStandardMaterial({ map: roughGround(look.night ? '#2c2b29' : '#77716a', 'rgba(0,0,0,0.18)', 'rgba(255,255,255,0.08)'), roughness: 1, side: THREE.DoubleSide });

    sweep([[half + 6.5, 0.012], [half, 0.02]], verge, { tile: 6 });
    sweep([[-half, 0.02], [-half - 6.5, 0.012]], verge, { tile: 6 });

    const kerb = new THREE.MeshStandardMaterial({ map: kerbStripes(), roughness: 0.6, side: THREE.DoubleSide });

    sweep([[half + 1.3, 0.035], [half + 1.05, 0.1], [half, 0.034]], kerb, { tile: 4, keep: (i) => curved[i] });
    sweep([[-half, 0.034], [-half - 1.05, 0.1], [-half - 1.3, 0.035]], kerb, { tile: 4, keep: (i) => curved[i] });

    /* ---- Steel barriers ---- */
    const steel = new THREE.MeshStandardMaterial({ color: 0xc9ced4, metalness: 1, roughness: 0.34, side: THREE.DoubleSide });
    const railAt = half + 3.6;
    const wave = [[0.03, 0.44], [-0.045, 0.49], [-0.045, 0.555], [0.02, 0.6], [-0.045, 0.645], [-0.045, 0.71], [0.03, 0.76]];

    sweep(wave.map(([n, y]) => [railAt + n, y]), steel, { cast: true });
    sweep(wave.map(([n, y]) => [-railAt - n, y]), steel, { cast: true });

    const dummy = new THREE.Object3D();
    const postCount = Math.floor(length / 4);
    const posts = new THREE.InstancedMesh(new THREE.BoxGeometry(0.09, 0.8, 0.14), new THREE.MeshStandardMaterial({ color: 0x9aa0a8, metalness: 1, roughness: 0.5 }), postCount * 2);

    for (let i = 0; i < postCount; i++) {
        for (const side of [1, -1]) {
            const at = circuit.pointAt(i * 4, side * (railAt + 0.1));

            dummy.position.set(at.x, 0.4, at.z);
            dummy.rotation.set(0, at.heading, 0);
            dummy.updateMatrix();
            posts.setMatrixAt(i * 2 + (side > 0 ? 0 : 1), dummy.matrix);
        }
    }

    scene.add(posts);

    /* ---- Everything that stands still beside the road, joined at the end ---- */
    const standing = new THREE.Group();

    /** Put something on the road at a distance round it, facing the way the race runs. */
    const stand = (thing, metres, across = 0, turn = 0) => {
        const at = circuit.pointAt(metres, across);

        thing.position.set(at.x, thing.position.y, at.z);
        thing.rotation.y = at.heading + turn;
        standing.add(thing);

        return at;
    };

    const lampMetal = new THREE.MeshStandardMaterial({ color: 0x8f959c, metalness: 1, roughness: 0.4 });
    const lampGlow = new THREE.MeshStandardMaterial({ color: 0xfff4d8, emissive: 0xffe2a8, emissiveIntensity: look.night ? 6 : 0.15 });
    const lamps = [];

    for (let metres = 18, n = 0; metres < length - 20; metres += 42, n++) {
        const side = n % 2 ? 1 : -1;
        const lamp = new THREE.Group();
        const pole = new THREE.Mesh(new THREE.CylinderGeometry(0.09, 0.14, 10.5, 8), lampMetal);
        const arm = new THREE.Mesh(new THREE.CylinderGeometry(0.06, 0.07, 4.2, 6), lampMetal);
        const head = new THREE.Mesh(new THREE.BoxGeometry(1.1, 0.14, 0.42), lampMetal);
        const lens = new THREE.Mesh(new THREE.BoxGeometry(0.9, 0.04, 0.32), lampGlow);

        pole.position.y = 5.25;
        arm.rotation.z = Math.PI / 2 - 0.12;
        arm.position.set(-2.0, 10.6, 0);
        head.position.set(-4.4, 10.82, 0);
        lens.position.set(-4.4, 10.73, 0);
        lamp.add(pole, arm, head, lens);
        lamp.traverse((part) => {
            part.castShadow = true;
        });
        // The arm (its own -x) reaches in over the road.
        stand(lamp, metres, side * (half + 5.4), side > 0 ? 0 : Math.PI);
        lamps.push(circuit.pointAt(metres, side * (half - 7)));
    }

    // At night each lamp throws a pool of light on the road. Painted, not lit:
    // fifty real lights are more than a phone can draw by.
    if (look.night) {
        const pool = new THREE.PlaneGeometry(44, 44);

        pool.rotateX(-Math.PI / 2);

        const pools = new THREE.InstancedMesh(
            pool,
            new THREE.MeshBasicMaterial({ map: glow('255,214,150'), transparent: true, opacity: 0.32, depthWrite: false, blending: THREE.AdditiveBlending, polygonOffset: true, polygonOffsetFactor: -3 }),
            lamps.length,
        );

        lamps.forEach((at, index) => {
            dummy.position.set(at.x, 0.06, at.z);
            dummy.rotation.set(0, 0, 0);
            dummy.updateMatrix();
            pools.setMatrixAt(index, dummy.matrix);
        });
        pools.frustumCulled = false;
        scene.add(pools);
    }

    // The start line's gantry, and the pit building beside it.
    const truss = new THREE.MeshStandardMaterial({ color: 0x2a2d33, metalness: 1, roughness: 0.38 });
    const gantry = new THREE.Group();

    for (const side of [1, -1]) {
        const leg = new THREE.Mesh(new THREE.BoxGeometry(0.8, 8.4, 0.8), truss);

        leg.position.set(side * (half + 2.2), 4.2, 0);
        gantry.add(leg);
    }

    const bannerFace = words('S M A R T   C R E A T I V E', 2048, 128);
    const beam = new THREE.Mesh(new THREE.BoxGeometry(half * 2 + 5.4, 2.6, 0.9), truss);
    const banner = new THREE.Mesh(new THREE.PlaneGeometry(half * 2 + 4.4, 2.3), new THREE.MeshStandardMaterial({ map: bannerFace, roughness: 0.5, emissive: 0xffffff, emissiveMap: bannerFace, emissiveIntensity: look.night ? 0.5 : 0.02 }));

    beam.position.y = 9;
    // Read by the cars coming up to the line.
    banner.position.set(0, 9, -0.46);
    banner.rotation.y = Math.PI;
    gantry.add(beam, banner);
    gantry.traverse((part) => {
        part.castShadow = true;
    });
    stand(gantry, 0);

    const pit = new THREE.Group();
    const body = new THREE.Mesh(new THREE.BoxGeometry(96, 7, 12), new THREE.MeshStandardMaterial({ color: 0xe8e9ea, roughness: 0.7 }));
    const glassBand = new THREE.Mesh(new THREE.BoxGeometry(96.2, 2.2, 12.2), new THREE.MeshStandardMaterial({ color: 0x0d1319, metalness: 1, roughness: 0.08 }));
    const roofSlab = new THREE.Mesh(new THREE.BoxGeometry(100, 0.5, 17), new THREE.MeshStandardMaterial({ color: 0x30343a, metalness: 0.8, roughness: 0.4 }));
    const doors = new THREE.Mesh(new THREE.BoxGeometry(96.3, 3.1, 12.1), new THREE.MeshStandardMaterial({ color: 0x3a3f46, metalness: 0.9, roughness: 0.5 }));

    body.position.y = 3.5;
    glassBand.position.y = 5.1;
    doors.position.y = 1.55;
    roofSlab.position.set(0, 7.3, -1.6);
    pit.add(body, glassBand, doors, roofSlab);
    pit.traverse((part) => {
        part.castShadow = true;
    });
    stand(pit, -10, half + 19, Math.PI / 2);

    // Boards beside the road.
    const boardFace = words('SMART CREATIVE', 1024, 128, { background: '#0d1016', size: 66 });
    const boardFront = new THREE.MeshStandardMaterial({ map: boardFace, roughness: 0.45, metalness: 0.2 });
    const boardBack = new THREE.MeshStandardMaterial({ color: 0x2a2d33, metalness: 0.9, roughness: 0.45 });

    for (const [from, count, side] of [[289, 10, -1], [714, 9, 1], [1190, 9, -1], [1717, 9, 1], [-120, 8, -1]]) {
        for (let i = 0; i < count; i++) {
            const board = new THREE.Group();
            const back = new THREE.Mesh(new THREE.BoxGeometry(10, 1.25, 0.12), boardBack);
            const face = new THREE.Mesh(new THREE.PlaneGeometry(10, 1.25), boardFront);

            back.position.y = 1.55;
            face.position.set(0, 1.55, 0.07);
            board.add(back, face);

            for (const end of [-4.6, 4.6]) {
                const leg = new THREE.Mesh(new THREE.BoxGeometry(0.1, 1.6, 0.1), boardBack);

                leg.position.set(end, 0.8, 0);
                board.add(leg);
            }

            board.traverse((part) => {
                part.castShadow = true;
            });
            // Its face (its own +z) turned in towards the road.
            stand(board, from + i * 10.4, side * (half + 4.9), side > 0 ? -Math.PI / 2 : Math.PI / 2);
        }
    }

    const { group: furniture } = joined(standing);

    furniture.traverse((part) => {
        part.receiveShadow = true;
    });
    scene.add(furniture);

    /* ---- Paint on the road ---- */
    const flat = (material, wide, long, metres, across = 0, lift = 0.045) => {
        const at = circuit.pointAt(metres, across);
        const mesh = new THREE.Mesh(new THREE.PlaneGeometry(wide, long), material);

        mesh.rotation.set(-Math.PI / 2, 0, 0);
        mesh.rotateOnWorldAxis(UP, at.heading + Math.PI);
        mesh.position.set(at.x, lift, at.z);
        mesh.receiveShadow = true;
        scene.add(mesh);

        return mesh;
    };
    const painted = (texture, extra = {}) => new THREE.MeshStandardMaterial({ map: texture, transparent: true, roughness: 0.7, polygonOffset: true, polygonOffsetFactor: -4, ...extra });

    flat(painted(chequers()), half * 2 - 1.4, 2.4, 0);

    const slot = painted(gridSlot());

    // The grid the race uses: rows of four, every other place set back.
    for (let place = 0; place < 16; place++) {
        const row = Math.floor(place / 4);
        const column = place % 4;

        flat(slot, 2.3, 3.4, -(6 + row * 8 + (column % 2 ? 3 : 0)) + 0.4, (1.5 - column) * 7);
    }

    const arrowFace = arrows();
    const arrowPaint = painted(arrowFace, { emissive: 0xffa010, emissiveMap: arrowFace, emissiveIntensity: look.night ? 2.2 : 0.7 });

    for (const [metres, across] of circuit.pads) {
        flat(arrowPaint, 3.4, 7, metres, across, 0.05);
    }

    /* ---- Puddles ---- */
    const shape = puddleShape();
    const wetRoad = new THREE.MeshStandardMaterial({ color: 0x08090b, alphaMap: shape, transparent: true, opacity: 0.6, roughness: 0.3, metalness: 0, depthWrite: false, polygonOffset: true, polygonOffsetFactor: -5 });
    const water = new THREE.MeshStandardMaterial({ color: 0x101215, alphaMap: shape, transparent: true, roughness: 0.03, metalness: 0, envMapIntensity: 1.6, depthWrite: false, polygonOffset: true, polygonOffsetFactor: -6 });

    for (const [metres, across, halfWidth, halfLength] of circuit.puddles) {
        // The picture's water stops short of its edge; the mesh is made bigger to match.
        flat(wetRoad, halfWidth * 3.6, halfLength * 3.6, metres, across, 0.046);
        flat(water, halfWidth * 2.6, halfLength * 2.6, metres, across, 0.05);
    }

    return { scene, sun, sunDirection, night: Boolean(look.night), lamps };
}
