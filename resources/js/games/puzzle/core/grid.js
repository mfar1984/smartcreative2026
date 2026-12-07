/*
 | The grid a picture is cut on, and where each piece belongs.
 |
 | Everything is in BOARD UNITS: the board is always 1000 wide, and as tall as
 | the picture's shape makes it. A position in board units means the same thing
 | on a phone and on a tablet, which is what lets a recording made on one be
 | checked by the server and played back on another.
 |
 | Pieces are numbered along the rows: 0 is top left, cols - 1 is top right.
 */

export const BOARD_WIDTH = 1000;

/** How close to its place, as a share of the smaller side of a cell, a piece must be dropped to lock. */
export const SNAP_SHARE = 0.35;

/**
 | Columns and rows for a number of pieces and a picture's shape, so that the
 | pieces come out as near square as they can.
 |
 | The same arithmetic as App\Games\Puzzle\PuzzleGrid. In a real run the server
 | sends the grid and this is not used; it is here for Test Drive, where there is
 | no server to ask.
 */
export function gridFor(pieces, width, height) {
    const cols = Math.max(2, Math.round(Math.sqrt((pieces * width) / height)));
    const rows = Math.max(2, Math.round(pieces / cols));

    return { cols, rows };
}

export function createGrid({ cols, rows, width, height }) {
    const boardW = BOARD_WIDTH;
    const boardH = (BOARD_WIDTH * height) / width;
    const cellW = boardW / cols;
    const cellH = boardH / rows;

    return {
        cols,
        rows,
        count: cols * rows,
        boardW,
        boardH,
        cellW,
        cellH,
        snap: Math.min(cellW, cellH) * SNAP_SHARE,

        cellOf(id) {
            return { col: id % cols, row: Math.floor(id / cols) };
        },

        /** The centre of the place a piece belongs. */
        home(id) {
            return {
                x: ((id % cols) + 0.5) * cellW,
                y: (Math.floor(id / cols) + 0.5) * cellH,
            };
        },

        /** Whether a point is on the board at all. */
        holds(x, y) {
            return x >= 0 && x <= boardW && y >= 0 && y <= boardH;
        },
    };
}
