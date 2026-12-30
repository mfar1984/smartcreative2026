/*
 | The chess game's own logic, with no browser: the rules, the computer, and
 | the recording of a game.
 |
 |   npm run test:sim
 */
import assert from 'node:assert/strict';
import { test } from 'node:test';

import { LEVELS, bestMove, chooseMove, evaluate, mix } from './engine.js';
import { createGame } from './game.js';
import {
    CHECKMATE, DRAW_MATERIAL, DRAW_REPETITION, PLAYING, QUEEN, STALEMATE, WHITE,
    countGames, fromFen, legalMoves, makeMove, notation, play, positionKey, startPosition, statusOf, toFen,
} from './rules.js';

const sq = (name) => 'abcdefgh'.indexOf(name[0]) + (8 - Number(name[1])) * 8;
const mv = (text) => makeMove(sq(text.slice(0, 2)), sq(text.slice(2, 4)), text[4] === 'q' ? QUEEN : 0);
const playAll = (position, moves) => moves.split(' ').reduce((at, text) => play(at, mv(text)), position);

test('the number of games from known positions is the known number', () => {
    assert.deepEqual([1, 2, 3, 4].map((depth) => countGames(startPosition(), depth)), [20, 400, 8902, 197281]);

    // Castling both ways, taking in passing, promotion, and checks from everywhere.
    assert.deepEqual(
        [1, 2, 3].map((depth) => countGames(fromFen('r3k2r/p1ppqpb1/bn2pnp1/3PN3/1p2P3/2N2Q1p/PPPBBPPP/R3K2R w KQkq - 0 1'), depth)),
        [48, 2039, 97862],
    );
    assert.deepEqual(
        [1, 2, 3].map((depth) => countGames(fromFen('rnbq1k1r/pp1Pbppp/2p5/8/2B5/8/PPP1NnPP/RNBQK2R w KQ - 1 8'), depth)),
        [44, 1486, 62379],
    );
});

test('a position goes to a FEN and back', () => {
    const fen = 'r3k2r/p1ppqpb1/bn2pnp1/3PN3/1p2P3/2N2Q1p/PPPBBPPP/R3K2R w KQkq - 3 9';

    assert.equal(toFen(fromFen(fen)), fen);
    assert.equal(fromFen('not a position'), null);
});

test('castling moves the rook, and is lost once the king has moved', () => {
    const position = fromFen('r3k2r/8/8/8/8/8/8/R3K2R w KQkq - 0 1');
    const short = play(position, mv('e1g1'));
    const long = play(position, mv('e1c1'));

    assert.equal(toFen(short), 'r3k2r/8/8/8/8/8/8/R4RK1 b kq - 1 1');
    assert.equal(toFen(long), 'r3k2r/8/8/8/8/8/8/2KR3R b kq - 1 1');
    assert.ok(!legalMoves(fromFen('r3k2r/8/8/8/8/8/8/R3K2R w kq - 0 1')).includes(mv('e1g1')));

    // Not through check: a rook on f8 looks down the f file.
    assert.ok(!legalMoves(fromFen('4kr2/8/8/8/8/8/8/R3K2R w KQ - 0 1')).includes(mv('e1g1')));
});

test('a pawn is taken in passing only on the very next move', () => {
    const position = playAll(startPosition(), 'e2e4 a7a6 e4e5 d7d5');

    assert.ok(legalMoves(position).includes(mv('e5d6')));
    assert.equal(toFen(play(position, mv('e5d6'))).split(' ')[0], 'rnbqkbnr/1pp1pppp/p2P4/8/8/8/PPPP1PPP/RNBQKBNR');

    const later = playAll(position, 'a2a3 a6a5');

    assert.ok(!legalMoves(later).includes(mv('e5d6')));
});

test('a pawn on the last row becomes a piece', () => {
    const position = fromFen('8/P6k/8/8/8/8/8/K7 w - - 0 1');

    assert.equal(legalMoves(position).filter((move) => (move & 63) === sq('a7')).length, 4);
    assert.equal(toFen(play(position, mv('a7a8q'))).split(' ')[0], 'Q7/7k/8/8/8/8/8/K7');
});

test('checkmate, stalemate and the draws are told apart', () => {
    const fools = playAll(startPosition(), 'f2f3 e7e5 g2g4 d8h4');

    assert.equal(statusOf(fools), CHECKMATE);
    assert.equal(fools.turn, WHITE);
    assert.equal(statusOf(fromFen('7k/5Q2/6K1/8/8/8/8/8 b - - 0 1')), STALEMATE);
    assert.equal(statusOf(fromFen('7k/8/6K1/8/8/8/8/5B2 w - - 0 1')), DRAW_MATERIAL);
    assert.equal(statusOf(fromFen('7k/8/6K1/8/8/8/8/5R2 w - - 0 1')), PLAYING);

    // Knights out and back twice: the starting position for the third time.
    let position = startPosition();
    const seen = new Map([[positionKey(position), 1]]);

    for (const text of 'g1f3 g8f6 f3g1 f6g8 g1f3 g8f6 f3g1 f6g8'.split(' ')) {
        position = play(position, mv(text));
        seen.set(positionKey(position), (seen.get(positionKey(position)) || 0) + 1);
    }

    assert.equal(statusOf(position, seen), DRAW_REPETITION);
});

test('moves are written as on a score sheet', () => {
    assert.equal(notation(startPosition(), mv('g1f3')), 'Nf3');
    assert.equal(notation(playAll(startPosition(), 'e2e4 d7d5'), mv('e4d5')), 'exd5');
    assert.equal(notation(fromFen('r3k2r/8/8/8/8/8/8/R3K2R w KQkq - 0 1'), mv('e1g1')), 'O-O');
    assert.equal(notation(fromFen('8/P6k/8/8/8/8/8/K7 w - - 0 1'), mv('a7a8q')), 'a8=Q');
    assert.equal(notation(playAll(startPosition(), 'f2f3 e7e5 g2g4'), mv('d8h4')), 'Qh4#');
    // Two knights can reach d2: say which.
    assert.equal(notation(fromFen('4k3/8/8/8/8/5N2/8/1N2K3 w - - 0 1'), mv('b1d2')), 'Nbd2');
});

test('the same three numbers always mix to the same one', () => {
    assert.equal(mix(12345, 7, 0), 168010121);
    assert.equal(mix(2147483647, 599, 1), 1969953684);
    assert.notEqual(mix(1, 2, 0), mix(1, 2, 1));
});

test('the starting position is level, and a queen up is not', () => {
    assert.equal(evaluate(startPosition()), 0);
    assert.ok(evaluate(fromFen('rnb1kbnr/pppppppp/8/8/8/8/PPPPPPPP/RNBQKBNR w KQkq - 0 1')) > 800);
});

test('the computer takes a checkmate when it sees one, and a queen left hanging', () => {
    // Black to move: Qh4 is mate.
    assert.equal(bestMove(playAll(startPosition(), 'f2f3 e7e5 g2g4'), 2), mv('d8h4'));
    // White's queen can simply be taken by the pawn.
    assert.equal(bestMove(fromFen('rnbqkbnr/pppp1ppp/8/4p3/5Q2/8/PPPPPPPP/RNB1KBNR b KQkq - 0 1'), 1), mv('e5f4'));
});

test('the computer gives the same reply every time it is asked', () => {
    const position = playAll(startPosition(), 'e2e4');

    for (const level of Object.keys(LEVELS)) {
        const first = chooseMove(position, level, 77, 1);

        assert.ok(legalMoves(position).includes(first));
        assert.equal(chooseMove(position, level, 77, 1), first);
    }
});

test('a game records every move of both sides and refuses one that is not legal', () => {
    const game = createGame({ level: 'medium', seed: 5 });

    assert.equal(game.move(mv('e2e5'), 500), false);
    assert.equal(game.ply(), 0);
    assert.equal(game.move(mv('e2e4'), 1200.4), true);
    assert.equal(game.playersTurn(), false);

    game.reply(game.think(), 1800);

    assert.equal(game.playersTurn(), true);
    assert.equal(game.move(mv('e7e5'), 2000), false, 'the player has no say over the other side');

    const record = game.record();

    assert.equal(record.v, 1);
    assert.equal(record.level, 'medium');
    assert.deepEqual(record.moves.map(([, at]) => at), [1200, 1800]);
    assert.equal(record.moves[0][0], mv('e2e4'));
});
