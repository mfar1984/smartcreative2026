import * as THREE from 'three';
import { joined, trianglesIn } from './merge.js';
import { buildKart } from './models/kart.js';
import { glow } from './textures.js';
import './models/kart2.js';

/*
 | The cars as the game draws them.
 |
 | Each is built from its drawing (models/), joined into a few parts, and given
 | back with its four wheels still loose so they can roll and the front pair
 | can steer. The drawings look along +x; a racer is turned so that a heading
 | from the driving model, put straight into `rotation.y`, points it the right
 | way.
 */

const STEER_ANGLE = 0.42;

const beam = { map: null };

/**
 | @param kart   one car of a race: { carKey, paint, number, driver }
 | @param night  whether it drives on its lights
 */
export function buildRacer(kart, night = false) {
    const drawn = buildKart(kart.carKey, kart.paint, kart.number, kart.driver);
    const { group: body, kept } = joined(drawn, ['wheel', 'contact']);
    const loose = kept.filter((part) => part.name === 'wheel');
    // Furthest forward is the front axle.
    const front = Math.max(...loose.map((part) => part.userData.along));
    const wheels = [];

    for (const holder of loose) {
        const inner = holder.children[0];
        const alone = new THREE.Group();

        holder.remove(inner);
        inner.rotation.set(0, 0, 0);
        alone.add(inner);

        const { group: rolled } = joined(alone);

        // Standing up again, with the axle (its own y) lying across the car.
        rolled.rotation.x = Math.PI / 2;
        holder.add(rolled);

        const side = holder.userData.side;

        wheels.push({ holder, rolled, side, base: side < 0 ? Math.PI : 0, radius: holder.userData.radius, steers: holder.userData.along === front });
    }

    // The drawing looks along +x; the driving model's zero heading is +z.
    const turned = new THREE.Group();
    const tilt = new THREE.Group();

    body.rotation.y = -Math.PI / 2;
    tilt.add(body);
    turned.add(tilt);

    const shield = new THREE.Mesh(
        new THREE.SphereGeometry(1.55, 24, 16),
        new THREE.MeshBasicMaterial({ color: 0x59c8ff, transparent: true, opacity: 0.28, depthWrite: false, blending: THREE.AdditiveBlending }),
    );

    shield.position.y = 0.7;
    shield.scale.set(1, 0.8, 1.15);
    shield.visible = false;
    turned.add(shield);

    const flame = new THREE.Mesh(
        new THREE.ConeGeometry(0.22, 1.5, 10),
        new THREE.MeshBasicMaterial({ color: 0xffa12a, transparent: true, opacity: 0.9, depthWrite: false, blending: THREE.AdditiveBlending }),
    );

    // Its point trailing behind the car.
    flame.rotation.x = -Math.PI / 2;
    flame.position.set(0, 0.42, -2.1);
    flame.visible = false;
    turned.add(flame);

    // At night, what its headlights put on the road ahead: painted, not lit.
    if (night) {
        beam.map ??= glow('255,240,200');

        const light = new THREE.Mesh(
            new THREE.PlaneGeometry(7, 17),
            new THREE.MeshBasicMaterial({ map: beam.map, transparent: true, opacity: 0.5, depthWrite: false, blending: THREE.AdditiveBlending }),
        );

        light.rotation.x = -Math.PI / 2;
        light.position.set(0, 0.05, 8.5);
        light.renderOrder = 1;
        turned.add(light);
    }

    let roll = 0;

    return {
        group: turned,
        triangles: trianglesIn(turned),

        /**
         | @param pose  { x, z, heading, steer, forward, lean, dip, spin, shield, nitro }
         | @param dt    seconds since it was last drawn
         */
        draw(pose, dt) {
            turned.position.set(pose.x, 0.03, pose.z);
            turned.rotation.y = pose.heading + pose.spin;
            tilt.rotation.z = pose.lean;
            tilt.rotation.x = pose.dip;

            roll += pose.forward * dt;

            for (const wheel of wheels) {
                wheel.rolled.rotation.y = (wheel.side > 0 ? -1 : 1) * (roll / wheel.radius);
                wheel.holder.rotation.set(0, wheel.base + (wheel.steers ? pose.steer * STEER_ANGLE : 0), 0);
            }

            shield.visible = pose.shield;

            if (pose.shield) {
                shield.rotation.y += dt * 1.6;
            }

            flame.visible = pose.nitro;

            if (pose.nitro) {
                flame.scale.set(1, 0.8 + Math.random() * 0.5, 1);
            }
        },
    };
}
