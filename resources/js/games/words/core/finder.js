/*
 | The computer's eyes: every turn a hand can make on a board.
 |
 | Plain and thorough rather than clever. Every row and every column is looked
 | at; in each, every gap a word could fill (it must touch what is already on
 | the board, and be closed off at both ends); for each gap, every word of
 | that length that fits the letters already there and can be made from the
 | hand. What survives is handed to the rules to be scored, so a turn found
 | here is always one the rules allow.
 */
import { HAND, judge } from './rules.js';

/** How many of each letter a hand holds. */
function tally(hand) {
    const held = {};

    for (const letter of hand) {
        held[letter] = (held[letter] ?? 0) + 1;
    }

    return held;
}

/**
 | Every turn the hand can make, best first.
 |
 | @returns [{ tiles: [[row, column, letter], ...], words: [[word, points], ...], score }, ...]
 */
export function findTurns(board, size, hand, words, language, bonus, most = 4000) {
    const held = tally(hand);
    const empty = !/[A-Z]/.test(board);
    const centre = Math.floor(size / 2);
    const at = (row, column) => (row < 0 || column < 0 || row >= size || column >= size ? '.' : board[row * size + column]);
    const found = [];
    const seen = new Set();

    // Words the hand could spell with nothing from the board, by length: worked out once.
    const fromHand = [];
    const spellable = (length) => {
        fromHand[length] ??= words.ofLength(length).filter((word) => {
            const left = { ...held };

            for (const letter of word) {
                if (!left[letter]) {
                    return false;
                }

                left[letter]--;
            }

            return true;
        });

        return fromHand[length];
    };

    for (const across of [true, false]) {
        for (let line = 0; line < size; line++) {
            // The line as the letters on it, and whether each empty square touches a letter beside the line.
            const cells = [];
            const touches = [];

            for (let i = 0; i < size; i++) {
                const [row, column] = across ? [line, i] : [i, line];

                cells.push(at(row, column));
                touches.push(across
                    ? at(row - 1, column) !== '.' || at(row + 1, column) !== '.'
                    : at(row, column - 1) !== '.' || at(row, column + 1) !== '.');
            }

            for (let start = 0; start < size; start++) {
                // A word starts at the edge or after an empty square.
                if (start > 0 && cells[start - 1] !== '.') {
                    continue;
                }

                let gaps = 0;
                let anchored = false;
                let fixedAt = -1;

                for (let end = start; end < size; end++) {
                    if (cells[end] === '.') {
                        gaps++;

                        if (touches[end] || (empty && line === centre && end === centre)) {
                            anchored = true;
                        }
                    } else {
                        anchored = true;

                        if (fixedAt < 0) {
                            fixedAt = end;
                        }
                    }

                    if (gaps > HAND || gaps > hand.length) {
                        break;
                    }

                    const length = end - start + 1;

                    // It ends at the edge or before an empty square, uses a letter from the hand, and touches the board.
                    if (length < 2 || gaps === 0 || !anchored || (end + 1 < size && cells[end + 1] !== '.')) {
                        continue;
                    }

                    const candidates = fixedAt >= 0
                        ? words.withLetterAt(length, fixedAt - start, cells[fixedAt])
                        : spellable(length);

                    for (const word of candidates) {
                        const left = { ...held };
                        const tiles = [];
                        let fits = true;

                        for (let i = 0; i < length; i++) {
                            const there = cells[start + i];

                            if (there !== '.') {
                                if (there !== word[i]) {
                                    fits = false;
                                    break;
                                }

                                continue;
                            }

                            if (!left[word[i]]) {
                                fits = false;
                                break;
                            }

                            left[word[i]]--;
                            tiles.push(across ? [line, start + i, word[i]] : [start + i, line, word[i]]);
                        }

                        if (!fits) {
                            continue;
                        }

                        const key = tiles.map((tile) => tile.join(',')).join(';');

                        if (seen.has(key)) {
                            continue;
                        }

                        seen.add(key);

                        const judged = judge(board, size, tiles, language, bonus);

                        // The words it makes across the line have to be words too.
                        if (judged.error || !judged.words.every(([made]) => words.has(made))) {
                            continue;
                        }

                        found.push({ tiles, words: judged.words, score: judged.score });
                    }
                }
            }
        }
    }

    found.sort((a, b) => b.score - a.score || a.tiles.length - b.tiles.length);

    return found.slice(0, most);
}

/** A number from 0 up to (not including) 1 that looks random and is not: the same three in, the same one out. */
export function chance(seed, a, b) {
    let x = ((seed % 2147483646) + 1 + a * 7919 + b * 104729) % 2147483647;

    if (x === 0) {
        x = 1;
    }

    for (let round = 0; round < 3; round++) {
        x = (x * 48271) % 2147483647;
    }

    return x / 2147483647;
}

export const LEVELS = ['easy', 'medium', 'hard'];
export const DEFAULT_LEVEL = 'medium';

/**
 | The turn the computer takes, out of the ones it found (best first).
 |
 | Hard takes the best. Medium takes one from the better half, seldom the
 | best. Easy takes one from the weaker half. Null when there is none.
 */
export function chooseTurn(turns, level, seed, turnNumber) {
    if (turns.length === 0) {
        return null;
    }

    const luck = chance(seed, turnNumber, turns.length);

    if (level === 'hard') {
        return turns[0];
    }

    const share = level === 'easy' ? 0.5 + 0.45 * luck : 0.08 + 0.3 * luck;

    return turns[Math.min(turns.length - 1, Math.floor(turns.length * share))];
}
