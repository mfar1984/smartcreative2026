import * as THREE from 'three';

import { makeTerrain, mulberry32 } from '../sim/terrain.js';
import { DETAIL_GAIN } from './textures.js';

/*
 | The land the road runs through.
 |
 | One regular grid over the whole stage, with every vertex lifted to the
 | terrain's height, then pressed flat wherever the road passes so the tarmac has
 | something level to sit on.
 |
 | A grid rather than a strip of land following the road, because a strip folds
 | over itself wherever the road doubles back, and the folded part draws on top
 | of the far leg of the bend.
 */

const CELL = 10; // metres between grid vertices
const MARGIN = 300; // how far the land extends past the road, every side
const FLAT = 9; // within this of the centreline, the ground is at road level
const BLEND = 30; // and by this far out it is back to the natural terrain

/**
 | How far the ground sits below the road surface.
 |
 | The grid is far coarser than the road, so the two cannot follow each other
 | exactly. Sunk by this much, the ground never shows through the tarmac; the
 | road's own shoulders cover the gap.
 */
export const SINK = 0.3;

const BUCKET = 30; // size of a lookup cell; must be at least BLEND

const GRASS_LOW = new THREE.Color(0x3d6b31);
const GRASS_HIGH = new THREE.Color(0x6c9645);
const GRASS_DRY = new THREE.Color(0x9a9150);
const DIRT = new THREE.Color(0x8b7a56);

// Under snow: white on the open ground, greyer in the dips, and churned to slush
// where cars and people have been beside the road.
const SNOW_HIGH = new THREE.Color(0xf4f7fa);
const SNOW_LOW = new THREE.Color(0xc9d3dd);
const SLUSH = new THREE.Color(0x9a9a94);

const TILE = 7; // metres of ground one repeat of the grass texture covers

/**
 | Every road sample, including the run-on before the start and after the
 | finish, with a lookup for "what is the nearest piece of road to here".
 */
export function surveyRoad(stage) {
    const samples = [];

    for (let distance = -60; distance <= stage.length + 100; distance += stage.step) {
        const road = stage.pointAt(distance);

        samples.push([road.x, road.z, road.y, road.heading, distance]);
    }

    const buckets = new Map();

    samples.forEach((sample, index) => {
        const key = bucketKey(Math.floor(sample[0] / BUCKET), Math.floor(sample[1] / BUCKET));

        if (!buckets.has(key)) {
            buckets.set(key, []);
        }

        buckets.get(key).push(index);
    });

    /**
     | Distance to the nearest road, and the height of the road there.
     |
     | Measured to the segments either side of the nearest sample and not to the
     | sample itself. Samples are five metres apart, and on a hill the road's
     | height changes by most of a metre over that; reading the height off the
     | nearest sample would leave steps in the ground under the tarmac.
     */
    function nearest(x, z) {
        const cx = Math.floor(x / BUCKET);
        const cz = Math.floor(z / BUCKET);

        let best = Infinity;
        let bestIndex = -1;

        for (let dx = -1; dx <= 1; dx++) {
            for (let dz = -1; dz <= 1; dz++) {
                const bucket = buckets.get(bucketKey(cx + dx, cz + dz));

                if (!bucket) {
                    continue;
                }

                for (const index of bucket) {
                    const sample = samples[index];
                    const gap = (x - sample[0]) ** 2 + (z - sample[1]) ** 2;

                    if (gap < best) {
                        best = gap;
                        bestIndex = index;
                    }
                }
            }
        }

        if (bestIndex < 0) {
            return { distance: Infinity, y: 0 };
        }

        let result = { distance: Math.sqrt(best), y: samples[bestIndex][2] };

        for (const from of [bestIndex - 1, bestIndex]) {
            if (from < 0 || from >= samples.length - 1) {
                continue;
            }

            const a = samples[from];
            const b = samples[from + 1];
            const dx = b[0] - a[0];
            const dz = b[1] - a[1];
            const along = Math.min(Math.max(((x - a[0]) * dx + (z - a[1]) * dz) / (dx * dx + dz * dz), 0), 1);
            const gap = Math.hypot(x - (a[0] + dx * along), z - (a[1] + dz * along));

            if (gap <= result.distance) {
                result = { distance: gap, y: a[2] + (b[2] - a[2]) * along };
            }
        }

        return result;
    }

    return { samples, nearest };
}

export function buildGround(stage, survey, textures, conditions = {}) {
    const heightAt = makeTerrain(stage.seed);
    const random = mulberry32(stage.seed ^ 0x51ed);

    /** Height of the ground as drawn: natural terrain, flattened near the road. */
    function groundAt(x, z) {
        const natural = heightAt(x, z);
        const road = survey.nearest(x, z);

        if (road.distance >= BLEND) {
            return natural;
        }

        if (road.distance <= FLAT) {
            return road.y - SINK;
        }

        return mix(road.y - SINK, natural, smooth((road.distance - FLAT) / (BLEND - FLAT)));
    }

    let minX = Infinity;
    let maxX = -Infinity;
    let minZ = Infinity;
    let maxZ = -Infinity;

    for (const [x, z] of survey.samples) {
        minX = Math.min(minX, x);
        maxX = Math.max(maxX, x);
        minZ = Math.min(minZ, z);
        maxZ = Math.max(maxZ, z);
    }

    minX -= MARGIN;
    maxX += MARGIN;
    minZ -= MARGIN;
    maxZ += MARGIN;

    const columns = Math.ceil((maxX - minX) / CELL);
    const rows = Math.ceil((maxZ - minZ) / CELL);
    const positions = new Float32Array((columns + 1) * (rows + 1) * 3);
    const colours = new Float32Array(positions.length);
    const uvs = new Float32Array((columns + 1) * (rows + 1) * 2);
    const colour = new THREE.Color();

    let cursor = 0;

    for (let row = 0; row <= rows; row++) {
        for (let column = 0; column <= columns; column++) {
            const x = minX + column * CELL;
            const z = minZ + row * CELL;
            const y = groundAt(x, z);
            const road = survey.nearest(x, z).distance;

            positions[cursor] = x;
            positions[cursor + 1] = y;
            positions[cursor + 2] = z;

            // Lighter on the tops, darker in the dips, and worn to dirt beside the road.
            colour.copy(GRASS_LOW).lerp(GRASS_HIGH, clamp01((heightAt(x, z) + 9) / 18));

            // Patches gone dry, a few tens of metres across. Without them a hill
            // of one green reads as a painted backdrop.
            const dry = 0.5 + 0.5 * Math.sin(x * 0.031 + 1.3) * Math.cos(z * 0.027 + 0.4);

            colour.lerp(GRASS_DRY, 0.45 * dry * dry);
            colour.multiplyScalar(0.92 + random() * 0.16);

            if (road < 16) {
                colour.lerp(DIRT, 0.55 * (1 - road / 16));
            }

            if (conditions.snow) {
                // Thinner on the steep and sunny tops, so the hills keep a shape.
                const lying = SNOW_LOW.clone().lerp(SNOW_HIGH, clamp01((heightAt(x, z) + 9) / 18));

                colour.lerp(lying, 0.9 - 0.25 * dry * dry);

                if (road < 12) {
                    colour.lerp(SLUSH, 0.5 * (1 - road / 12));
                }
            } else if (conditions.wet) {
                colour.multiplyScalar(0.82);
            }

            // The grass texture is multiplied in and darkens whatever it is on.
            colours[cursor] = colour.r * DETAIL_GAIN;
            colours[cursor + 1] = colour.g * DETAIL_GAIN;
            colours[cursor + 2] = colour.b * DETAIL_GAIN;

            uvs[(cursor / 3) * 2] = x / TILE;
            uvs[(cursor / 3) * 2 + 1] = z / TILE;

            cursor += 3;
        }
    }

    const indices = new Uint32Array(columns * rows * 6);
    cursor = 0;

    for (let row = 0; row < rows; row++) {
        for (let column = 0; column < columns; column++) {
            const a = row * (columns + 1) + column;
            const b = a + 1;
            const c = a + columns + 1;
            const d = c + 1;

            indices[cursor++] = a;
            indices[cursor++] = c;
            indices[cursor++] = b;
            indices[cursor++] = b;
            indices[cursor++] = c;
            indices[cursor++] = d;
        }
    }

    const geometry = new THREE.BufferGeometry();

    geometry.setAttribute('position', new THREE.BufferAttribute(positions, 3));
    geometry.setAttribute('color', new THREE.BufferAttribute(colours, 3));
    geometry.setAttribute('uv', new THREE.BufferAttribute(uvs, 2));
    geometry.setIndex(new THREE.BufferAttribute(indices, 1));
    geometry.computeVertexNormals();

    // Smooth across the grid: a hill is lit as a hill, not as the triangles it
    // happens to be made of.
    const material = new THREE.MeshLambertMaterial({ vertexColors: true, map: textures.ground });

    /*
     | The grass texture a second time, twelve times larger, multiplied over
     | itself. Up close the small copy is the blades; from a distance the large
     | one is the patches a field really has, and it is also what stops the eye
     | finding the small copy repeating every seven metres all the way to the
     | horizon.
     */
    material.onBeforeCompile = (shader) => {
        shader.fragmentShader = shader.fragmentShader.replace(
            '#include <map_fragment>',
            `#include <map_fragment>
            diffuseColor.rgb *= 0.5 + 0.65 * texture2D( map, vMapUv * 0.083 ).r;`,
        );
    };

    const mesh = new THREE.Mesh(geometry, material);

    mesh.matrixAutoUpdate = false;
    mesh.receiveShadow = true;

    return { mesh, groundAt, heightAt, triangles: indices.length / 3 };
}

/**
 | The height a car's wheels are at.
 |
 | On the road and its flattened shoulders that is the road. Further out it
 | climbs back onto the natural terrain, though the car is put back on the road
 | long before it gets that far.
 */
export function rideHeight(stage, heightAt, distance, lateral, x, z) {
    const roadY = stage.pointAt(Math.min(Math.max(distance, 0), stage.length)).y;
    const off = Math.abs(lateral);

    if (off <= FLAT) {
        return roadY;
    }

    return mix(roadY, heightAt(x, z), smooth((off - FLAT) / (BLEND - FLAT)));
}

function bucketKey(x, z) {
    return x * 100003 + z;
}

function mix(a, b, t) {
    return a + (b - a) * t;
}

function smooth(t) {
    const clamped = clamp01(t);

    return clamped * clamped * (3 - 2 * clamped);
}

function clamp01(value) {
    return value < 0 ? 0 : value > 1 ? 1 : value;
}
