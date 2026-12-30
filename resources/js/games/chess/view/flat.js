/*
 | The board seen from straight above: the plain way to play, for a small
 | screen, a slow phone, or anybody who would rather.
 |
 | The pieces are the same ones the 3D board shows, photographed from the side
 | by the 3D stage (stage.portraits). Where a browser cannot draw in 3D at all
 | there are no photographs, and the pieces are the chess symbols every font
 | has, in the two sides' colours.
 */
import { BOARDS, DARK_PIECES, LIGHT_PIECES } from './look.js';
import { KING, WHITE, moveFrom, moveTo, sideOf, typeOf } from '../core/rules.js';

/** Solid symbols for both sides, forced to be drawn as text and not as emoji. */
const SYMBOLS = ['', '\u265F', '\u265E', '\u265D', '\u265C', '\u265B', '\u265A'].map((symbol) => (symbol ? `${symbol}\uFE0E` : ''));

const ease = (t) => (t < 0.5 ? 2 * t * t : 1 - (-2 * t + 2) ** 2 / 2);

export function createFlat(canvas) {
    const ctx = canvas.getContext('2d');

    let look = null;
    let portraits = null;
    let position = null;
    let shown = { selected: -1, targets: [], last: null, check: -1 };
    let size = { w: 1, h: 1, ratio: 1 };
    let box = { x: 0, y: 0, cell: 10 };
    let slide = null;
    let dirty = true;

    // Seen from Black's side, every square is drawn at the opposite corner.
    let turned = false;
    const across = (square) => (turned ? 7 - (square & 7) : square & 7);
    const down = (square) => (turned ? 7 - (square >> 3) : square >> 3);

    function layout() {
        const margin = Math.max(10, Math.min(size.w, size.h) * 0.035);
        const side = Math.max(80, Math.min(size.w, size.h) - margin * 2);

        box = { x: (size.w - side) / 2, y: (size.h - side) / 2, cell: side / 8 };
    }

    const centre = (square) => ({ x: box.x + (across(square) + 0.5) * box.cell, y: box.y + (down(square) + 0.5) * box.cell });

    function drawPiece(code, x, y) {
        const cell = box.cell;

        if (portraits && portraits[code]) {
            const tall = cell * 1.04;

            ctx.drawImage(portraits[code], x - tall / 2, y - tall * 0.56, tall, tall);

            return;
        }

        const colours = sideOf(code) === WHITE ? LIGHT_PIECES[look.light] : DARK_PIECES[look.dark];

        ctx.font = `${cell * 0.82}px "Segoe UI Symbol", "Noto Sans Symbols 2", "Apple Symbols", "DejaVu Sans", sans-serif`;
        ctx.textAlign = 'center';
        ctx.textBaseline = 'middle';
        ctx.lineWidth = Math.max(1.5, cell * 0.045);
        ctx.strokeStyle = colours.edge;
        ctx.fillStyle = colours.fill;
        ctx.strokeText(SYMBOLS[typeOf(code)], x, y + cell * 0.04);
        ctx.fillText(SYMBOLS[typeOf(code)], x, y + cell * 0.04);
    }

    function draw(now) {
        const theme = BOARDS[look.board];
        const { cell } = box;

        ctx.setTransform(size.ratio, 0, 0, size.ratio, 0, 0);
        ctx.clearRect(0, 0, size.w, size.h);

        // The frame, then the squares on it.
        const edge = cell * 0.16;

        ctx.fillStyle = 'rgba(0, 0, 0, 0.45)';
        ctx.fillRect(box.x - edge + 3, box.y - edge + 5, cell * 8 + edge * 2, cell * 8 + edge * 2);
        ctx.fillStyle = theme.frame;
        ctx.fillRect(box.x - edge, box.y - edge, cell * 8 + edge * 2, cell * 8 + edge * 2);

        for (let square = 0; square < 64; square++) {
            const file = square & 7;
            const row = square >> 3;

            ctx.fillStyle = (file + row) % 2 === 1 ? theme.dark : theme.light;
            ctx.fillRect(box.x + file * cell, box.y + row * cell, cell + 0.5, cell + 0.5);
        }

        const tint = (square, colour) => {
            ctx.fillStyle = colour;
            ctx.fillRect(box.x + across(square) * cell, box.y + down(square) * cell, cell, cell);
        };

        for (const square of shown.last || []) {
            tint(square, 'rgba(255, 201, 77, 0.38)');
        }

        if (shown.selected >= 0) {
            tint(shown.selected, 'rgba(255, 201, 77, 0.62)');
        }

        if (shown.check >= 0) {
            tint(shown.check, 'rgba(255, 59, 48, 0.62)');
        }

        // The letters and numbers along two edges.
        ctx.font = `600 ${Math.max(9, cell * 0.17)}px system-ui, sans-serif`;
        ctx.textBaseline = 'alphabetic';

        for (let i = 0; i < 8; i++) {
            ctx.fillStyle = i % 2 === 0 ? theme.dark : theme.light;
            ctx.textAlign = 'left';
            ctx.fillText(String(turned ? i + 1 : 8 - i), box.x + cell * 0.06, box.y + i * cell + cell * 0.22);
            ctx.fillStyle = i % 2 === 0 ? theme.light : theme.dark;
            ctx.textAlign = 'right';
            ctx.fillText('abcdefgh'[turned ? 7 - i : i], box.x + (i + 1) * cell - cell * 0.06, box.y + 8 * cell - cell * 0.07);
        }

        const moving = new Map();

        if (slide) {
            slide.start ??= now;

            const through = Math.min(1, (now - slide.start) / slide.ms);

            for (const { from, to } of slide.going) {
                const a = centre(from);
                const b = centre(to);

                moving.set(from, { x: a.x + (b.x - a.x) * ease(through), y: a.y + (b.y - a.y) * ease(through) });
            }

            if (through >= 1) {
                const { after, done } = slide;

                slide = null;
                position = after;
                moving.clear();
                done();
            }
        }

        if (position) {
            for (let square = 0; square < 64; square++) {
                const code = position.board[square];

                if (code !== 0 && !moving.has(square)) {
                    const at = centre(square);

                    drawPiece(code, at.x, at.y);
                }
            }

            // Whatever is moving is drawn last, over everything it passes.
            for (const [square, at] of moving) {
                drawPiece(position.board[square], at.x, at.y);
            }
        }

        for (const target of shown.targets || []) {
            const at = centre(target.square);

            ctx.beginPath();

            if (target.capture) {
                ctx.arc(at.x, at.y, cell * 0.43, 0, Math.PI * 2);
                ctx.lineWidth = cell * 0.09;
                ctx.strokeStyle = 'rgba(16, 185, 129, 0.85)';
                ctx.stroke();
            } else {
                ctx.arc(at.x, at.y, cell * 0.16, 0, Math.PI * 2);
                ctx.fillStyle = 'rgba(16, 185, 129, 0.85)';
                ctx.fill();
            }
        }
    }

    return {
        setLook(next, pictures) {
            look = next;
            portraits = pictures;
            dirty = true;
        },

        set(next) {
            slide = null;
            position = next;
            dirty = true;
        },

        resize(width, height, ratio) {
            size = { w: width, h: height, ratio };
            canvas.width = Math.max(1, Math.round(width * ratio));
            canvas.height = Math.max(1, Math.round(height * ratio));
            layout();
            dirty = true;
        },

        mark(next) {
            shown = next;
            dirty = true;
        },

        slide(move, after, ms, done) {
            const from = moveFrom(move);
            const to = moveTo(move);

            if (!position || ms <= 0) {
                position = after;
                dirty = true;
                done();

                return;
            }

            const going = [{ from, to }];

            if (typeOf(position.board[from]) === KING && Math.abs(to - from) === 2) {
                going.push({ from: to > from ? from + 3 : from - 4, to: to > from ? from + 1 : from - 1 });
            }

            slide = { going, start: null, ms, after, done };
            dirty = true;
        },

        busy: () => slide !== null,

        /** The same answer the 3D stage gives: there is no piece in front of a square here. */
        pick(x, y) {
            const at = canvas.getBoundingClientRect();
            const file = Math.floor((x - at.left - box.x) / box.cell);
            const row = Math.floor((y - at.top - box.y) / box.cell);

            if (file < 0 || file > 7 || row < 0 || row > 7) {
                return { piece: -1, square: -1 };
            }

            return { piece: -1, square: turned ? (7 - row) * 8 + (7 - file) : row * 8 + file };
        },

        frame(now) {
            if (look && (dirty || slide)) {
                dirty = false;
                draw(now);
            }
        },

        /** Which side the board is seen from: Black's when true. */
        face(black) {
            turned = Boolean(black);
            dirty = true;
        },

        // The flat board does not turn.
        turn() {},
        zoom() {},
        level() {},
    };
}
