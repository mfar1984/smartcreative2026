/*
 | The rules of Smart Words, as the browser knows them.
 |
 | THIS IS app/Games/Words/WordsRules.php AGAIN. The browser uses this to show
 | what a turn is worth before it is played, and to run the game against the
 | computer; the server uses its own copy to decide what a turn is really
 | worth. The two must agree on every board, and a fixture checks that they do
 | (tests/Fixtures/words/rules.json, written by tools/build-fixtures.mjs).
 |
 | A board is a string of size × size characters, row after row: a letter
 | where one lies and a dot where none does. A turn is a list of [row, column,
 | letter]. Whether a word is a word is not decided here.
 |
 | The board, its bonus squares and what each letter is worth are our own.
 */

export const LANGUAGES = { ms: 'Bahasa Melayu', en: 'English' };
export const SIZES = [11, 13, 15];
export const DEFAULT_SIZE = 13;

/** How many letters a player holds. */
export const HAND = 7;

/** How many letters are in the bag for each size of board. */
const TILES = { 11: 60, 13: 80, 15: 100 };

/** The bonus squares of each board, as steps from the centre: [far, near], mirrored eight ways. */
const BONUS = {
    11: { W3: [[5, 0]], W2: [[0, 0], [2, 2], [4, 4]], L3: [[5, 5], [3, 0]], L2: [[1, 1], [4, 2]] },
    13: { W3: [[6, 3]], W2: [[0, 0], [4, 0], [2, 2], [5, 5]], L3: [[6, 6], [5, 2]], L2: [[1, 1], [3, 0], [6, 0], [4, 3]] },
    15: { W3: [[7, 4]], W2: [[0, 0], [5, 0], [2, 2], [4, 4], [6, 6]], L3: [[7, 7], [6, 2]], L2: [[1, 1], [7, 0], [5, 3], [3, 0]] },
};

const VALUE_GROUPS = {
    ms: { 1: 'ANIEUKMRT', 2: 'LSGD', 3: 'BPH', 4: 'OY', 5: 'JC', 6: 'W', 8: 'FV', 10: 'ZQX' },
    en: { 1: 'ETAOINSRH', 2: 'LDU', 3: 'CMWG', 4: 'FYPB', 5: 'VK', 8: 'JX', 10: 'QZ' },
};

/** How many of each letter a bag of 100 holds. Bahasa Melayu has no Q and no X in the bag. */
const COUNT_GROUPS = {
    ms: { 18: 'A', 8: 'N', 7: 'IE', 5: 'KUMRT', 4: 'LSGD', 3: 'BPH', 2: 'OY', 1: 'JCWFVZ' },
    en: { 12: 'E', 9: 'A', 8: 'T', 7: 'OIN', 6: 'R', 5: 'S', 4: 'DLU', 3: 'HCM', 2: 'WFGYPB', 1: 'VKJXQZ' },
};

export const SHAPE = 'shape';
export const CENTRE = 'centre';
export const SHORT = 'short';
export const APART = 'apart';

/** What a player is told when a turn is not one the board allows. */
export const MESSAGES = {
    [SHAPE]: 'Put the letters in one row or one column, with no empty square between them.',
    [CENTRE]: 'The first word has to cover the star in the middle.',
    [SHORT]: 'A word needs at least two letters.',
    [APART]: 'A new word has to join the letters already on the board.',
};

export const cleanLanguage = (asked) => (Object.hasOwn(LANGUAGES, asked) ? asked : 'ms');
export const cleanSize = (asked) => (SIZES.includes(Number(asked)) ? Number(asked) : DEFAULT_SIZE);

const valueCache = {};

/** letter => points */
export function values(language) {
    language = cleanLanguage(language);

    if (!valueCache[language]) {
        const table = {};

        for (const [points, letters] of Object.entries(VALUE_GROUPS[language])) {
            for (const letter of letters) {
                table[letter] = Number(points);
            }
        }

        valueCache[language] = table;
    }

    return valueCache[language];
}

/** letter => how many are in the bag for this board, in the order A to Z */
export function counts(language, size) {
    const tiles = TILES[cleanSize(size)];
    const table = {};

    for (const [of100, letters] of Object.entries(COUNT_GROUPS[cleanLanguage(language)])) {
        for (const letter of letters) {
            table[letter] = Math.max(1, Math.floor((Number(of100) * tiles + 50) / 100));
        }
    }

    // Rounding leaves a letter or two too many or too few. The commonest
    // letters each give or take one, so the bag holds exactly what it says.
    const letters = Object.keys(table).sort();
    const order = [...letters].sort((a, b) => table[b] - table[a] || (a < b ? -1 : 1));
    const off = letters.reduce((sum, letter) => sum + table[letter], 0) - tiles;

    for (let i = 0; i < Math.abs(off); i++) {
        table[order[i % order.length]] -= Math.sign(off);
    }

    return Object.fromEntries(letters.map((letter) => [letter, table[letter]]));
}

const layoutCache = {};

/** The bonus squares of a board: square number => W3, W2, L3 or L2. */
export function layout(size) {
    size = cleanSize(size);

    if (!layoutCache[size]) {
        const centre = Math.floor(size / 2);
        const table = {};

        for (const [kind, steps] of Object.entries(BONUS[size])) {
            for (const [far, near] of steps) {
                for (const [down, across] of [[far, near], [near, far]]) {
                    for (const v of [-1, 1]) {
                        for (const h of [-1, 1]) {
                            table[(centre + v * down) * size + centre + h * across] = kind;
                        }
                    }
                }
            }
        }

        layoutCache[size] = table;
    }

    return layoutCache[size];
}

export const emptyBoard = (size) => '.'.repeat(size * size);

/** Letters put in an order that looks random and is not: the same letters and seed, the same order. */
export function shuffle(letters, seed) {
    const list = [...letters];
    let x = (seed % 2147483646) + 1;

    for (let i = list.length - 1; i > 0; i--) {
        x = (x * 48271) % 2147483647;

        const j = x % (i + 1);

        [list[i], list[j]] = [list[j], list[i]];
    }

    return list.join('');
}

/** A full bag, shuffled: the letters in the order they will be drawn. */
export function bag(language, size, seed) {
    let letters = '';

    for (const [letter, count] of Object.entries(counts(language, size))) {
        letters += letter.repeat(count);
    }

    return shuffle(letters, seed);
}

/** What the letters left in a hand are worth. */
export function worth(letters, language) {
    const table = values(language);
    let sum = 0;

    for (const letter of letters) {
        sum += table[letter] ?? 0;
    }

    return sum;
}

/**
 | What a turn makes on a board.
 |
 | @param tiles [[row, column, letter], ...]
 | @returns { error } or { words: [[word, points], ...], score, board }
 */
export function judge(board, size, tiles, language, bonus) {
    if (tiles.length === 0 || tiles.length > HAND) {
        return { error: SHAPE };
    }

    const fresh = new Set();
    const rows = new Set();
    const columns = new Set();
    const after = [...board];

    for (const [row, column, letter] of tiles) {
        const square = row * size + column;

        if (row < 0 || column < 0 || row >= size || column >= size || board[square] !== '.' || fresh.has(square)) {
            return { error: SHAPE };
        }

        fresh.add(square);
        rows.add(row);
        columns.add(column);
        after[square] = letter;
    }

    if (rows.size > 1 && columns.size > 1) {
        return { error: SHAPE };
    }

    const first = !/[A-Z]/.test(board);
    const centre = Math.floor(size / 2) * size + Math.floor(size / 2);

    if (first) {
        if (!fresh.has(centre)) {
            return { error: CENTRE };
        }

        if (tiles.length < 2) {
            return { error: SHORT };
        }
    }

    // Along a row unless the letters are in one column and more than one row.
    const across = rows.size === 1;
    const step = across ? 1 : size;
    const squares = [...fresh].sort((a, b) => a - b);

    // No empty square between the first new letter and the last.
    for (let square = squares[0]; square <= squares[squares.length - 1]; square += step) {
        if (after[square] === '.') {
            return { error: SHAPE };
        }
    }

    const bonuses = layout(size);
    const table = values(language);
    const words = [];
    let joins = false;

    // The run of letters through a square in one direction: [word, points].
    const run = (through, by) => {
        const sameLine = (a, b) => (by === 1 ? Math.floor(a / size) === Math.floor(b / size) : true);
        let start = through;

        while (start - by >= 0 && sameLine(start - by, through) && after[start - by] !== '.') {
            start -= by;
        }

        let word = '';
        let points = 0;
        let times = 1;

        for (let square = start; square < size * size && sameLine(square, through) && after[square] !== '.'; square += by) {
            const letter = after[square];
            let value = table[letter] ?? 0;

            if (fresh.has(square)) {
                const kind = bonuses[square] ?? '';

                value *= kind === 'L2' ? 2 : kind === 'L3' ? 3 : 1;
                times *= kind === 'W2' ? 2 : kind === 'W3' ? 3 : 1;
            } else {
                joins = true;
            }

            word += letter;
            points += value;
        }

        return [word, points * times];
    };

    const main = run(squares[0], step);

    if (main[0].length >= 2) {
        words.push(main);
    }

    const cross = across ? size : 1;

    for (const square of squares) {
        const made = run(square, cross);

        if (made[0].length >= 2) {
            words.push(made);
        }
    }

    if (words.length === 0) {
        return { error: first ? SHORT : APART };
    }

    if (!first && !joins) {
        return { error: APART };
    }

    const score = words.reduce((sum, [, points]) => sum + points, 0) + (tiles.length === HAND ? bonus : 0);

    return { words, score, board: after.join('') };
}
