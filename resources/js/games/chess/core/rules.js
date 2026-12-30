/*
 | The rules of chess, and nothing else: what a position is, which moves are
 | legal in it, what a move does, and when a game is over.
 |
 | THE SERVER HAS THE SAME RULES, in App\Games\Chess\ChessRules, written to
 | match this file line for line: the same squares, the same piece numbers, the
 | same order of moves. A recorded game is played again there to see that every
 | move was legal and that the computer's replies are the ones it gives. Change
 | one file and the other must change with it; tests/Fixtures/chess is what
 | notices if they drift apart (npm run build:chess-fixtures).
 |
 | Squares are numbered as a FEN reads: 0 is a8, 7 is h8, 56 is a1, 63 is h1.
 | A piece is a number: 1 to 6 for White's pawn, knight, bishop, rook, queen and
 | king, and the same plus 8 for Black's. 0 is an empty square.
 |
 | A move is one number: from + to * 64 + promotion * 4096, where promotion is
 | the type of the piece a pawn becomes, or 0.
 */
export const PAWN = 1;
export const KNIGHT = 2;
export const BISHOP = 3;
export const ROOK = 4;
export const QUEEN = 5;
export const KING = 6;

export const WHITE = 0;
export const BLACK = 1;

export const START_FEN = 'rnbqkbnr/pppppppp/8/8/8/8/PPPPPPPP/RNBQKBNR w KQkq - 0 1';

const LETTERS = ' PNBRQK  pnbrqk';

const KNIGHT_STEPS = [[-2, -1], [-2, 1], [-1, -2], [-1, 2], [1, -2], [1, 2], [2, -1], [2, 1]];
const KING_STEPS = [[-1, -1], [-1, 0], [-1, 1], [0, -1], [0, 1], [1, -1], [1, 0], [1, 1]];
const BISHOP_LINES = [[-1, -1], [-1, 1], [1, -1], [1, 1]];
const ROOK_LINES = [[-1, 0], [0, -1], [0, 1], [1, 0]];

/** The order a pawn's promotions are listed in: queen first. */
const PROMOTIONS = [QUEEN, ROOK, BISHOP, KNIGHT];

/** Castling rights are four bits: White short 1, White long 2, Black short 4, Black long 8. */
const RIGHTS_LOST = { 60: 3, 63: 1, 56: 2, 4: 12, 7: 4, 0: 8 };

export const typeOf = (piece) => piece & 7;
export const sideOf = (piece) => piece >> 3;
export const moveFrom = (move) => move & 63;
export const moveTo = (move) => (move >> 6) & 63;
export const movePromotion = (move) => move >> 12;
export const makeMove = (from, to, promotion = 0) => from + to * 64 + promotion * 4096;

/** "e4" for 36. */
export function squareName(square) {
    return 'abcdefgh'[square & 7] + (8 - (square >> 3));
}

/**
 | A position from a FEN, or null when the text is not one.
 |
 | { board, turn, castle, ep, half, full }: ep is the square a pawn may be
 | taken on in passing, or -1; half counts moves since a capture or a pawn move.
 */
export function fromFen(fen) {
    const parts = String(fen).trim().split(/ +/);

    if (parts.length < 4) {
        return null;
    }

    const board = [];

    for (const char of parts[0]) {
        if (char === '/') {
            continue;
        }

        if (char >= '1' && char <= '8') {
            for (let i = 0; i < Number(char); i++) {
                board.push(0);
            }

            continue;
        }

        const piece = LETTERS.indexOf(char);

        if (piece < 1 || char === ' ') {
            return null;
        }

        board.push(piece);
    }

    if (board.length !== 64) {
        return null;
    }

    let castle = 0;

    for (const char of parts[2]) {
        castle |= { K: 1, Q: 2, k: 4, q: 8 }[char] || 0;
    }

    const file = 'abcdefgh'.indexOf(parts[3][0]);

    return {
        board,
        turn: parts[1] === 'b' ? BLACK : WHITE,
        castle,
        ep: parts[3] === '-' || file < 0 ? -1 : (8 - Number(parts[3][1])) * 8 + file,
        half: Number(parts[4] || 0) | 0,
        full: Number(parts[5] || 1) | 0,
    };
}

export function startPosition() {
    return fromFen(START_FEN);
}

/**
 | Where the pieces are, whose turn it is, who may still castle and where a
 | pawn may be taken in passing. Two positions with the same key are the same
 | position for the rule about three repetitions.
 */
export function positionKey(position) {
    let text = '';

    for (let row = 0; row < 8; row++) {
        let gap = 0;

        for (let file = 0; file < 8; file++) {
            const piece = position.board[row * 8 + file];

            if (piece === 0) {
                gap++;

                continue;
            }

            if (gap > 0) {
                text += gap;
                gap = 0;
            }

            text += LETTERS[piece];
        }

        if (gap > 0) {
            text += gap;
        }

        if (row < 7) {
            text += '/';
        }
    }

    const castle = (position.castle & 1 ? 'K' : '') + (position.castle & 2 ? 'Q' : '')
        + (position.castle & 4 ? 'k' : '') + (position.castle & 8 ? 'q' : '');

    return `${text} ${position.turn === WHITE ? 'w' : 'b'} ${castle || '-'} ${position.ep < 0 ? '-' : squareName(position.ep)}`;
}

export function toFen(position) {
    return `${positionKey(position)} ${position.half} ${position.full}`;
}

/** Whether a square is attacked by any piece of one side. */
export function isAttacked(board, square, by) {
    const row = square >> 3;
    const file = square & 7;
    const own = by << 3;

    // A pawn attacks one row towards the other side: White's from below.
    const pawnRow = by === WHITE ? row + 1 : row - 1;

    if (pawnRow >= 0 && pawnRow < 8) {
        if (file > 0 && board[pawnRow * 8 + file - 1] === own + PAWN) {
            return true;
        }

        if (file < 7 && board[pawnRow * 8 + file + 1] === own + PAWN) {
            return true;
        }
    }

    for (const [dr, df] of KNIGHT_STEPS) {
        const r = row + dr;
        const f = file + df;

        if (r >= 0 && r < 8 && f >= 0 && f < 8 && board[r * 8 + f] === own + KNIGHT) {
            return true;
        }
    }

    for (const [dr, df] of KING_STEPS) {
        const r = row + dr;
        const f = file + df;

        if (r >= 0 && r < 8 && f >= 0 && f < 8 && board[r * 8 + f] === own + KING) {
            return true;
        }
    }

    for (const [dr, df] of BISHOP_LINES) {
        let r = row + dr;
        let f = file + df;

        while (r >= 0 && r < 8 && f >= 0 && f < 8) {
            const piece = board[r * 8 + f];

            if (piece !== 0) {
                if (piece === own + BISHOP || piece === own + QUEEN) {
                    return true;
                }

                break;
            }

            r += dr;
            f += df;
        }
    }

    for (const [dr, df] of ROOK_LINES) {
        let r = row + dr;
        let f = file + df;

        while (r >= 0 && r < 8 && f >= 0 && f < 8) {
            const piece = board[r * 8 + f];

            if (piece !== 0) {
                if (piece === own + ROOK || piece === own + QUEEN) {
                    return true;
                }

                break;
            }

            r += dr;
            f += df;
        }
    }

    return false;
}

export function kingSquare(board, side) {
    return board.indexOf((side << 3) + KING);
}

/** Whether the side to move, or the side named, is in check. */
export function inCheck(position, side = position.turn) {
    const king = kingSquare(position.board, side);

    return king >= 0 && isAttacked(position.board, king, 1 - side);
}

/**
 | Every move the pieces can make, before asking whether it leaves the mover's
 | own king in check. THE ORDER MATTERS: square 0 to 63, and for each piece its
 | moves in the order written here. The computer takes the first of two moves
 | it likes equally, so the server must list them the same way.
 */
function pseudoMoves(position) {
    const { board, turn } = position;
    const moves = [];
    const enemy = 1 - turn;

    const step = (from, steps) => {
        const row = from >> 3;
        const file = from & 7;

        for (const [dr, df] of steps) {
            const r = row + dr;
            const f = file + df;

            if (r < 0 || r > 7 || f < 0 || f > 7) {
                continue;
            }

            const target = board[r * 8 + f];

            if (target === 0 || sideOf(target) === enemy) {
                moves.push(makeMove(from, r * 8 + f));
            }
        }
    };

    const slide = (from, lines) => {
        const row = from >> 3;
        const file = from & 7;

        for (const [dr, df] of lines) {
            let r = row + dr;
            let f = file + df;

            while (r >= 0 && r < 8 && f >= 0 && f < 8) {
                const target = board[r * 8 + f];

                if (target === 0) {
                    moves.push(makeMove(from, r * 8 + f));
                } else {
                    if (sideOf(target) === enemy) {
                        moves.push(makeMove(from, r * 8 + f));
                    }

                    break;
                }

                r += dr;
                f += df;
            }
        }
    };

    const pawnTo = (from, to) => {
        const row = to >> 3;

        if (row === 0 || row === 7) {
            for (const promotion of PROMOTIONS) {
                moves.push(makeMove(from, to, promotion));
            }
        } else {
            moves.push(makeMove(from, to));
        }
    };

    for (let from = 0; from < 64; from++) {
        const piece = board[from];

        if (piece === 0 || sideOf(piece) !== turn) {
            continue;
        }

        const type = typeOf(piece);
        const row = from >> 3;
        const file = from & 7;

        if (type === PAWN) {
            const forward = turn === WHITE ? -8 : 8;
            const home = turn === WHITE ? 6 : 1;
            const one = from + forward;

            if (board[one] === 0) {
                pawnTo(from, one);

                if (row === home && board[one + forward] === 0) {
                    moves.push(makeMove(from, one + forward));
                }
            }

            for (const df of [-1, 1]) {
                const f = file + df;

                if (f < 0 || f > 7) {
                    continue;
                }

                const to = one + df;
                const target = board[to];

                if (target !== 0 ? sideOf(target) === enemy : to === position.ep) {
                    pawnTo(from, to);
                }
            }
        } else if (type === KNIGHT) {
            step(from, KNIGHT_STEPS);
        } else if (type === BISHOP) {
            slide(from, BISHOP_LINES);
        } else if (type === ROOK) {
            slide(from, ROOK_LINES);
        } else if (type === QUEEN) {
            slide(from, KING_STEPS);
        } else {
            step(from, KING_STEPS);

            // Castling: the king has not moved, the rook is at home, nothing
            // stands between them, and the king is not in check on the way.
            const home = turn === WHITE ? 60 : 4;
            const short = turn === WHITE ? 1 : 4;
            const long = turn === WHITE ? 2 : 8;
            const rook = (turn << 3) + ROOK;

            if (from === home && !isAttacked(board, home, enemy)) {
                if ((position.castle & short) && board[home + 1] === 0 && board[home + 2] === 0
                    && board[home + 3] === rook && !isAttacked(board, home + 1, enemy)) {
                    moves.push(makeMove(home, home + 2));
                }

                if ((position.castle & long) && board[home - 1] === 0 && board[home - 2] === 0 && board[home - 3] === 0
                    && board[home - 4] === rook && !isAttacked(board, home - 1, enemy)) {
                    moves.push(makeMove(home, home - 2));
                }
            }
        }
    }

    return moves;
}

/** The position after a move. The position given is left as it was. */
export function play(position, move) {
    const board = position.board.slice();
    const from = moveFrom(move);
    const to = moveTo(move);
    const promotion = movePromotion(move);
    const side = position.turn;
    let piece = board[from];
    const type = typeOf(piece);
    const taken = board[to];
    let ep = -1;
    let half = position.half + 1;

    if (type === PAWN) {
        half = 0;

        // Taking in passing: the pawn taken is beside the mover, not on the
        // square it lands on.
        if (to === position.ep && taken === 0 && (from & 7) !== (to & 7)) {
            board[(from >> 3) * 8 + (to & 7)] = 0;
        }

        if (to - from === 16 || from - to === 16) {
            ep = (from + to) / 2;
        }

        if (promotion !== 0) {
            piece = (side << 3) + promotion;
        }
    } else if (type === KING) {
        if (to - from === 2) {
            board[from + 1] = board[from + 3];
            board[from + 3] = 0;
        } else if (from - to === 2) {
            board[from - 1] = board[from - 4];
            board[from - 4] = 0;
        }
    }

    if (taken !== 0) {
        half = 0;
    }

    board[to] = piece;
    board[from] = 0;

    return {
        board,
        turn: 1 - side,
        castle: position.castle & ~((RIGHTS_LOST[from] || 0) | (RIGHTS_LOST[to] || 0)),
        ep,
        half,
        full: position.full + (side === BLACK ? 1 : 0),
    };
}

/** Every move the side to move may make, in the order described above. */
export function legalMoves(position) {
    const side = position.turn;
    const legal = [];

    for (const move of pseudoMoves(position)) {
        const after = play(position, move);

        if (!isAttacked(after.board, kingSquare(after.board, side), 1 - side)) {
            legal.push(move);
        }
    }

    return legal;
}

/** Whether a move takes a piece, in passing included. */
export function isCapture(position, move) {
    const to = moveTo(move);

    return position.board[to] !== 0 || (typeOf(position.board[moveFrom(move)]) === PAWN && to === position.ep);
}

/** Neither side has enough left to give checkmate: bare kings, or one knight or bishop more. */
function tooLittleToMate(board) {
    let minor = 0;

    for (const piece of board) {
        const type = typeOf(piece);

        if (piece === 0 || type === KING) {
            continue;
        }

        if (type !== KNIGHT && type !== BISHOP) {
            return false;
        }

        minor++;
    }

    return minor <= 1;
}

export const PLAYING = 'playing';
export const CHECKMATE = 'checkmate';
export const STALEMATE = 'stalemate';
export const DRAW_FIFTY = 'draw_fifty';
export const DRAW_MATERIAL = 'draw_material';
export const DRAW_REPETITION = 'draw_repetition';

/**
 | Where a game stands. `seen` is how many times each position has come up,
 | this one included, by positionKey().
 |
 | Checkmate and stalemate are about the side to move: it is that side that is
 | mated. Fifty moves is a hundred half-moves with no capture and no pawn move.
 */
export function statusOf(position, seen = null) {
    if (legalMoves(position).length === 0) {
        return inCheck(position) ? CHECKMATE : STALEMATE;
    }

    if (position.half >= 100) {
        return DRAW_FIFTY;
    }

    if (tooLittleToMate(position.board)) {
        return DRAW_MATERIAL;
    }

    if (seen && (seen.get(positionKey(position)) || 0) >= 3) {
        return DRAW_REPETITION;
    }

    return PLAYING;
}

/**
 | A move as it is written on a score sheet: "Nf3", "exd5", "O-O", "e8=Q+".
 | Only for people to read; nothing is decided by it.
 */
export function notation(position, move) {
    const from = moveFrom(move);
    const to = moveTo(move);
    const type = typeOf(position.board[from]);
    const after = play(position, move);
    const reply = legalMoves(after).length;
    const mark = inCheck(after) ? (reply === 0 ? '#' : '+') : '';

    if (type === KING && Math.abs(to - from) === 2) {
        return (to > from ? 'O-O' : 'O-O-O') + mark;
    }

    const takes = isCapture(position, move) ? 'x' : '';
    const promotion = movePromotion(move) ? `=${LETTERS[movePromotion(move)]}` : '';

    if (type === PAWN) {
        return (takes ? squareName(from)[0] : '') + takes + squareName(to) + promotion + mark;
    }

    // Two of the same piece that can reach the square: say which, by file if
    // that settles it, by rank if not, by both if it must be.
    const rivals = legalMoves(position).filter((other) => other !== move && moveTo(other) === to
        && position.board[moveFrom(other)] === position.board[from]).map(moveFrom);

    let which = '';

    if (rivals.length > 0) {
        const name = squareName(from);

        if (!rivals.some((square) => (square & 7) === (from & 7))) {
            which = name[0];
        } else if (!rivals.some((square) => (square >> 3) === (from >> 3))) {
            which = name[1];
        } else {
            which = name;
        }
    }

    return LETTERS[type] + which + takes + squareName(to) + mark;
}

/** How many games of a given length there are from a position. For checking the rules against known counts. */
export function countGames(position, depth) {
    if (depth === 0) {
        return 1;
    }

    const moves = legalMoves(position);

    if (depth === 1) {
        return moves.length;
    }

    let total = 0;

    for (const move of moves) {
        total += countGames(play(position, move), depth - 1);
    }

    return total;
}
