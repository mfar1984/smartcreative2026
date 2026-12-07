import * as THREE from 'three';

import { mulberry32 } from '../sim/terrain.js';

/*
 | Every surface in the game, painted onto a canvas when the page opens.
 |
 | There is still not one image file. Each texture here is a few hundred random
 | dabs from a seeded generator, which costs a few milliseconds at start-up and
 | nothing to download, and belongs to nobody else.
 |
 | Every one of them tiles: whatever is drawn near an edge is drawn again on the
 | opposite edge, so a road two kilometres long can repeat a patch seven metres
 | long without a seam every seven metres.
 |
 | Two kinds are made. A COLOUR texture is the surface as it looks and is used as
 | it is. A DETAIL texture is grey, averages about 0.8, and is multiplied into
 | whatever colour the mesh already has, so the same grain can sit on green grass
 | and on brown dirt.
 */

const SIZE = 256;

/** How much brighter a mesh's own colour must be to come out right under a detail texture. */
export const DETAIL_GAIN = 1.25;

export function makeTextures(renderer) {
    const sharp = Math.min(renderer.capabilities.getMaxAnisotropy(), 4);

    return {
        tarmac: colour('tarmac', tarmac, sharp),
        gravel: colour('gravel', gravel, sharp),
        verge: colour('verge', verge, sharp),
        ground: detail('turf', turf, sharp),
        leaves: detail('leaves', leaves, 1),
        stone: detail('stone', stone, 1),
        cloud: detail('cloud', cloud, 1),
    };
}

/* -------------------------------------------------------------------------
 | The surfaces
 * ---------------------------------------------------------------------- */

/**
 | Tarmac, the full width of the road across the picture.
 |
 | Left to right is kerb to kerb, so the two darker bands are where tyres run and
 | they stay where tyres run however long the road is.
 */
function tarmac(context, random) {
    fill(context, '#4a4f57');
    dabs(context, random, 60, 18, 60, (r) => `rgba(${r() < 0.5 ? '20,22,26' : '120,124,130'},0.07)`);
    grain(context, random, 16, { bright: 0.02, dark: 0.03 });

    lane(context, 0.27, 0.13, 'rgba(18,20,24,0.34)');
    lane(context, 0.73, 0.13, 'rgba(18,20,24,0.34)');
    lane(context, 0.5, 0.08, 'rgba(160,160,150,0.07)');
    lane(context, 0.0, 0.07, 'rgba(150,140,115,0.3)');
    lane(context, 1.0, 0.07, 'rgba(150,140,115,0.3)');

    cracks(context, random, 5, 'rgba(14,15,18,0.55)');
}

/** A gravel road: packed and dark where the wheels go, loose and pale between. */
function gravel(context, random) {
    fill(context, '#a08b69');
    dabs(context, random, 70, 14, 46, (r) => `rgba(${r() < 0.5 ? '70,58,40' : '196,180,150'},0.1)`);
    dabs(context, random, 900, 1, 3.2, (r) => {
        const tone = 90 + Math.floor(r() * 110);

        return `rgba(${tone},${Math.floor(tone * 0.9)},${Math.floor(tone * 0.72)},0.55)`;
    });
    grain(context, random, 20, { bright: 0.03, dark: 0.03 });

    lane(context, 0.27, 0.15, 'rgba(60,48,32,0.36)');
    lane(context, 0.73, 0.15, 'rgba(60,48,32,0.36)');
    lane(context, 0.5, 0.09, 'rgba(214,200,170,0.22)');
}

/** The strip between the road and the grass. */
function verge(context, random) {
    fill(context, '#8a7d60');
    dabs(context, random, 50, 10, 40, (r) => `rgba(${r() < 0.5 ? '60,52,36' : '170,160,130'},0.12)`);
    dabs(context, random, 500, 1, 3, (r) => {
        const tone = 80 + Math.floor(r() * 100);

        return `rgba(${tone},${Math.floor(tone * 0.92)},${Math.floor(tone * 0.76)},0.5)`;
    });
    dabs(context, random, 60, 3, 9, () => 'rgba(74,104,50,0.3)');
    grain(context, random, 18, { bright: 0.02, dark: 0.03 });
}

/** Grass, as grain: blades too small to draw one at a time. */
function turf(context, random) {
    fill(context, 'rgb(204,204,204)');
    dabs(context, random, 40, 20, 70, (r) => (r() < 0.5 ? 'rgba(120,120,120,0.16)' : 'rgba(255,255,255,0.14)'));
    dabs(context, random, 260, 2, 7, (r) => (r() < 0.6 ? 'rgba(96,96,96,0.2)' : 'rgba(255,255,255,0.2)'));

    // Short strokes, all leaning much the same way, as mown grass does.
    for (let count = 0; count < 2600; count++) {
        const x = random() * SIZE;
        const y = random() * SIZE;
        const length = 2 + random() * 5;
        const lean = (random() - 0.5) * 2.4;

        context.strokeStyle = random() < 0.55 ? 'rgba(90,90,90,0.3)' : 'rgba(255,255,255,0.3)';
        context.lineWidth = 1;
        wrapped(x, y, length + 2, (ox, oy) => {
            context.beginPath();
            context.moveTo(ox, oy);
            context.lineTo(ox + lean, oy - length);
            context.stroke();
        });
    }

    grain(context, random, 22, { bright: 0, dark: 0 });
}

/** A tree's crown: clumps of leaves with dark gaps between them. */
function leaves(context, random) {
    fill(context, 'rgb(150,150,150)');
    dabs(context, random, 150, 6, 16, () => 'rgba(40,40,40,0.5)');
    dabs(context, random, 520, 2, 7, (r) => (r() < 0.35 ? 'rgba(30,30,30,0.45)' : 'rgba(255,255,255,0.5)'));
    dabs(context, random, 700, 1, 2.5, () => 'rgba(255,255,255,0.55)');
    grain(context, random, 26, { bright: 0, dark: 0.02 });
}

function stone(context, random) {
    fill(context, 'rgb(200,200,200)');
    dabs(context, random, 60, 10, 40, (r) => (r() < 0.5 ? 'rgba(90,90,90,0.22)' : 'rgba(255,255,255,0.2)'));
    cracks(context, random, 9, 'rgba(40,40,40,0.5)');
    grain(context, random, 30, { bright: 0.01, dark: 0.04 });
}

/** Soft lumps on black, read by the sky as "how much cloud is here". */
function cloud(context, random) {
    fill(context, 'rgb(0,0,0)');
    dabs(context, random, 26, 26, 70, () => 'rgba(255,255,255,0.3)');
    dabs(context, random, 70, 8, 26, () => 'rgba(255,255,255,0.22)');
    dabs(context, random, 30, 14, 40, () => 'rgba(0,0,0,0.3)');
}

/* -------------------------------------------------------------------------
 | Brushes
 * ---------------------------------------------------------------------- */

function fill(context, style) {
    context.fillStyle = style;
    context.fillRect(0, 0, SIZE, SIZE);
}

/** Soft round dabs, each repeated across whichever edges it overlaps. */
function dabs(context, random, count, smallest, largest, style) {
    for (let index = 0; index < count; index++) {
        const radius = smallest + random() * (largest - smallest);
        const x = random() * SIZE;
        const y = random() * SIZE;
        const paint = style(random);

        wrapped(x, y, radius, (ox, oy) => {
            const fade = context.createRadialGradient(ox, oy, 0, ox, oy, radius);

            fade.addColorStop(0, paint);
            fade.addColorStop(1, paint.replace(/[\d.]+\)$/, '0)'));
            context.fillStyle = fade;
            context.fillRect(ox - radius, oy - radius, radius * 2, radius * 2);
        });
    }
}

/** Call `draw` at (x, y) and again wherever a shape that size spills over an edge. */
function wrapped(x, y, reach, draw) {
    for (const dx of [-SIZE, 0, SIZE]) {
        for (const dy of [-SIZE, 0, SIZE]) {
            const ox = x + dx;
            const oy = y + dy;

            if (ox + reach >= 0 && ox - reach <= SIZE && oy + reach >= 0 && oy - reach <= SIZE) {
                draw(ox, oy);
            }
        }
    }
}

/** A band running the length of the road, soft at both sides. */
function lane(context, centre, width, style) {
    const from = (centre - width) * SIZE;
    const to = (centre + width) * SIZE;
    const fade = context.createLinearGradient(from, 0, to, 0);
    const clear = style.replace(/[\d.]+\)$/, '0)');

    fade.addColorStop(0, clear);
    fade.addColorStop(0.5, style);
    fade.addColorStop(1, clear);
    context.fillStyle = fade;
    context.fillRect(from, 0, to - from, SIZE);
}

/** Thin wandering lines. Kept clear of the edges so none is cut off by one. */
function cracks(context, random, count, style) {
    context.strokeStyle = style;
    context.lineWidth = 1;

    for (let index = 0; index < count; index++) {
        let x = 24 + random() * (SIZE - 48);
        let y = 24 + random() * (SIZE - 48);

        context.beginPath();
        context.moveTo(x, y);

        for (let step = 0; step < 9; step++) {
            x = Math.min(Math.max(x + (random() - 0.5) * 22, 6), SIZE - 6);
            y = Math.min(Math.max(y + (random() - 0.3) * 14, 6), SIZE - 6);
            context.lineTo(x, y);
        }

        context.stroke();
    }
}

/** Per-pixel noise, with an occasional pale or dark fleck: the stones in the mix. */
function grain(context, random, strength, flecks) {
    const image = context.getImageData(0, 0, SIZE, SIZE);
    const data = image.data;

    for (let index = 0; index < data.length; index += 4) {
        const roll = random();
        let shift = (random() - 0.5) * 2 * strength;

        if (roll < flecks.bright) {
            shift += 55;
        } else if (roll < flecks.bright + flecks.dark) {
            shift -= 45;
        }

        data[index] += shift;
        data[index + 1] += shift;
        data[index + 2] += shift;
    }

    context.putImageData(image, 0, 0);
}

/* -------------------------------------------------------------------------
 | From a canvas to something a material can use
 * ---------------------------------------------------------------------- */

function colour(name, paint, anisotropy) {
    const texture = make(name, paint, anisotropy);

    texture.colorSpace = THREE.SRGBColorSpace;

    return texture;
}

function detail(name, paint, anisotropy) {
    return make(name, paint, anisotropy);
}

function make(name, paint, anisotropy) {
    const canvas = document.createElement('canvas');

    canvas.width = SIZE;
    canvas.height = SIZE;

    // Seeded by name, so the tarmac is the same tarmac every visit. The name is
    // passed in rather than read off the function: a build renames functions.
    paint(canvas.getContext('2d', { willReadFrequently: true }), mulberry32(hash(name)));

    const texture = new THREE.CanvasTexture(canvas);

    texture.wrapS = THREE.RepeatWrapping;
    texture.wrapT = THREE.RepeatWrapping;
    texture.anisotropy = anisotropy;

    return texture;
}

function hash(text) {
    let value = 2166136261;

    for (let index = 0; index < text.length; index++) {
        value = Math.imul(value ^ text.charCodeAt(index), 16777619);
    }

    return value >>> 0;
}
