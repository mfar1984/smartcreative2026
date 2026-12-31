/*
 | One game against the computer, played in the browser.
 |
 | The player goes first and the computer answers every turn. Everybody in a
 | round draws from the same shuffled bag (the seed comes from the server), the
 | player's hand first, then the computer's. Only the player's points are the
 | result.
 |
 | Every turn of both sides is written down as it is made, and record() is
 | what the server is sent at the end: it plays the game again from it
 | (app/Games/Words/WordsTraceValidator.php), so what is written here and what
 | is read there must stay in step.
 |
 |   { v: 1, moves: [[who, type, what, at], ...] }
 |
 |   who   0 the player, 1 the computer
 |   type  'p' letters placed, 's' letters swapped, 'x' a pass
 |   what  for 'p' [[row, column, letter], ...]; for 's' the letters handed back; for 'x' ''
 |   at    milliseconds since the game began
 */
import { DEFAULT_LEVEL, LEVELS, chooseTurn, findTurns } from './finder.js';
import { HAND, MESSAGES, bag as fullBag, cleanLanguage, cleanSize, emptyBoard, judge } from './rules.js';

/** This many turns in a row with no word made, and the game is over. */
const QUIET_END = 4;

export function createSolo({ language, size, seed, turns, level, bonus }, words) {
    language = cleanLanguage(language);
    size = cleanSize(size);
    level = LEVELS.includes(level) ? level : DEFAULT_LEVEL;

    const shuffled = fullBag(language, size, seed);
    let bag = shuffled.slice(2 * HAND);
    let board = emptyBoard(size);
    const hands = [shuffled.slice(0, HAND), shuffled.slice(HAND, 2 * HAND)];
    const scores = [0, 0];
    const moves = [];
    const history = [];
    let played = 0;
    let quiet = 0;
    let last = null;
    let over = null;

    const without = (hand, letters) => {
        let left = hand;

        for (const letter of letters) {
            const at = left.indexOf(letter);

            if (at < 0) {
                return null;
            }

            left = left.slice(0, at) + left.slice(at + 1);
        }

        return left;
    };

    function ended() {
        if (played >= turns) {
            over = 'turns';
        } else if (bag === '' && (hands[0] === '' || hands[1] === '')) {
            over = 'out';
        } else if (quiet >= QUIET_END) {
            over = 'passes';
        }
    }

    function place(who, tiles, at) {
        const left = without(hands[who], tiles.map((tile) => tile[2]));

        if (left === null) {
            return { made: false, message: 'You do not hold those letters.' };
        }

        const judged = judge(board, size, tiles, language, bonus);

        if (judged.error) {
            return { made: false, message: MESSAGES[judged.error] };
        }

        const missing = judged.words.map(([word]) => word).filter((word) => !words.has(word));

        if (missing.length > 0) {
            return { made: false, rejected: missing, message: `${missing.join(', ')} is not in the word list.` };
        }

        board = judged.board;
        hands[who] = left + bag.slice(0, tiles.length);
        bag = bag.slice(tiles.length);
        scores[who] += judged.score;
        quiet = 0;
        last = tiles;
        moves.push([who, 'p', tiles, at]);
        history.push({ by: who, type: 'place', words: judged.words, score: judged.score });

        return { made: true, score: judged.score, words: judged.words };
    }

    function swap(who, letters, at) {
        const left = without(hands[who], letters);

        if (left === null || letters === '' || bag.length < HAND) {
            return { made: false, message: bag.length < HAND ? 'There are too few letters left in the bag to change any.' : 'Choose the letters to change.' };
        }

        // New letters off the top, the old ones underneath: the server follows the same order.
        hands[who] = left + bag.slice(0, letters.length);
        bag = bag.slice(letters.length) + letters;
        quiet++;
        moves.push([who, 's', letters, at]);
        history.push({ by: who, type: 'swap', count: letters.length, score: 0 });

        return { made: true };
    }

    function pass(who, at) {
        quiet++;
        moves.push([who, 'x', '', at]);
        history.push({ by: who, type: 'pass', score: 0 });

        return { made: true };
    }

    /** Counts a turn of the player's that was made, and sees whether that ends the game. */
    const playerTook = (answer) => {
        if (answer.made) {
            played++;
            ended();
        }

        return answer;
    };

    return {
        language,
        size,
        level,
        turns,
        bonus,

        board: () => board,
        hand: () => hands[0],
        bagCount: () => bag.length,
        computerHeld: () => hands[1].length,
        /** The letters the player cannot see: the bag and the computer's hand, A to Z. */
        unseen: () => [...(bag + hands[1])].sort().join(''),
        scores: () => [...scores],
        played: () => played,
        last: () => last,
        history: () => history,
        over: () => over,
        /** True when it is the computer's turn to answer. */
        awaitsComputer: () => over === null && moves.length % 2 === 1,

        /** What a turn would make, without making it. */
        look: (tiles) => judge(board, size, tiles, language, bonus),

        placePlayer: (tiles, at) => (over ? { made: false, message: 'The game is over.' } : playerTook(place(0, tiles, at))),
        swapPlayer: (letters, at) => (over ? { made: false, message: 'The game is over.' } : playerTook(swap(0, letters, at))),
        passPlayer: (at) => (over ? { made: false, message: 'The game is over.' } : playerTook(pass(0, at))),

        /** The computer's answer. Returns what it did, for the page to show. */
        computerTurn(at) {
            if (over) {
                return null;
            }

            const found = findTurns(board, size, hands[1], words, language, bonus);
            const chosen = chooseTurn(found, level, seed, moves.length);
            let did;

            if (chosen) {
                place(1, chosen.tiles, at);
                did = { type: 'place', words: chosen.words, score: chosen.score, tiles: chosen.tiles };
            } else if (bag.length >= HAND && hands[1] !== '') {
                swap(1, hands[1], at);
                did = { type: 'swap' };
            } else {
                pass(1, at);
                did = { type: 'pass' };
            }

            ended();

            return did;
        },

        /** The clock ran out, or the player stopped: what is on the board stands. */
        stop(reason) {
            over ??= reason;
        },

        record: () => ({ v: 1, moves }),
    };
}
