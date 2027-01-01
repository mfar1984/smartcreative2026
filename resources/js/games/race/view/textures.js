import * as THREE from 'three';

/*
 | Every picture in the game is painted here, on a canvas, when the page opens.
 | Nothing is downloaded and nothing belongs to anybody else.
 |
 | The painting uses its own dice, not Math.random, so the road looks the same
 | on every visit.
 */

let seed = 11;

export function reseed(value = 11) {
    seed = value;
}

export const rand = () => {
    seed = (seed * 16807) % 2147483647;

    return seed / 2147483647;
};

export function canvasTexture(width, height, draw, { srgb = true, repeat = true, anisotropy = 8 } = {}) {
    const canvas = document.createElement('canvas');

    canvas.width = width;
    canvas.height = height;
    draw(canvas.getContext('2d'), width, height);

    const texture = new THREE.CanvasTexture(canvas);

    if (srgb) {
        texture.colorSpace = THREE.SRGBColorSpace;
    }

    if (repeat) {
        texture.wrapS = texture.wrapT = THREE.RepeatWrapping;
    }

    texture.anisotropy = anisotropy;

    return texture;
}

export function grain(g, w, h, amount) {
    const image = g.getImageData(0, 0, w, h);
    const data = image.data;

    for (let i = 0; i < data.length; i += 4) {
        const n = (rand() - 0.5) * amount;

        data[i] += n;
        data[i + 1] += n;
        data[i + 2] += n;
    }

    g.putImageData(image, 0, 0);
}

export function blotches(g, w, h, count, size, dark, light) {
    for (let i = 0; i < count; i++) {
        const x = rand() * w;
        const y = rand() * h;
        const r = size * (0.4 + rand());
        const fade = g.createRadialGradient(x, y, 0, x, y, r);

        fade.addColorStop(0, rand() > 0.5 ? dark : light);
        fade.addColorStop(1, 'rgba(0,0,0,0)');
        g.fillStyle = fade;

        // Drawn again past each edge, so the picture meets itself when it repeats.
        for (const dx of [-w, 0, w]) {
            for (const dy of [-h, 0, h]) {
                g.setTransform(1, 0, 0, 1, dx, dy);
                g.fillRect(x - r, y - r, r * 2, r * 2);
            }
        }
    }

    g.setTransform(1, 0, 0, 1, 0, 0);
}

/**
 | The road surface: asphalt, rubber laid down by tyres, worn paint. u runs
 | across the road, v along it.
 |
 | @param metresWide  the whole width of the road
 | @param metresLong  how much road one picture covers
 | @param size        pixels across; half that along
 */
export function asphalt(metresWide, metresLong, size) {
    return canvasTexture(size, size / 2, (g, w, h) => {
        const perMetre = w / metresWide;
        const alongMetre = h / metresLong;
        const k = w / 4096;

        g.fillStyle = '#3b3c40';
        g.fillRect(0, 0, w, h);
        blotches(g, w, h, 150, 260 * k, 'rgba(0,0,0,0.10)', 'rgba(255,255,255,0.05)');

        // Where the cars run the surface is darker and smoother.
        for (let lane = 0; lane < 8; lane++) {
            const middle = (lane + 0.5) / 8;
            const band = g.createLinearGradient((middle - 0.05) * w, 0, (middle + 0.05) * w, 0);

            band.addColorStop(0, 'rgba(0,0,0,0)');
            band.addColorStop(0.5, 'rgba(0,0,0,0.15)');
            band.addColorStop(1, 'rgba(0,0,0,0)');
            g.fillStyle = band;
            g.fillRect(0, 0, w, h);
        }

        for (let i = 0; i < 620; i++) {
            g.fillStyle = `rgba(0,0,0,${0.03 + rand() * 0.07})`;
            g.fillRect((0.03 + rand() * 0.94) * w, 0, (1 + rand() * 3) * k, h);
        }

        grain(g, w, h, 34);

        const paint = (x, y, wide, tall, alpha) => {
            g.fillStyle = `rgba(236,236,228,${alpha})`;
            g.fillRect(x, y, wide, tall);
        };

        // Solid lines at the edges, broken lines between the lanes.
        paint(0.45 * perMetre, 0, 0.2 * perMetre, h, 0.9);
        paint(w - 0.65 * perMetre, 0, 0.2 * perMetre, h, 0.9);

        for (let lane = 1; lane < 8; lane++) {
            for (let dash = 0; dash < 4; dash++) {
                paint((lane / 8) * w - 0.08 * perMetre, dash * (metresLong / 4) * alongMetre, 0.16 * perMetre, (metresLong / 12) * alongMetre, 0.86);
            }
        }

        // Wear on the paint.
        for (let i = 0; i < 11000 * k; i++) {
            g.fillStyle = `rgba(59,60,64,${0.25 + rand() * 0.5})`;
            g.fillRect(rand() * w, rand() * h, 1 + rand() * 3, 1 + rand() * 5);
        }
    }, { anisotropy: 16 });
}

export function roughGround(base, dark, light) {
    return canvasTexture(512, 512, (g, w, h) => {
        g.fillStyle = base;
        g.fillRect(0, 0, w, h);
        blotches(g, w, h, 70, 70, dark, light);
        grain(g, w, h, 30);
    });
}

export function kerbStripes() {
    return canvasTexture(32, 128, (g, w, h) => {
        g.fillStyle = '#d9d9d4';
        g.fillRect(0, 0, w, h);
        g.fillStyle = '#c0161a';
        g.fillRect(0, 0, w, h / 2);
        grain(g, w, h, 18);
    });
}

/** The start line: two rows of black and white squares. */
export function chequers() {
    return canvasTexture(1024, 64, (g, w, h) => {
        const cell = h / 2;

        for (let i = 0; i < w / cell; i++) {
            for (let j = 0; j < 2; j++) {
                g.fillStyle = (i + j) % 2 ? '#101012' : '#efefea';
                g.fillRect(i * cell, j * cell, cell, cell);
            }
        }
    }, { repeat: false });
}

/** One place on the grid: a painted bracket. */
export function gridSlot() {
    return canvasTexture(128, 256, (g, w) => {
        g.strokeStyle = 'rgba(240,240,232,0.92)';
        g.lineWidth = 8;
        g.beginPath();
        g.moveTo(4, 20);
        g.lineTo(4, 4);
        g.lineTo(w - 4, 4);
        g.lineTo(w - 4, 20);
        g.stroke();
    }, { repeat: false });
}

export function words(text, width, height, { background = '#0c0e13', band = '#e0a83a', size = 74 } = {}) {
    return canvasTexture(width, height, (g, w, h) => {
        g.fillStyle = background;
        g.fillRect(0, 0, w, h);
        g.fillStyle = band;
        g.fillRect(0, 0, w, 8);
        g.fillRect(0, h - 8, w, 8);
        g.fillStyle = '#f4f4f0';
        g.font = `700 ${size}px Arial, sans-serif`;
        g.textAlign = 'center';
        g.textBaseline = 'middle';
        g.fillText(text, w / 2, h / 2 + 4);
    }, { repeat: false });
}

/** Arrows painted on the road where a burst of speed is given. */
export function arrows() {
    return canvasTexture(128, 256, (g, w) => {
        g.fillStyle = 'rgba(12,14,18,0.92)';
        g.fillRect(0, 0, w, 256);
        g.strokeStyle = '#ffb020';
        g.lineWidth = 17;
        g.lineJoin = 'miter';

        for (let i = 0; i < 3; i++) {
            g.beginPath();
            g.moveTo(17, 75 + i * 75);
            g.lineTo(w / 2, 20 + i * 75);
            g.lineTo(w - 17, 75 + i * 75);
            g.stroke();
        }
    }, { repeat: false });
}

/** The outline of a puddle: white where there is water. */
export function puddleShape() {
    return canvasTexture(256, 256, (g, w, h) => {
        g.fillStyle = '#000';
        g.fillRect(0, 0, w, h);
        g.filter = 'blur(2px)';
        g.fillStyle = '#fff';

        for (let i = 0; i < 9; i++) {
            g.beginPath();
            g.ellipse(128 + (rand() - 0.5) * 75, 128 + (rand() - 0.5) * 75, 35 + rand() * 37, 27 + rand() * 30, rand() * 3, 0, Math.PI * 2);
            g.fill();
        }
    }, { srgb: false, repeat: false });
}

/** A soft round glow, for a burst and for the sun. */
export function glow(rgb = '255,255,255') {
    return canvasTexture(128, 128, (g) => {
        const fade = g.createRadialGradient(64, 64, 0, 64, 64, 64);

        fade.addColorStop(0, 'rgba(255,255,255,1)');
        fade.addColorStop(0.12, `rgba(${rgb},0.95)`);
        fade.addColorStop(0.35, `rgba(${rgb},0.35)`);
        fade.addColorStop(1, `rgba(${rgb},0)`);
        g.fillStyle = fade;
        g.fillRect(0, 0, 128, 128);
    }, { repeat: false });
}
