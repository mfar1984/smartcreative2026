/*
 | The state of a puzzle being put together.
 |
 | Where every piece is, which are locked, and the one piece that may be in the
 | air. No pixels and no pointer here: the view tells this what happened in board
 | units and draws whatever this says is true.
 |
 | A piece is in one of three places:
 |
 |   tray     waiting, in the tray's order
 |   loose    lying on the board where it was dropped, not in its place
 |   locked   in its place, for good
 */
import { createTrace } from './trace.js';

export function createBoard(grid, order) {
    const pieces = Array.from({ length: grid.count }, (_, id) => ({ id, where: 'tray', x: 0, y: 0 }));
    const tray = [...order];
    const loose = [];
    const trace = createTrace(grid.count);

    let lockedCount = 0;
    let held = null;

    function leave(id) {
        const inTray = tray.indexOf(id);

        if (inTray !== -1) {
            tray.splice(inTray, 1);

            return inTray;
        }

        const onBoard = loose.indexOf(id);

        if (onBoard !== -1) {
            loose.splice(onBoard, 1);
        }

        return -1;
    }

    return {
        grid,
        pieces,

        /** Pieces waiting in the tray, in the order they are shown. */
        tray,

        /** Pieces lying on the board out of place, the last dropped on top. */
        loose,

        trace,

        get lockedCount() {
            return lockedCount;
        },

        get held() {
            return held;
        },

        isDone() {
            return lockedCount === grid.count;
        },

        /**
         | Pick a piece up. Refused for a locked piece, and while another piece
         | is in the air: one at a time.
         |
         | @param at  milliseconds since the run began
         */
        lift(id, at) {
            const piece = pieces[id];

            if (held !== null || !piece || piece.where === 'locked') {
                return false;
            }

            held = { id, at, from: piece.where, slot: leave(id), fromX: piece.x, fromY: piece.y };
            piece.where = 'held';

            return true;
        },

        /**
         | Put the held piece down.
         |
         | @param drop.x, drop.y   where its centre is, in board units
         | @param drop.onBoard    false when it was let go over the tray or off the board
         | @param drop.slot       where in the tray to put it back, when it goes back
         | @param drop.at         milliseconds since the run began
         | @param drop.distance   how far it was dragged, in board units
         | @param drop.samples    how many pointer moves were heard
         |
         | @returns {{ id, locked, where }} or null when nothing was held
         */
        drop({ x, y, onBoard, slot = null, at, distance, samples }) {
            if (held === null) {
                return null;
            }

            const { id } = held;
            const piece = pieces[id];
            const home = grid.home(id);
            const locks = onBoard && Math.hypot(x - home.x, y - home.y) <= grid.snap;

            if (locks) {
                piece.where = 'locked';
                piece.x = home.x;
                piece.y = home.y;
                lockedCount++;
            } else if (onBoard && grid.holds(x, y)) {
                piece.where = 'loose';
                piece.x = x;
                piece.y = y;
                loose.push(id);
            } else {
                piece.where = 'tray';

                const index = Number.isInteger(slot) ? Math.min(Math.max(slot, 0), tray.length) : tray.length;

                tray.splice(index, 0, id);
            }

            trace.add(id, held.at, at, distance, samples, locks);
            held = null;

            return { id, locked: locks, where: piece.where };
        },

        /** Put the held piece back exactly where it came from, with nothing recorded. */
        cancel() {
            if (held === null) {
                return;
            }

            const piece = pieces[held.id];

            if (held.from === 'tray') {
                piece.where = 'tray';
                tray.splice(Math.min(held.slot, tray.length), 0, held.id);
            } else {
                piece.where = 'loose';
                piece.x = held.fromX;
                piece.y = held.fromY;
                loose.push(held.id);
            }

            held = null;
        },
    };
}
