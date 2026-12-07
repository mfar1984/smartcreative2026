import * as THREE from 'three';

/*
 | The sky: pale at the horizon, deeper overhead, a sun, and drifting cloud.
 |
 | It is a dome that travels with the camera, so it is always the same distance
 | away and can never be driven up to. Its colour at the horizon is exactly the
 | colour the fog fades the land into, which is what hides where the land stops.
 |
 | The same dome, photographed once from the inside when the page opens, is what
 | the car's paint and glass reflect.
 |
 | Its colours, how much cloud there is and whether there are stars all come
 | from the time of day and the weather (conditions.js).
 */

const VERTEX = /* glsl */ `
    varying vec3 vAway;

    void main() {
        vAway = position;
        gl_Position = projectionMatrix * modelViewMatrix * vec4(position, 1.0);
    }
`;

const FRAGMENT = /* glsl */ `
    uniform vec3 horizon;
    uniform vec3 zenith;
    uniform vec3 glow;
    uniform vec3 sun;
    uniform vec3 cloudColour;
    uniform sampler2D cloud;
    uniform float drift;
    uniform float cover;
    uniform float stars;

    varying vec3 vAway;

    void main() {
        vec3 away = normalize(vAway);
        float up = max(away.y, 0.0);

        vec3 colour = mix(horizon, zenith, pow(up, 0.55));

        // Looked at from underneath, as a flat layer a long way up. Nearer the
        // horizon the same layer is seen edge-on and thins to nothing.
        vec2 over = away.xz / (up + 0.12);
        float lumps = texture2D(cloud, over * 0.11 + vec2(drift, 0.0)).r * 0.65
                    + texture2D(cloud, over * 0.27 - vec2(0.0, drift * 2.0)).r * 0.35;
        // More weather lowers the threshold until the layer closes over.
        float cloudy = smoothstep(0.34 - cover * 0.34, 0.72 - cover * 0.3, lumps) * smoothstep(0.02, 0.22, up);

        colour = mix(colour, cloudColour, cloudy * 0.85);

        // A few hundred points of light, fixed to the sky, gone under cloud.
        if (stars > 0.0) {
            vec3 cell = floor(away * 260.0);
            float seed = fract(sin(dot(cell, vec3(12.9898, 78.233, 37.719))) * 43758.5453);
            float twinkle = step(0.9975, seed) * smoothstep(0.05, 0.35, up);

            colour += vec3(0.85, 0.9, 1.0) * twinkle * stars * (1.0 - cloudy) * (0.5 + 0.5 * fract(seed * 91.0));
        }

        float facing = max(dot(away, sun), 0.0);

        colour += glow * (pow(facing, 900.0) * 2.5 + pow(facing, 24.0) * 0.22) * (1.0 - cloudy * 0.7);

        gl_FragColor = vec4(colour, 1.0);

        #include <colorspace_fragment>
    }
`;

/**
 | @param conditions  from conditions.js
 */
export function buildSky(renderer, textures, conditions, radius) {
    const material = new THREE.ShaderMaterial({
        uniforms: {
            horizon: { value: conditions.horizon.clone() },
            zenith: { value: conditions.zenith.clone() },
            glow: { value: conditions.glow.clone() },
            sun: { value: conditions.sun.clone() },
            cloudColour: { value: conditions.cloud.clone() },
            cloud: { value: textures.cloud },
            drift: { value: 0 },
            cover: { value: conditions.cover },
            stars: { value: conditions.stars },
        },
        vertexShader: VERTEX,
        fragmentShader: FRAGMENT,
        side: THREE.BackSide,
        depthWrite: false,
        depthTest: false,
        fog: false,
        toneMapped: false,
    });

    const dome = new THREE.Mesh(new THREE.SphereGeometry(radius, 24, 12), material);

    dome.renderOrder = -1;
    dome.frustumCulled = false;
    dome.matrixAutoUpdate = false;

    /*
     | What shiny things reflect. Taken from a scene holding nothing but the
     | dome and a floor the colour of the ground, so the underside of a
     | reflection is green (or white, or dark) rather than sky.
     */
    const studio = new THREE.Scene();
    const backdrop = dome.clone();
    const floor = new THREE.Mesh(
        new THREE.CircleGeometry(radius, 16).rotateX(-Math.PI / 2),
        new THREE.MeshBasicMaterial({ color: floorColour(conditions), toneMapped: false }),
    );

    floor.position.y = -radius * 0.02;
    studio.add(backdrop, floor);

    const baker = new THREE.PMREMGenerator(renderer);
    const reflection = baker.fromScene(studio, 0, 1, radius * 2).texture;

    baker.dispose();
    floor.geometry.dispose();
    floor.material.dispose();

    function update(camera, seconds) {
        material.uniforms.drift.value = (material.uniforms.drift.value + seconds * 0.0012) % 1;
        dome.matrix.makeTranslation(camera.position.x, camera.position.y, camera.position.z);
        dome.matrixWorldNeedsUpdate = true;
    }

    return { dome, reflection, update };
}

/** What the ground looks like from far off, for the underside of reflections. */
function floorColour(conditions) {
    const floor = new THREE.Color(conditions.snow ? 0xdfe5ea : 0x5d7f45);
    const light = conditions.time === 'night' ? 0.08 : conditions.time === 'dusk' ? 0.55 : 1;

    return floor.multiplyScalar(light * (conditions.weather === 'clear' ? 1 : 0.8));
}
