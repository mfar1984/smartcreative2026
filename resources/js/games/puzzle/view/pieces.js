/*
 | The pieces as pictures.
 |
 | Each piece is cut out of the picture ONCE, onto a small canvas of its own.
 | After that, drawing a piece anywhere is one drawImage, which is what keeps a
 | hundred pieces moving smoothly on a phone: the clipping, which is the slow
 | part, is never done again until the screen changes shape.
 |
 | Built again on a resize, because the sharpness a piece needs depends on how
 | big it is drawn.
 */
import { KNOB_REACH } from '../core/cut.js';

/** Room round a piece's cell on its own canvas, as a share of the cell: the knobs, and a little more. */
const MARGIN = KNOB_REACH + 0.04;

function outline(commands, cellW, cellH) {
    const path = new Path2D();

    for (const [kind, ...n] of commands) {
        if (kind === 'M') {
            path.moveTo(n[0] * cellW, n[1] * cellH);
        } else if (kind === 'L') {
            path.lineTo(n[0] * cellW, n[1] * cellH);
        } else if (kind === 'C') {
            path.bezierCurveTo(n[0] * cellW, n[1] * cellH, n[2] * cellW, n[3] * cellH, n[4] * cellW, n[5] * cellH);
        } else {
            path.closePath();
        }
    }

    return path;
}

/**
 | @param picture  { source, width, height }
 | @param ratio    device pixels per CSS pixel, already capped
 */
export function buildPieces(picture, grid, cut, layout, ratio) {
    // Sharp enough for the biggest a piece is ever drawn: on the board, or in
    // the tray when the board's pieces are smaller than a fingertip.
    const zoom = Math.max(1, layout.trayZoom) * ratio;
    const cellW = Math.max(4, Math.round(layout.cell.w * zoom));
    const cellH = Math.max(4, Math.round(layout.cell.h * zoom));
    const padX = Math.ceil(cellW * MARGIN);
    const padY = Math.ceil(cellH * MARGIN);
    const line = Math.max(1, ratio);

    const sprites = [];

    for (let id = 0; id < grid.count; id++) {
        const { col, row } = grid.cellOf(id);
        const canvas = document.createElement('canvas');

        canvas.width = cellW + padX * 2;
        canvas.height = cellH + padY * 2;

        const ctx = canvas.getContext('2d');
        const path = outline(cut.path(id), cellW, cellH);

        ctx.translate(padX, padY);

        ctx.save();
        ctx.clip(path);
        ctx.drawImage(picture.source, -col * cellW, -row * cellH, grid.cols * cellW, grid.rows * cellH);

        // A light edge along the top left, as if the piece had a little height.
        ctx.translate(line, line);
        ctx.lineWidth = line * 2;
        ctx.strokeStyle = 'rgba(255,255,255,0.3)';
        ctx.stroke(path);
        ctx.restore();

        ctx.lineWidth = line;
        ctx.strokeStyle = 'rgba(8,13,26,0.6)';
        ctx.stroke(path);

        sprites.push(canvas);
    }

    // The whole canvas against the cell inside it. Taken from the sizes really
    // used, which were rounded, so a piece lands on its place to the pixel.
    const spanX = (cellW + padX * 2) / cellW;
    const spanY = (cellH + padY * 2) / cellH;

    return {
        /**
         | Draw a piece with its cell centred on a point, its cell this big in
         | CSS pixels. The knobs fall outside that size, as they should.
         */
        draw(ctx, id, centreX, centreY, bodyW, bodyH) {
            const w = bodyW * spanX;
            const h = bodyH * spanY;

            ctx.drawImage(sprites[id], centreX - w / 2, centreY - h / 2, w, h);
        },
    };
}

/**
 | What lies on the board under the pieces: the guide the challenge chose.
 |
 |   faint     the picture, very pale, with the cut drawn over it
 |   outline   the cut only
 |   none      an empty board
 */
export function buildGuide(picture, grid, cut, layout, ratio, mode) {
    const canvas = document.createElement('canvas');

    canvas.width = Math.max(1, Math.round(layout.board.w * ratio));
    canvas.height = Math.max(1, Math.round(layout.board.h * ratio));

    const ctx = canvas.getContext('2d');
    const cellW = canvas.width / grid.cols;
    const cellH = canvas.height / grid.rows;

    ctx.fillStyle = '#111c33';
    ctx.fillRect(0, 0, canvas.width, canvas.height);

    if (mode === 'faint') {
        ctx.globalAlpha = 0.22;
        ctx.drawImage(picture.source, 0, 0, canvas.width, canvas.height);
        ctx.globalAlpha = 1;
    }

    if (mode === 'faint' || mode === 'outline') {
        ctx.lineWidth = Math.max(1, ratio);
        ctx.strokeStyle = mode === 'faint' ? 'rgba(255,255,255,0.12)' : 'rgba(255,255,255,0.22)';

        for (let id = 0; id < grid.count; id++) {
            const { col, row } = grid.cellOf(id);

            ctx.save();
            ctx.translate(col * cellW, row * cellH);
            ctx.stroke(outline(cut.path(id), cellW, cellH));
            ctx.restore();
        }
    }

    return canvas;
}

/**
 | The pieces already in place, kept as one picture so that a board with ninety
 | pieces locked costs one drawImage a frame, not ninety.
 */
export function buildLockedLayer(layout, ratio) {
    const canvas = document.createElement('canvas');

    canvas.width = Math.max(1, Math.round(layout.board.w * ratio));
    canvas.height = Math.max(1, Math.round(layout.board.h * ratio));

    const ctx = canvas.getContext('2d');

    ctx.scale(ratio, ratio);

    return {
        canvas,

        /** Add one piece, at its place. x and y are its centre in board units. */
        add(pieces, id, x, y) {
            pieces.draw(ctx, id, x * layout.scale, y * layout.scale, layout.cell.w, layout.cell.h);
        },
    };
}
