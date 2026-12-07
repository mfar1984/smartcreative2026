import * as THREE from 'three';

import { mulberry32 } from '../sim/terrain.js';

/*
 | What falls: rain or snow, in a box of air that travels with the camera.
 |
 | Nothing is moved from JavaScript. Every drop is given one fixed place when the
 | page opens, and the vertex shader slides the whole lot down by how long it
 | has been falling and wraps each one back into the box around the camera. So
 | a few thousand drops cost one draw call and nothing per frame but four
 | numbers, which a phone that is already busy driving can spare.
 |
 | Kept outside the mirrored world (see scene.js) because it is placed by the
 | camera's position, which is outside it too.
 */

const BOX = new THREE.Vector3(70, 34, 70); // metres of air around the camera

const KINDS = {
    rain: { count: 2200, few: 1100, fall: 19, drift: 2.5, colour: 0xb4c2d0, opacity: 0.42 },
    snow: { count: 2400, few: 1200, fall: 1.7, drift: 0.9, colour: 0xffffff, opacity: 0.9 },
};

/**
 | @param kind    'rain' | 'snow' | null
 | @param coarse  a phone: half as many
 | @returns       { object, update(camera, seconds) } or null for nothing falling
 */
export function buildWeather(kind, coarse) {
    const spec = KINDS[kind];

    if (!spec) {
        return null;
    }

    const count = coarse ? spec.few : spec.count;
    const random = mulberry32(kind === 'rain' ? 0x7a1 : 0x5e0);

    const uniforms = {
        uCentre: { value: new THREE.Vector3() },
        uBox: { value: BOX.clone() },
        uFall: { value: 0 },
        uDrift: { value: 0 },
    };

    // Each drop's place in the box, plus where in its own sway it starts.
    const bases = new Float32Array(count * 3);
    const phases = new Float32Array(count);

    for (let index = 0; index < count; index++) {
        bases[index * 3] = random() * BOX.x;
        bases[index * 3 + 1] = random() * BOX.y;
        bases[index * 3 + 2] = random() * BOX.z;
        phases[index] = random() * Math.PI * 2;
    }

    const wrap = /* glsl */ `
        vec3 drop = position;
        drop.y -= uFall;
        drop.x += uDrift + sin(uFall * 0.6 + aPhase) * ${kind === 'snow' ? '0.9' : '0.0'};
        drop.z += sin(uFall * 0.45 + aPhase * 1.7) * ${kind === 'snow' ? '0.7' : '0.0'};
        vec3 transformed = uCentre + mod(drop - uCentre + uBox * 0.5, uBox) - uBox * 0.5;
    `;

    const head = /* glsl */ `
        uniform vec3 uCentre;
        uniform vec3 uBox;
        uniform float uFall;
        uniform float uDrift;
        attribute float aPhase;
    `;

    let object;

    if (kind === 'rain') {
        // A streak per drop: two vertices at the same place, the second lifted
        // and pushed back along the wind, so a drop is a short slanted line.
        const positions = new Float32Array(count * 6);
        const phase = new Float32Array(count * 2);
        const tail = new Float32Array(count * 2);

        for (let index = 0; index < count; index++) {
            for (let end = 0; end < 2; end++) {
                positions.set(bases.subarray(index * 3, index * 3 + 3), index * 6 + end * 3);
                phase[index * 2 + end] = phases[index];
                tail[index * 2 + end] = end;
            }
        }

        const geometry = new THREE.BufferGeometry();

        geometry.setAttribute('position', new THREE.BufferAttribute(positions, 3));
        geometry.setAttribute('aPhase', new THREE.BufferAttribute(phase, 1));
        geometry.setAttribute('aTail', new THREE.BufferAttribute(tail, 1));

        const material = new THREE.LineBasicMaterial({ color: spec.colour, transparent: true, opacity: spec.opacity, depthWrite: false });

        material.onBeforeCompile = (shader) => {
            Object.assign(shader.uniforms, uniforms);
            shader.vertexShader = head + 'attribute float aTail;\n' + shader.vertexShader.replace(
                '#include <begin_vertex>',
                wrap + 'transformed += aTail * vec3(-0.12, 0.75, 0.05);',
            );
        };

        object = new THREE.LineSegments(geometry, material);
    } else {
        const geometry = new THREE.BufferGeometry();

        geometry.setAttribute('position', new THREE.BufferAttribute(bases, 3));
        geometry.setAttribute('aPhase', new THREE.BufferAttribute(phases, 1));

        const material = new THREE.PointsMaterial({
            color: spec.colour,
            size: 0.26,
            map: flake(),
            transparent: true,
            opacity: spec.opacity,
            depthWrite: false,
            alphaTest: 0.05,
        });

        material.onBeforeCompile = (shader) => {
            Object.assign(shader.uniforms, uniforms);
            // A flake right in front of the lens would otherwise be drawn the
            // size of a dinner plate.
            shader.vertexShader = head + shader.vertexShader
                .replace('#include <begin_vertex>', wrap)
                .replace('#include <fog_vertex>', 'gl_PointSize = min(gl_PointSize, 7.0);\n#include <fog_vertex>');
        };

        object = new THREE.Points(geometry, material);
    }

    // Placed by the shader, so its own bounds mean nothing.
    object.frustumCulled = false;
    object.renderOrder = 2;

    function update(camera, seconds) {
        uniforms.uCentre.value.copy(camera.position);
        // Kept small so a long visit does not lose precision in the shader, and
        // wrapped at a whole number of boxes so no drop jumps when it is.
        uniforms.uFall.value = (uniforms.uFall.value + seconds * spec.fall) % (BOX.y * 100);
        uniforms.uDrift.value = (uniforms.uDrift.value + seconds * spec.drift) % (BOX.x * 100);
    }

    return { object, update };
}

/** A soft round flake, drawn once. */
function flake() {
    const canvas = document.createElement('canvas');

    canvas.width = 32;
    canvas.height = 32;

    const context = canvas.getContext('2d');
    const glow = context.createRadialGradient(16, 16, 0, 16, 16, 16);

    glow.addColorStop(0, 'rgba(255,255,255,1)');
    glow.addColorStop(0.45, 'rgba(255,255,255,0.8)');
    glow.addColorStop(1, 'rgba(255,255,255,0)');
    context.fillStyle = glow;
    context.fillRect(0, 0, 32, 32);

    const texture = new THREE.CanvasTexture(canvas);

    texture.colorSpace = THREE.SRGBColorSpace;

    return texture;
}
