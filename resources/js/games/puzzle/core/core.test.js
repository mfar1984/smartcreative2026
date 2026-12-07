/*
 | The puzzle's own logic, with no browser: the grid, the cut, the tray, the
 | board and the recording.
 |
 |   npm run test:sim
 */
import assert from 'node:assert/strict';
import { test } from 'node:test';

import { createBoard } from './board.js';
import { createCut, KNOB_REACH } from './cut.js';
import { createGrid, gridFor } from './grid.js';
import { createRng } from './rng.js';
import { trayOrder } from './shuffle.js';
import { MAX_MOVES } from './trace.js';

const poster = { width: 1067, height: 1600 };

function posterBoard(pieces = 40, seed = 7) {
    const grid = createGrid({ ...gridFor(pieces, poster.width, poster.height), ...poster });

    return { grid, board: createBoard(grid, trayOrder(grid.count, seed)) };
}

test('the same seed gives the same numbers, and a different seed different ones', () => {
    const a = createRng(42);
    const b = createRng(42);
    const c = createRng(43);

    const first = [a(), a(), a()];

    assert.deepEqual(first, [b(), b(), b()]);
    assert.notDeepEqual(first, [c(), c(), c()]);
    assert.ok(first.every((value) => value >= 0 && value < 1));
});

test('the grid follows the shape of the picture', () => {
    assert.deepEqual(gridFor(20, 1067, 1600), { cols: 4, rows: 5 });
    assert.deepEqual(gridFor(40, 1067, 1600), { cols: 5, rows: 8 });
    assert.deepEqual(gridFor(100, 1067, 1600), { cols: 8, rows: 13 });
    assert.deepEqual(gridFor(30, 1000, 1000), { cols: 5, rows: 6 });
    assert.deepEqual(gridFor(30, 1600, 900), { cols: 7, rows: 4 });
});

test('every piece has one place, inside the board', () => {
    const { grid } = posterBoard(40);
    const seen = new Set();

    assert.equal(grid.count, 40);
    assert.equal(grid.boardW, 1000);

    for (let id = 0; id < grid.count; id++) {
        const home = grid.home(id);

        assert.ok(grid.holds(home.x, home.y));
        seen.add(`${home.x.toFixed(3)},${home.y.toFixed(3)}`);
    }

    assert.equal(seen.size, 40);
    assert.ok(grid.snap < Math.min(grid.cellW, grid.cellH) / 2, 'a piece must not lock from the cell next door');
});

test('neighbours fit: a knob on one side is a hole on the other, and the outside is straight', () => {
    const cols = 5;
    const rows = 8;
    const cut = createCut(cols, rows, 99);

    for (let id = 0; id < cols * rows; id++) {
        const col = id % cols;
        const row = Math.floor(id / cols);
        const sides = cut.sides(id);

        assert.equal(sides.top === 0, row === 0);
        assert.equal(sides.bottom === 0, row === rows - 1);
        assert.equal(sides.left === 0, col === 0);
        assert.equal(sides.right === 0, col === cols - 1);

        if (col < cols - 1) {
            assert.equal(sides.right + cut.sides(id + 1).left, 0);
        }

        if (row < rows - 1) {
            assert.equal(sides.bottom + cut.sides(id + cols).top, 0);
        }
    }
});

test('a shared edge is the same curve walked both ways', () => {
    const cut = createCut(4, 5, 5);

    // Piece 0's right side and piece 1's left side, each in its own cell's units.
    const numbers = (commands) => commands.filter(([kind]) => kind === 'C').map(([, ...n]) => n);
    const right = numbers(cut.path(0)).slice(0, 3);
    const left = numbers(cut.path(1)).slice(-3);

    // Piece 0 has a straight top, so its first three curves are its right side.
    // Piece 1's last three curves are its left side, bottom to top.
    const ends = (curves) => curves.map((curve) => [curve[4], curve[5]]);
    const fromZero = ends(right).map(([x, y]) => [x - 1, y]);
    const fromOne = ends(left);

    // The points where the three curves end, walked the other way, are the same
    // two joins in reverse, then the corner.
    assert.ok(Math.abs(fromZero[0][0] - fromOne[1][0]) < 1e-9 && Math.abs(fromZero[0][1] - fromOne[1][1]) < 1e-9);
    assert.ok(Math.abs(fromZero[1][0] - fromOne[0][0]) < 1e-9 && Math.abs(fromZero[1][1] - fromOne[0][1]) < 1e-9);
});

test('no knob reaches further out of its cell than the room left for it', () => {
    const cut = createCut(8, 13, 2024);

    for (let id = 0; id < 8 * 13; id++) {
        for (const [kind, ...n] of cut.path(id)) {
            if (kind === 'Z') {
                continue;
            }

            for (const value of n) {
                assert.ok(value >= -KNOB_REACH && value <= 1 + KNOB_REACH, `piece ${id} reaches ${value}`);
            }
        }
    }
});

test('the cut and the tray depend on the seed and on nothing else', () => {
    assert.deepEqual(createCut(5, 8, 3).path(17), createCut(5, 8, 3).path(17));
    assert.notDeepEqual(createCut(5, 8, 3).path(17), createCut(5, 8, 4).path(17));

    const order = trayOrder(40, 3);

    assert.deepEqual(order, trayOrder(40, 3));
    assert.notDeepEqual(order, trayOrder(40, 4));
    assert.deepEqual([...order].sort((a, b) => a - b), Array.from({ length: 40 }, (_, id) => id));
    assert.notDeepEqual(order, Array.from({ length: 40 }, (_, id) => id), 'the tray is not in the order of the picture');
});

test('a piece dropped near its place locks, and one dropped elsewhere does not', () => {
    const { grid, board } = posterBoard(20);
    const home = grid.home(6);

    assert.ok(board.lift(6, 1000));

    const miss = board.drop({ x: home.x + grid.snap + 5, y: home.y, onBoard: true, at: 1500, distance: 400, samples: 20 });

    assert.deepEqual(miss, { id: 6, locked: false, where: 'loose' });
    assert.deepEqual(board.loose, [6]);

    assert.ok(board.lift(6, 2000));

    const hit = board.drop({ x: home.x + grid.snap - 5, y: home.y, onBoard: true, at: 2300, distance: 30, samples: 6 });

    assert.deepEqual(hit, { id: 6, locked: true, where: 'locked' });
    assert.deepEqual([board.pieces[6].x, board.pieces[6].y], [home.x, home.y], 'a locked piece sits exactly on its place');
    assert.equal(board.lockedCount, 1);
    assert.deepEqual(board.loose, []);
});

test('a locked piece cannot be picked up again, and only one piece is held at a time', () => {
    const { grid, board } = posterBoard(20);
    const home = grid.home(3);

    board.lift(3, 0);
    board.drop({ x: home.x, y: home.y, onBoard: true, at: 400, distance: 500, samples: 25 });

    assert.equal(board.lift(3, 500), false);

    assert.ok(board.lift(4, 600));
    assert.equal(board.lift(5, 650), false);
});

test('a piece let go off the board goes back to the tray where it was pointed', () => {
    const { board } = posterBoard(20);
    const first = board.tray[0];

    board.lift(first, 0);
    assert.equal(board.tray.includes(first), false);

    board.drop({ x: 0, y: 0, onBoard: false, slot: 3, at: 300, distance: 200, samples: 9 });

    assert.equal(board.tray[3], first);
    assert.equal(board.tray.length, 20);
    assert.equal(board.pieces[first].where, 'tray');
});

test('cancelling puts a piece back and records nothing', () => {
    const { board } = posterBoard(20);
    const second = board.tray[1];

    board.lift(second, 0);
    board.cancel();

    assert.equal(board.tray[1], second);
    assert.equal(board.trace.length, 0);
    assert.equal(board.held, null);
});

test('a whole puzzle put together is done, and its recording is what the server expects', () => {
    const { grid, board } = posterBoard(20);
    let at = 0;

    // One miss first, the way a person would.
    board.lift(board.tray[0], (at += 900));
    board.drop({ x: 500, y: 500, onBoard: false, at: (at += 400), distance: 300, samples: 14 });

    for (const id of [...board.tray]) {
        const home = grid.home(id);

        board.lift(id, (at += 1200));
        board.drop({ x: home.x + 3, y: home.y - 2, onBoard: true, at: (at += 500), distance: 640.4, samples: 28 });
    }

    assert.ok(board.isDone());
    assert.deepEqual(board.tray, []);

    const trace = board.trace.toJSON();

    assert.equal(trace.v, 1);
    assert.equal(trace.pieces, 20);
    assert.equal(trace.moves.length, 21);
    assert.equal(trace.moves[0][5], 0);
    assert.equal(trace.moves[trace.moves.length - 1][2], at, 'the last piece locks at the time the run ends');

    for (const move of trace.moves) {
        assert.equal(move.length, 6);
        assert.ok(move.every((value) => Number.isInteger(value) && value >= 0));
        assert.ok(move[2] >= move[1]);
    }

    assert.deepEqual(
        trace.moves.filter((move) => move[5] === 1).map((move) => move[0]).sort((a, b) => a - b),
        Array.from({ length: 20 }, (_, id) => id),
    );
});

test('misses stop being written down before they can crowd out a lock', () => {
    const { grid, board } = posterBoard(12);
    const stubborn = board.tray[0];

    for (let attempt = 0; attempt < MAX_MOVES + 50; attempt++) {
        board.lift(stubborn, attempt * 10);
        board.drop({ x: 0, y: 0, onBoard: false, at: attempt * 10 + 5, distance: 50, samples: 3 });
    }

    assert.equal(board.trace.length, MAX_MOVES - grid.count);

    for (const id of [...board.tray]) {
        const home = grid.home(id);

        board.lift(id, 999000);
        board.drop({ x: home.x, y: home.y, onBoard: true, at: 999100, distance: 300, samples: 10 });
    }

    assert.ok(board.isDone());
    assert.equal(board.trace.length, MAX_MOVES);
});
