/*
 | The computer a player is up against.
 |
 | It looks a move or two ahead, counts what the pieces are worth and where
 | they stand, and plays what comes out best. On the easier levels it now and
 | then plays any legal move at all, which is what gives a beginner a way in.
 |
 | IT NEVER PLAYS BY CHANCE THE SERVER CANNOT FOLLOW. The only thing that looks
 | like chance, the odd wild move, is worked out from the round's seed and how
 | far into the game it is. So the same position, level, seed and move number
 | always give the same reply, and App\Games\Chess\ChessEngine, which is this
 | file again in PHP, plays a recorded game back and checks every reply. A
 | recording in which the computer moved differently was not played against it.
 |
 | That is also why there is nothing clever here that would be hard to write
 | twice: no table of positions already seen, no sorting, no clock. Captures
 | are tried before other moves, in the order the rules list them, and of two
 | moves that come out equal the first is played.
 */
import { BLACK, WHITE, inCheck, isCapture, legalMoves, play, typeOf } from './rules.js';
import { SQUARES, VALUES } from './tables.js';

/**
 | depth  how many moves ahead it looks, counting both sides
 | wild   out of 100 moves, how many are any legal move at all
 */
export const LEVELS = {
    easy: { depth: 1, wild: 30 },
    medium: { depth: 2, wild: 12 },
    hard: { depth: 3, wild: 0 },
};

export const DEFAULT_LEVEL = 'medium';

/** Worse than any position: being mated. Sooner is worse than later. */
const MATED = 100000;
const ENDLESS = 1000000;

/**
 | A number that looks random and is not: the same three in, the same one out.
 | Every step stays far below what a JavaScript number holds exactly, so PHP's
 | whole numbers give the same answer.
 */
export function mix(seed, a, b) {
    let x = ((seed % 2147483646) + 1 + a * 7919 + b * 104729) % 2147483647;

    if (x === 0) {
        x = 1;
    }

    for (let round = 0; round < 3; round++) {
        x = (x * 48271) % 2147483647;
    }

    return x;
}

/** How good a position is for the side to move, in hundredths of a pawn. */
export function evaluate(position) {
    const { board } = position;
    let score = 0;

    for (let square = 0; square < 64; square++) {
        const piece = board[square];

        if (piece === 0) {
            continue;
        }

        const type = typeOf(piece);

        if (piece < 8) {
            score += VALUES[type] + SQUARES[type][square];
        } else {
            // Black reads the tables upside down.
            score -= VALUES[type] + SQUARES[type][square ^ 56];
        }
    }

    return position.turn === WHITE ? score : -score;
}

/** Captures first, then the rest, each in the order the rules gave them. */
function inOrder(position, moves) {
    const captures = [];
    const quiet = [];

    for (const move of moves) {
        (isCapture(position, move) ? captures : quiet).push(move);
    }

    return captures.concat(quiet);
}

function search(position, depth, alpha, beta, ply) {
    if (depth === 0) {
        return evaluate(position);
    }

    const moves = legalMoves(position);

    if (moves.length === 0) {
        return inCheck(position) ? ply - MATED : 0;
    }

    let best = -ENDLESS;

    for (const move of inOrder(position, moves)) {
        const score = -search(play(position, move), depth - 1, -beta, -alpha, ply + 1);

        if (score > best) {
            best = score;
        }

        if (best > alpha) {
            alpha = best;
        }

        if (alpha >= beta) {
            break;
        }
    }

    return best;
}

/** The best move looking `depth` moves ahead, or null when there is none to make. */
export function bestMove(position, depth) {
    const moves = legalMoves(position);
    let best = null;
    let bestScore = -ENDLESS;
    let alpha = -ENDLESS;

    for (const move of inOrder(position, moves)) {
        const score = -search(play(position, move), depth - 1, -ENDLESS, -alpha, 1);

        if (score > bestScore) {
            bestScore = score;
            best = move;
        }

        if (score > alpha) {
            alpha = score;
        }
    }

    return best;
}

/**
 | The computer's move.
 |
 | @param ply  how many moves have been played in the game so far, both sides
 */
export function chooseMove(position, level, seed, ply) {
    const { depth, wild } = LEVELS[level] || LEVELS[DEFAULT_LEVEL];

    if (wild > 0 && mix(seed, ply, 0) % 100 < wild) {
        const moves = legalMoves(position);

        return moves.length === 0 ? null : moves[mix(seed, ply, 1) % moves.length];
    }

    return bestMove(position, depth);
}

export { BLACK, WHITE };
