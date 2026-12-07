/*
 | Fingers, a mouse or a pen on the puzzle.
 |
 | One pointer at a time. A second finger put down while a piece is in the air
 | is ignored, so a piece can never be in two hands, and the recording is always
 | one drag after another.
 |
 | The tray has to do two things with the same gesture: slide, and give up a
 | piece. A finger that moves ALONG the tray slides it; a finger that moves
 | towards the board, or rests on a piece for a moment, picks the piece up. A
 | mouse has a wheel for sliding, so with a mouse any drag picks up.
 */

/** How far a finger must move before it is known which of the two it means, in CSS pixels. */
const DECIDE = 8;

/** Resting on a piece this long picks it up, in milliseconds. */
const HOLD_MS = 220;

/** A touch hides what it points at, so a dragged piece is drawn this far above the finger, at least. */
const LIFT_ABOVE_FINGER = 44;

/**
 | @param game   the shared state from main.js
 | @param hooks  { now(), changed(), lifted(id), dropped(result) }
 */
export function attachInput(game, hooks) {
    const { canvas } = game;

    /** null, or what the one active pointer is doing. */
    let active = null;

    const point = (event) => {
        const box = canvas.getBoundingClientRect();

        return { x: event.clientX - box.left, y: event.clientY - box.top };
    };

    const playing = () => game.phase === 'play' && game.layout && game.board;

    function clampScroll() {
        game.scroll = Math.min(Math.max(game.scroll, 0), game.layout.maxScroll(game.board.tray.length));
    }

    /** Where a dragged piece's centre is, given where the pointer is. */
    function centreFor(at, touch) {
        return touch
            ? { x: at.x, y: at.y - Math.max(game.layout.cell.h * 0.6, LIFT_ABOVE_FINGER) }
            : { x: at.x, y: at.y };
    }

    function looseAt(at) {
        const { board, layout } = game;

        for (let index = board.loose.length - 1; index >= 0; index--) {
            const id = board.loose[index];
            const centre = layout.toScreen(board.pieces[id].x, board.pieces[id].y);

            // A little bigger than the cell, so a small piece is still easy to hit.
            const reachX = Math.max(layout.cell.w * 0.6, 22);
            const reachY = Math.max(layout.cell.h * 0.6, 22);

            if (Math.abs(at.x - centre.x) <= reachX && Math.abs(at.y - centre.y) <= reachY) {
                return id;
            }
        }

        return null;
    }

    function trayPieceAt(at) {
        const { board, layout } = game;

        if (!layout.inTray(at.x, at.y)) {
            return null;
        }

        const index = layout.slotAt(at.x, at.y, game.scroll);

        return index < board.tray.length ? board.tray[index] : null;
    }

    function pickUp(id, at, touch) {
        if (!game.board.lift(id, hooks.now())) {
            return false;
        }

        const centre = centreFor(at, touch);

        game.drag = { id, x: centre.x, y: centre.y };
        active = { ...active, mode: 'drag', id, touch, last: at, distance: 0, samples: 0 };

        clampScroll();
        hooks.lifted(id);
        hooks.changed();

        return true;
    }

    function stopHold() {
        if (active && active.hold) {
            clearTimeout(active.hold);
            active.hold = null;
        }
    }

    function down(event) {
        if (active !== null || !playing() || (event.pointerType === 'mouse' && event.button !== 0)) {
            return;
        }

        const at = point(event);
        const touch = event.pointerType === 'touch';

        active = { pointer: event.pointerId, mode: 'idle', start: at, last: at, touch };

        try {
            canvas.setPointerCapture(event.pointerId);
        } catch {
            // A pointer that has already gone. The up handler copes.
        }

        const loose = looseAt(at);

        if (loose !== null) {
            pickUp(loose, at, touch);

            return;
        }

        const waiting = trayPieceAt(at);

        if (waiting !== null) {
            active.mode = 'undecided';
            active.id = waiting;

            // Resting on it is a way of saying "this one".
            active.hold = setTimeout(() => {
                if (active && active.mode === 'undecided') {
                    pickUp(active.id, active.last, active.touch);
                }
            }, HOLD_MS);

            return;
        }

        if (game.layout.inTray(at.x, at.y)) {
            active.mode = 'scroll';
        }
    }

    function move(event) {
        if (active === null || event.pointerId !== active.pointer || !playing()) {
            return;
        }

        const at = point(event);
        const { layout } = game;
        const dx = at.x - active.last.x;
        const dy = at.y - active.last.y;

        if (active.mode === 'undecided') {
            const fromX = Math.abs(at.x - active.start.x);
            const fromY = Math.abs(at.y - active.start.y);
            const along = layout.tray.axis === 'x' ? fromX : fromY;
            const away = layout.tray.axis === 'x' ? fromY : fromX;

            active.last = at;

            if (Math.max(along, away) < DECIDE) {
                return;
            }

            stopHold();

            if (!active.touch || away >= along * 0.8) {
                pickUp(active.id, at, active.touch);
            } else {
                active.mode = 'scroll';
            }

            return;
        }

        if (active.mode === 'scroll') {
            game.scroll -= layout.tray.axis === 'x' ? dx : dy;
            clampScroll();
            active.last = at;
            hooks.changed();

            return;
        }

        if (active.mode === 'drag') {
            const centre = centreFor(at, active.touch);

            game.drag.x = centre.x;
            game.drag.y = centre.y;
            active.distance += Math.hypot(dx, dy) / layout.scale;
            active.samples++;
            active.last = at;
            hooks.changed();
        }
    }

    function release(event, cancelled) {
        if (active === null || event.pointerId !== active.pointer) {
            return;
        }

        stopHold();

        const was = active;

        active = null;

        if (was.mode !== 'drag' || !game.drag) {
            return;
        }

        const { layout, board } = game;
        const centre = { x: game.drag.x, y: game.drag.y };

        game.drag = null;

        if (cancelled || !playing()) {
            board.cancel();
            hooks.changed();

            return;
        }

        // Where the PIECE is, not where the finger is. With a touch the piece
        // sits above the finger, and a finger resting on the top of the tray
        // can be holding a piece over the board's bottom row.
        const overTray = layout.inTray(centre.x, centre.y);
        const spot = layout.toBoard(centre.x, centre.y);

        // A piece let go just outside the edge of the board was meant for the
        // board: pull it back onto it.
        const reach = board.grid.snap;
        const near =
            spot.x >= -reach && spot.x <= board.grid.boardW + reach && spot.y >= -reach && spot.y <= board.grid.boardH + reach;

        const result = board.drop({
            x: Math.min(Math.max(spot.x, 0), board.grid.boardW),
            y: Math.min(Math.max(spot.y, 0), board.grid.boardH),
            onBoard: !overTray && near,
            slot: overTray ? layout.slotAt(centre.x, centre.y, game.scroll) : null,
            at: hooks.now(),
            distance: was.distance,
            samples: was.samples,
        });

        clampScroll();
        hooks.dropped(result);
        hooks.changed();
    }

    function wheel(event) {
        if (!playing()) {
            return;
        }

        const at = point(event);

        if (!game.layout.inTray(at.x, at.y)) {
            return;
        }

        event.preventDefault();
        game.scroll += Math.abs(event.deltaY) >= Math.abs(event.deltaX) ? event.deltaY : event.deltaX;
        clampScroll();
        hooks.changed();
    }

    const up = (event) => release(event, false);
    const cancel = (event) => release(event, true);
    const quiet = (event) => event.preventDefault();

    canvas.addEventListener('pointerdown', down);
    canvas.addEventListener('pointermove', move);
    canvas.addEventListener('pointerup', up);
    canvas.addEventListener('pointercancel', cancel);
    canvas.addEventListener('wheel', wheel, { passive: false });
    canvas.addEventListener('contextmenu', quiet);

    return {
        /** Let go of whatever is held, with nothing recorded. For a resize, or the end of a run. */
        reset() {
            stopHold();
            active = null;

            if (game.drag) {
                game.drag = null;
                game.board?.cancel();
            }
        },
    };
}
