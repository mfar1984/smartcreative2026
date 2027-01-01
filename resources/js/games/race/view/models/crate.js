import * as THREE from 'three';

let seed = 5;
const rand = () => { seed = (seed * 16807) % 2147483647; return seed / 2147483647; };
const N = 1024;
const U = N / 512;
const AMBER = '#ffb320';

function sheet(draw, srgb) {
    const canvas = document.createElement('canvas');

    canvas.width = canvas.height = N;

    const g = canvas.getContext('2d');

    g.scale(U, U);
    draw(g);

    const texture = new THREE.CanvasTexture(canvas);

    if (srgb) texture.colorSpace = THREE.SRGBColorSpace;
    texture.anisotropy = 16;

    return texture;
}

/** A gunsight: the mark that says a weapon is inside. */
function sight(g, cx, cy, r, colour) {
    g.strokeStyle = colour;
    g.fillStyle = colour;
    g.lineWidth = r * 0.16;
    g.beginPath();
    g.arc(cx, cy, r * 0.62, 0, Math.PI * 2);
    g.stroke();

    for (let i = 0; i < 4; i++) {
        const a = (i * Math.PI) / 2;

        g.beginPath();
        g.moveTo(cx + Math.cos(a) * r * 0.36, cy + Math.sin(a) * r * 0.36);
        g.lineTo(cx + Math.cos(a) * r * 0.94, cy + Math.sin(a) * r * 0.94);
        g.stroke();
    }

    g.beginPath();
    g.arc(cx, cy, r * 0.13, 0, Math.PI * 2);
    g.fill();
}

const PANEL = 84;
const INNER = 512 - PANEL * 2;
const rivets = [];

for (let i = 0; i < 5; i++) {
    const t = 62 + (i * (512 - 124)) / 4;

    rivets.push([t, 62], [t, 450], [62, t], [450, t]);
}

function paintFace(g) {
    g.fillStyle = '#4b5540';
    g.fillRect(0, 0, 512, 512);

    for (let i = 0; i < 1400; i++) {
        g.fillStyle = `rgba(${rand() > 0.5 ? '255,255,255' : '0,0,0'},${0.02 + rand() * 0.05})`;
        g.fillRect(rand() * 512, rand() * 512, 20 + rand() * 140, 0.8);
    }

    // The sunk panel in the middle of each side.
    g.fillStyle = '#3b4432';
    g.fillRect(PANEL, PANEL, INNER, INNER);
    g.fillStyle = 'rgba(0,0,0,0.5)';
    g.fillRect(PANEL, PANEL, INNER, 5);
    g.fillRect(PANEL, PANEL, 5, INNER);
    g.fillStyle = 'rgba(255,255,255,0.18)';
    g.fillRect(PANEL, PANEL + INNER - 4, INNER, 4);
    g.fillRect(PANEL + INNER - 4, PANEL, 4, INNER);

    // Stencilled lettering.
    g.fillStyle = 'rgba(232,228,200,0.82)';
    g.font = '700 28px Arial';
    g.textBaseline = 'alphabetic';
    g.textAlign = 'left';
    g.fillText('S E N J A T A', PANEL + 20, PANEL + 42);
    g.textAlign = 'right';
    g.fillText('SC-07', PANEL + INNER - 20, PANEL + 42);

    // The sight on a dark plate.
    g.fillStyle = '#12150e';
    g.beginPath();
    g.arc(256, 238, 96, 0, Math.PI * 2);
    g.fill();
    g.strokeStyle = 'rgba(255,255,255,0.22)';
    g.lineWidth = 3;
    g.stroke();
    sight(g, 256, 238, 84, AMBER);

    // Warning stripes along the foot of the panel.
    g.save();
    g.beginPath();
    g.rect(PANEL + 16, PANEL + INNER - 70, INNER - 32, 52);
    g.clip();
    g.fillStyle = '#e0ad14';
    g.fillRect(0, 0, 512, 512);
    g.fillStyle = '#121212';

    for (let x = -80; x < 560; x += 46) {
        g.beginPath();
        g.moveTo(x, 512); g.lineTo(x + 23, 512); g.lineTo(x + 23 + 180, 332); g.lineTo(x + 180, 332);
        g.fill();
    }

    g.restore();

    // Rivets round the edge.
    for (const [x, y] of rivets) {
        const fade = g.createRadialGradient(x - 3, y - 3, 1, x, y, 10);

        fade.addColorStop(0, '#d9dde2');
        fade.addColorStop(0.7, '#7d838b');
        fade.addColorStop(1, '#2a2d31');
        g.fillStyle = fade;
        g.beginPath();
        g.arc(x, y, 9, 0, Math.PI * 2);
        g.fill();
    }

    // Scratches down to bare steel, and chipped paint.
    for (let i = 0; i < 130; i++) {
        const x = rand() * 512;
        const y = rand() * 512;
        const a = rand() * Math.PI;
        const long = 6 + rand() * 50;

        g.strokeStyle = `rgba(205,210,214,${0.15 + rand() * 0.4})`;
        g.lineWidth = 0.5 + rand() * 1.2;
        g.beginPath();
        g.moveTo(x, y);
        g.lineTo(x + Math.cos(a) * long, y + Math.sin(a) * long);
        g.stroke();
    }

    for (let i = 0; i < 260; i++) {
        g.fillStyle = `rgba(${rand() > 0.6 ? '190,196,200' : '40,46,34'},${0.25 + rand() * 0.45})`;
        g.fillRect(rand() * 512, rand() * 512, 1 + rand() * 4, 1 + rand() * 3);
    }
}

function heightFace(g) {
    g.fillStyle = '#808080';
    g.fillRect(0, 0, 512, 512);
    g.fillStyle = '#5c5c5c';
    g.fillRect(PANEL, PANEL, INNER, INNER);
    g.fillStyle = '#484848';
    g.beginPath();
    g.arc(256, 238, 96, 0, Math.PI * 2);
    g.fill();
    sight(g, 256, 238, 84, '#707070');

    for (const [x, y] of rivets) {
        const fade = g.createRadialGradient(x, y, 1, x, y, 10);

        fade.addColorStop(0, '#ffffff');
        fade.addColorStop(1, '#808080');
        g.fillStyle = fade;
        g.beginPath();
        g.arc(x, y, 10, 0, Math.PI * 2);
        g.fill();
    }

    for (let i = 0; i < 160; i++) {
        const x = rand() * 512;
        const y = rand() * 512;
        const a = rand() * Math.PI;
        const long = 6 + rand() * 50;

        g.strokeStyle = 'rgba(40,40,40,0.5)';
        g.lineWidth = 1;
        g.beginPath();
        g.moveTo(x, y);
        g.lineTo(x + Math.cos(a) * long, y + Math.sin(a) * long);
        g.stroke();
    }
}

function glowFace(g) {
    g.fillStyle = '#000';
    g.fillRect(0, 0, 512, 512);
    g.shadowColor = AMBER;
    g.shadowBlur = 26 * U;
    sight(g, 256, 238, 84, AMBER);
    g.shadowBlur = 0;
    sight(g, 256, 238, 84, '#ffd680');
}

let art = null;

/** A steel weapon crate that hovers over the road. Its foot is at the group's origin. */
export function buildCrate(night = false) {
    art ??= { map: sheet(paintFace, true), bump: sheet(heightFace, false), glow: sheet(glowFace, true) };

    const crate = new THREE.Group();
    const body = new THREE.Group();
    const A = 0.9;
    const h = A / 2;
    const t = 0.075;
    const face = new THREE.MeshStandardMaterial({ map: art.map, bumpMap: art.bump, bumpScale: 2.2, metalness: 0.62, roughness: 0.46, emissiveMap: art.glow, emissive: 0xffffff, emissiveIntensity: night ? 3.4 : 1.7 });
    const steel = new THREE.MeshStandardMaterial({ color: 0xb4bac2, metalness: 1, roughness: 0.3 });
    const dark = new THREE.MeshStandardMaterial({ color: 0x4d535b, metalness: 1, roughness: 0.38 });

    body.add(new THREE.Mesh(new THREE.BoxGeometry(A, A, A), face));

    // A steel bar along every edge and a block on every corner.
    for (let axis = 0; axis < 3; axis++) for (const [p, q] of [[1, 1], [1, -1], [-1, 1], [-1, -1]]) {
        const size = [t, t, t];
        const at = [0, 0, 0];

        size[axis] = A + t;
        at[(axis + 1) % 3] = p * h;
        at[(axis + 2) % 3] = q * h;

        const bar = new THREE.Mesh(new THREE.BoxGeometry(...size), steel);

        bar.position.set(...at);
        body.add(bar);
    }

    for (const x of [1, -1]) for (const y of [1, -1]) for (const z of [1, -1]) {
        const block = new THREE.Mesh(new THREE.BoxGeometry(0.13, 0.13, 0.13), dark);
        const bolt = new THREE.Mesh(new THREE.SphereGeometry(0.03, 8, 6), steel);

        block.position.set(x * h, y * h, z * h);
        bolt.position.set(x * (h + 0.05), y * (h + 0.05), z * (h + 0.05));
        body.add(block, bolt);
    }

    // Latches that hold the lid, and a carrying handle on top.
    for (const z of [1, -1]) for (const x of [0.24, -0.24]) {
        const latch = new THREE.Mesh(new THREE.BoxGeometry(0.1, 0.15, 0.03), steel);
        const pin = new THREE.Mesh(new THREE.CylinderGeometry(0.018, 0.018, 0.12, 6), dark);

        latch.position.set(x, h - 0.09, z * (h + 0.015));
        pin.rotation.z = Math.PI / 2;
        pin.position.set(x, h - 0.03, z * (h + 0.035));
        body.add(latch, pin);
    }

    const handle = new THREE.Mesh(new THREE.TorusGeometry(0.15, 0.02, 6, 12, Math.PI), steel);

    handle.position.set(0, h + 0.035, 0);
    body.add(handle);

    for (const x of [0.15, -0.15]) {
        const foot = new THREE.Mesh(new THREE.BoxGeometry(0.09, 0.025, 0.11), dark);

        foot.position.set(x, h + 0.045, 0);
        body.add(foot);
    }

    body.position.y = 0.34 + h;
    body.rotation.z = 0.07;
    body.rotation.x = -0.05;
    body.traverse((part) => { part.castShadow = true; });
    crate.add(body);

    // Its own shadow and a ring of light on the road beneath it.
    const under = document.createElement('canvas');

    under.width = under.height = 256;

    const g = under.getContext('2d');
    const shade = g.createRadialGradient(128, 128, 10, 128, 128, 78);

    shade.addColorStop(0, 'rgba(0,0,0,0.7)');
    shade.addColorStop(1, 'rgba(0,0,0,0)');
    g.fillStyle = shade;
    g.fillRect(0, 0, 256, 256);
    g.shadowColor = AMBER;
    g.shadowBlur = 14;
    g.strokeStyle = 'rgba(255,179,32,0.95)';
    g.lineWidth = 5;
    g.beginPath();
    g.arc(128, 128, 98, 0, Math.PI * 2);
    g.stroke();
    g.setLineDash([26, 18]);
    g.lineWidth = 3;
    g.beginPath();
    g.arc(128, 128, 112, 0, Math.PI * 2);
    g.stroke();

    const ground = new THREE.Mesh(new THREE.PlaneGeometry(2.1, 2.1), new THREE.MeshBasicMaterial({ map: new THREE.CanvasTexture(under), transparent: true, depthWrite: false }));

    ground.material.map.colorSpace = THREE.SRGBColorSpace;
    ground.rotation.x = -Math.PI / 2;
    ground.position.y = 0.02;
    ground.renderOrder = 2;
    ground.name = 'contact';
    crate.add(ground);

    return crate;
}
