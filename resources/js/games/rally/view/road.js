import * as THREE from 'three';

import { mulberry32 } from '../sim/terrain.js';
import { SINK } from './ground.js';

/*
 | The road itself: a ribbon of tarmac along the centreline, a shoulder falling
 | away either side to meet the ground, an edge line, and painted bands for the
 | start, the finish and the sectors between.
 */

// The road and shoulder colours are in their textures; `tint` only nudges them.
const SURFACE = {
    tarmac: { texture: 'tarmac', tint: 0xffffff, shoulder: 0xe8e2d2, line: 0xece6cf, lined: true },
    gravel: { texture: 'gravel', tint: 0xffffff, shoulder: 0xf2ead8, line: 0xd9cfae, lined: false },
};

const SHOULDER = 2.6; // metres of shoulder beyond the tarmac
const LINE_INSET = 0.35;
const LINE_WIDTH = 0.16;

/**
 | @param conditions  from conditions.js: a wet road shines, a snowy one is white
 | @param sky         what a wet road reflects
 */
export function buildRoad(stage, survey, textures, conditions = {}, sky = null) {
    const palette = SURFACE[stage.surface] || SURFACE.tarmac;
    const random = mulberry32(stage.seed ^ 0x0a0d);
    const half = stage.width / 2;
    const group = new THREE.Group();

    const road = new Ribbon();
    const leftShoulder = new Ribbon();
    const rightShoulder = new Ribbon();
    const leftLine = new Ribbon();
    const rightLine = new Ribbon();

    const tarmac = new THREE.Color(palette.tint);
    const verge = new THREE.Color(palette.shoulder);
    const paint = new THREE.Color(palette.line);

    if (conditions.snow) {
        // Packed snow with the darker surface showing through where the wheels
        // run (that part is in the texture). More than 1, because the colour is
        // multiplied into a dark texture and has to lift it.
        if (stage.surface === 'gravel') {
            tarmac.setRGB(3.6, 4.0, 4.8);
        } else {
            tarmac.setRGB(5.2, 5.5, 6.1);
        }

        // The verge texture is brown; more blue than red is what turns it white.
        verge.setRGB(1.9, 2.25, 2.9);
        paint.multiplyScalar(0.75);
    } else if (conditions.wet) {
        tarmac.multiplyScalar(0.72);
        verge.multiplyScalar(0.8);
    }
    const shade = new THREE.Color();

    for (const [x, z, y, heading, distance] of survey.samples) {
        // Pointing to the right of the direction of travel.
        const rx = Math.cos(heading);
        const rz = -Math.sin(heading);
        const at = (offset, lift) => [x + rx * offset, y + lift, z + rz * offset];

        // The texture runs kerb to kerb across the road and repeats along it
        // every road-width, so its grain is square on the ground.
        const along = distance / stage.width;

        shade.copy(tarmac).multiplyScalar(0.94 + random() * 0.12);
        road.row(at(-half, 0), at(half, 0), shade, 0, 1, along);

        shade.copy(verge).multiplyScalar(0.9 + random() * 0.2);
        leftShoulder.row(at(-half - SHOULDER, -SINK - 0.1), at(-half, 0), shade, 0, 1, distance / SHOULDER);
        rightShoulder.row(at(half, 0), at(half + SHOULDER, -SINK - 0.1), shade, 1, 0, distance / SHOULDER);

        leftLine.row(at(-half + LINE_INSET, 0.02), at(-half + LINE_INSET + LINE_WIDTH, 0.02), paint);
        rightLine.row(at(half - LINE_INSET - LINE_WIDTH, 0.02), at(half - LINE_INSET, 0.02), paint);
    }

    // Both sides, so a ribbon does not have to care which way round it was wound.
    // Wet, the road is the one thing that is shiny: it picks up the sky and the
    // car's lamps. Dry, it is matt and cheaper to draw.
    const surface = conditions.wet
        ? new THREE.MeshStandardMaterial({
              vertexColors: true,
              side: THREE.DoubleSide,
              map: textures[palette.texture],
              roughness: stage.surface === 'gravel' ? 0.55 : 0.28,
              metalness: 0,
              envMap: sky,
              envMapIntensity: 0.75,
          })
        : new THREE.MeshLambertMaterial({ vertexColors: true, side: THREE.DoubleSide, map: textures[palette.texture] });
    const edge = new THREE.MeshLambertMaterial({ vertexColors: true, side: THREE.DoubleSide, map: textures.verge });

    // Painted lines are drawn a hair above the tarmac. Nudged forward in depth
    // as well, or at a distance the two fight for the same pixels and flicker.
    const painted = new THREE.MeshLambertMaterial({
        vertexColors: true,
        side: THREE.DoubleSide,
        polygonOffset: true,
        polygonOffsetFactor: -2,
        polygonOffsetUnits: -2,
    });

    group.add(still(new THREE.Mesh(road.geometry(), surface)));

    for (const ribbon of [leftShoulder, rightShoulder]) {
        group.add(still(new THREE.Mesh(ribbon.geometry(), edge)));
    }

    // Nobody paints an edge line on a gravel road.
    if (palette.lined) {
        for (const ribbon of [leftLine, rightLine]) {
            group.add(still(new THREE.Mesh(ribbon.geometry(), painted)));
        }
    }

    const bands = new Ribbon();

    band(bands, stage, 0, 0.9, new THREE.Color(0xf4f1e6), half);

    stage.sectors.forEach((mark, index) => {
        const last = index === stage.sectors.length - 1;

        band(bands, stage, mark, last ? 1.6 : 0.35, new THREE.Color(last ? 0xf4f1e6 : 0xf5a524), half);
    });

    group.add(still(new THREE.Mesh(bands.geometry(), painted)));

    return group;
}

/** A stripe painted across the road at a distance from the start. */
function band(ribbon, stage, distance, depth, colour, half) {
    for (const along of [distance - depth / 2, distance + depth / 2]) {
        const road = stage.pointAt(along);
        const rx = Math.cos(road.heading);
        const rz = -Math.sin(road.heading);

        ribbon.row(
            [road.x - rx * half, road.y + 0.03, road.z - rz * half],
            [road.x + rx * half, road.y + 0.03, road.z + rz * half],
            colour,
        );
    }

    ribbon.cut();
}

/**
 | A strip of quads built a cross-section at a time.
 |
 | `cut()` ends one strip so the next row starts a new one, which is how several
 | separate stripes share a single mesh.
 */
class Ribbon {
    constructor() {
        this.positions = [];
        this.colours = [];
        this.uvs = [];
        this.indices = [];
        this.rows = 0;
        this.joined = false;
    }

    /** `uLeft`, `uRight` and `v` place a texture; a ribbon with no texture leaves them out. */
    row(left, right, colour, uLeft = 0, uRight = 1, v = 0) {
        const base = this.rows * 2;

        this.positions.push(...left, ...right);
        this.colours.push(colour.r, colour.g, colour.b, colour.r, colour.g, colour.b);
        this.uvs.push(uLeft, v, uRight, v);

        if (this.joined) {
            this.indices.push(base - 2, base - 1, base, base - 1, base + 1, base);
        }

        this.rows++;
        this.joined = true;
    }

    cut() {
        this.joined = false;
    }

    geometry() {
        const geometry = new THREE.BufferGeometry();

        geometry.setAttribute('position', new THREE.Float32BufferAttribute(this.positions, 3));
        geometry.setAttribute('color', new THREE.Float32BufferAttribute(this.colours, 3));
        geometry.setAttribute('uv', new THREE.Float32BufferAttribute(this.uvs, 2));
        geometry.setIndex(this.indices);
        geometry.computeVertexNormals();

        return geometry;
    }
}

function still(mesh) {
    mesh.matrixAutoUpdate = false;
    mesh.receiveShadow = true;

    return mesh;
}
