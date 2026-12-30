/*
 | Chess between two players: an Open Play game, or a game of a tournament.
 |
 | THE SERVER IS THE BOARD. This page shows what the server says the game is,
 | sends the player's moves to it, and asks once a second how the game stands.
 | A move is shown at once, before the server has answered, so the board feels
 | quick; if the server refuses it, the board goes back to what the server has.
 |
 | The clocks are the server's too. It says what each side had left when the
 | present turn began and when that was; the running clock is counted from
 | there on the server's time (shared/clock.js), so both players see the same
 | seconds whatever their own devices think the time is.
 |
 | Somebody who is not one of the two players sees the same page and can only
 | watch. A tournament's game opened from its list of live games is that page
 | on a big screen: it also carries the tournament's name and its sponsors'
 | logos along the bottom (config.screen), over the tournament's own background
 | picture if it has one (config.background_url).
 */
import './chess.css';
import { readConfig } from '../shared/api.js';
import { createClock } from '../shared/clock.js';
import { createSound } from './audio.js';
import {
    BISHOP, BLACK, KNIGHT, QUEEN, ROOK, WHITE,
    inCheck, isCapture, kingSquare, legalMoves, moveFrom, movePromotion, moveTo, notation, play, sideOf, startPosition,
} from './core/rules.js';
import { createHud } from './hud.js';
import { createFlat } from './view/flat.js';
import { BACKGROUNDS, cleanLook } from './view/look.js';
import { attachBoard } from './view/pointer.js';
import { createStage } from './view/stage.js';

const ROOT_ID = 'chess-match-root';
const VIEW_KEY = 'chess-view';
const MAX_RATIO = 2;
const SLIDE_MS = 240;

/** How often the server is asked how the game stands. */
const ASK_MS = 1000;

const PROMOTIONS = [[QUEEN, 'Queen'], [ROOK, 'Rook'], [BISHOP, 'Bishop'], [KNIGHT, 'Knight']];

/** How a game ended, as a sentence. `{winner}` and `{loser}` are filled in. */
const ENDINGS = {
    checkmate: '{winner} checkmated {loser}.',
    resign: '{loser} resigned.',
    timeout: '{loser} ran out of time.',
    stalemate: 'Stalemate: the side to move has no move and is not in check.',
    draw_fifty: 'Fifty moves passed with no capture and no pawn move.',
    draw_material: 'Neither side has enough left to mate.',
    draw_repetition: 'The same position came up three times.',
    too_long: 'The game went on too long.',
    walkover: 'Staff gave the game to {winner}.',
};

/** What the end of a game says, unless the page was told otherwise (config.texts). */
const TEXTS = {
    eyebrow: 'Open Play',
    note: 'An Open Play game is a friendly game. It is not on any leaderboard.',
    leave: 'Back to Open Play',
};

const root = document.getElementById(ROOT_ID);
const config = readConfig();

if (root && config && config.mode === 'match') {
    boot(root, config);
}

function boot(mount, config) {
    const hud = createHud(mount);
    const sound = createSound();
    const clock = createClock(config.server_now);
    const look = cleanLook(config.game ?? {});
    const texts = { ...TEXTS, ...(config.texts ?? {}) };
    const stage = createStage(hud.solid, look);
    const flat = createFlat(hud.flat);

    // 'white', 'black', or null for somebody watching. Black sees the board from Black's side.
    const me = config.me === 'white' || config.me === 'black' ? config.me : null;
    const mySide = me === 'black' ? BLACK : WHITE;
    const fromBlack = me === 'black';

    let isFlat = stage === null || stored();
    let board = isFlat ? flat : stage;

    /** What the server last said. */
    let state = config.state;

    /** The moves on this board, which may be one ahead of the server while a move is on its way. */
    let moves = [];
    let position = startPosition();
    let said = [];
    let selected = -1;
    let sending = false;
    let announced = false;
    let asking = false;
    let askedAt = 0;
    let note = '';

    function stored() {
        try {
            return localStorage.getItem(VIEW_KEY) === 'flat';
        } catch {
            return false;
        }
    }

    /* -----------------------------------------------------------------------
     | Drawing
     ----------------------------------------------------------------------- */

    function measure() {
        const width = Math.max(1, hud.stage.clientWidth);
        const height = Math.max(1, hud.stage.clientHeight);
        const ratio = Math.min(window.devicePixelRatio || 1, MAX_RATIO);

        stage?.resize(width, height, ratio);
        flat.resize(width, height, ratio);
    }

    const playing = () => state.status === 'playing';
    const turnSide = () => (moves.length % 2 === 0 ? 'white' : 'black');
    const myTurn = () => me !== null && playing() && !sending && turnSide() === me && moves.length === state.moves.length;

    function marks() {
        const targets = new Map();

        if (selected >= 0) {
            for (const move of legalMoves(position)) {
                if (moveFrom(move) === selected) {
                    targets.set(moveTo(move), { square: moveTo(move), capture: isCapture(position, move) });
                }
            }
        }

        const last = moves.length ? moves[moves.length - 1] : null;

        return {
            selected,
            targets: [...targets.values()],
            last: last === null ? null : [moveFrom(last), moveTo(last)],
            check: inCheck(position) ? kingSquare(position.board, position.turn) : -1,
        };
    }

    function refresh() {
        stage?.mark(marks());
        flat.mark(marks());
    }

    /** Put a list of moves on both boards with nothing moving. */
    function lay(list) {
        position = startPosition();
        said = [];

        for (const move of list) {
            said.push(notation(position, move));
            position = play(position, move);
        }

        moves = [...list];
        selected = -1;
        stage?.set(position);
        flat.set(position);
        refresh();
        hud.setMoves(said);
    }

    /** One more move, slid across the board with its sound. */
    function carry(move) {
        const before = position;
        const text = notation(before, move);

        said.push(text);
        moves.push(move);
        position = play(before, move);
        selected = -1;
        hud.setMoves(said);

        if (text.endsWith('+') || text.endsWith('#')) {
            sound.check();
        } else if (isCapture(before, move)) {
            sound.capture();
        } else {
            sound.move();
        }

        (isFlat ? stage : flat)?.set(position);
        board.slide(move, position, SLIDE_MS, refresh);
        refresh();
    }

    function turnLine() {
        if (note) {
            hud.setTurn(note, true);
        } else if (!playing()) {
            hud.setTurn('');
        } else if (me === null) {
            hud.setTurn(turnSide() === 'white' ? 'White to move' : 'Black to move');
        } else if (turnSide() === me) {
            hud.setTurn(inCheck(position) ? 'Check! Your move' : 'Your move', inCheck(position));
        } else {
            hud.setTurn('Their move…');
        }
    }

    /** What a side has left right now, counted on the server's clock. */
    function left(side) {
        let ms = state[`${side}_ms`];

        if (playing() && state.turn_started_ms !== null && side === (state.moves.length % 2 === 0 ? 'white' : 'black')) {
            ms -= Math.max(0, clock.now() - state.turn_started_ms);
        }

        return ms;
    }

    function clocks() {
        const below = fromBlack ? 'black' : 'white';
        const above = fromBlack ? 'white' : 'black';
        const running = playing() ? (state.moves.length % 2 === 0 ? 'white' : 'black') : null;

        hud.setPlayerClock('top', left(above), running === above);
        hud.setPlayerClock('bottom', left(below), running === below);

        // A clock at nothing is the server's to call: ask, and it ends the game.
        if (running !== null && left(running) <= 0) {
            ask();
        }
    }

    function frame(now) {
        clocks();
        board.frame(now);
        requestAnimationFrame(frame);
    }

    /* -----------------------------------------------------------------------
     | What the server says
     ----------------------------------------------------------------------- */

    /** Take a state from the server and bring the board to it. */
    function take(next) {
        if (!next || typeof next.version !== 'number' || next.version < state.version) {
            return;
        }

        clock.sync(next.server_now);
        state = next;

        const theirs = next.moves;
        const same = (count) => moves.slice(0, count).every((move, i) => move === theirs[i]);

        if (theirs.length === moves.length + 1 && same(moves.length)) {
            // One move further than this board: the opponent's, slid across.
            carry(theirs[theirs.length - 1]);
        } else if (!(theirs.length === moves.length && same(moves.length)) && !(sending && moves.length === theirs.length + 1 && same(theirs.length))) {
            // Anything else that differs: show what the server has.
            lay(theirs);
        }

        hud.setPlayers(fromBlack ? next.white : next.black, fromBlack ? next.black : next.white);
        hud.showQuit(me !== null && playing());
        turnLine();

        if (next.status === 'finished' && !announced) {
            announced = true;
            ended();
        }
    }

    async function ask() {
        // Never more than twice a second, whatever calls for it.
        if (asking || performance.now() - askedAt < 500) {
            return;
        }

        asking = true;
        askedAt = performance.now();

        try {
            const answer = await fetch(config.urls.state, { headers: { Accept: 'application/json' }, cache: 'no-store' });

            if (answer.ok) {
                take(await answer.json());
            }
        } catch {
            // The connection dropped. The next ask will try again.
        }

        asking = false;
    }

    async function post(url, body) {
        try {
            const answer = await fetch(url, {
                method: 'POST',
                headers: { Accept: 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': config.csrf },
                credentials: 'same-origin',
                body: JSON.stringify(body),
            });

            return { status: answer.status, data: await answer.json().catch(() => ({})) };
        } catch {
            return { status: 0, data: {} };
        }
    }

    /* -----------------------------------------------------------------------
     | Playing
     ----------------------------------------------------------------------- */

    async function send(move) {
        note = '';
        sending = true;
        carry(move);
        turnLine();

        const answer = await post(config.urls.move, { move });

        sending = false;

        if (answer.data.state) {
            // Made or refused, the server's answer is the board.
            if (answer.status !== 200) {
                note = answer.data.message || 'That move was not accepted.';
                lay(answer.data.state.moves);
            }

            take(answer.data.state);
        } else {
            // Nothing came back. The move may or may not have arrived: ask.
            note = answer.status === 419 || answer.status === 401
                ? 'You have been signed out. Reload the page.'
                : 'The connection dropped. Checking the game…';
            lay(state.moves);
            turnLine();
            ask();
        }

        if (note) {
            setTimeout(() => {
                note = '';
                turnLine();
            }, 4000);
        }
    }

    function tapped(hit) {
        sound.unlock();

        if (!myTurn() || board.busy()) {
            return;
        }

        const legal = legalMoves(position);
        const mine = (square) => square >= 0 && position.board[square] !== 0 && sideOf(position.board[square]) === mySide;
        const movesTo = (to) => (to < 0 ? [] : legal.filter((move) => moveFrom(move) === selected && moveTo(move) === to));

        if (selected >= 0) {
            let found = movesTo(hit.piece);

            if (found.length === 0 && !(mine(hit.piece) && hit.piece !== selected)) {
                found = movesTo(hit.square);
            }

            if (found.length === 1) {
                send(found[0]);

                return;
            }

            if (found.length > 1) {
                hud.choose(PROMOTIONS, (piece) => {
                    const move = found.find((one) => movePromotion(one) === piece);

                    if (move !== undefined && myTurn()) {
                        send(move);
                    } else {
                        selected = -1;
                        refresh();
                    }
                });

                return;
            }
        }

        const own = [hit.piece, hit.square].find(mine);

        selected = own !== undefined && own !== selected ? own : -1;
        refresh();
    }

    /* -----------------------------------------------------------------------
     | The end
     ----------------------------------------------------------------------- */

    function ended() {
        const name = (side) => state[side]?.name ?? (side === 'white' ? 'White' : 'Black');
        const loser = state.result === 'white' ? 'black' : 'white';
        const drawn = state.result === 'draw';
        const line = (ENDINGS[state.ending] ?? '').replace('{winner}', name(state.result)).replace('{loser}', name(loser));

        let title = drawn ? 'A draw' : `${name(state.result)} won`;

        if (me !== null && !drawn) {
            title = state.result === me ? 'You won' : 'You lost';
        }

        selected = -1;
        refresh();
        hud.showQuit(false);
        hud.setTurn('');

        if (me !== null && state.result === me) {
            sound.win();
        } else if (me !== null && !drawn) {
            sound.lose();
        }

        hud.panel({
            eyebrow: `${texts.eyebrow} · ${state.time}`,
            title,
            lines: [line, texts.note].filter(Boolean),
            second: { text: 'Look at the board', onClick: () => hud.hidePanel() },
            leave: { text: texts.leave, href: config.urls.exit },
        });
    }

    function resign() {
        if (me === null || !playing()) {
            return;
        }

        hud.panel({
            title: 'Resign this game?',
            lines: ['Your opponent wins and the game is over.'],
            primary: {
                text: 'Resign',
                async onClick() {
                    hud.hidePanel();

                    const answer = await post(config.urls.resign, {});

                    if (answer.data.state) {
                        take(answer.data.state);
                    } else {
                        ask();
                    }
                },
            },
            second: { text: 'Keep playing', onClick: () => hud.hidePanel() },
        });
    }

    /* -----------------------------------------------------------------------
     | Go
     ----------------------------------------------------------------------- */

    for (const name of Object.keys(BACKGROUNDS)) {
        mount.classList.toggle(`cz--${name}`, name === look.background);
    }

    // The organiser's own picture, darkened so the board and the names stay clear.
    if (typeof config.background_url === 'string' && config.background_url !== '') {
        mount.classList.add('cz--picture');
        mount.style.backgroundImage = `linear-gradient(rgba(5, 8, 16, 0.55), rgba(5, 8, 16, 0.72)), url("${encodeURI(config.background_url)}")`;
    }

    if (config.screen) {
        mount.append(screenBand(config.screen, config.urls.exit, texts.leave));
        mount.classList.add('cz--screen');
    }

    stage?.face(fromBlack);
    flat.face(fromBlack);
    flat.setLook(look, stage ? stage.portraits(160) : null);

    attachBoard(hud.solid, () => board, tapped);
    attachBoard(hud.flat, () => board, tapped);

    const setView = (next) => {
        isFlat = stage === null || next;
        board = isFlat ? flat : stage;
        hud.setView(isFlat, stage === null);
        stage?.set(position);
        flat.set(position);
        refresh();
    };

    hud.setSound(sound.isMuted());
    hud.onSound(() => hud.setSound(sound.toggle()));
    hud.onView(() => {
        setView(!isFlat);

        try {
            localStorage.setItem(VIEW_KEY, isFlat ? 'flat' : 'solid');
        } catch {
            // Storage is switched off. The choice lasts for this page.
        }
    });
    hud.onQuit(resign);

    lay(state.moves);
    setView(isFlat);
    take(state);
    measure();
    window.addEventListener('resize', measure);
    new ResizeObserver(measure).observe(hud.stage);
    requestAnimationFrame(frame);

    // Asked again every second while the game is on. A page nobody is looking
    // at still asks: the opponent's move should be there when they look back.
    setInterval(() => {
        if (playing()) {
            ask();
        }
    }, ASK_MS);
}

/**
 | The band along the bottom of the big screen: the way back to the list of live
 | games, what is being played, and the sponsors' logos.
 |
 | @param screen  { title, sponsors: [{ name, url }] }
 */
function screenBand(screen, exit, leave) {
    const band = document.createElement('div');
    const back = document.createElement('a');
    const title = document.createElement('p');

    band.className = 'cz-band';
    back.className = 'cz-band-back';
    back.href = exit;
    back.textContent = `‹ ${leave}`;
    title.className = 'cz-band-title';
    title.textContent = screen.title ?? '';
    band.append(back, title);

    const sponsors = Array.isArray(screen.sponsors) ? screen.sponsors.filter((one) => one && typeof one.url === 'string') : [];

    if (sponsors.length > 0) {
        const row = document.createElement('div');
        const label = document.createElement('span');

        row.className = 'cz-band-sponsors';
        label.className = 'cz-band-label';
        label.textContent = 'Sponsored by';
        row.append(label);

        for (const one of sponsors) {
            const logo = document.createElement('img');

            logo.className = 'cz-band-logo';
            logo.src = one.url;
            logo.alt = one.name ?? '';
            row.append(logo);
        }

        band.append(row);
    }

    return band;
}
