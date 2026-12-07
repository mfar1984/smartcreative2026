/*
 | The recording of a run: every time a piece was picked up and put down.
 |
 |   [piece, lifted, dropped, distance, samples, locked]
 |
 |   lifted, dropped   milliseconds since the run began
 |   distance          how far the piece was dragged, in board units
 |   samples           how many times the pointer was heard from on the way
 |   locked            1 when the drop put the piece in its place, else 0
 |
 | Drops that did not lock are kept too. People miss, and a run with no misses
 | at all is one of the things the server looks at.
 |
 | The server reads exactly this (App\Games\Puzzle\PuzzleTraceValidator), so a
 | change here is a change there.
 */

export const TRACE_VERSION = 1;

/** The most rows a recording may hold. The server refuses a longer one. */
export const MAX_MOVES = 3000;

export function createTrace(pieces) {
    const moves = [];
    let locked = 0;

    return {
        add(piece, lifted, dropped, distance, samples, didLock) {
            // A lock must never be lost to the cap: without it the run cannot be
            // believed. So once what is left is only enough for the pieces still
            // to be placed, misses stop being written down.
            if (!didLock && moves.length >= MAX_MOVES - (pieces - locked)) {
                return;
            }

            if (didLock) {
                locked++;
            }

            moves.push([
                piece,
                Math.max(0, Math.round(lifted)),
                Math.max(0, Math.round(dropped)),
                Math.max(0, Math.round(distance)),
                Math.max(0, Math.round(samples)),
                didLock ? 1 : 0,
            ]);
        },

        get length() {
            return moves.length;
        },

        toJSON() {
            return { v: TRACE_VERSION, pieces, moves: moves.map((move) => [...move]) };
        },
    };
}
