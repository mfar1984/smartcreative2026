/*
 | Writes the recordings the PHP tests check (tests/Fixtures/puzzle).
 |
 |   npm run build:puzzle-fixtures
 |
 | A recording here is made by the game's own board and trace, driven by a
 | stand-in for a person: it looks for a piece for a while, carries it over,
 | misses now and then, and never does two things the same way twice. Because
 | the real modules write it, the fixture cannot drift away from what a browser
 | sends without a test noticing.
 |
 | The numbers come from a seeded generator, so running this again writes the
 | same files.
 */
import { mkdirSync, writeFileSync } from 'node:fs';
import { dirname, resolve } from 'node:path';
import { fileURLToPath } from 'node:url';

import { createBoard } from '../core/board.js';
import { createGrid } from '../core/grid.js';
import { createRng } from '../core/rng.js';
import { trayOrder } from '../core/shuffle.js';

const here = dirname(fileURLToPath(import.meta.url));
const out = resolve(here, '../../../../../tests/Fixtures/puzzle');

/** An 800 × 1000 picture in 4 × 5: what the PHP tests set a round up with. */
const PICTURE = { width: 800, height: 1000, cols: 4, rows: 5 };

function play(seed) {
    const random = createRng(seed);
    const between = (low, high) => low + random() * (high - low);

    const grid = createGrid(PICTURE);
    const board = createBoard(grid, trayOrder(grid.count, seed));

    let at = 0;

    // People take whichever piece they recognise, not the next one in the tray.
    const order = [...board.tray].sort(() => random() - 0.5);

    for (const id of order) {
        const home = grid.home(id);

        // Looking for where it goes. Sometimes quick, sometimes not at all.
        at += between(700, random() < 0.25 ? 6500 : 3200);

        // One time in five the first try lands beside the place.
        if (random() < 0.2) {
            board.lift(id, at);
            at += between(380, 900);
            board.drop({
                x: home.x + grid.snap * between(1.3, 2.4),
                y: home.y - grid.snap * between(0.2, 1.1),
                onBoard: true,
                at,
                distance: between(380, 1150),
                samples: Math.round(between(14, 44)),
            });

            // Seeing that it did not take, and nudging it home.
            at += between(350, 1200);
            board.lift(id, at);
            at += between(160, 420);
            board.drop({
                x: home.x + between(-6, 6),
                y: home.y + between(-6, 6),
                onBoard: true,
                at,
                distance: between(40, 150),
                samples: Math.round(between(5, 16)),
            });

            continue;
        }

        board.lift(id, at);
        at += between(420, 1100);
        board.drop({
            x: home.x + between(-10, 10),
            y: home.y + between(-10, 10),
            onBoard: true,
            at,
            distance: between(360, 1250),
            samples: Math.round(between(16, 52)),
        });
    }

    if (!board.isDone()) {
        throw new Error('The stand-in player did not finish the puzzle.');
    }

    const trace = board.trace.toJSON();

    return { result: trace.moves[trace.moves.length - 1][2], trace };
}

mkdirSync(out, { recursive: true });

const clean = play(20261212);

writeFileSync(
    resolve(out, 'trace-20-clean.json'),
    JSON.stringify({ picture: PICTURE, ...clean }) + '\n',
);

console.log(
    `trace-20-clean.json: ${clean.trace.moves.length} moves, ` +
        `${(clean.result / 1000).toFixed(3)} s for ${clean.trace.pieces} pieces`,
);
