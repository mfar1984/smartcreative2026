import * as THREE from 'three';
import { mergeGeometries } from 'three/addons/utils/BufferGeometryUtils.js';

/*
 | Many small parts into a few big ones.
 |
 | A model is built the way it is thought about: a seat, a steering wheel, four
 | bolts on each rim, each with a material of its own. Drawn that way, one car
 | is two hundred separate requests to the graphics card, and twelve cars are
 | more than a phone gets through in a frame.
 |
 | Two things are done about it.
 |
 | PLAIN MATERIALS SHARE ONE. A material that is only a colour, a roughness
 | and a metalness needs no material of its own: those three numbers are put
 | in one cell of a small picture (the palette), and every part painted that
 | way is joined into a single shape whose every corner points at its cell.
 | One request draws the seat, the frame, the tyres and the driver's nose.
 |
 | THE REST ARE JOINED BY MATERIAL. Lacquered paint, glass, anything with a
 | picture on it and anything see-through keep their own material, and parts
 | that share one become one shape.
 |
 | What is kept apart: anything named in `apart` (wheels turn; a shadow blob
 | is drawn last), which is handed back still in its place.
 */

const CELLS = 256;
const GLOW = 4; // the brightest a glowing cell can be

const colours = new Uint8Array(CELLS * 4);
const surfaces = new Uint8Array(CELLS * 4).fill(255);
const glows = new Uint8Array(CELLS * 4);
const cells = new Map();

const picture = (data, srgb) => {
    const texture = new THREE.DataTexture(data, CELLS, 1, THREE.RGBAFormat);

    texture.magFilter = texture.minFilter = THREE.NearestFilter;
    texture.generateMipmaps = false;

    if (srgb) {
        texture.colorSpace = THREE.SRGBColorSpace;
    }

    texture.needsUpdate = true;

    return texture;
};

const colourPicture = picture(colours, true);
const surfacePicture = picture(surfaces, false);
const glowPicture = picture(glows, true);

/** The one material every plain part is drawn with. */
export const PALETTE = new THREE.MeshStandardMaterial({
    map: colourPicture,
    roughnessMap: surfacePicture,
    metalnessMap: surfacePicture,
    roughness: 1,
    metalness: 1,
    emissiveMap: glowPicture,
    emissive: 0xffffff,
    emissiveIntensity: GLOW,
    side: THREE.DoubleSide,
});

/** Whether a material is only a colour, a roughness and a metalness. */
function plain(material) {
    if (!material.isMeshStandardMaterial || material.transparent || material.map || material.bumpMap || material.alphaMap || material.emissiveMap) {
        return false;
    }

    // Lacquer over metal is what makes the paint look like paint: it stays.
    return !(material.isMeshPhysicalMaterial && material.clearcoat >= 1 && material.metalness >= 0.85);
}

/** The palette cell for a plain material, made the first time it is asked for. */
function cellOf(material) {
    const glow = material.emissive.clone().multiplyScalar(Math.min(material.emissiveIntensity / GLOW, 1));
    const key = [material.color.getHexString(), material.roughness, material.metalness, glow.getHexString()].join('|');

    if (!cells.has(key)) {
        const index = cells.size;

        if (index >= CELLS) {
            throw new Error('The palette is full.');
        }

        const put = (into, hex, alpha = 255) => {
            into.set([(hex >> 16) & 255, (hex >> 8) & 255, hex & 255, alpha], index * 4);
        };

        put(colours, material.color.getHex(THREE.SRGBColorSpace));
        put(glows, glow.getHex(THREE.SRGBColorSpace));
        // three.js reads roughness from green and metalness from blue.
        surfaces.set([255, Math.round(material.roughness * 255), Math.round(material.metalness * 255), 255], index * 4);
        colourPicture.needsUpdate = surfacePicture.needsUpdate = glowPicture.needsUpdate = true;
        cells.set(key, index);
    }

    return cells.get(key);
}

/**
 | Everything under `root`, joined.
 |
 | @param root   a Group, standing at the origin, not yet in a scene
 | @param apart  names of children to leave out and hand back
 | @returns {{ group: THREE.Group, kept: THREE.Object3D[] }}
 */
export function joined(root, apart = []) {
    const kept = [];
    const lifted = [];

    root.updateMatrixWorld(true);

    // Taken out first, so joining what is left does not swallow them.
    root.traverse((part) => {
        if (apart.includes(part.name)) {
            lifted.push(part);
        }
    });

    for (const part of lifted) {
        const matrix = part.matrixWorld.clone();

        part.removeFromParent();
        matrix.decompose(part.position, part.quaternion, part.scale);
        kept.push(part);
    }

    const byMaterial = new Map();

    root.traverse((part) => {
        if (!part.isMesh || Array.isArray(part.material)) {
            return;
        }

        const isPlain = plain(part.material);
        const key = isPlain ? 'palette' : signature(part.material);

        if (!byMaterial.has(key)) {
            byMaterial.set(key, { material: isPlain ? PALETTE : part.material, shapes: [], shadow: false });
        }

        const entry = byMaterial.get(key);

        entry.shapes.push(baked(part.geometry, part.matrixWorld, isPlain ? cellOf(part.material) : -1));
        entry.shadow ||= part.castShadow;
    });

    const group = new THREE.Group();

    for (const { material, shapes, shadow } of byMaterial.values()) {
        const mesh = new THREE.Mesh(shapes.length === 1 ? shapes[0] : mergeGeometries(shapes, false), material);

        mesh.castShadow = shadow;
        group.add(mesh);
    }

    for (const part of kept) {
        group.add(part);
    }

    return { group, kept };
}

/**
 | A shape moved to where its part stood, with nothing left to look up later.
 |
 | @param cell  its palette cell, or -1 to keep the shape's own picture coordinates
 */
function baked(geometry, matrix, cell) {
    const shape = geometry.index ? geometry.toNonIndexed() : geometry.clone();

    for (const name of Object.keys(shape.attributes)) {
        if (name !== 'position' && name !== 'normal' && name !== 'uv') {
            shape.deleteAttribute(name);
        }
    }

    shape.morphAttributes = {};

    if (!shape.attributes.normal) {
        shape.computeVertexNormals();
    }

    const count = shape.attributes.position.count;

    if (cell >= 0) {
        const uv = new Float32Array(count * 2);

        for (let i = 0; i < count; i++) {
            uv[i * 2] = (cell + 0.5) / CELLS;
            uv[i * 2 + 1] = 0.5;
        }

        shape.setAttribute('uv', new THREE.BufferAttribute(uv, 2));
    } else if (!shape.attributes.uv) {
        shape.setAttribute('uv', new THREE.BufferAttribute(new Float32Array(count * 2), 2));
    }

    shape.applyMatrix4(matrix);

    // A mirrored part has its faces wound the other way; turn them back.
    if (matrix.determinant() < 0) {
        for (const name of ['position', 'normal', 'uv']) {
            const attribute = shape.attributes[name];
            const size = attribute.itemSize;
            const array = attribute.array;

            for (let corner = 0; corner < attribute.count; corner += 3) {
                for (let k = 0; k < size; k++) {
                    const b = (corner + 1) * size + k;
                    const c = (corner + 2) * size + k;
                    const held = array[b];

                    array[b] = array[c];
                    array[c] = held;
                }
            }
        }
    }

    return shape;
}

const ids = new WeakMap();
let nextId = 1;

/**
 | Two materials that would draw the same are the same, whichever object they
 | are. A material with a picture on it is only ever itself.
 */
function signature(material) {
    if (material.map || material.emissiveMap || material.bumpMap || material.alphaMap) {
        if (!ids.has(material)) {
            ids.set(material, nextId++);
        }

        return 'own:' + ids.get(material);
    }

    return [
        material.type,
        material.color?.getHexString(),
        material.emissive?.getHexString(),
        material.emissiveIntensity,
        material.metalness,
        material.roughness,
        material.clearcoat,
        material.clearcoatRoughness,
        material.transparent,
        material.opacity,
        material.side,
        material.depthWrite,
    ].join('|');
}

/** How many triangles are under something, for the debug line. */
export function trianglesIn(root) {
    let count = 0;

    root.traverse((part) => {
        if (part.isMesh) {
            const geometry = part.geometry;

            count += (geometry.index ? geometry.index.count : geometry.attributes.position.count) / 3;
        }
    });

    return Math.round(count);
}
