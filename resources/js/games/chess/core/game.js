/*
 | One game against the computer, and the recording of it.
 |
 | The player is White and moves first; the computer is Black. A recording is
 | every move of both sides with the time it was made, in milliseconds from the
 | start of the run:
 |
 |   { v: 1, level: 'medium', moves: [[move, at], [move, at], ...] }
 |
 | The server plays it through again (App\Games\Chess\ChessTraceValidator): the
 | player's moves have to be legal, the computer's have to be the ones it
 | makes, and the last one has to be checkmate.
 */
import { chooseMove } from './engine.js';
import { PLAYING, WHITE, legalMoves, play, positionKey, startPosition, statusOf } from './rules.js';

export const TRACE_VERSION = 1;

/** Far more than any game lasts. A recording longer than this is not sent. */
export const MAX_MOVES = 400;

export function createGame({ level, seed }) {
    let position = startPosition();
    const seen = new Map();
    const moves = [];

    const note = () => {
        const key = positionKey(position);

        seen.set(key, (seen.get(key) || 0) + 1);
    };

    note();

    const apply = (move, at) => {
        position = play(position, move);
        moves.push([move, Math.max(0, Math.round(at))]);
        note();
    };

    return {
        position: () => position,
        legal: () => legalMoves(position),
        status: () => statusOf(position, seen),
        ply: () => moves.length,
        moves: () => moves,

        /** Whether it is the player's turn in a game still going. */
        playersTurn: () => position.turn === WHITE && statusOf(position, seen) === PLAYING,

        /** The player's move. False, and nothing changes, when it is not legal. */
        move(move, at) {
            if (position.turn !== WHITE || !legalMoves(position).includes(move)) {
                return false;
            }

            apply(move, at);

            return true;
        },

        /** What the computer plays here, without playing it. */
        think: () => chooseMove(position, level, seed, moves.length),

        /** The computer's move, played. */
        reply(move, at) {
            apply(move, at);
        },

        record: () => ({ v: TRACE_VERSION, level, moves: moves.map(([move, at]) => [move, at]) }),
    };
}
