/*
 | Fingers on a board: a tap picks, a drag turns, two fingers or the wheel zoom.
 |
 | Shared by the game against the computer and the game between two players, so
 | the board feels the same in both.
 */

/** How far a finger may wander and still be a tap. */
const TAP_SLOP = 9;

/**
 | @param canvas  the element the board is drawn on
 | @param which   returns the board showing now: { turn, zoom, pick }
 | @param onTap   called with what board.pick() found under a tap
 */
export function attachBoard(canvas, which, onTap) {
    const fingers = new Map();
    let dragged = false;
    let spread = 0;

    canvas.addEventListener('pointerdown', (event) => {
        fingers.set(event.pointerId, { x: event.clientX, y: event.clientY, downX: event.clientX, downY: event.clientY });
        dragged = fingers.size > 1;
        spread = 0;
        canvas.setPointerCapture?.(event.pointerId);
    });

    canvas.addEventListener('pointermove', (event) => {
        const finger = fingers.get(event.pointerId);

        if (!finger) {
            return;
        }

        const dx = event.clientX - finger.x;
        const dy = event.clientY - finger.y;

        finger.x = event.clientX;
        finger.y = event.clientY;

        if (fingers.size === 2) {
            // Two fingers: closer together is further away.
            const [a, b] = [...fingers.values()];
            const now = Math.hypot(a.x - b.x, a.y - b.y);

            if (spread > 0 && now > 0) {
                which().zoom(spread / now);
            }

            spread = now;
            dragged = true;

            return;
        }

        if (!dragged && Math.hypot(event.clientX - finger.downX, event.clientY - finger.downY) > TAP_SLOP) {
            dragged = true;
        }

        if (dragged) {
            which().turn(dx, dy);
        }
    });

    const lift = (event) => {
        const finger = fingers.get(event.pointerId);

        fingers.delete(event.pointerId);

        if (finger && !dragged && event.type === 'pointerup') {
            onTap(which().pick(event.clientX, event.clientY));
        }

        if (fingers.size === 0) {
            dragged = false;
        }
    };

    canvas.addEventListener('pointerup', lift);
    canvas.addEventListener('pointercancel', lift);
    canvas.addEventListener('wheel', (event) => {
        event.preventDefault();
        which().zoom(event.deltaY > 0 ? 1.08 : 0.93);
    }, { passive: false });
}
