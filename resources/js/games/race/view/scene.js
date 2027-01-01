import * as THREE from 'three';

import { joined } from './merge.js';
import { buildCrate } from './models/crate.js';
import { setDetail } from './models/geo.js';
import { buildRacer } from './racers.js';
import { glow } from './textures.js';
import { buildTrack } from './track.js';

/*
 | The picture: renderer, camera, light, and the race put together.
 |
 | The scene may be drawn smaller than the screen and stretched to fit. That is
 | the main way the game stays smooth: when frames start taking too long the
 | drawing gets smaller, and when there is room to spare it grows back. Real
 | shadows are given up before the drawing is allowed to get small enough to
 | look soft, in a way that compiles nothing, because a pause of a second in
 | the middle of a race ends the race. (The rally game does the same and says
 | why at more length: resources/js/games/rally/view/scene.js.)
 |
 | The world is drawn in the driving model's own coordinates, with nothing
 | mirrored: a car heading along +z has +x on its left in both.
 */

/** Sizes the scene may be drawn at, as the length of its longer side in pixels. */
const SIZES = [1600, 1280, 1100, 900, 740, 600, 480, 380];

/** Shadows go before the drawing shrinks past this entry of SIZES. */
const SHADOWS_UNTIL = 4;

const SHADOW_REACH = 42; // metres from the middle of the shadowed square to its edge
const SHADOW_AHEAD = 22; // how far in front of the car that middle is

const SLOW_FRAME = 22; // ms; slower than this and the drawing shrinks
const FAST_FRAME = 13; // ms; faster than this for a while and it grows

/** Camera placement for each way the screen can be held. */
const RIG = {
    landscape: { back: 7.2, up: 3.1, ahead: 8, lookUp: 1.1 },
    // Higher and tipped down: the car sits in the lower third, the road ahead
    // fills the rest, and the bottom of the screen is left for thumbs.
    portrait: { back: 9.4, up: 5.8, ahead: 14, lookUp: 0.2 },
};

const MOST_SHOTS = 24;
const MOST_MINES = 24;
const MOST_BURSTS = 16;

export function supportsWebGL() {
    try {
        return Boolean(document.createElement('canvas').getContext('webgl2'));
    } catch {
        return false;
    }
}

/**
 | @param options  { coarse, quality: 'auto' | 'low' | 'high', time }
 */
export function createView(canvas, circuit, options = {}) {
    const renderer = new THREE.WebGLRenderer({ canvas, antialias: true, powerPreference: 'high-performance' });

    renderer.setPixelRatio(1);
    // Bright things roll off towards white the way they do on film, instead of
    // stopping dead at it: white paint in full sun keeps its shape.
    renderer.toneMapping = THREE.ACESFilmicToneMapping;
    renderer.shadowMap.enabled = true;
    renderer.shadowMap.type = THREE.PCFShadowMap;

    // How finely the cars are cut. Set before anything round is made.
    setDetail(options.quality === 'high' ? 0.7 : options.coarse ? 0.26 : 0.42);

    const track = buildTrack(circuit, renderer, { time: options.time, sharp: !options.coarse });
    const { scene, sun } = track;
    const SUN = track.sunDirection;
    const shade = sun.shadow;
    const texel = (SHADOW_REACH * 2) / (options.coarse ? 1024 : 2048);

    sun.castShadow = true;
    shade.mapSize.setScalar(options.coarse ? 1024 : 2048);
    shade.camera.left = -SHADOW_REACH;
    shade.camera.right = SHADOW_REACH;
    shade.camera.top = SHADOW_REACH;
    shade.camera.bottom = -SHADOW_REACH;
    shade.camera.near = 1;
    shade.camera.far = 260;
    shade.bias = -0.0005;
    shade.normalBias = 0.05;

    // The two directions the shadow map's own pixels run in, across the ground
    // as the sun sees it. See aimShadow().
    const across = new THREE.Vector3(0, 1, 0).cross(SUN).normalize();
    const upward = SUN.clone().cross(across);
    const middle = new THREE.Vector3();

    const camera = new THREE.PerspectiveCamera(60, 1, 0.5, 7000);
    const layout = { width: 1, height: 1, orientation: 'landscape' };
    const chase = { heading: 0, ready: false };
    const target = new THREE.Vector3();

    /* ---- The cars ---- */
    const field = new THREE.Group();
    let racers = [];
    let fieldKey = '';

    scene.add(field);

    /**
     | Build the cars of a race. Asked for before every race; only does the
     | work when the cars have changed.
     */
    function setField(karts) {
        const key = karts.map((kart) => [kart.carKey, kart.paint, kart.number, kart.driver].join(':')).join('|');

        if (key === fieldKey) {
            return;
        }

        for (const racer of racers) {
            field.remove(racer.group);
            racer.group.traverse((part) => {
                if (part.isMesh) {
                    part.geometry.dispose();
                }
            });
        }

        racers = karts.map((kart) => {
            const racer = buildRacer(kart, track.night);

            racer.group.traverse((part) => {
                // Shadows off is remembered across a change of cars.
                if (part.isMesh && !shadows) {
                    part.castShadow = false;
                }
            });
            field.add(racer.group);

            return racer;
        });
        fieldKey = key;
    }

    /* ---- Weapon crates: every one the same shape, drawn in one go ---- */
    const dummy = new THREE.Object3D();
    const { group: crateParts, kept: crateKept } = joined(buildCrate(track.night), ['contact']);
    const crateMeshes = [];

    for (const part of [...crateParts.children]) {
        if (!part.isMesh || crateKept.includes(part)) {
            continue;
        }

        const many = new THREE.InstancedMesh(part.geometry, part.material, circuit.crates.length);

        many.castShadow = true;
        many.frustumCulled = false;
        crateMeshes.push(many);
        scene.add(many);
    }

    // The ring of light under a crate lies flat; its shape is turned once, here.
    const ring = crateKept[0];
    let rings = null;

    if (ring) {
        ring.updateMatrix();
        rings = new THREE.InstancedMesh(ring.geometry.clone().applyMatrix4(ring.matrix), ring.material, circuit.crates.length);
    }

    if (rings) {
        rings.frustumCulled = false;
        rings.renderOrder = 2;
        scene.add(rings);
    }

    const cratePlaces = circuit.crates.map(([metres, side]) => circuit.pointAt(metres, side));
    const crateShown = cratePlaces.map(() => -1);

    /* ---- Things that fly, lie and go off ---- */
    const shotShape = new THREE.CylinderGeometry(0.11, 0.16, 1.2, 8);

    shotShape.rotateX(Math.PI / 2);

    const flare = glow('255,170,60');
    const shots = [];

    for (let i = 0; i < MOST_SHOTS; i++) {
        const body = new THREE.Mesh(shotShape, new THREE.MeshStandardMaterial({ color: 0xd8dce2, metalness: 1, roughness: 0.3, emissive: 0xff5a1a, emissiveIntensity: 0.6 }));
        const tail = new THREE.Sprite(new THREE.SpriteMaterial({ map: flare, transparent: true, depthWrite: false, blending: THREE.AdditiveBlending }));

        tail.scale.setScalar(2.4);
        tail.position.z = -0.8;
        body.add(tail);
        body.visible = false;
        scene.add(body);
        shots.push(body);
    }

    const mineShape = new THREE.CylinderGeometry(0.55, 0.7, 0.3, 14);
    const mineMetal = new THREE.MeshStandardMaterial({ color: 0x2c3036, metalness: 1, roughness: 0.4 });
    const mineLamp = new THREE.MeshBasicMaterial({ color: 0xff2a1a });
    const mines = [];

    for (let i = 0; i < MOST_MINES; i++) {
        const mine = new THREE.Mesh(mineShape, mineMetal);
        const lamp = new THREE.Mesh(new THREE.SphereGeometry(0.16, 10, 8), mineLamp);

        lamp.position.y = 0.22;
        mine.add(lamp);
        mine.position.y = 0.18;
        mine.castShadow = true;
        mine.visible = false;
        scene.add(mine);
        mines.push(mine);
    }

    const fire = glow('255,140,40');
    const spray = glow('170,210,255');
    const bursts = [];

    for (let i = 0; i < MOST_BURSTS; i++) {
        const sprite = new THREE.Sprite(new THREE.SpriteMaterial({ map: fire, transparent: true, depthWrite: false, blending: THREE.AdditiveBlending }));

        sprite.visible = false;
        scene.add(sprite);
        bursts.push({ sprite, age: 0, life: 0, size: 1 });
    }

    let nextBurst = 0;

    /** @param kind  'fire' for an explosion, 'water' for a splash */
    function burst(x, z, kind = 'fire', size = 7) {
        const one = bursts[nextBurst];

        nextBurst = (nextBurst + 1) % MOST_BURSTS;
        one.sprite.material.map = kind === 'water' ? spray : fire;
        one.sprite.material.opacity = 1;
        one.sprite.position.set(x, kind === 'water' ? 0.5 : 1.1, z);
        one.sprite.visible = true;
        one.age = 0;
        one.life = kind === 'water' ? 0.45 : 0.6;
        one.size = size;
    }

    /* ---- Keeping the frame rate ---- */
    // Start smaller on a phone. It can grow if the phone turns out to be quick.
    let size = options.coarse ? 3 : 1;
    const best = size - 1;
    let shadows = true;
    let frames = 0;
    let total = 0;
    let quickFor = 0;
    let holdOff = 0;
    let fps = 60;
    let clock = 0;

    function applySize() {
        const long = Math.max(layout.width, layout.height);
        const limit = long * Math.min(window.devicePixelRatio || 1, 2);
        const scale = Math.min(SIZES[size], limit) / long;

        renderer.setSize(Math.max(2, Math.round(layout.width * scale)), Math.max(2, Math.round(layout.height * scale)), false);
    }

    function resize(width, height, orientation) {
        layout.width = Math.max(1, width);
        layout.height = Math.max(1, height);
        layout.orientation = orientation;

        camera.aspect = layout.width / layout.height;
        camera.fov = fieldOfView(orientation, camera.aspect, 0);
        camera.updateProjectionMatrix();

        applySize();
    }

    /** Shrink or grow the drawing to hold the frame rate. */
    function govern(seconds) {
        const ms = seconds * 1000;

        fps += (1000 / Math.max(ms, 1) - fps) * 0.08;
        frames++;
        total += ms;
        holdOff = Math.max(0, holdOff - seconds);

        if (frames < 45) {
            return;
        }

        const average = total / frames;

        frames = 0;
        total = 0;

        if (average > SLOW_FRAME && shadows && size >= SHADOWS_UNTIL && options.quality !== 'high') {
            dropShadows();
            holdOff = 6;
            quickFor = 0;
        } else if (average > SLOW_FRAME && size < SIZES.length - 1) {
            size++;
            holdOff = 6;
            quickFor = 0;
            applySize();
        } else if (average < FAST_FRAME && size > best && holdOff === 0) {
            quickFor++;

            if (quickFor >= 4) {
                size--;
                quickFor = 0;
                applySize();
            }
        } else {
            quickFor = 0;
        }
    }

    /**
     | Stop drawing shadows, for the rest of this visit. The light goes on
     | casting as far as the shaders know, so nothing is compiled again: the
     | shadow map simply stops being redrawn and is given no weight.
     */
    function dropShadows() {
        shadows = false;
        shade.intensity = 0;
        shade.autoUpdate = false;
    }

    /** Keep the shadowed square under the road ahead of the car, moved a whole shadow-map pixel at a time. */
    function aimShadow(x, z) {
        middle.set(x, 0, z);

        const a = middle.dot(across);
        const b = middle.dot(upward);

        middle.addScaledVector(across, Math.round(a / texel) * texel - a);
        middle.addScaledVector(upward, Math.round(b / texel) * texel - b);

        sun.target.position.copy(middle);
        sun.position.copy(middle).addScaledVector(SUN, 130);
    }

    if (options.quality === 'low') {
        dropShadows();
    }

    /**
     | @param race     the race, for what is on the road and in the air
     | @param poses    where to draw each car, in the order of race.karts
     | @param seconds  since the last frame
     */
    function draw(race, poses, seconds) {
        clock += seconds;

        for (let i = 0; i < racers.length; i++) {
            racers[i].draw(poses[i], seconds);
        }

        /* Crates: turning and bobbing while they are there, gone while they are not. */
        let moved = false;

        for (let i = 0; i < cratePlaces.length; i++) {
            const there = race.crates[i].back <= race.step ? 1 : 0;
            const near = there && Math.hypot(cratePlaces[i].x - poses[0].x, cratePlaces[i].z - poses[0].z) < 260;

            // Far ones are left as they were last drawn: nobody can see them turn.
            if (!near && crateShown[i] === there) {
                continue;
            }

            crateShown[i] = near ? 2 : there;
            dummy.position.set(cratePlaces[i].x, there ? 0.12 * Math.sin(clock * 2.2 + i) : -50, cratePlaces[i].z);
            dummy.rotation.set(0, clock * 1.3 + i, 0);
            dummy.scale.setScalar(1.5);
            dummy.updateMatrix();

            for (const many of crateMeshes) {
                many.setMatrixAt(i, dummy.matrix);
            }

            if (rings) {
                dummy.position.y = there ? 0 : -50;
                dummy.rotation.set(0, 0, 0);
                dummy.updateMatrix();
                rings.setMatrixAt(i, dummy.matrix);
            }

            moved = true;
        }

        if (moved) {
            for (const many of crateMeshes) {
                many.instanceMatrix.needsUpdate = true;
            }

            if (rings) {
                rings.instanceMatrix.needsUpdate = true;
            }
        }

        for (let i = 0; i < MOST_SHOTS; i++) {
            const shot = race.shots[i];
            const drawn = shots[i];

            drawn.visible = Boolean(shot);

            if (shot) {
                drawn.position.set(shot.x, 0.75, shot.z);
                drawn.rotation.y = shot.heading;
                drawn.material.emissive.setHex(shot.kind === 'homing' ? 0xff1a2a : 0xff7a1a);
            }
        }

        for (let i = 0; i < MOST_MINES; i++) {
            const mine = race.mines[i];
            const drawn = mines[i];

            drawn.visible = Boolean(mine);

            if (mine) {
                drawn.position.x = mine.x;
                drawn.position.z = mine.z;
                drawn.children[0].visible = Math.floor(clock * 5 + i) % 2 === 0;
            }
        }

        for (const one of bursts) {
            if (!one.sprite.visible) {
                continue;
            }

            one.age += seconds;

            const t = one.age / one.life;

            if (t >= 1) {
                one.sprite.visible = false;

                continue;
            }

            one.sprite.scale.setScalar(one.size * (0.35 + 0.65 * Math.sqrt(t)));
            one.sprite.material.opacity = 1 - t * t;
        }

        /* The camera, behind the player's car. */
        const pose = poses[0];
        const rig = RIG[layout.orientation];

        if (!chase.ready) {
            chase.heading = pose.heading;
            chase.ready = true;
        }

        // It swings round more slowly than the car turns, so a slide is seen
        // from slightly outside it rather than cancelled out.
        chase.heading += shortest(pose.heading - chase.heading) * Math.min(1, seconds * 5);

        const sin = Math.sin(chase.heading);
        const cos = Math.cos(chase.heading);

        camera.position.set(pose.x - sin * rig.back, rig.up, pose.z - cos * rig.back);
        target.set(pose.x + sin * rig.ahead, rig.lookUp, pose.z + cos * rig.ahead);
        camera.lookAt(target);

        const widened = fieldOfView(layout.orientation, camera.aspect, pose.rush);

        if (Math.abs(widened - camera.fov) > 0.05) {
            camera.fov = widened;
            camera.updateProjectionMatrix();
        }

        if (shadows) {
            aimShadow(pose.x + sin * SHADOW_AHEAD, pose.z + cos * SHADOW_AHEAD);
        }

        renderer.render(scene, camera);
        govern(seconds);
    }

    function snap() {
        chase.ready = false;
        crateShown.fill(-1);

        for (const one of bursts) {
            one.sprite.visible = false;
        }
    }

    function stats() {
        const drawn = renderer.getSize(new THREE.Vector2());

        return {
            fps: Math.round(fps),
            width: drawn.x,
            height: drawn.y,
            triangles: renderer.info.render.triangles,
            calls: renderer.info.render.calls,
            shadows,
        };
    }

    return { resize, draw, snap, stats, setField, burst, night: track.night };
}

/**
 | The vertical field of view for a screen of this shape. Held sideways, 60
 | degrees; held upright, whatever gives at least 50 degrees ACROSS, which is
 | what it takes to see a bend coming. Opens up a little with speed in either
 | case: the cheapest way there is to make fast feel fast.
 |
 | @param rush  0 standing still, 1 flat out, more on nitro
 */
export function fieldOfView(orientation, aspect, rush) {
    const wider = 10 * Math.min(Math.max(rush, 0), 1.4) ** 2;

    if (orientation === 'landscape') {
        return 60 + wider;
    }

    const acrossAngle = ((50 + wider) * Math.PI) / 180;
    const vertical = 2 * Math.atan(Math.tan(acrossAngle / 2) / aspect);

    return Math.min((vertical * 180) / Math.PI, 100);
}

/** The short way round from one angle to another. */
function shortest(angle) {
    while (angle > Math.PI) {
        angle -= Math.PI * 2;
    }

    while (angle < -Math.PI) {
        angle += Math.PI * 2;
    }

    return angle;
}
