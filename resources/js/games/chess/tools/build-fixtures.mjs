/*
 | Writes what the PHP tests check the server's chess against
 | (tests/Fixtures/chess).
 |
 |   npm run build:chess-fixtures
 |
 | The server has its own copy of the rules and of the computer, and a recorded
 | game is only believed if the two copies agree move for move. So everything
 | here is written by the JavaScript the browser runs, and read by PHPUnit:
 |
 |   positions.json   positions met in play, each with its legal moves IN ORDER,
 |                    how it is valued, where the game stands, and what the
 |                    computer plays there on each level
 |   game-*.json      whole games won against the computer, as a browser would
 |                    send them; game-first-round.json is on the seed of the
 |                    round the feature tests play
 |
 | The numbers come from the seeded mix(), so running this again writes the
 | same files.
 */
import { mkdirSync, writeFileSync } from 'node:fs';
import { dirname, resolve } from 'node:path';
import { fileURLToPath } from 'node:url';
import { crc32 } from 'node:zlib';

import { LEVELS, bestMove, chooseMove, evaluate, mix } from '../core/engine.js';
import { createGame } from '../core/game.js';
import { CHECKMATE, PLAYING, WHITE, countGames, fromFen, legalMoves, play, startPosition, statusOf, toFen } from '../core/rules.js';

const here = dirname(fileURLToPath(import.meta.url));
const out = resolve(here, '../../../../../tests/Fixtures/chess');

/** Positions that exercise castling, taking in passing, promotion and check, with their known counts. */
const KNOWN = [
    ['rnbqkbnr/pppppppp/8/8/8/8/PPPPPPPP/RNBQKBNR w KQkq - 0 1', [20, 400, 8902]],
    ['r3k2r/p1ppqpb1/bn2pnp1/3PN3/1p2P3/2N2Q1p/PPPBBPPP/R3K2R w KQkq - 0 1', [48, 2039, 97862]],
    ['8/2p5/3p4/KP5r/1R3p1k/8/4P1P1/8 w - - 0 1', [14, 191, 2812]],
    ['r3k2r/Pppp1ppp/1b3nbN/nP6/BBP1P3/q4N2/Pp1P2PP/R2Q1RK1 w kq - 0 1', [6, 264, 9467]],
    ['rnbq1k1r/pp1Pbppp/2p5/8/2B5/8/PPP1NnPP/RNBQK2R w KQ - 1 8', [44, 1486, 62379]],
];

function describe(position, seed, ply) {
    return {
        fen: toFen(position),
        moves: legalMoves(position),
        value: evaluate(position),
        status: statusOf(position),
        seed,
        ply,
        replies: Object.fromEntries(Object.keys(LEVELS).map((level) => [level, chooseMove(position, level, seed, ply)])),
    };
}

function positions() {
    const list = [];

    for (const [fen, counts] of KNOWN) {
        const position = fromFen(fen);

        counts.forEach((count, index) => {
            if (countGames(position, index + 1) !== count) {
                throw new Error(`The rules give the wrong number of games from ${fen} at depth ${index + 1}.`);
            }
        });

        list.push({ ...describe(position, 1, 0), counts });
    }

    // Games of any legal moves at all, which reach positions no sensible game
    // does: kings in the open, pawns everywhere, promotions.
    for (let seed = 1; seed <= 12; seed++) {
        let position = startPosition();

        for (let ply = 0; ply < 90; ply++) {
            const moves = legalMoves(position);

            if (moves.length === 0) {
                break;
            }

            if (ply % 6 === 5) {
                list.push(describe(position, seed * 1000 + 7, ply));
            }

            position = play(position, moves[mix(seed, ply, 2) % moves.length]);
        }

        list.push(describe(position, seed, 90));
    }

    return list;
}

/**
 | A game won against the computer by a stand-in for a person, who looks
 | further ahead than it does and takes a believable time over each move.
 */
function wonGame(level, depth, firstSeed, tries = 400) {
    for (let seed = firstSeed; seed < firstSeed + tries; seed++) {
        const game = createGame({ level, seed });
        let at = 0;

        while (game.status() === PLAYING && game.ply() < 160) {
            const position = game.position();

            if (position.turn === WHITE) {
                // Sometimes at once, sometimes after a long look.
                at += 900 + (mix(seed, game.ply(), 3) % (mix(seed, game.ply(), 4) % 5 === 0 ? 9000 : 3200));
                game.move(bestMove(position, depth), at);
            } else {
                at += 450 + (mix(seed, game.ply(), 5) % 400);
                game.reply(game.think(), at);
            }
        }

        if (game.status() === CHECKMATE && game.position().turn !== WHITE) {
            return { level, seed, result: at, trace: game.record() };
        }
    }

    throw new Error(`No game was won on ${level} from seed ${firstSeed} in ${tries} tries.`);
}

/**
 | The seed the server gives the first round of the first challenge there is
 | (ChessGame::setupFor), which is the round the feature tests play.
 */
const FIRST_ROUND = crc32('chess:1:1') & 0x7fffffff;

mkdirSync(out, { recursive: true });

const write = (name, data) => {
    writeFileSync(resolve(out, name), `${JSON.stringify(data)}\n`);
    console.log(name);
};

write('positions.json', positions());
write('game-easy.json', wonGame('easy', 3, 100));
write('game-medium.json', wonGame('medium', 3, 200));
write('game-hard.json', wonGame('hard', 4, 300));
write('game-first-round.json', wonGame('easy', 3, FIRST_ROUND, 1));
