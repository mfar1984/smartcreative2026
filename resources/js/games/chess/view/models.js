/*
 | The six pieces, as shapes.
 |
 | Five of them are turned, the way a real set is on a lathe: a profile from the
 | middle of the piece outwards, spun round. The knight is its outline from the
 | side, given some thickness. Each is about one square wide at the foot.
 */
import * as THREE from 'three';

import { BISHOP, KING, KNIGHT, PAWN, QUEEN, ROOK } from '../core/rules.js';

/** How many flat faces go round a turned piece. Enough to look round on a phone. */
const AROUND = 40;

/** The pieces are drawn short and then stretched, which keeps the feet wide. */
const STRETCH = 1.25;

const FOOT = [[0, 0], [0.36, 0], [0.385, 0.03], [0.37, 0.08], [0.31, 0.10], [0.28, 0.14], [0.31, 0.17], [0.25, 0.20]];

const PROFILES = {
    [PAWN]: [...FOOT, [0.15, 0.33], [0.115, 0.47], [0.18, 0.51], [0.18, 0.545], [0.10, 0.565], [0, 0.565]],
    [ROOK]: [...FOOT, [0.20, 0.30], [0.18, 0.62], [0.25, 0.66], [0.26, 0.86], [0.195, 0.86], [0.195, 0.78], [0, 0.78]],
    [BISHOP]: [...FOOT, [0.16, 0.34], [0.105, 0.62], [0.18, 0.66], [0.18, 0.69], [0.105, 0.71], [0.14, 0.76], [0.155, 0.84], [0.135, 0.94], [0.075, 1.04], [0.03, 1.09], [0, 1.10]],
    [QUEEN]: [...FOOT, [0.18, 0.36], [0.115, 0.80], [0.20, 0.84], [0.20, 0.87], [0.125, 0.89], [0.145, 0.98], [0.215, 1.10], [0.165, 1.10], [0.10, 1.04], [0, 1.04]],
    [KING]: [...FOOT, [0.18, 0.38], [0.125, 0.86], [0.21, 0.90], [0.21, 0.93], [0.135, 0.95], [0.155, 1.04], [0.205, 1.14], [0.125, 1.165], [0, 1.165]],
    [KNIGHT]: [...FOOT, [0.24, 0.225], [0, 0.225]],
};

/** The knight from the side, nose to the right. */
const HORSE = [[-0.20, 0], [-0.24, 0.15], [-0.24, 0.40], [-0.18, 0.62], [-0.09, 0.80], [-0.02, 0.92], [0.02, 1.03], [0.08, 0.93], [0.17, 0.85], [0.31, 0.68], [0.36, 0.58], [0.33, 0.50], [0.23, 0.49], [0.13, 0.55], [0.07, 0.48], [0.11, 0.34], [0.19, 0.17], [0.20, 0]];

/** How tall the tallest piece stands, for whoever frames one. */
export const TALLEST = 1.8;

function part(geometry, material) {
    const mesh = new THREE.Mesh(geometry, material);

    mesh.castShadow = true;
    mesh.receiveShadow = true;

    return mesh;
}

function ball(radius, y, material, x = 0, z = 0) {
    const mesh = part(new THREE.SphereGeometry(radius, 24, 16), material);

    mesh.position.set(x, y, z);
    // Undo the stretch, or it would be an egg.
    mesh.scale.y = 1 / STRETCH;

    return mesh;
}

function horse(material) {
    const curve = new THREE.CatmullRomCurve3(HORSE.map(([x, y]) => new THREE.Vector3(x, y, 0)), false, 'catmullrom', 0.35);
    const shape = new THREE.Shape(curve.getPoints(110).map((point) => new THREE.Vector2(point.x, point.y)));
    const geometry = new THREE.ExtrudeGeometry(shape, {
        depth: 0.2,
        bevelEnabled: true,
        bevelThickness: 0.09,
        bevelSize: 0.05,
        bevelSegments: 6,
        curveSegments: 18,
    });

    geometry.translate(0, 0, -0.1);

    const mesh = part(geometry, material);

    mesh.position.y = 0.23;
    mesh.scale.setScalar(0.92);

    return mesh;
}

/**
 | One piece, standing on the ground at the middle of where it is put.
 |
 | @param turn  which way a knight looks, in radians; nothing else has a front
 */
export function buildPiece(type, material, turn = 0) {
    const group = new THREE.Group();

    group.add(part(new THREE.LatheGeometry(PROFILES[type].map(([r, y]) => new THREE.Vector2(r, y)), AROUND), material));

    if (type === PAWN) {
        group.add(ball(0.155, 0.70, material));
    }

    if (type === BISHOP) {
        group.add(ball(0.045, 1.13, material));
    }

    if (type === QUEEN) {
        group.add(ball(0.06, 1.12, material));

        for (let i = 0; i < 8; i++) {
            const angle = (i / 8) * Math.PI * 2;

            group.add(ball(0.04, 1.115, material, Math.cos(angle) * 0.19, Math.sin(angle) * 0.19));
        }
    }

    if (type === KING) {
        const up = part(new THREE.BoxGeometry(0.055, 0.22, 0.055), material);
        const across = part(new THREE.BoxGeometry(0.17, 0.055, 0.055), material);

        up.position.y = 1.27;
        across.position.y = 1.29;
        group.add(up, across);
    }

    if (type === ROOK) {
        for (let i = 0; i < 6; i++) {
            const angle = (i / 6) * Math.PI * 2;
            const tooth = part(new THREE.BoxGeometry(0.075, 0.07, 0.11), material);

            tooth.position.set(Math.cos(angle) * 0.225, 0.895, Math.sin(angle) * 0.225);
            tooth.rotation.y = -angle;
            group.add(tooth);
        }
    }

    if (type === KNIGHT) {
        const body = horse(material);

        body.rotation.y = turn;
        group.add(body);
    }

    group.scale.y = STRETCH;

    return group;
}

/** Throw away everything a piece or a board was drawn with. Materials are left: they are shared. */
export function disposeShapes(object) {
    object.traverse((child) => {
        if (child.geometry) {
            child.geometry.dispose();
        }
    });
}
