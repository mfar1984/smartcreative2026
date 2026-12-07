/*
 | Where the board and the tray go on this screen.
 |
 |   upright   board on top, tray along the bottom, sliding sideways
 |   on its side   board on the left, tray down the right, sliding up and down
 |
 | Worked out again whenever the screen changes shape. Nothing about the puzzle
 | itself is kept in pixels (see core/grid.js), so turning the phone moves the
 | drawing and loses nothing.
 */

const PAD = 10;
const TRAY_EDGE = 8;

/** How much bigger than a piece's body its slot in the tray is, to leave room for the knobs. */
const SLOT_ROOM = 1.75;

const clamp = (value, low, high) => Math.min(Math.max(value, low), high);

export function computeLayout(viewW, viewH, grid, barH) {
    const upright = viewH >= viewW;
    let area;
    let tray;

    if (upright) {
        const trayH = clamp(viewH * 0.26, 120, 240);

        area = { x: PAD, y: barH + PAD, w: viewW - PAD * 2, h: viewH - barH - trayH - PAD * 2 };
        tray = { x: 0, y: viewH - trayH, w: viewW, h: trayH, axis: 'x' };
    } else {
        const trayW = clamp(viewW * 0.28, 150, 320);

        area = { x: PAD, y: barH + PAD, w: viewW - trayW - PAD * 2, h: viewH - barH - PAD * 2 };
        tray = { x: viewW - trayW, y: barH, w: trayW, h: viewH - barH, axis: 'y' };
    }

    const scale = Math.max(0.01, Math.min(area.w / grid.boardW, area.h / grid.boardH));
    const board = { w: grid.boardW * scale, h: grid.boardH * scale };

    board.x = area.x + (area.w - board.w) / 2;
    board.y = area.y + (area.h - board.h) / 2;

    const cell = { w: grid.cellW * scale, h: grid.cellH * scale };
    const longest = Math.max(cell.w, cell.h);

    // A slot is never smaller than a finger can pick from, however small the
    // pieces are on the board.
    const slot = clamp(longest * SLOT_ROOM, 62, 104);
    const across = tray.axis === 'x' ? tray.h : tray.w;
    const lanes = Math.max(1, Math.floor((across - TRAY_EDGE * 2) / slot));

    // How big a piece is drawn in the tray, against its size on the board.
    const trayZoom = slot / SLOT_ROOM / longest;

    const layout = {
        upright,
        scale,
        board,
        cell,
        tray,
        slot,
        lanes,
        trayZoom,
        trayPiece: { w: cell.w * trayZoom, h: cell.h * trayZoom },

        toBoard(px, py) {
            return { x: (px - board.x) / scale, y: (py - board.y) / scale };
        },

        toScreen(x, y) {
            return { x: board.x + x * scale, y: board.y + y * scale };
        },

        inTray(px, py) {
            return px >= tray.x && px <= tray.x + tray.w && py >= tray.y && py <= tray.y + tray.h;
        },

        /** The centre of a slot on screen, for the piece at this place in the tray. */
        slotCentre(index, scroll) {
            const line = Math.floor(index / lanes);
            const lane = index % lanes;
            const inset = (across - lanes * slot) / 2;

            return tray.axis === 'x'
                ? { x: tray.x + TRAY_EDGE + line * slot + slot / 2 - scroll, y: tray.y + inset + lane * slot + slot / 2 }
                : { x: tray.x + inset + lane * slot + slot / 2, y: tray.y + TRAY_EDGE + line * slot + slot / 2 - scroll };
        },

        /**
         | Which place in the tray a point is over. May be past the last piece:
         | a piece let go there goes on the end.
         */
        slotAt(px, py, scroll) {
            const inset = (across - lanes * slot) / 2;
            const along = tray.axis === 'x' ? px - tray.x - TRAY_EDGE + scroll : py - tray.y - TRAY_EDGE + scroll;
            const over = tray.axis === 'x' ? py - tray.y - inset : px - tray.x - inset;
            const line = Math.max(0, Math.floor(along / slot));
            const lane = clamp(Math.floor(over / slot), 0, lanes - 1);

            return line * lanes + lane;
        },

        /** How far the tray can slide with this many pieces in it. */
        maxScroll(count) {
            const length = Math.ceil(count / lanes) * slot + TRAY_EDGE * 2;
            const window = tray.axis === 'x' ? tray.w : tray.h;

            return Math.max(0, length - window);
        },
    };

    return layout;
}
