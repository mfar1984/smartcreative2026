/*
 | Smart Chess: checkmate the computer, and the fastest to do it wins.
 |
 | The player is White and moves first. The computer is Black, and it is this
 | page that works out its moves (core/engine.js). The server chooses the level,
 | the seed and how the game looks (App\Games\Chess); when a game is won it is
 | sent the time and every move, and plays the whole game again to see that it
 | was really won against the computer it chose.
 |
 | The page decides which of three things this is, by what it carries
 | (resources/views/layouts/game.blade.php):
 |
 |   no settings block     Test Drive. Nothing is sent anywhere.
 |   a settings block      a real run: ask for one, play it, send the time and
 |                         the recording.
 |   mode "replay"         a recorded game played back for staff.
 |
 | Test Drive reads its choices from the address:
 |   ?level=easy|medium|hard&board=…&light=…&dark=…&background=…&seed=<number>
 */
import './chess.css';
import { createApi, pendingRun, readConfig } from '../shared/api.js';
import { createClock } from '../shared/clock.js';
import { createSound } from './audio.js';
import { DEFAULT_LEVEL, LEVELS } from './core/engine.js';
import { MAX_MOVES, createGame } from './core/game.js';
import {
    BISHOP, CHECKMATE, KNIGHT, PLAYING, QUEEN, ROOK, WHITE,
    inCheck, isCapture, kingSquare, moveFrom, movePromotion, moveTo, notation, sideOf,
} from './core/rules.js';
import { createHud, formatLimit, formatResult } from './hud.js';
import { playReplay } from './replay.js';
import { createFlat } from './view/flat.js';
import { BACKGROUNDS, BOARDS, DARK_PIECES, LIGHT_PIECES, cleanLook, sameLook } from './view/look.js';
import { attachBoard } from './view/pointer.js';
import { createStage } from './view/stage.js';

const ROOT_ID = 'chess-root';
const VIEW_KEY = 'chess-view';

/** Sharper than this costs a phone its battery, for a difference nobody sees. */
const MAX_RATIO = 2;

/** How long a piece takes to cross to its square. */
const SLIDE_MS = 240;

/**
 | How long the computer waits before it moves, from the player's move landing.
 | Long enough to see what was just played. The server refuses a recording in
 | which it answered quicker than it can (LEAST_REPLY_MS, ChessTraceValidator).
 */
const REPLY_MS = 480;

const LEVEL_NAMES = { easy: 'Easy', medium: 'Medium', hard: 'Hard' };
const PROMOTIONS = [[QUEEN, 'Queen'], [ROOK, 'Rook'], [BISHOP, 'Bishop'], [KNIGHT, 'Knight']];

const ENDINGS = {
    stalemate: ['Stalemate', 'The computer has no move left and is not in check, so the game is drawn. A draw has no time.'],
    draw_fifty: ['Drawn', 'Fifty moves went by with nothing taken and no pawn moved. A draw has no time.'],
    draw_material: ['Drawn', 'Neither side has enough left to give checkmate. A draw has no time.'],
    draw_repetition: ['Drawn', 'The same position came up three times. A draw has no time.'],
};

const names = (choices) => Object.entries(choices).map(([key, value]) => [key, typeof value === 'string' ? value : value.name]);

function storedView() {
    try {
        return localStorage.getItem(VIEW_KEY) === 'flat';
    } catch {
        return false;
    }
}

const root = document.getElementById(ROOT_ID);

if (root) {
    boot(root);
}

function boot(mount) {
    const config = readConfig();
    const isReplay = config !== null && config.mode === 'replay';
    const online = config !== null && !isReplay;

    const hud = createHud(mount);
    const sound = createSound();
    const clock = createClock(config?.server_now ?? null);
    const api = online ? createApi(config, clock) : null;

    let look = cleanLook(config?.game ?? {});
    const stage = createStage(hud.solid, look);
    const flat = createFlat(hud.flat);

    // Where there is no 3D there is only the flat board.
    let isFlat = stage === null || storedView();
    let board = isFlat ? flat : stage;

    let game = null;
    let phase = 'idle';
    let run = null;
    let attempts = online ? { ...config.attempts } : null;
    let selected = -1;
    let lastMove = null;
    let said = [];
    let replyTimer = null;

    const elapsed = () => (run && run.start !== null ? performance.now() - run.start : 0);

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

    function dress(next) {
        const changed = !sameLook(look, next);

        for (const name of Object.keys(BACKGROUNDS)) {
            mount.classList.toggle(`cz--${name}`, name === next.background);
        }

        look = next;

        if (changed && stage) {
            stage.setLook(look);
        }

        flat.setLook(look, stage ? stage.portraits(160) : null);
    }

    /** The marks on the squares: what is picked up, where it can go, the last move, and check. */
    function marks() {
        const position = game.position();
        const targets = new Map();

        if (selected >= 0) {
            for (const move of game.legal()) {
                if (moveFrom(move) === selected) {
                    targets.set(moveTo(move), { square: moveTo(move), capture: isCapture(position, move) });
                }
            }
        }

        return {
            selected,
            targets: [...targets.values()],
            last: lastMove === null ? null : [moveFrom(lastMove), moveTo(lastMove)],
            check: inCheck(position) ? kingSquare(position.board, position.turn) : -1,
        };
    }

    function refresh() {
        stage?.mark(marks());
        flat.mark(marks());
    }

    /** Put the position on both boards as it stands, with nothing moving. */
    function show() {
        stage?.set(game.position());
        flat.set(game.position());
        refresh();
        hud.setMoves(said);
    }

    function fresh(payload) {
        clearTimeout(replyTimer);
        dress(cleanLook(payload));
        game = createGame({ level: Object.hasOwn(LEVELS, payload.level) ? payload.level : DEFAULT_LEVEL, seed: Number(payload.seed) || 0 });
        selected = -1;
        lastMove = null;
        said = [];
        hud.setClock(0);
        hud.setLimit(payload.limit_ms ?? 0);
        hud.setTurn('');
        show();
    }

    function frame(now) {
        if (phase === 'play' || phase === 'reply') {
            const time = elapsed();

            hud.setClock(Math.min(time, run.limit || Infinity));

            if (run.limit && time >= run.limit) {
                over('Out of time', 'The time for this game ran out before the computer was mated.');
            }
        }

        board.frame(now);
        requestAnimationFrame(frame);
    }

    /* -----------------------------------------------------------------------
     | Playing
     ----------------------------------------------------------------------- */

    function turnLine() {
        if (phase === 'reply') {
            hud.setTurn('Computer…');
        } else if (phase === 'play') {
            hud.setTurn(inCheck(game.position()) ? 'Check! Your move' : 'Your move', inCheck(game.position()));
        } else {
            hud.setTurn('');
        }
    }

    /** Make a move on the board, with its sound, and call back when the piece has arrived. */
    function carry(move, before, then) {
        const text = notation(before, move);

        said.push(text);
        lastMove = move;
        selected = -1;
        hud.setMoves(said);

        if (text.endsWith('+') || text.endsWith('#')) {
            sound.check();
        } else if (isCapture(before, move)) {
            sound.capture();
        } else {
            sound.move();
        }

        const after = game.position();
        const idle = isFlat ? stage : flat;

        idle?.set(after);
        board.slide(move, after, SLIDE_MS, () => {
            refresh();
            then();
        });
        refresh();
    }

    function playerMove(move) {
        const before = game.position();
        const at = Math.round(elapsed());

        if (phase !== 'play' || !game.move(move, at)) {
            return;
        }

        phase = 'reply';
        turnLine();

        carry(move, before, () => {
            if (phase !== 'reply') {
                return;
            }

            const status = game.status();

            if (status === CHECKMATE) {
                won(at);
            } else if (status !== PLAYING) {
                over(...ENDINGS[status]);
            } else {
                // Worked out now, shown a moment later: long enough to see
                // what was just played.
                const reply = game.think();

                replyTimer = setTimeout(() => computerMove(reply, at), REPLY_MS);
            }
        });
    }

    function computerMove(move, since) {
        if (phase !== 'reply' || move === null) {
            return;
        }

        const before = game.position();

        game.reply(move, Math.max(Math.round(elapsed()), since + REPLY_MS));

        carry(move, before, () => {
            if (phase !== 'reply') {
                return;
            }

            const status = game.status();

            if (status === CHECKMATE) {
                over('Checkmate', 'The computer has mated you. A lost game has no time.');
            } else if (status !== PLAYING) {
                over(...ENDINGS[status]);
            } else if (game.ply() >= MAX_MOVES - 1) {
                over('The game went on too long', 'Two hundred moves is as long as a game here may be.');
            } else {
                phase = 'play';
                turnLine();
            }
        });
    }

    /** A tap on the board: pick a piece up, or put the one picked up where it was tapped. */
    function tapped(hit) {
        if (phase !== 'play' || !game.playersTurn() || board.busy()) {
            return;
        }

        const position = game.position();
        const legal = game.legal();
        const mine = (square) => square >= 0 && position.board[square] !== 0 && sideOf(position.board[square]) === WHITE;
        const movesTo = (to) => (to < 0 ? [] : legal.filter((move) => moveFrom(move) === selected && moveTo(move) === to));

        if (selected >= 0) {
            // A piece of the computer's that was touched and can be taken is
            // what was meant. Otherwise it is the square of the board under the
            // finger, unless the finger was on another piece of the player's
            // own, which is then being picked up instead.
            let moves = movesTo(hit.piece);

            if (moves.length === 0 && !(mine(hit.piece) && hit.piece !== selected)) {
                moves = movesTo(hit.square);
            }

            if (moves.length === 1) {
                playerMove(moves[0]);

                return;
            }

            if (moves.length > 1) {
                hud.choose(PROMOTIONS, (piece) => {
                    const move = moves.find((one) => movePromotion(one) === piece);

                    if (move !== undefined) {
                        playerMove(move);
                    } else {
                        selected = -1;
                        refresh();
                    }
                });

                return;
            }
        }

        // The piece itself first: it is what the finger landed on.
        const own = [hit.piece, hit.square].find(mine);

        selected = own !== undefined && own !== selected ? own : -1;
        refresh();
    }

    function setView(next) {
        isFlat = stage === null || next;
        board = isFlat ? flat : stage;
        hud.setView(isFlat, stage === null);

        if (game) {
            show();
        }
    }

    /* -----------------------------------------------------------------------
     | The start and the end of a game
     ----------------------------------------------------------------------- */

    function countdown() {
        phase = 'countdown';
        hud.hidePanel();
        hud.showQuit(true);

        let left = 3;

        const tick = () => {
            if (phase !== 'countdown') {
                hud.number(null);

                return;
            }

            if (left === 0) {
                hud.number(null);
                sound.beep(true);
                run.start = performance.now();
                phase = 'play';
                turnLine();

                return;
            }

            hud.number(String(left));
            sound.beep(false);
            left--;
            setTimeout(tick, 700);
        };

        tick();
    }

    function stop() {
        clearTimeout(replyTimer);
        phase = 'over';
        selected = -1;
        hud.number(null);
        hud.showQuit(false);
        hud.setTurn('');
        refresh();
    }

    function won(result) {
        stop();
        hud.setFinal(result);
        sound.win();

        if (online) {
            send(result);

            return;
        }

        hud.panel({
            eyebrow: 'Test Drive · nothing is recorded',
            title: 'Checkmate',
            big: formatResult(result),
            lines: [`The computer was mated in ${Math.ceil(game.ply() / 2)} moves.`],
            primary: { text: 'Play again', onClick: offlineMenu },
            second: { text: 'Look at the board', onClick: () => hud.hidePanel() },
        });
    }

    /** A game that ended with no result: lost, drawn, given up or out of time. */
    function over(title, line) {
        stop();
        sound.lose();

        if (online) {
            closeRun(title, line);

            return;
        }

        hud.panel({
            eyebrow: 'Test Drive · nothing is recorded',
            title,
            lines: [line],
            primary: { text: 'Play again', onClick: offlineMenu },
            second: { text: 'Look at the board', onClick: () => hud.hidePanel() },
        });
    }

    /* -----------------------------------------------------------------------
     | Test Drive
     ----------------------------------------------------------------------- */

    const query = new URLSearchParams(window.location.search);
    const offline = {
        ...cleanLook(Object.fromEntries(query)),
        level: Object.hasOwn(LEVELS, query.get('level')) ? query.get('level') : DEFAULT_LEVEL,
        seed: /^\d{1,9}$/.test(query.get('seed') ?? '') ? Number(query.get('seed')) : null,
    };

    const offlinePayload = () => ({
        ...offline,
        // A different computer each time, unless the address names one.
        seed: offline.seed ?? Math.floor(Math.random() * 2147483646) + 1,
        limit_ms: 10 * 60000,
    });

    function offlineMenu() {
        phase = 'idle';
        hud.showQuit(false);
        fresh(offlinePayload());

        const choice = (label, key, options) => ({
            label,
            value: offline[key],
            options,
            onChange(value) {
                offline[key] = value;
                offlineMenu();
            },
        });

        hud.panel({
            eyebrow: 'Test Drive · nothing is recorded',
            title: 'Checkmate the computer',
            lines: ['You are White and move first. The clock stops when the computer is mated.'],
            choices: [
                choice('Computer', 'level', names(LEVEL_NAMES)),
                choice('Board', 'board', names(BOARDS)),
                choice('Your pieces', 'light', names(LIGHT_PIECES)),
                choice("Computer's pieces", 'dark', names(DARK_PIECES)),
                choice('Background', 'background', names(BACKGROUNDS)),
            ],
            primary: { text: 'Start', onClick: startOffline },
        });
    }

    function startOffline() {
        sound.unlock();

        const payload = offlinePayload();

        fresh(payload);
        run = { start: null, limit: payload.limit_ms, token: null };
        countdown();
    }

    /* -----------------------------------------------------------------------
     | A real run
     ----------------------------------------------------------------------- */

    const leave = () => ({ text: 'Back to the challenge', href: config.urls.exit });
    const runsLeft = () => ['Runs left', `${attempts.left} of ${attempts.allowed}`];

    function onlineMenu() {
        phase = 'idle';

        if (config.refusal) {
            hud.panel({
                eyebrow: config.challenge,
                title: 'No run can be started just now',
                lines: [config.refusal.message],
                leave: leave(),
            });

            return;
        }

        const round = config.round;
        const facts = [['Computer', LEVEL_NAMES[config.game.level] ?? config.game.level]];

        if (attempts) {
            facts.push(runsLeft());
        }

        if (config.best) {
            facts.push(['Your best', config.best.result_text]);
        }

        facts.push(['Time limit', formatLimit(config.game.limit_ms)]);

        hud.panel({
            eyebrow: round ? `${config.challenge} · Round ${round.number} of ${round.of}` : config.challenge,
            title: 'Checkmate the computer',
            lines: [
                'You are White and move first. The clock stops when the computer is mated. A game that is lost or drawn has no time.',
                'Pressing Start uses one run, whatever happens after.',
            ],
            facts,
            primary: attempts && attempts.left > 0 ? { text: 'Start', onClick: startOnline } : null,
            leave: leave(),
        });
    }

    async function startOnline() {
        sound.unlock();
        hud.panel({ title: 'Getting your run…' });

        const answer = await api.start();
        const data = answer.data;

        if (answer.ok && data.started) {
            attempts = { allowed: data.attempt.allowed, left: data.attempt.left };
            run = { start: null, limit: data.game.limit_ms, token: data.token };
            pendingRun.remember({ token: data.token });
            fresh(data.game);
            countdown();

            return;
        }

        if (data.refusal) {
            hud.panel({
                eyebrow: config.challenge,
                title: 'No run can be started just now',
                lines: [data.refusal.message],
                leave: leave(),
            });

            return;
        }

        if (answer.status === 419 || answer.status === 401) {
            hud.panel({
                title: 'You have been signed out',
                lines: ['Go back to the challenge and sign in again. No run was used.'],
                leave: leave(),
            });

            return;
        }

        hud.panel({
            title: answer.status === 429 ? 'Too many tries at once' : 'The server could not be reached',
            lines: [
                answer.status === 429
                    ? 'Wait a few seconds and try again. No run was used.'
                    : 'Check the connection and try again. No run was used.',
            ],
            primary: { text: 'Try again', onClick: onlineMenu },
            leave: leave(),
        });
    }

    async function send(result) {
        const body = { result, trace: game.record() };
        const token = run.token;

        hud.panel({ title: 'Sending your time…', big: formatResult(result) });

        const answer = await api.finish(token, body);
        const data = answer.data;

        if (answer.status === 0 || answer.status >= 500 || answer.status === 429) {
            hud.panel({
                title: 'Your time has not been sent yet',
                big: formatResult(result),
                lines: ['The connection dropped at the end. Stay on this page and send it again.'],
                primary: { text: 'Send again', onClick: () => send(result) },
            });

            return;
        }

        pendingRun.forget();
        run.token = null;

        if (Number.isInteger(data.attempts_left)) {
            attempts.left = data.attempts_left;
        }

        const again = attempts.left > 0 && data.entries_open ? { text: 'Play again', onClick: () => window.location.reload() } : null;

        if (!answer.ok || !data.recorded) {
            hud.panel({
                title: 'This run could not be recorded',
                lines: [data.message || 'The server did not accept this run.'],
                primary: again,
                leave: leave(),
            });

            return;
        }

        if (!data.counted || data.result === undefined || data.result === null) {
            hud.panel({
                title: 'This run does not count',
                lines: [data.message || 'This run could not be verified.'],
                facts: [runsLeft()],
                primary: again,
                leave: leave(),
            });

            return;
        }

        const facts = [];

        if (Number.isInteger(data.place)) {
            facts.push(['Place in this round', `#${data.place}`]);
        }

        if (data.best_text) {
            facts.push(['Your best', data.best_text]);
        }

        facts.push(runsLeft());

        hud.panel({
            eyebrow: data.is_best ? 'Your best this round' : 'Finished',
            title: 'Checkmate',
            big: data.result_text || formatResult(result),
            facts,
            primary: again,
            leave: leave(),
        });
    }

    /** A run that ended with no result. The server is told, so the player is not left waiting on it. */
    async function closeRun(title, line) {
        const token = run?.token;

        hud.panel({ title, lines: [line] });

        if (token) {
            run.token = null;
            pendingRun.forget();

            const answer = await api.abandon(token);

            if (Number.isInteger(answer.data.attempts_left)) {
                attempts.left = answer.data.attempts_left;
            }
        }

        hud.panel({
            title,
            lines: [line],
            facts: attempts ? [runsLeft()] : [],
            primary: attempts && attempts.left > 0 ? { text: 'Play again', onClick: () => window.location.reload() } : null,
            leave: leave(),
        });
    }

    async function bootOnline() {
        // A run this tab was in the middle of when the page was reloaded. It
        // cannot be picked up again, so it is ended properly instead of being
        // left to time out with the player waiting on it.
        const left = pendingRun.take();

        if (left) {
            const answer = await api.abandon(left.token);

            if (Number.isInteger(answer.data.attempts_left)) {
                attempts.left = answer.data.attempts_left;
            }
        }

        // A page closed in the middle of a game says so on the way out.
        window.addEventListener('pagehide', () => {
            if (run && run.token && (phase === 'play' || phase === 'reply' || phase === 'countdown')) {
                api.abandonOnExit(run.token);
                pendingRun.forget();
            }
        });

        fresh(config.game);
        onlineMenu();
    }

    /* -----------------------------------------------------------------------
     | Go
     ----------------------------------------------------------------------- */

    attachBoard(hud.solid, () => board, tapped);
    attachBoard(hud.flat, () => board, tapped);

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
    hud.onQuit(() => {
        if (phase === 'play' || phase === 'reply' || phase === 'countdown') {
            over('You gave up', 'The game was left before the computer was mated.');
        }
    });

    setView(isFlat);
    measure();
    window.addEventListener('resize', measure);
    new ResizeObserver(measure).observe(hud.stage);
    requestAnimationFrame(frame);

    if (isReplay) {
        phase = 'replay';
        fresh({ ...config.game, limit_ms: 0 });
        playReplay(hud, config, {
            show(position, last) {
                lastMove = last;
                stage?.set(position);
                flat.set(position);
                stage?.mark({ selected: -1, targets: [], last: null, check: -1 });
                flat.mark({ selected: -1, targets: [], last: null, check: -1 });
            },
            slide(move, after, ms, done) {
                const shown = {
                    selected: -1,
                    targets: [],
                    last: [moveFrom(move), moveTo(move)],
                    check: inCheck(after) ? kingSquare(after.board, after.turn) : -1,
                };

                (isFlat ? stage : flat)?.set(after);
                stage?.mark(shown);
                flat.mark(shown);
                board.slide(move, after, ms, done);
            },
            busy: () => board.busy(),
            said: (list) => hud.setMoves(list),
        });
    } else if (online) {
        bootOnline();
    } else {
        offlineMenu();
    }

    // For looking at the game from the browser's console while working on it.
    // Test Drive only: a real run hands nothing out.
    if (config === null) {
        window.__chess = {
            game: () => game,
            phase: () => phase,
            elapsed,
            tap: (square) => tapped({ piece: -1, square }),
            stage,
        };
    }
}
