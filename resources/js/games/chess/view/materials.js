/*
 | What the 3D board and pieces are made of: brushed and polished metal, carbon
 | weave, marble, wood.
 |
 | Every surface is drawn here, on a small canvas, the first time it is wanted.
 | There is no picture file to load, so a game starts as soon as its script has.
 */
import * as THREE from 'three';

/** The same "random" marks every time, so a board looks the same on every visit. */
function scatter(seed) {
    let state = seed;

    return () => {
        state = (state * 16807) % 2147483647;

        return state / 2147483647;
    };
}

function texture(size, draw) {
    const canvas = document.createElement('canvas');

    canvas.width = canvas.height = size;
    draw(canvas.getContext('2d'), size);

    const made = new THREE.CanvasTexture(canvas);

    made.colorSpace = THREE.SRGBColorSpace;
    made.wrapS = made.wrapT = THREE.RepeatWrapping;
    made.anisotropy = 4;

    return made;
}

const cache = new Map();

function once(key, make) {
    if (!cache.has(key)) {
        cache.set(key, make());
    }

    return cache.get(key);
}

const brushed = () => once('brushed', () => {
    const rand = scatter(7);

    return texture(256, (g, s) => {
        g.fillStyle = '#c4c7cc';
        g.fillRect(0, 0, s, s);

        for (let y = 0; y < s; y++) {
            g.fillStyle = rand() > 0.5 ? `rgba(255,255,255,${rand() * 0.22})` : `rgba(0,0,0,${rand() * 0.26})`;
            g.fillRect(0, y, s, 1);
        }
    });
});

const carbon = () => once('carbon', () => {
    const made = texture(128, (g, s) => {
        const cell = s / 4;

        for (let i = 0; i < 4; i++) {
            for (let j = 0; j < 4; j++) {
                const across = (i + j) % 2 === 0;
                const shade = across
                    ? g.createLinearGradient(i * cell, 0, (i + 1) * cell, 0)
                    : g.createLinearGradient(0, j * cell, 0, (j + 1) * cell);

                shade.addColorStop(0, '#040405');
                shade.addColorStop(0.5, '#1d1f24');
                shade.addColorStop(1, '#040405');
                g.fillStyle = shade;
                g.fillRect(i * cell, j * cell, cell, cell);
            }
        }
    });

    made.repeat.set(2, 2);

    return made;
});

function marble(key, base, veins, cloud) {
    return once(key, () => {
        const rand = scatter(key.length * 977 + 3);
        const made = texture(512, (g, s) => {
            g.fillStyle = base;
            g.fillRect(0, 0, s, s);

            for (let i = 0; i < 26; i++) {
                const x = rand() * s;
                const y = rand() * s;
                const r = 40 + rand() * 120;
                const shade = g.createRadialGradient(x, y, 0, x, y, r);

                shade.addColorStop(0, cloud);
                shade.addColorStop(1, 'rgba(0,0,0,0)');
                g.fillStyle = shade;
                g.fillRect(x - r, y - r, r * 2, r * 2);
            }

            for (let i = 0; i < 16; i++) {
                let x = rand() * s;
                let y = rand() * s;
                let angle = rand() * Math.PI * 2;

                g.beginPath();
                g.moveTo(x, y);

                for (let k = 0; k < 40; k++) {
                    angle += (rand() - 0.5) * 0.9;
                    x += Math.cos(angle) * 14;
                    y += Math.sin(angle) * 14;
                    g.lineTo(x, y);
                }

                g.strokeStyle = veins;
                g.globalAlpha = 0.25 + rand() * 0.55;
                g.lineWidth = 0.6 + rand() * 2.2;
                g.stroke();
            }

            g.globalAlpha = 1;
        });

        made.repeat.set(0.3, 0.3);

        return made;
    });
}

function wood(key, base, grain) {
    return once(key, () => {
        const rand = scatter(key.length * 613 + 11);
        const made = texture(512, (g, s) => {
            g.fillStyle = base;
            g.fillRect(0, 0, s, s);

            for (let i = 0; i < 220; i++) {
                const y0 = rand() * s;
                const swing = 2 + rand() * 6;
                const phase = rand() * 6.28;
                const wave = 0.004 + rand() * 0.01;

                g.beginPath();

                for (let x = 0; x <= s; x += 8) {
                    const y = y0 + Math.sin(x * wave + phase) * swing;

                    if (x === 0) {
                        g.moveTo(x, y);
                    } else {
                        g.lineTo(x, y);
                    }
                }

                g.strokeStyle = grain;
                g.globalAlpha = 0.05 + rand() * 0.22;
                g.lineWidth = 0.5 + rand() * 2.5;
                g.stroke();
            }

            g.globalAlpha = 1;
        });

        made.repeat.set(0.35, 0.35);

        return made;
    });
}

const std = (options) => new THREE.MeshStandardMaterial(options);
const phys = (options) => new THREE.MeshPhysicalMaterial(options);
const metal = (color, roughness = 0.2) => std({ color, metalness: 1, roughness });

const glossy = { metalness: 0, roughness: 0.22, clearcoat: 1, clearcoatRoughness: 0.06 };
const varnish = { metalness: 0, roughness: 0.45, clearcoat: 0.7, clearcoatRoughness: 0.25 };

const goldFrame = () => std({ map: brushed(), color: 0xe0a53a, metalness: 1, roughness: 0.36 });
const chrome = () => std({ map: brushed(), color: 0xd9dfe7, metalness: 1, roughness: 0.3 });

/**
 | The parts of a board, by its name: the two kinds of square, the frame round
 | them and the trim under the plinth. `vary` is for stone and wood, where no
 | two squares should show the same piece of the pattern.
 */
export function boardMaterials(name) {
    switch (name) {
        case 'blue':
            return {
                dark: phys({ map: brushed(), color: 0x1546b8, metalness: 0.9, roughness: 0.34, clearcoat: 1, clearcoatRoughness: 0.15 }),
                light: std({ map: brushed(), color: 0xe3e8ee, metalness: 0.6, roughness: 0.45 }),
                frame: chrome(),
                trim: chrome(),
            };
        case 'bronze':
            return {
                dark: std({ map: brushed(), color: 0x7a4322, metalness: 1, roughness: 0.4 }),
                light: std({ map: brushed(), color: 0xf3e0c2, metalness: 0.5, roughness: 0.5 }),
                frame: std({ map: brushed(), color: 0xc9773a, metalness: 1, roughness: 0.34 }),
                trim: std({ map: brushed(), color: 0xc9773a, metalness: 1, roughness: 0.34 }),
            };
        case 'marble':
            return {
                dark: phys({ map: marble('marble-dark', '#101114', '#9a9da6', 'rgba(70,74,86,0.25)'), ...glossy }),
                light: phys({ map: marble('marble-light', '#ecebe6', '#83868d', 'rgba(150,150,160,0.16)'), ...glossy }),
                frame: goldFrame(),
                trim: goldFrame(),
                vary: true,
            };
        case 'walnut':
            return {
                dark: phys({ map: wood('wood-dark', '#4a2c17', '#1d0f06'), ...varnish }),
                light: phys({ map: wood('wood-light', '#d9b382', '#9a6f3c'), ...varnish }),
                frame: phys({ map: wood('wood-frame', '#33190b', '#120803'), ...varnish }),
                trim: goldFrame(),
                vary: true,
            };
        case 'green':
            return {
                dark: std({ color: 0x2c6e49, metalness: 0.15, roughness: 0.55 }),
                light: std({ color: 0xece6d2, metalness: 0.05, roughness: 0.6 }),
                frame: std({ map: brushed(), color: 0x565c66, metalness: 1, roughness: 0.4 }),
                trim: chrome(),
            };
        default:
            return {
                dark: phys({ map: carbon(), metalness: 0.2, roughness: 0.55, clearcoat: 1, clearcoatRoughness: 0.1 }),
                light: std({ map: brushed(), color: 0xd5d8dd, metalness: 0.55, roughness: 0.5 }),
                frame: goldFrame(),
                trim: goldFrame(),
            };
    }
}

/** What stands under every board, whatever the board is. */
export function baseMaterials() {
    return {
        plinth: phys({ color: 0x0a0b0e, metalness: 0.5, roughness: 0.35, clearcoat: 1, clearcoatRoughness: 0.2 }),
        under: std({ color: 0x08090c, metalness: 0.6, roughness: 0.5 }),
    };
}

/** One side's pieces, by the name of their colour. */
export function pieceMaterial(name) {
    switch (name) {
        case 'pearl':
            return phys({ color: 0xf4f1ea, metalness: 0, roughness: 0.25, clearcoat: 1, clearcoatRoughness: 0.08 });
        case 'ice':
            return metal(0x9fd0ff, 0.18);
        case 'gold':
            return metal(0xffc356, 0.2);
        case 'black':
            return phys({ color: 0x0c0d10, metalness: 0.9, roughness: 0.28, clearcoat: 1, clearcoatRoughness: 0.1 });
        case 'navy':
            return metal(0x143fae, 0.22);
        case 'bronze':
            return metal(0xa85a2a, 0.25);
        case 'red':
            return metal(0x9c1422, 0.24);
        default:
            return metal(0xc3cad3, 0.2);
    }
}
