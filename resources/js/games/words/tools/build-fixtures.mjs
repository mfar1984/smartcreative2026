/*
 | Builds what the PHP tests check the server's rules against.
 |
 |   node resources/js/games/words/tools/build-fixtures.mjs
 |
 | The browser and the server each have the rules of Smart Words (core/rules.js
 | and App\Games\Words\WordsRules). They have to agree on every bag, every
 | bonus square and every score, or a fair game is refused. So the browser's
 | answers are written down here, and tests/Feature/Games/WordsRulesTest.php
 | asks the server the same questions.
 |
 |   tests/Fixtures/words/rules.json             bags, bonus squares, and turns judged
 |   tests/Fixtures/words/game-first-round.json  a whole game against the computer, on
 |                                               the seed the server gives the first
 |                                               round of the first challenge
 |
 | Run it again after changing the rules or the starter word list.
 */
import { mkdirSync, readFileSync, writeFileSync } from 'node:fs';
import { dirname, resolve } from 'node:path';
import { fileURLToPath } from 'node:url';
import { findTurns } from '../core/finder.js';
import { SIZES, bag, emptyBoard, judge, layout } from '../core/rules.js';
import { createSolo } from '../core/solo.js';
import { createWords } from '../core/words.js';

const root = resolve(dirname(fileURLToPath(import.meta.url)), '../../../../..');
const out = resolve(root, 'tests/Fixtures/words');
const listOf = (language) => createWords(readFileSync(resolve(root, `database/data/words/${language}.txt`), 'utf8'));

/** PHP's crc32(), so the seed here is the one WordsGame::setupFor gives. */
function crc32(text) {
    let crc = -1;

    for (let i = 0; i < text.length; i++) {
        crc ^= text.charCodeAt(i);

        for (let bit = 0; bit < 8; bit++) {
            crc = (crc >>> 1) ^ (crc & 1 ? 0xedb88320 : 0);
        }
    }

    return (crc ^ -1) >>> 0;
}

/** Play a game with the player always making the best word, and hand back the game. */
function playThrough(settings, words, seen = null) {
    const game = createSolo(settings, words);
    let at = 0;

    while (!game.over()) {
        const found = findTurns(game.board(), settings.size, game.hand(), words, settings.language, settings.bonus);
        const before = game.board();

        at += 5000;

        if (found[0]) {
            seen?.push({ language: settings.language, size: settings.size, bonus: settings.bonus, board: before, tiles: found[0].tiles });

            if (!game.placePlayer(found[0].tiles, at).made) {
                throw new Error('The best word found was refused.');
            }
        } else {
            game.passPlayer(at);
        }

        if (game.awaitsComputer()) {
            game.computerTurn(at + 900);
        }
    }

    return game;
}

mkdirSync(out, { recursive: true });

/* ---------------------------------------------------------------------
 | The rules
 --------------------------------------------------------------------- */

const bags = [];

for (const language of ['ms', 'en']) {
    for (const size of SIZES) {
        for (const seed of [1, 12345, 2147483646]) {
            bags.push({ language, size, seed, bag: bag(language, size, seed) });
        }
    }
}

const layouts = {};

for (const size of SIZES) {
    const squares = layout(size);

    layouts[size] = Array.from({ length: size * size }, (_, square) => squares[square] || '-').join(',');
}

const turns = [];

for (const [language, size, seed] of [['ms', 11, 5], ['ms', 13, 6], ['en', 13, 7], ['en', 15, 8]]) {
    playThrough({ language, size, seed, turns: 8, level: 'hard', bonus: 40 }, listOf(language), turns);
}

// Turns the board does not allow, each for a different reason.
const begun = judge(emptyBoard(13), 13, [[6, 5, 'M'], [6, 6, 'A'], [6, 7, 'D'], [6, 8, 'U']], 'ms', 40).board;

turns.push(
    { language: 'ms', size: 13, bonus: 40, board: emptyBoard(13), tiles: [[0, 0, 'M'], [0, 1, 'A']] },
    { language: 'ms', size: 13, bonus: 40, board: emptyBoard(13), tiles: [[6, 6, 'A']] },
    { language: 'ms', size: 13, bonus: 40, board: emptyBoard(13), tiles: [[6, 6, 'A'], [7, 7, 'B']] },
    { language: 'ms', size: 13, bonus: 40, board: begun, tiles: [[0, 0, 'S'], [0, 1, 'A']] },
    { language: 'ms', size: 13, bonus: 40, board: begun, tiles: [[6, 6, 'X']] },
    { language: 'ms', size: 13, bonus: 40, board: begun, tiles: [[5, 5, 'A'], [5, 7, 'A']] },
    { language: 'ms', size: 13, bonus: 40, board: begun, tiles: [[5, 6, 'B'], [7, 6, 'T']] },
);

const judged = turns.map((turn) => ({ ...turn, answer: judge(turn.board, turn.size, turn.tiles, turn.language, turn.bonus) }));

writeFileSync(resolve(out, 'rules.json'), JSON.stringify({ bags, layouts, turns: judged }));

/* ---------------------------------------------------------------------
 | A whole game against the computer
 --------------------------------------------------------------------- */

const settings = { language: 'ms', size: 13, seed: crc32('words:1:1') & 0x7fffffff, turns: 10, level: 'medium', bonus: 40 };
const game = playThrough(settings, listOf('ms'));
const record = game.record();

writeFileSync(resolve(out, 'game-first-round.json'), JSON.stringify({
    settings,
    over: game.over(),
    result: game.scores()[0],
    computer: game.scores()[1],
    last_at: record.moves[record.moves.length - 1][3],
    trace: record,
}));

console.log(`rules.json: ${bags.length} bags, ${judged.length} turns (${judged.filter((turn) => turn.answer.error).length} refused).`);
console.log(`game-first-round.json: seed ${settings.seed}, ${record.moves.length} moves, ${game.scores()[0]} points to ${game.scores()[1]}, over by ${game.over()}.`);
