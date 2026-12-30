/*
 | The list of live games of a chess tournament.
 |
 | Every game being played, as a small board with its two players and their
 | clocks. It is for a screen on a wall, and for anybody's phone: the server is
 | asked every two seconds for the games and their moves (one request for all
 | of them), each board is laid out again from its moves, and the clocks count
 | on the server's time in between.
 |
 | A board is a link. Opening it puts that one game on the screen, large, with
 | the tournament's sponsors along the bottom.
 */
import './live.css';
import { readConfig } from '../shared/api.js';
import { createClock } from '../shared/clock.js';
import { BLACK, moveFrom, moveTo, play, sideOf, startPosition } from './core/rules.js';

const ROOT_ID = 'chess-live-root';
const ASK_MS = 2000;

/** Pieces 1 to 6 are pawn, knight, bishop, rook, queen, king. Drawn solid for both sides, and coloured. */
const GLYPHS = ['', '♟', '♞', '♝', '♜', '♛', '♚'];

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

function clockText(ms) {
    const seconds = Math.ceil(Math.max(0, ms) / 1000);

    return `${Math.floor(seconds / 60)}:${String(seconds % 60).padStart(2, '0')}`;
}

function boot(mount, config) {
    const clock = createClock(config.initial?.server_now ?? Date.now());
    const head = make('header', 'cl-head');
    const back = make('a', 'cl-back', '‹ Tournament');
    const name = make('h1', 'cl-name');
    const stage = make('p', 'cl-stage');
    const count = make('p', 'cl-count');
    const grid = make('main', 'cl-grid');
    const empty = make('p', 'cl-empty');

    /** code => { node, squares, moves, plates: { white, black }, game } */
    const cards = new Map();

    back.href = config.back;
    mount.classList.add('cl');
    head.append(back, make('div', 'cl-titles'), count);
    head.children[1].append(name, stage);
    mount.append(head, grid, empty);

    function plate() {
        const node = make('div', 'cl-plate');
        const icon = make('img', 'cl-icon');
        const who = make('span', 'cl-who');
        const time = make('span', 'cl-time');

        icon.alt = '';
        node.append(icon, who, time);

        return { node, icon, who, time };
    }

    function card(game) {
        const node = make('a', 'cl-card');
        const label = make('p', 'cl-label');
        const board = make('div', 'cl-board');
        const squares = [];
        const plates = { black: plate(), white: plate() };

        for (let square = 0; square < 64; square++) {
            const cell = make('span', (Math.floor(square / 8) + square) % 2 === 0 ? 'cl-sq cl-sq--light' : 'cl-sq cl-sq--dark');

            squares.push(cell);
            board.append(cell);
        }

        node.href = game.url;
        node.append(label, plates.black.node, board, plates.white.node);
        grid.append(node);

        return { node, label, squares, plates, moves: -1, game };
    }

    function draw(one, game) {
        one.game = game;
        one.label.textContent = game.label;

        for (const side of ['white', 'black']) {
            const who = game[side];
            const at = one.plates[side];

            at.who.textContent = who?.name ?? '';
            at.icon.hidden = !who?.icon;

            if (who?.icon && at.icon.getAttribute('src') !== who.icon) {
                at.icon.src = who.icon;
            }
        }

        if (one.moves === game.moves.length) {
            return;
        }

        let position = startPosition();

        for (const move of game.moves) {
            position = play(position, move);
        }

        const last = game.moves.length ? game.moves[game.moves.length - 1] : null;

        one.squares.forEach((cell, square) => {
            const piece = position.board[square];

            cell.textContent = piece === 0 ? '' : GLYPHS[piece & 7];
            cell.classList.toggle('cl-sq--black', piece !== 0 && sideOf(piece) === BLACK);
            cell.classList.toggle('cl-sq--last', last !== null && (moveFrom(last) === square || moveTo(last) === square));
        });

        one.moves = game.moves.length;
    }

    function take(feed) {
        if (!feed || !Array.isArray(feed.games)) {
            return;
        }

        clock.sync(feed.server_now);
        name.textContent = feed.name ?? '';
        stage.textContent = feed.stage ?? '';

        const seen = new Set();

        for (const game of feed.games) {
            seen.add(game.code);

            if (!cards.has(game.code)) {
                cards.set(game.code, card(game));
            }

            draw(cards.get(game.code), game);
        }

        for (const [code, one] of cards) {
            if (!seen.has(code)) {
                one.node.remove();
                cards.delete(code);
            }
        }

        const boards = feed.games.length;

        count.textContent = boards === 0 ? '' : `${boards * 2} players · ${boards} ${boards === 1 ? 'board' : 'boards'} · click a board to put it on the big screen`;
        empty.hidden = boards !== 0;
        empty.textContent = feed.status === 'finished'
            ? 'This tournament is over.'
            : 'No game is being played right now. The next ones appear here as soon as their players are ready.';
        mount.dataset.boards = String(Math.min(boards, 16));
    }

    function tick() {
        for (const one of cards.values()) {
            const game = one.game;
            const running = game.moves.length % 2 === 0 ? 'white' : 'black';

            for (const side of ['white', 'black']) {
                let ms = game[`${side}_ms`];

                if (side === running && game.turn_started_ms !== null) {
                    ms -= Math.max(0, clock.now() - game.turn_started_ms);
                }

                one.plates[side].time.textContent = clockText(ms);
                one.plates[side].node.classList.toggle('cl-plate--running', side === running);
                one.plates[side].node.classList.toggle('cl-plate--low', side === running && ms < 20000);
            }
        }
    }

    async function ask() {
        try {
            const answer = await fetch(config.feed, { headers: { Accept: 'application/json' }, cache: 'no-store' });

            if (answer.ok) {
                take(await answer.json());
            }
        } catch {
            // The connection dropped. The next ask will try again.
        }
    }

    take(config.initial);
    tick();
    setInterval(tick, 250);
    setInterval(ask, ASK_MS);
}
