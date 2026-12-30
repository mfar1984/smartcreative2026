/*
 | The board in 3D: metal pieces on a board that can be turned by dragging it.
 |
 | It draws a position it is given and says which square a tap landed on. It
 | knows nothing about whose turn it is or what is legal: main.js decides that.
 |
 | Nothing is drawn unless something changed. A chess board sits still nearly
 | all the time, and a phone that redraws it sixty times a second for nothing
 | gets hot.
 */
import * as THREE from 'three';
import { RoomEnvironment } from 'three/addons/environments/RoomEnvironment.js';

import { BLACK, KING, KNIGHT, WHITE, moveFrom, moveTo, sideOf, typeOf } from '../core/rules.js';
import { baseMaterials, boardMaterials, pieceMaterial } from './materials.js';
import { TALLEST, buildPiece, disposeShapes } from './models.js';

/** The top of a square. */
const TOP = 0.04;

/** Half of the board and its plinth, corner excluded. */
const HALF = 4.9;

const TILT = { least: 0.38, most: 1.25, first: 0.8 };
const SWING = 1.35;
const ZOOM = { least: 0.72, most: 1.5 };

/** Which way each side's knights look: sideways on, so they read as horses. */
const KNIGHT_TURN = { [WHITE]: Math.PI * 0.12, [BLACK]: -Math.PI * 0.88 };

const MARK = {
    selected: [0xffc94d, 0.5],
    last: [0xffc94d, 0.26],
    check: [0xff3b30, 0.6],
    target: [0x10b981, 0.75],
};

const fileOf = (square) => square & 7;
const rowOf = (square) => square >> 3;
const ease = (t) => (t < 0.5 ? 2 * t * t : 1 - (-2 * t + 2) ** 2 / 2);

function roundedSquare(path, half, radius) {
    path.moveTo(-half + radius, -half);
    path.lineTo(half - radius, -half);
    path.quadraticCurveTo(half, -half, half, -half + radius);
    path.lineTo(half, half - radius);
    path.quadraticCurveTo(half, half, half - radius, half);
    path.lineTo(-half + radius, half);
    path.quadraticCurveTo(-half, half, -half, half - radius);
    path.lineTo(-half, -half + radius);
    path.quadraticCurveTo(-half, -half, -half + radius, -half);

    return path;
}

/**
 | @returns the stage, or null where the browser cannot draw in 3D at all
 */
export function createStage(canvas, firstLook) {
    let renderer;

    try {
        renderer = new THREE.WebGLRenderer({ canvas, antialias: true, alpha: true, powerPreference: 'high-performance' });
    } catch {
        return null;
    }

    renderer.setClearColor(0x000000, 0);
    renderer.toneMapping = THREE.ACESFilmicToneMapping;
    renderer.toneMappingExposure = 1.0;
    renderer.shadowMap.enabled = true;

    const pmrem = new THREE.PMREMGenerator(renderer);
    const environment = pmrem.fromScene(new RoomEnvironment(), 0.03).texture;

    pmrem.dispose();

    const scene = new THREE.Scene();

    scene.environment = environment;
    scene.environmentIntensity = 0.6;

    const key = new THREE.DirectionalLight(0xfff1d6, 2.6);

    key.position.set(6, 13, 7);
    key.castShadow = true;
    key.shadow.mapSize.set(1024, 1024);
    Object.assign(key.shadow.camera, { left: -7, right: 7, top: 7, bottom: -7, near: 1, far: 40 });
    key.shadow.bias = -0.0005;
    key.shadow.radius = 3;

    const rim = new THREE.DirectionalLight(0xffffff, 1.1);

    rim.position.set(-7, 6, -9);

    // The lights go round with the camera when the board is seen from Black's
    // side, so it is lit the same from either seat.
    const rig = new THREE.Group();

    rig.add(key, rim);
    scene.add(rig);

    const camera = new THREE.PerspectiveCamera(32, 1, 1, 200);
    const view = { swing: 0, tilt: TILT.first, zoom: 1 };

    // Half a turn when the board is seen from Black's side.
    let around = 0;

    let dirty = true;
    let board = null;
    let materials = null;
    let moulds = {};
    let slide = null;

    /** What stands on each square: { code, group }. */
    const standing = new Array(64).fill(null);

    const pieces = new THREE.Group();
    const marks = new THREE.Group();

    scene.add(pieces, marks);

    /* -----------------------------------------------------------------------
     | The marks on the squares
     ----------------------------------------------------------------------- */

    const flat = new THREE.PlaneGeometry(1, 1).rotateX(-Math.PI / 2);
    const dot = new THREE.CircleGeometry(0.17, 24).rotateX(-Math.PI / 2);
    const ring = new THREE.RingGeometry(0.36, 0.47, 32).rotateX(-Math.PI / 2);
    const paint = Object.fromEntries(Object.entries(MARK).map(([name, [color, opacity]]) => [
        name,
        new THREE.MeshBasicMaterial({ color, opacity, transparent: true, depthWrite: false, toneMapped: false }),
    ]));

    function place(object, square, height) {
        object.position.set(fileOf(square) - 3.5, height, rowOf(square) - 3.5);
    }

    function mark(geometry, material, square, lift) {
        const mesh = new THREE.Mesh(geometry, material);

        place(mesh, square, TOP + lift);
        mesh.renderOrder = 2;
        marks.add(mesh);
    }

    /* -----------------------------------------------------------------------
     | The board and the pieces
     ----------------------------------------------------------------------- */

    function buildBoard(name) {
        const group = new THREE.Group();
        const made = { ...boardMaterials(name), ...baseMaterials() };
        const square = new THREE.BoxGeometry(1, 0.08, 1);
        let shift = 3;

        for (let row = 0; row < 8; row++) {
            for (let file = 0; file < 8; file++) {
                let geometry = square;

                if (made.vary) {
                    // Each square shows a different piece of the stone or the wood.
                    geometry = square.clone();

                    const uv = geometry.attributes.uv;

                    shift = (shift * 16807) % 2147483647;

                    const dx = (shift % 1000) / 100;
                    const dy = ((shift >> 10) % 1000) / 100;

                    for (let i = 0; i < uv.count; i++) {
                        uv.setXY(i, uv.getX(i) + dx, uv.getY(i) + dy);
                    }
                }

                const mesh = new THREE.Mesh(geometry, (row + file) % 2 === 1 ? made.dark : made.light);

                mesh.position.set(file - 3.5, 0, row - 3.5);
                mesh.receiveShadow = true;
                group.add(mesh);
            }
        }

        const rim = roundedSquare(new THREE.Shape(), 4.4, 0.22);

        rim.holes.push(roundedSquare(new THREE.Path(), 4.02, 0.02));

        const frame = new THREE.Mesh(
            new THREE.ExtrudeGeometry(rim, { depth: 0.24, bevelEnabled: true, bevelThickness: 0.05, bevelSize: 0.05, bevelSegments: 3 }),
            made.frame,
        );

        frame.rotation.x = -Math.PI / 2;
        frame.position.y = -0.2;
        frame.castShadow = true;
        frame.receiveShadow = true;

        const under = new THREE.Mesh(new THREE.BoxGeometry(8.6, 0.1, 8.6), made.under);

        under.position.y = -0.12;

        const plinth = new THREE.Mesh(
            new THREE.ExtrudeGeometry(roundedSquare(new THREE.Shape(), 4.75, 0.34), { depth: 0.3, bevelEnabled: true, bevelThickness: 0.06, bevelSize: 0.06, bevelSegments: 3 }),
            made.plinth,
        );

        plinth.rotation.x = -Math.PI / 2;
        plinth.position.y = -0.56;
        plinth.receiveShadow = true;

        const trim = new THREE.Mesh(
            new THREE.ExtrudeGeometry(roundedSquare(new THREE.Shape(), 4.86, 0.4), { depth: 0.08, bevelEnabled: true, bevelThickness: 0.03, bevelSize: 0.03, bevelSegments: 2 }),
            made.trim,
        );

        trim.rotation.x = -Math.PI / 2;
        trim.position.y = -0.68;

        group.add(frame, under, plinth, trim);

        return { group, made };
    }

    function clear() {
        for (let square = 0; square < 64; square++) {
            if (standing[square]) {
                pieces.remove(standing[square].group);
                standing[square] = null;
            }
        }
    }

    function setLook(look) {
        clear();
        slide = null;

        if (board) {
            scene.remove(board.group);
            disposeShapes(board.group);

            for (const material of new Set(Object.values(board.made))) {
                if (material && material.dispose) {
                    material.dispose();
                }
            }
        }

        for (const mould of Object.values(moulds)) {
            disposeShapes(mould);
        }

        if (materials) {
            materials[WHITE].dispose();
            materials[BLACK].dispose();
        }

        board = buildBoard(look.board);
        scene.add(board.group);

        materials = { [WHITE]: pieceMaterial(look.light), [BLACK]: pieceMaterial(look.dark) };
        moulds = {};

        for (const side of [WHITE, BLACK]) {
            for (let type = 1; type <= 6; type++) {
                moulds[(side << 3) + type] = buildPiece(type, materials[side], type === KNIGHT ? KNIGHT_TURN[side] : 0);
            }
        }

        dirty = true;
    }

    function stand(square, code) {
        const group = moulds[code].clone();

        place(group, square, TOP);
        group.userData.square = square;
        pieces.add(group);
        standing[square] = { code, group };
    }

    /** Make what stands on the board the same as a position. */
    function set(position) {
        slide = null;

        for (let square = 0; square < 64; square++) {
            const code = position.board[square];
            const now = standing[square];

            if (now && now.code === code) {
                place(now.group, square, TOP);

                continue;
            }

            if (now) {
                pieces.remove(now.group);
                standing[square] = null;
            }

            if (code !== 0) {
                stand(square, code);
            }
        }

        dirty = true;
    }

    /* -----------------------------------------------------------------------
     | The camera
     ----------------------------------------------------------------------- */

    function aim() {
        const halfUp = THREE.MathUtils.degToRad(camera.fov / 2);
        const halfAcross = Math.atan(Math.tan(halfUp) * camera.aspect);

        // How wide the board is as seen from where the camera has swung to.
        const wide = HALF * (Math.abs(Math.cos(view.swing)) + Math.abs(Math.sin(view.swing))) + 0.4;
        const tall = wide * Math.sin(view.tilt) + TALLEST * Math.cos(view.tilt);
        const away = (Math.max(wide / Math.tan(halfAcross), tall / Math.tan(halfUp)) + wide * Math.cos(view.tilt) * 0.55) * view.zoom;

        camera.position.set(
            away * Math.cos(view.tilt) * Math.sin(view.swing + around),
            away * Math.sin(view.tilt) + 0.2,
            away * Math.cos(view.tilt) * Math.cos(view.swing + around),
        );
        camera.lookAt(0, 0.2, 0);
        dirty = true;
    }

    const ray = new THREE.Raycaster();
    const ground = new THREE.Plane(new THREE.Vector3(0, 1, 0), -TOP);
    const point = new THREE.Vector3();

    /**
     | The square under a point of the canvas, twice over: the square whose
     | piece was touched, and the square of the board behind it. A tall piece
     | at the front hides squares further back, and only main.js knows which of
     | the two was meant. -1 for neither.
     */
    function pick(x, y) {
        const box = canvas.getBoundingClientRect();

        ray.setFromCamera(new THREE.Vector2(((x - box.left) / box.width) * 2 - 1, -((y - box.top) / box.height) * 2 + 1), camera);

        let piece = -1;
        const hit = ray.intersectObjects(pieces.children, true)[0];

        if (hit) {
            let object = hit.object;

            while (object && object.userData.square === undefined) {
                object = object.parent;
            }

            piece = object ? object.userData.square : -1;
        }

        let square = -1;

        if (ray.ray.intersectPlane(ground, point)) {
            const file = Math.round(point.x + 3.5);
            const row = Math.round(point.z + 3.5);

            if (file >= 0 && file < 8 && row >= 0 && row < 8) {
                square = row * 8 + file;
            }
        }

        return { piece, square };
    }

    aim();
    setLook(firstLook);

    return {
        setLook,
        set,

        resize(width, height, ratio) {
            renderer.setPixelRatio(ratio);
            renderer.setSize(width, height, false);
            camera.aspect = width / Math.max(1, height);
            camera.updateProjectionMatrix();
            aim();
        },

        /** Drag: turn the board and tip it. In pixels. */
        turn(dx, dy) {
            view.swing = Math.min(SWING, Math.max(-SWING, view.swing - dx * 0.006));
            view.tilt = Math.min(TILT.most, Math.max(TILT.least, view.tilt + dy * 0.005));
            aim();
        },

        zoom(factor) {
            view.zoom = Math.min(ZOOM.most, Math.max(ZOOM.least, view.zoom * factor));
            aim();
        },

        /** Which side the board is seen from: Black's when true. */
        face(black) {
            around = black ? Math.PI : 0;
            rig.rotation.y = around;
            aim();
        },

        /** Back to how the board is first seen. */
        level() {
            Object.assign(view, { swing: 0, tilt: TILT.first, zoom: 1 });
            aim();
        },

        /**
         | @param shown.selected  a square, or -1
         | @param shown.targets   [{ square, capture }]
         | @param shown.last      [from, to], or null
         | @param shown.check     a square, or -1
         */
        mark(shown) {
            marks.clear();

            for (const square of shown.last || []) {
                mark(flat, paint.last, square, 0.004);
            }

            if (shown.selected >= 0) {
                mark(flat, paint.selected, shown.selected, 0.006);
            }

            if (shown.check >= 0) {
                mark(flat, paint.check, shown.check, 0.008);
            }

            for (const target of shown.targets || []) {
                mark(target.capture ? ring : dot, paint.target, target.square, 0.012);
            }

            dirty = true;
        },

        /**
         | Slide the piece a move moves, then show the position after it.
         |
         | @param after  the position once the move is made
         | @param done   called when the piece has arrived
         */
        slide(move, after, ms, done) {
            const from = moveFrom(move);
            const to = moveTo(move);
            const moving = standing[from];

            if (!moving || ms <= 0) {
                set(after);
                done();

                return;
            }

            const going = [{ group: moving.group, from, to }];

            // Castling: the rook goes too.
            if (typeOf(moving.code) === KING && Math.abs(to - from) === 2) {
                const rookFrom = to > from ? from + 3 : from - 4;

                if (standing[rookFrom]) {
                    going.push({ group: standing[rookFrom].group, from: rookFrom, to: to > from ? from + 1 : from - 1 });
                }
            }

            slide = { going, start: null, ms, after, done };
            dirty = true;
        },

        busy: () => slide !== null,

        pick,

        /** Draw, if there is anything new to draw. Call once a frame. */
        frame(now) {
            if (slide) {
                slide.start ??= now;

                const through = Math.min(1, (now - slide.start) / slide.ms);
                const eased = ease(through);

                for (const { group, from, to } of slide.going) {
                    group.position.set(
                        fileOf(from) - 3.5 + (fileOf(to) - fileOf(from)) * eased,
                        TOP + Math.sin(Math.PI * through) * 0.35,
                        rowOf(from) - 3.5 + (rowOf(to) - rowOf(from)) * eased,
                    );
                }

                dirty = true;

                if (through >= 1) {
                    const { after, done } = slide;

                    set(after);
                    done();
                }
            }

            if (dirty) {
                dirty = false;
                renderer.render(scene, camera);
            }
        },

        /**
         | A small picture of each piece from the side, for the flat board:
         | { [piece code]: canvas }.
         */
        portraits(size) {
            const made = {};
            const studio = new THREE.Scene();
            const lens = new THREE.OrthographicCamera(-1, 1, 1, -1, 0.1, 20);
            const front = new THREE.DirectionalLight(0xffffff, 2.2);
            const half = (TALLEST + 0.16) / 2;

            studio.environment = environment;
            studio.environmentIntensity = 1;
            front.position.set(-2, 4, 5);
            studio.add(front);

            Object.assign(lens, { left: -half, right: half, top: half, bottom: -half });
            lens.updateProjectionMatrix();
            lens.position.set(0, half - 0.06 + 1.6, 7);
            lens.lookAt(0, half - 0.06, 0);

            const before = renderer.getSize(new THREE.Vector2());
            const ratio = renderer.getPixelRatio();

            renderer.setPixelRatio(1);
            renderer.setSize(size, size, false);
            renderer.shadowMap.enabled = false;

            for (const side of [WHITE, BLACK]) {
                for (let type = 1; type <= 6; type++) {
                    const code = (side << 3) + type;
                    const model = buildPiece(type, materials[side], side === WHITE ? 0 : Math.PI);
                    const picture = document.createElement('canvas');

                    picture.width = picture.height = size;
                    studio.add(model);
                    renderer.render(studio, lens);
                    picture.getContext('2d').drawImage(canvas, 0, 0, size, size);
                    studio.remove(model);
                    disposeShapes(model);
                    made[code] = picture;
                }
            }

            renderer.shadowMap.enabled = true;
            renderer.setPixelRatio(ratio);
            renderer.setSize(before.x, before.y, false);
            dirty = true;

            return made;
        },

        /** For looking at from the console while working on the game. */
        peek: () => ({ view: { ...view }, standing: standing.map((one) => (one ? one.code : 0)), side: sideOf }),
    };
}
