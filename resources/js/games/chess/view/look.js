/*
 | How a game looks: the board, the two sets of pieces, and what is behind them.
 |
 | The names are the ones a challenge stores (App\Games\Chess\ChessGame). The
 | player's pieces come from the light colours and the computer's from the dark
 | ones, always, so the two sides can never be taken for each other.
 |
 | The colours here are the plain ones the flat board is painted in. The 3D
 | board has materials of its own for each name (materials.js).
 */

export const BOARDS = {
    carbon: { name: 'Carbon Steel', dark: '#262a31', light: '#c6cad1', frame: '#c9952f' },
    blue: { name: 'Blue Steel', dark: '#1c4fb8', light: '#dfe5ec', frame: '#b9c1cc' },
    bronze: { name: 'Bronze', dark: '#7a4a2a', light: '#eedcc0', frame: '#c0743a' },
    marble: { name: 'Marble', dark: '#2b2d34', light: '#e9e7e1', frame: '#c9952f' },
    walnut: { name: 'Walnut', dark: '#5a371f', light: '#d9b382', frame: '#3a1e0e' },
    green: { name: 'Tournament Green', dark: '#2c6e49', light: '#ece6d2', frame: '#59606a' },
};

/** White's colours, and so the player's. */
export const LIGHT_PIECES = {
    silver: { name: 'Silver', fill: '#e3e8ee', edge: '#5d6672' },
    pearl: { name: 'Pearl White', fill: '#f4f1ea', edge: '#8a8478' },
    ice: { name: 'Ice Blue', fill: '#9fd0ff', edge: '#2f5f8f' },
};

/** Black's colours, and so the computer's. */
export const DARK_PIECES = {
    gold: { name: 'Gold', fill: '#e2a93b', edge: '#5d3d05' },
    black: { name: 'Black', fill: '#1b1d22', edge: '#8d95a3' },
    navy: { name: 'Dark Blue', fill: '#143fae', edge: '#9db7f5' },
    bronze: { name: 'Bronze', fill: '#a85a2a', edge: '#40200c' },
    red: { name: 'Dark Red', fill: '#9c1422', edge: '#f0a8ae' },
};

export const BACKGROUNDS = {
    arena: 'Arena',
    carbon: 'Carbon',
    gold: 'Gold Spotlight',
    blue: 'Blue Spotlight',
    emerald: 'Emerald',
};

export const DEFAULT_LOOK = { board: 'carbon', light: 'silver', dark: 'gold', background: 'arena' };

const known = (value, choices, fallback) => (typeof value === 'string' && Object.hasOwn(choices, value) ? value : fallback);

/** A look made only of names there are, whatever was asked for. */
export function cleanLook(asked = {}) {
    return {
        board: known(asked.board, BOARDS, DEFAULT_LOOK.board),
        light: known(asked.light, LIGHT_PIECES, DEFAULT_LOOK.light),
        dark: known(asked.dark, DARK_PIECES, DEFAULT_LOOK.dark),
        background: known(asked.background, BACKGROUNDS, DEFAULT_LOOK.background),
    };
}

export const sameLook = (a, b) => a.board === b.board && a.light === b.light && a.dark === b.dark;
