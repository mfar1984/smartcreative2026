/*
 | The list of live games of a Smart Words tournament.
 |
 | Every game being played, as a small board with its two players and their
 | scores. It is for a screen on a wall, and for anybody's phone: the server is
 | asked every two seconds for all the games at once. Nobody's letters are in
 | the answer.
 |
 | A board is a link. Opening it puts that one game on the screen, large, with
 | the tournament's sponsors beside it.
 */
import './words.css';
import './live.css';
import { readConfig } from '../shared/api.js';
import { layout } from './core/rules.js';
import { formatClock } from './view/table.js';

const ROOT_ID = 'words-live-root';
const ASK_MS = 2000;

const root = document.getElementById(ROOT_ID);
const config = readConfig();

if (root && config && config.feed) {
    boot(root, config);
}

function make(tag, className, text) {
    const node = document.createElement(tag);

    node.className = className;

    if (text !== undefined) {
        node.textContent = text;
    }

    return node;
}

function boot(mount, config) {
    const back = make('a', 'swl-back', '‹ Tournament');
    const name = make('h1', 'swl-name');
    const stage = make('p', 'swl-stage');
    const count = make('p', 'swl-count');
    const grid = make('main', 'swl-grid');
    const empty = make('p', 'swl-empty');
    const sponsors = make('footer', 'swl-sponsors');
    const head = make('header', 'swl-head');
    const titles = make('div', 'swl-titles');

    /** code => what was last drawn for it, so a board is only drawn again when it has changed. */
    const drawn = new Map();
    let feed = config.initial ?? { games: [] };
    let feedAt = performance.now();

    back.href = config.back;
    titles.append(name, stage);
    head.append(back, titles, count);
    mount.classList.add('swl');
    mount.append(head, grid, empty, sponsors);

    for (const one of config.sponsors ?? []) {
        const logo = document.createElement('img');

        logo.src = one.url;
        logo.alt = one.name;
        sponsors.append(logo);
    }

    sponsors.hidden = sponsors.children.length === 0;

    function board(game) {
        const node = make('div', 'sw-board swl-board');
        const bonuses = layout(game.size);
        const last = new Set((game.last ?? []).map(([row, column]) => row * game.size + column));

        node.style.setProperty('--n', String(game.size));

        for (let square = 0; square < game.size * game.size; square++) {
            const cell = make('div', 'sw-cell');
            const letter = game.board[square];

            if (bonuses[square]) {
                cell.dataset.bonus = bonuses[square];
            }

            if (letter && letter !== '.') {
                const tile = make('div', 'sw-tile', letter);

                if (last.has(square)) {
                    tile.dataset.kind = 'last';
                }

                cell.append(tile);
            }

            node.append(cell);
        }

        return node;
    }

    function plate(game, seat) {
        const node = make('div', 'swl-plate');
        const on = game.turn === seat;

        node.dataset.on = on ? 'true' : 'false';
        node.append(make('span', 'swl-who', game[seat]?.name ?? 'Player'), make('span', 'swl-pts', String(game.scores[seat])));

        if (game.minutes > 0) {
            const clock = make('span', 'swl-clock');

            clock.dataset.left = String(game.clocks[seat] - (on && game.turn_started_ms !== null ? game.server_now - game.turn_started_ms : 0));
            clock.dataset.ticking = on ? 'true' : 'false';
            node.append(clock);
        }

        return node;
    }

    function draw() {
        const games = feed.games ?? [];
        const seen = new Set();

        name.textContent = feed.name ?? '';
        stage.textContent = feed.stage ?? '';
        count.textContent = games.length === 1 ? '1 game being played' : `${games.length} games being played`;
        empty.hidden = games.length > 0;
        empty.textContent = feed.status === 'finished'
            ? 'The tournament is over. The final table is on its page.'
            : 'No game is being played just now. The next ones appear here as soon as both players are ready.';

        for (const game of games) {
            seen.add(game.code);

            const had = drawn.get(game.code);

            if (had && had.version === game.version) {
                continue;
            }

            const card = make('a', 'swl-card');

            card.href = game.url;
            card.dataset.look = game.look;
            card.classList.add('sw-looks');
            card.append(make('p', 'swl-label', game.label), plate(game, 'host'), board(game), plate(game, 'guest'));

            if (had) {
                had.node.replaceWith(card);
            } else {
                grid.append(card);
            }

            drawn.set(game.code, { version: game.version, node: card });
        }

        for (const [code, had] of drawn) {
            if (!seen.has(code)) {
                had.node.remove();
                drawn.delete(code);
            }
        }

        feedAt = performance.now();
        tick();
    }

    function tick() {
        const passed = performance.now() - feedAt;

        for (const clock of grid.querySelectorAll('.swl-clock')) {
            clock.textContent = formatClock(Number(clock.dataset.left) - (clock.dataset.ticking === 'true' ? passed : 0));
        }
    }

    async function ask() {
        try {
            const answer = await fetch(config.feed, { headers: { Accept: 'application/json' }, cache: 'no-store' });

            if (answer.ok) {
                feed = await answer.json();

                // Every board is laid out again: the clocks in an unchanged game have still moved on.
                drawn.forEach((had) => { had.version = -1; });
                draw();
            }
        } catch {
            // The next ask will do.
        }
    }

    draw();
    setInterval(tick, 500);
    setInterval(ask, ASK_MS);
}
