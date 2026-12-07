/*
 | Cutting a grid into interlocking pieces.
 |
 | Every edge two pieces share gets one curve with a knob on it. One of the two
 | pieces draws that curve forwards and the other draws the very same curve
 | backwards, so neighbours always fit. An edge on the outside of the picture is
 | a straight line.
 |
 | Nothing here touches a canvas. A piece's outline comes back as a list of
 | commands in CELL UNITS (the piece's own cell is the square from 0,0 to 1,1,
 | and knobs reach about a third of a cell outside it), which is what lets this
 | be tested without a browser.
 */
import { createRng } from './rng.js';

/** How far a knob reaches out of its cell, at most, as a share of the cell. */
export const KNOB_REACH = 0.36;

const TAB = 0.1;
const JITTER = 0.04;

/**
 | @returns {{ cols, rows, horizontal, vertical, sides(id), path(id) }}
 |
 |   horizontal[row][col]  the edge under row - 1 and over row, for row 1..rows-1
 |   vertical[col][row]    the edge right of col - 1 and left of col, for col 1..cols-1
 */
export function createCut(cols, rows, seed) {
    const random = createRng(seed);
    const wobble = () => (random() * 2 - 1) * JITTER;

    const edge = () => ({
        flip: random() < 0.5 ? 1 : -1,
        a: wobble(),
        b: wobble(),
        c: wobble(),
        d: wobble(),
        e: wobble(),
    });

    const horizontal = [];
    const vertical = [];

    for (let row = 1; row < rows; row++) {
        horizontal[row] = [];

        for (let col = 0; col < cols; col++) {
            horizontal[row][col] = edge();
        }
    }

    for (let col = 1; col < cols; col++) {
        vertical[col] = [];

        for (let row = 0; row < rows; row++) {
            vertical[col][row] = edge();
        }
    }

    /**
     | The ten points of an edge's curve: `along` runs 0 to 1 down the edge and
     | `out` is how far it leaves the line, towards the piece below (for an edge
     | lying flat) or the piece on the right (for an edge standing up).
     */
    function points(shape) {
        const { flip, a, b, c, d, e } = shape;
        const out = (value) => value * flip;

        return [
            [0, 0],
            [0.2, out(a)],
            [0.5 + b + d, out(-TAB + c)],
            [0.5 - TAB + b, out(TAB + c)],
            [0.5 - 2 * TAB + b - d, out(3 * TAB + c)],
            [0.5 + 2 * TAB + b - d, out(3 * TAB + c)],
            [0.5 + TAB + b, out(TAB + c)],
            [0.5 + b + d, out(-TAB + c)],
            [0.8, out(e)],
            [1, 0],
        ];
    }

    /**
     | One side of a piece, as commands that carry on from wherever the outline
     | has got to.
     |
     | @param shape     the edge, or null for the outside of the picture
     | @param place     turns (along, out) on the edge into a point of the piece
     | @param backwards whether this piece walks the edge from its far end
     */
    function side(shape, place, backwards) {
        if (shape === null) {
            return [['L', ...place(backwards ? 0 : 1, 0)]];
        }

        const p = points(shape).map(([along, out]) => place(along, out));

        if (backwards) {
            p.reverse();
        }

        return [
            ['C', ...p[1], ...p[2], ...p[3]],
            ['C', ...p[4], ...p[5], ...p[6]],
            ['C', ...p[7], ...p[8], ...p[9]],
        ];
    }

    function edgesOf(id) {
        const col = id % cols;
        const row = Math.floor(id / cols);

        return {
            top: row > 0 ? horizontal[row][col] : null,
            bottom: row < rows - 1 ? horizontal[row + 1][col] : null,
            left: col > 0 ? vertical[col][row] : null,
            right: col < cols - 1 ? vertical[col + 1][row] : null,
        };
    }

    return {
        cols,
        rows,
        horizontal,
        vertical,

        /**
         | Which way each side of a piece goes: 0 for a straight side, 1 for a
         | knob sticking out of the piece, -1 for a hole going into it.
         */
        sides(id) {
            const { top, bottom, left, right } = edgesOf(id);

            return {
                // A flat edge that bulges downwards (flip 1) goes INTO the piece
                // below it and OUT OF the piece above it.
                top: top ? -top.flip : 0,
                bottom: bottom ? bottom.flip : 0,
                left: left ? -left.flip : 0,
                right: right ? right.flip : 0,
            };
        },

        /** The outline of one piece, clockwise from its top left corner. */
        path(id) {
            const { top, bottom, left, right } = edgesOf(id);

            return [
                ['M', 0, 0],
                ...side(top, (along, out) => [along, out], false),
                ...side(right, (along, out) => [1 + out, along], false),
                ...side(bottom, (along, out) => [along, 1 + out], true),
                ...side(left, (along, out) => [out, along], true),
                ['Z'],
            ];
        },
    };
}
