import * as THREE from 'three';

import { TOP_SPEED } from '../sim/car.js';
import { buildCar } from './car-model.js';
import { makeConditions } from './conditions.js';
import { buildGround, surveyRoad } from './ground.js';
import { buildRoad } from './road.js';
import { buildScenery } from './scenery.js';
import { buildSky } from './sky.js';
import { makeTextures } from './textures.js';
import { buildWeather } from './weather.js';

/*
 | The picture: renderer, camera, light, and the world put together.
 |
 | Three things here are less obvious than they look.
 |
 | The scene may be drawn smaller than the screen and stretched to fit. That is
 | the main way the game stays smooth: when frames start taking too long the
 | drawing gets smaller, and when there is room to spare it grows back.
 |
 | Real shadows are the first thing given up on a phone that cannot keep pace,
 | before the drawing is allowed to get small enough to look soft. They are
 | switched off in a way that compiles nothing, because a pause of a second in
 | the middle of a run ends the run. See dropShadows().
 |
 | The camera's field of view is worked out from the shape of the screen every
 | time that shape changes. three.js takes a VERTICAL field of view, so the same
 | number that looks right on a wide screen shows a slot of road on an upright
 | phone. See fieldOfView().
 */

/** The furthest fog of any weather: the sky is put just beyond it. */
const FOG_FAR = 300;

/** Sizes the scene may be drawn at, as the length of its longer side in pixels. */
const SIZES = [1600, 1280, 1100, 900, 740, 600, 480, 380];

/** Shadows go before the drawing shrinks past this entry of SIZES. */
const SHADOWS_UNTIL = 4;

const SHADOW_REACH = 55; // metres from the middle of the shadowed square to its edge
const SHADOW_AHEAD = 30; // how far in front of the car that middle is

const SLOW_FRAME = 22; // ms; slower than this and the drawing shrinks
const FAST_FRAME = 13; // ms; faster than this for a while and it grows

/** Camera placement for each way the screen can be held. */
const RIG = {
    landscape: { back: 7.6, up: 3.0, ahead: 7, lookUp: 1.2 },
    // Higher and tipped down: the car sits in the lower third, the road ahead
    // fills the rest, and the bottom of the screen is left for thumbs.
    portrait: { back: 9.5, up: 5.6, ahead: 13, lookUp: 0.2 },
};

export function supportsWebGL() {
    try {
        return Boolean(document.createElement('canvas').getContext('webgl2'));
    } catch {
        return false;
    }
}

/**
 | @param options  { coarse, quality, time, weather }
 */
export function createView(canvas, stage, options = {}) {
    const conditions = makeConditions(options.time, options.weather);
    // From the ground towards the sun (or the moon). Outside the mirror, like
    // the camera.
    const SUN = conditions.sun;

    const renderer = new THREE.WebGLRenderer({ canvas, antialias: true, powerPreference: 'high-performance' });

    renderer.setPixelRatio(1);
    // Bright things roll off towards white the way they do on film, instead of
    // stopping dead at it: white paint in full sun keeps its shape.
    renderer.toneMapping = THREE.ACESFilmicToneMapping;
    renderer.toneMappingExposure = conditions.exposure;
    renderer.shadowMap.enabled = true;
    renderer.shadowMap.type = THREE.PCFShadowMap;

    const textures = makeTextures(renderer);
    const scene = new THREE.Scene();

    scene.background = conditions.fog.clone();
    scene.fog = new THREE.Fog(conditions.fog, conditions.fogNear, conditions.fogFar);
    scene.add(new THREE.HemisphereLight(conditions.skyLight, conditions.groundLight, conditions.ambient));

    const sun = new THREE.DirectionalLight(conditions.sunColour, conditions.sunPower);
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
    shade.normalBias = 0.06;
    shade.intensity = conditions.shadow;
    scene.add(sun, sun.target);

    // The two directions the shadow map's own pixels run in, across the ground
    // as the sun sees it. See aimShadow().
    const across = new THREE.Vector3(0, 1, 0).cross(SUN).normalize();
    const upward = SUN.clone().cross(across);
    const middle = new THREE.Vector3();

    const sky = buildSky(renderer, textures, conditions, FOG_FAR + 20);

    scene.add(sky.dome);

    const survey = surveyRoad(stage);
    const ground = buildGround(stage, survey, textures, conditions);

    /*
     | The driving model's map has x to the right of a car heading along +z.
     | three.js has it to the left. Rather than carry a minus sign through every
     | file that places something, the whole world is built in the model's own
     | coordinates and mirrored once, here. The camera is outside the mirror, so
     | it is the one thing whose x is flipped by hand (see draw()).
     */
    const world = new THREE.Group();

    world.scale.x = -1;
    scene.add(world);

    world.add(ground.mesh);
    world.add(buildRoad(stage, survey, textures, conditions, sky.reflection));
    world.add(buildScenery(stage, survey, ground, textures, conditions));

    const car = buildCar(sky.reflection, conditions);

    world.add(car.group);

    const falling = buildWeather(conditions.falling, options.coarse);

    if (falling) {
        scene.add(falling.object);
    }

    const camera = new THREE.PerspectiveCamera(60, 1, 0.5, FOG_FAR + 30);

    const layout = { width: 1, height: 1, orientation: 'landscape' };
    const chase = { heading: 0, y: 0, ready: false };
    const target = new THREE.Vector3();

    // Start smaller on a phone. It can grow if the phone turns out to be quick.
    let size = options.coarse ? 3 : 1;
    let best = size - 1;
    let shadows = true;
    let frames = 0;
    let total = 0;
    let quickFor = 0;
    let holdOff = 0;
    let fps = 60;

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

    /**
     | Shrink or grow the drawing to hold the frame rate.
     |
     | Averaged over most of a second so one slow frame changes nothing. After a
     | step down it waits before considering a step up, or a phone sitting right
     | on the edge would bounce between two sizes for the whole run.
     */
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
     | Stop drawing shadows, for the rest of this visit.
     |
     | The light goes on casting as far as the shaders know, so nothing is
     | compiled again: the shadow map simply stops being redrawn and is given no
     | weight. Switching the light's shadow off properly would rebuild every
     | material on the spot, and on the phone slow enough to need this that is a
     | pause long enough to end the run it happens in.
     */
    function dropShadows() {
        shadows = false;
        shade.intensity = 0;
        shade.autoUpdate = false;
        car.shadows(false);
    }

    /**
     | Keep the shadowed square under the road ahead of the car.
     |
     | Moved a whole shadow-map pixel at a time. Slid smoothly, every shadow's
     | edge would land on different pixels each frame and the lot would shimmer
     | for as long as the car was moving.
     */
    function aimShadow(x, y, z) {
        middle.set(x, y, z);

        const a = middle.dot(across);
        const b = middle.dot(upward);

        middle.addScaledVector(across, Math.round(a / texel) * texel - a);
        middle.addScaledVector(upward, Math.round(b / texel) * texel - b);

        sun.target.position.copy(middle);
        sun.position.copy(middle).addScaledVector(SUN, 130);
    }

    if (options.quality === 'low') {
        dropShadows();
    } else {
        car.shadows(true);
    }

    /**
     | @param pose     where the car is and what it is doing
     | @param seconds  since the last frame
     */
    function draw(pose, seconds) {
        car.update(pose, seconds);

        const rig = RIG[layout.orientation];

        if (!chase.ready) {
            chase.heading = pose.heading;
            chase.y = pose.y;
            chase.ready = true;
        }

        // The camera swings round more slowly than the car turns, so a slide is
        // seen from slightly outside it rather than cancelled out.
        chase.heading += shortest(pose.heading - chase.heading) * Math.min(1, seconds * 5);
        chase.y += (pose.y - chase.y) * Math.min(1, seconds * 6);

        const sin = Math.sin(chase.heading);
        const cos = Math.cos(chase.heading);
        const cx = pose.x - sin * rig.back;
        const cz = pose.z - cos * rig.back;

        // Never under the hill it is following the car over. The x of both is
        // negated because the world is mirrored and the camera is not in it.
        camera.position.set(-cx, Math.max(chase.y + rig.up, ground.groundAt(cx, cz) + 1.4), cz);
        target.set(-(pose.x + sin * rig.ahead), chase.y + rig.lookUp, pose.z + cos * rig.ahead);
        camera.lookAt(target);

        const widened = fieldOfView(layout.orientation, camera.aspect, pose.speed / TOP_SPEED);

        if (Math.abs(widened - camera.fov) > 0.05) {
            camera.fov = widened;
            camera.updateProjectionMatrix();
        }

        sky.update(camera, seconds);
        falling?.update(camera, seconds);

        if (shadows) {
            aimShadow(-(pose.x + sin * SHADOW_AHEAD), pose.y, pose.z + cos * SHADOW_AHEAD);
        }

        renderer.render(scene, camera);
        govern(seconds);
    }

    function snap() {
        chase.ready = false;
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

    return { resize, draw, snap, stats, heightAt: ground.heightAt, conditions };
}

/**
 | The vertical field of view for a screen of this shape.
 |
 | Held sideways, 60 degrees is right and the screen's width does the rest. Held
 | upright, the same 60 degrees would leave about 30 across, which is not enough
 | to see a bend coming. So upright, the angle is chosen to give at least 50
 | degrees ACROSS and the vertical angle is whatever that takes.
 |
 | Opens up a little with speed in either case. It is the cheapest way there is
 | to make fast feel fast.
 */
export function fieldOfView(orientation, aspect, speedFraction) {
    const rush = 9 * Math.min(Math.max(speedFraction, 0), 1) ** 2;

    if (orientation === 'landscape') {
        return 60 + rush;
    }

    const across = ((50 + rush) * Math.PI) / 180;
    const vertical = 2 * Math.atan(Math.tan(across / 2) / aspect);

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
