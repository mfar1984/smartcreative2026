/*
 | The puzzle game.
 |
 | A picture, cut into interlocking pieces, put back together against the clock.
 | The server chooses the picture, the grid and the seed (App\Games\Puzzle); this
 | cuts, draws, listens to fingers and writes down what they did.
 |
 | The page decides which of three things this is, by what it carries
 | (resources/views/layouts/game.blade.php):
 |
 |   no settings block     Test Drive. A picture drawn by code, or one named in
 |                         the address. Nothing is sent anywhere.
 |   a settings block      a real run: ask for one, play it, send the time and
 |                         the recording.
 |   mode "replay"         a recorded run played back for staff.
 |
 | Test Drive reads its choices from the address:
 |   ?pieces=40&guide=faint|outline|none&picture=<file>&seed=<number>
 */
import './puzzle.css';
import { createApi, pendingRun, readConfig } from '../shared/api.js';
import { createClock } from '../shared/clock.js';
import { createSound } from './audio.js';
import { createBoard } from './core/board.js';
import { createCut } from './core/cut.js';
import { createGrid, gridFor } from './core/grid.js';
import { trayOrder } from './core/shuffle.js';
import { createHud, formatLimit, formatResult } from './hud.js';
import { playReplay } from './replay.js';
import { attachInput } from './view/input.js';
import { computeLayout } from './view/layout.js';
import { buildGuide, buildLockedLayer, buildPieces } from './view/pieces.js';
import { drawFrame, FLASH_MS } from './view/render.js';
import { loadPicture, samplePicture } from './view/sample.js';

const ROOT_ID = 'puzzle-root';

/** Sharper than this costs memory a phone does not have, for a difference nobody sees. */
const MAX_RATIO = 2;

/** Below this many CSS pixels a piece is smaller than a fingertip. */
const COMFORTABLE_CELL = 44;

const COUNTS = [12, 20, 30, 40, 48, 60, 80, 100];
const GUIDES = [
    ['outline', 'Outline only'],
    ['none', 'Nothing'],
    ['faint', 'Faint picture (easier)'],
];

/** A file in the puzzle picture folder, as PictureStore names them. Nothing else is taken from an address. */
const PICTURE_NAME = /^[a-f0-9]{16,64}\.(webp|jpg)$/;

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

    const game = {
        canvas: hud.canvas,
        ctx: hud.canvas.getContext('2d'),
        ratio: 1,
        view: { w: 0, h: 0 },
        layout: null,
        picture: null,
        payload: null,
        grid: null,
        cut: null,
        board: null,
        pieces: null,
        guide: null,
        locked: null,
        phase: 'idle',
        drag: null,
        scroll: 0,
        flashes: [],
        flying: [],
    };

    let dirty = true;
    let run = null;
    let attempts = online ? { ...config.attempts } : null;

    const requestDraw = () => {
        dirty = true;
    };

    const elapsed = () => (run && run.start !== null ? performance.now() - run.start : 0);

    /* -----------------------------------------------------------------------
     | Building what is drawn
     ----------------------------------------------------------------------- */

    function measure() {
        game.view.w = mount.clientWidth;
        game.view.h = mount.clientHeight;
        game.ratio = Math.min(window.devicePixelRatio || 1, MAX_RATIO);
        game.canvas.width = Math.max(1, Math.round(game.view.w * game.ratio));
        game.canvas.height = Math.max(1, Math.round(game.view.h * game.ratio));
    }

    /** Everything that depends on the size of the screen. Nothing about the run is lost. */
    function rebuild() {
        if (!game.grid || !game.picture) {
            return;
        }

        game.layout = computeLayout(game.view.w, game.view.h, game.grid, hud.barHeight());
        game.pieces = buildPieces(game.picture, game.grid, game.cut, game.layout, game.ratio);
        game.guide = buildGuide(game.picture, game.grid, game.cut, game.layout, game.ratio, game.payload.guide);
        game.locked = buildLockedLayer(game.layout, game.ratio);

        for (const piece of game.board.pieces) {
            if (piece.where === 'locked') {
                game.locked.add(game.pieces, piece.id, piece.x, piece.y);
            }
        }

        game.scroll = Math.min(game.scroll, game.layout.maxScroll(game.board.tray.length));
        requestDraw();
    }

    /** A new, untouched puzzle from what the server (or Test Drive) said to play. */
    function prepare(payload, picture) {
        game.payload = payload;
        game.picture = picture;
        game.grid = createGrid({
            cols: payload.cols,
            rows: payload.rows,
            width: payload.width || picture.width,
            height: payload.height || picture.height,
        });
        game.cut = createCut(payload.cols, payload.rows, payload.seed >>> 0);
        game.board = createBoard(game.grid, trayOrder(game.grid.count, payload.seed >>> 0));
        game.scroll = 0;
        game.drag = null;
        game.flashes = [];
        game.flying = [];

        hud.setCount(0, game.grid.count);
        hud.setLimit(payload.limit_ms || 0);
        hud.setFinal(0);
        rebuild();
    }

    function showLocked(id) {
        const piece = game.board.pieces[id];

        game.locked.add(game.pieces, id, piece.x, piece.y);
        game.flashes.push({ id, until: performance.now() + FLASH_MS });
        hud.setCount(game.board.lockedCount, game.grid.count);
        requestDraw();
    }

    function smallPieces() {
        return game.layout !== null && Math.min(game.layout.cell.w, game.layout.cell.h) < COMFORTABLE_CELL;
    }

    /* -----------------------------------------------------------------------
     | The frame loop
     ----------------------------------------------------------------------- */

    function frame() {
        if (game.phase === 'play' && run) {
            const now = elapsed();

            hud.setClock(now);

            if (run.limit > 0 && now >= run.limit) {
                outOfTime();
            }
        }

        if (dirty) {
            dirty = drawFrame(game, performance.now());
        }

        requestAnimationFrame(frame);
    }

    /* -----------------------------------------------------------------------
     | Input
     ----------------------------------------------------------------------- */

    const input = attachInput(game, {
        now: elapsed,
        changed: requestDraw,
        lifted() {
            sound.pick();
        },
        dropped(result) {
            if (!result) {
                return;
            }

            if (!result.locked) {
                sound.miss();

                return;
            }

            sound.lock();
            showLocked(result.id);

            if (game.board.isDone()) {
                solved();
            }
        },
    });

    let resizing = null;

    function resized() {
        clearTimeout(resizing);
        resizing = setTimeout(() => {
            input.reset();
            measure();
            rebuild();
        }, 120);
    }

    window.addEventListener('resize', resized);
    window.addEventListener('orientationchange', resized);

    function toggleSound() {
        sound.unlock();
        hud.setSound(sound.toggle());
    }

    hud.setSound(sound.isMuted());
    hud.onSound(toggleSound);

    window.addEventListener('keydown', (event) => {
        if (event.key === 'm' || event.key === 'M') {
            toggleSound();
        }
    });

    /* -----------------------------------------------------------------------
     | A run
     ----------------------------------------------------------------------- */

    /** Show the whole picture for three seconds, then let the pieces go. */
    function countdown() {
        game.phase = 'preview';
        hud.hidePanel();
        hud.showQuit(false);
        requestDraw();

        let left = 3;

        const tick = () => {
            if (game.phase !== 'preview') {
                return;
            }

            if (left === 0) {
                hud.number(null);
                sound.beep(true);
                game.phase = 'play';
                run.start = performance.now();
                hud.showQuit(true);
                requestDraw();

                return;
            }

            hud.number(String(left));
            sound.beep(false);
            left--;
            setTimeout(tick, 1000);
        };

        tick();
    }

    function endRun() {
        game.phase = 'done';
        input.reset();
        hud.showQuit(false);
        hud.number(null);
        requestDraw();
    }

    function solved() {
        const moves = game.board.trace.toJSON().moves;
        const result = Math.max(1, moves[moves.length - 1][2]);

        endRun();
        hud.setFinal(result);
        sound.finish();

        if (online) {
            send(result);
        } else {
            hud.panel({
                eyebrow: 'Test Drive · nothing is recorded',
                title: 'Solved',
                big: formatResult(result),
                primary: { text: 'Again', onClick: startOffline },
                second: { text: 'Change the puzzle', onClick: offlineMenu },
            });
        }
    }

    function outOfTime() {
        endRun();

        if (!online) {
            hud.panel({
                eyebrow: 'Test Drive · nothing is recorded',
                title: 'Out of time',
                lines: ['The time limit for this puzzle has passed.'],
                primary: { text: 'Again', onClick: startOffline },
                second: { text: 'Change the puzzle', onClick: offlineMenu },
            });

            return;
        }

        closeRun('Out of time', 'The time limit for this run has passed, so there is no time to record. The attempt has been used.');
    }

    hud.onQuit(() => {
        if (game.phase !== 'play') {
            return;
        }

        hud.panel({
            title: 'Give up this run?',
            lines: [online ? 'The attempt has been used and will not come back.' : 'The clock is still running.'],
            primary: { text: 'Keep going', onClick: hud.hidePanel },
            second: {
                text: 'Give up',
                onClick() {
                    if (game.phase !== 'play') {
                        return;
                    }

                    endRun();

                    if (online) {
                        closeRun('Run given up', 'This run was given up, so there is no time to record.');
                    } else {
                        offlineMenu();
                    }
                },
            },
        });
    });

    /* -----------------------------------------------------------------------
     | Test Drive
     ----------------------------------------------------------------------- */

    const query = new URLSearchParams(window.location.search);
    const offline = {
        pieces: COUNTS.includes(Number(query.get('pieces'))) ? Number(query.get('pieces')) : 20,
        guide: GUIDES.some(([key]) => key === query.get('guide')) ? query.get('guide') : 'outline',
        seed: Number.isFinite(Number(query.get('seed'))) && query.get('seed') !== null ? Number(query.get('seed')) >>> 0 : null,
    };

    function offlinePayload() {
        const { cols, rows } = gridFor(offline.pieces, game.picture.width, game.picture.height);

        return {
            cols,
            rows,
            width: game.picture.width,
            height: game.picture.height,
            guide: offline.guide,
            seed: offline.seed ?? (offline.pieces * 7919 + 17) >>> 0,
            // The twenty seconds a piece the server gives where a round has room.
            limit_ms: cols * rows * 20000,
        };
    }

    function offlineMenu() {
        game.phase = 'idle';
        prepare(offlinePayload(), game.picture);

        hud.panel({
            eyebrow: 'Test Drive · nothing is recorded',
            title: `${game.grid.cols} × ${game.grid.rows} · ${game.grid.count} pieces`,
            lines: ['Drag each piece to its place. The clock stops when the last one locks.'],
            warning: smallPieces()
                ? 'The pieces of this puzzle are small on this screen. It is more comfortable on a tablet or a bigger screen.'
                : null,
            choices: [
                {
                    label: 'Pieces',
                    value: offline.pieces,
                    options: COUNTS.map((count) => [count, String(count)]),
                    onChange(value) {
                        offline.pieces = Number(value);
                        offlineMenu();
                    },
                },
                {
                    label: 'Guide',
                    value: offline.guide,
                    options: GUIDES,
                    onChange(value) {
                        offline.guide = value;
                        offlineMenu();
                    },
                },
            ],
            primary: { text: 'Start', onClick: startOffline },
        });
    }

    function startOffline() {
        sound.unlock();
        prepare(offlinePayload(), game.picture);
        run = { start: null, limit: game.payload.limit_ms, token: null };
        countdown();
    }

    async function bootOffline() {
        const named = query.get('picture');

        if (named && PICTURE_NAME.test(named)) {
            try {
                game.picture = await loadPicture(`/storage/games/puzzle/${named}`);
            } catch {
                game.picture = samplePicture();
            }
        } else {
            game.picture = samplePicture();
        }

        offlineMenu();
    }

    /* -----------------------------------------------------------------------
     | A real run
     ----------------------------------------------------------------------- */

    const leave = () => ({ text: 'Back to the challenge', href: config.urls.exit });

    function onlineMenu() {
        game.phase = 'idle';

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
        const facts = [];

        if (attempts) {
            facts.push(['Runs left', `${attempts.left} of ${attempts.allowed}`]);
        }

        if (config.best) {
            facts.push(['Your best', config.best.result_text]);
        }

        facts.push(['Time limit', formatLimit(config.game.limit_ms)]);

        hud.panel({
            eyebrow: round ? `${config.challenge} · Round ${round.number} of ${round.of}` : config.challenge,
            title: `${game.grid.cols} × ${game.grid.rows} · ${game.grid.count} pieces`,
            lines: [
                'Drag each piece to its place. The clock stops when the last one locks.',
                'Pressing Start uses one run, whatever happens after.',
            ],
            facts,
            warning: smallPieces()
                ? 'The pieces of this puzzle are small on this screen. It is more comfortable on a tablet or a bigger screen.'
                : null,
            primary: attempts && attempts.left > 0 ? { text: 'Start', onClick: startOnline } : null,
            leave: leave(),
        });
    }

    async function pictureFor(payload) {
        if (game.picture && game.pictureUrl === payload.picture) {
            return game.picture;
        }

        const picture = await loadPicture(payload.picture);

        game.pictureUrl = payload.picture;

        return picture;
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
            await begin(data.game);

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

    /** Lay out the puzzle the run was handed and count it in. The run is already spent. */
    async function begin(payload) {
        let picture;

        try {
            picture = await pictureFor(payload);
        } catch {
            hud.panel({
                title: 'The picture could not be loaded',
                lines: ['The run has started, but its picture has not arrived. Try again; no second run is used.'],
                primary: { text: 'Try again', onClick: () => begin(payload) },
            });

            return;
        }

        prepare(payload, picture);
        countdown();
    }

    async function send(result) {
        const body = { result, trace: game.board.trace.toJSON() };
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
                facts: [['Runs left', `${attempts.left} of ${attempts.allowed}`]],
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

        facts.push(['Runs left', `${attempts.left} of ${attempts.allowed}`]);

        hud.panel({
            eyebrow: data.is_best ? 'Your best this round' : 'Finished',
            title: 'Solved',
            big: data.result_text || formatResult(result),
            facts,
            primary: again,
            leave: leave(),
        });
    }

    /** A run that ended with no result: given up, or out of time. */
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
            facts: attempts ? [['Runs left', `${attempts.left} of ${attempts.allowed}`]] : [],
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

        // A page closed in the middle of a run says so on the way out.
        window.addEventListener('pagehide', () => {
            if (run && run.token && (game.phase === 'play' || game.phase === 'preview')) {
                api.abandonOnExit(run.token);
                pendingRun.forget();
            }
        });

        try {
            const picture = await pictureFor(config.game);

            prepare(config.game, picture);
        } catch {
            hud.panel({
                title: 'The picture could not be loaded',
                lines: ['Check the connection and try again. No run has been used.'],
                primary: { text: 'Try again', onClick: bootOnline },
                leave: leave(),
            });

            return;
        }

        onlineMenu();
    }

    /* -----------------------------------------------------------------------
     | A replay
     ----------------------------------------------------------------------- */

    async function bootReplay() {
        try {
            game.picture = await loadPicture(config.game.picture);
        } catch {
            hud.panel({
                title: 'The picture could not be loaded',
                lines: ['The file this round used is no longer where it was.'],
                leave: { text: 'Back to the board', href: config.urls?.exit ?? '#' },
            });

            return;
        }

        const fresh = () => {
            prepare({ ...config.game, limit_ms: 0 }, game.picture);
            game.phase = 'replay';
        };

        fresh();
        playReplay(game, hud, config, { fresh, lock: showLocked, draw: requestDraw });
    }

    /* -----------------------------------------------------------------------
     | Go
     ----------------------------------------------------------------------- */

    measure();
    requestAnimationFrame(frame);

    if (isReplay) {
        bootReplay();
    } else if (online) {
        bootOnline();
    } else {
        bootOffline();
    }

    // For looking at the game from the browser's console while working on it.
    // Test Drive only: a real run hands nothing out.
    if (config === null) {
        window.__puzzle = { game, elapsed };
    }
}
