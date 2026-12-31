/*
 | Smart Words against the computer.
 |
 | The player makes words for a set number of turns and the computer answers
 | each one. The points the player made are the result.
 |
 | Three ways this page runs, told apart by the settings block the server put
 | on it (see shared/api.js):
 |
 |   a challenge   Start asks the server for a run, which spends an attempt and
 |                 says which bag the round is played with. The finished game
 |                 is sent back with every turn of both sides, and the server
 |                 plays it through again before it counts.
 |   no block      Test Drive: staff trying the game. Nothing is asked of the
 |                 server but the word list, and nothing is recorded.
 |   a replay      Staff looking at a game that was sent in: the board as it
 |                 ended, and every turn in order.
 */
import './words.css';
import { createApi, pendingRun, readConfig } from '../shared/api.js';
import { createClock, formatCountdown } from '../shared/clock.js';
import { DEFAULT_LEVEL } from './core/finder.js';
import { LANGUAGES, cleanLanguage, cleanSize, emptyBoard, judge } from './core/rules.js';
import { createSolo } from './core/solo.js';
import { createWords } from './core/words.js';
import { createTable } from './view/table.js';

const LEVEL_NAMES = { easy: 'Easy', medium: 'Medium', hard: 'Hard' };

/** How long the computer is seen to think before its word lands. */
const REPLY_MS = 900;

/** The game ends this long before the server's own deadline, so the result still gets there. */
const SEND_MARGIN_MS = 4000;

const root = document.getElementById('words-root');

if (root) {
    boot(root);
}

function boot(root) {
    const config = readConfig();
    const online = config !== null && config.mode === 'challenge';
    const isReplay = config !== null && config.mode === 'replay';
    const clock = createClock(config?.server_now ?? null);
    const api = online ? createApi(config, clock) : null;

    let settings = cleanSettings(config?.game ?? {});
    let attempts = online ? { ...config.attempts } : null;
    let words = null;
    let game = null;
    let run = null;
    let phase = 'idle';
    let timer = null;
    let lastLine = '';

    const table = createTable(root, {
        play: (tiles) => playerTurn(() => game.placePlayer(tiles, elapsed())),
        swap: (letters) => playerTurn(() => game.swapPlayer(letters, elapsed())),
        pass: () => playerTurn(() => game.passPlayer(elapsed())),
        resign: () => {
            if (phase === 'play' || phase === 'reply') {
                finish('stopped');
            }
        },
    });

    function cleanSettings(given) {
        return {
            language: cleanLanguage(given.language),
            size: cleanSize(given.size),
            look: ['paper', 'midnight', 'board'].includes(given.look) ? given.look : 'paper',
            level: LEVEL_NAMES[given.level] ? given.level : DEFAULT_LEVEL,
            turns: Number.isInteger(given.turns) && given.turns > 0 ? given.turns : 10,
            bonus: Number.isInteger(given.bonus) ? given.bonus : 40,
            seed: Number.isInteger(given.seed) ? given.seed : Math.floor(Math.random() * 2147483646) + 1,
            limit_ms: Number.isInteger(given.limit_ms) ? given.limit_ms : 0,
            words_url: typeof given.words_url === 'string' ? given.words_url : `/games/words/list/${cleanLanguage(given.language)}.txt`,
        };
    }

    const elapsed = () => (run?.start ? Math.max(0, Math.round(performance.now() - run.start)) : 0);
    const exitHref = config?.urls?.exit ?? null;
    const leave = () => (exitHref ? { text: online ? 'Back to the challenge' : 'Back', href: exitHref } : null);
    const runsLeft = () => ['Runs left', `${attempts.left} of ${attempts.allowed}`];

    /* -------------------------------------------------------------------
     | Showing the game
     ------------------------------------------------------------------- */

    function show() {
        const over = game?.over() ?? null;
        const mine = phase === 'play';
        const scores = game ? game.scores() : [0, 0];
        const left = run?.limit ? Math.max(0, run.limit - elapsed()) : null;

        table.setView({
            title: config?.challenge ?? 'Smart Words',
            sub: `${LANGUAGES[settings.language]} · Computer ${LEVEL_NAMES[settings.level]}`,
            exitHref: phase === 'play' || phase === 'reply' ? null : exitHref,
            exitLabel: 'Back to the challenge',
            language: settings.language,
            size: settings.size,
            look: settings.look,
            bonus: settings.bonus,
            board: game ? game.board() : emptyBoard(settings.size),
            last: game ? game.last() : null,
            players: [
                { name: config?.player ?? 'You', score: scores[0], on: mine, tag: mine ? 'Your turn' : over ? 'Finished' : 'Waiting', clockMs: left, ticking: phase === 'play' || phase === 'reply' },
                { name: 'Computer', score: scores[1], on: phase === 'reply', tag: phase === 'reply' ? 'Thinking…' : over ? 'Finished' : 'Waiting', clockMs: null },
            ],
            rack: game ? game.hand() : '',
            myTurn: mine,
            canAct: mine || phase === 'reply',
            canSwap: game ? game.bagCount() >= 7 : false,
            bag: game ? game.bagCount() : 0,
            info: lastLine || (game ? `Turn ${Math.min(game.played() + 1, settings.turns)} of ${settings.turns}. Only your own points count.` : ''),
            counter: game ? `Turn ${Math.min(game.played() + 1, settings.turns)} of ${settings.turns}` : 'Words played',
            turns: (game ? game.history() : []).map(describe),
            unseen: game ? game.unseen() : '',
            resignNote: 'The game ends now with the points you have made so far.',
        });
    }

    function describe(turn) {
        const who = turn.by === 0 ? 'You' : 'Computer';

        if (turn.type === 'place') {
            return { who, what: turn.words.map(([word]) => word).join(', '), pts: `+${turn.score}` };
        }

        return { who, what: turn.type === 'swap' ? 'Changed letters' : 'Passed', pts: '' };
    }

    /* -------------------------------------------------------------------
     | Playing
     ------------------------------------------------------------------- */

    function begin(given, limit, token) {
        settings = cleanSettings(given);
        game = createSolo(settings, words);
        run = { start: performance.now(), limit: limit > 0 ? Math.max(10000, limit - SEND_MARGIN_MS) : 0, token };
        phase = 'play';
        lastLine = '';
        table.panel(null);
        show();

        clearInterval(timer);

        if (run.limit) {
            timer = setInterval(() => {
                if ((phase === 'play' || phase === 'reply') && elapsed() >= run.limit) {
                    finish('time');
                }
            }, 500);
        }
    }

    /** One turn of the player's, then the computer's answer. */
    async function playerTurn(take) {
        if (phase !== 'play' || !game) {
            return { made: false, message: 'It is not your turn.' };
        }

        const answer = take();

        if (!answer.made) {
            return answer;
        }

        lastLine = answer.score !== undefined ? `You made ${answer.score} points.` : '';

        if (game.over()) {
            finish(game.over());

            return answer;
        }

        phase = 'reply';
        show();

        // Asked after the board has been drawn, so the player's word is seen to land first.
        setTimeout(() => {
            if (phase !== 'reply') {
                return;
            }

            const did = game.computerTurn(elapsed());

            lastLine = did?.type === 'place'
                ? `The computer played ${did.words.map(([word]) => word).join(', ')} for ${did.score}.`
                : did?.type === 'swap' ? 'The computer changed its letters.' : 'The computer passed.';

            if (game.over()) {
                finish(game.over());

                return;
            }

            phase = 'play';
            show();
        }, REPLY_MS);

        return answer;
    }

    const ENDINGS = {
        turns: 'You have had all your turns.',
        out: 'Every letter is out.',
        passes: 'Nobody could make another word.',
        time: 'The time is up.',
        stopped: 'You ended the game.',
    };

    function finish(why) {
        if (phase === 'over' || phase === 'sending') {
            return;
        }

        game.stop(why);
        clearInterval(timer);
        phase = 'over';
        show();

        const score = game.scores()[0];

        if (!online) {
            table.panel({
                eyebrow: 'Test Drive',
                title: ENDINGS[why] ?? 'The game is over.',
                big: `${score}`,
                lines: ['Nothing was recorded.'],
                primary: { text: 'Play again', onClick: startOffline },
                leave: leave(),
            });

            return;
        }

        // A game with no points has no result, the way a run that never reaches the finish has none.
        if (score < 1) {
            closeRun('No points were made', `${ENDINGS[why] ?? 'The game is over.'} A game with no points has no result.`);

            return;
        }

        send(score, ENDINGS[why] ?? 'The game is over.');
    }

    /* -------------------------------------------------------------------
     | Test Drive
     ------------------------------------------------------------------- */

    function offlineMenu() {
        show();
        table.panel({
            eyebrow: 'Test Drive',
            title: 'Smart Words',
            lines: [
                'Make words on the board. The computer answers every turn.',
                'Nothing is recorded here.',
            ],
            facts: [['Language', LANGUAGES[settings.language]], ['Words in the list', words.size.toLocaleString()], ['Turns', String(settings.turns)]],
            primary: { text: 'Start', onClick: startOffline },
        });
    }

    function startOffline() {
        begin({ ...settings, seed: Math.floor(Math.random() * 2147483646) + 1 }, 0, null);
    }

    /* -------------------------------------------------------------------
     | A real run
     ------------------------------------------------------------------- */

    function onlineMenu() {
        phase = 'idle';
        show();

        if (config.refusal) {
            table.panel({ eyebrow: config.challenge, title: 'No run can be started just now', lines: [config.refusal.message], leave: leave() });

            return;
        }

        const round = config.round;
        const facts = [['Language', LANGUAGES[settings.language]], ['Turns', String(settings.turns)], ['Computer', LEVEL_NAMES[settings.level]]];

        if (attempts) {
            facts.push(runsLeft());
        }

        if (config.best) {
            facts.push(['Your best', config.best.result_text]);
        }

        if (settings.limit_ms) {
            facts.push(['Time limit', formatCountdown(settings.limit_ms)]);
        }

        table.panel({
            eyebrow: round ? `${config.challenge} · Round ${round.number} of ${round.of}` : config.challenge,
            title: 'Make the most points',
            lines: [
                `You have ${settings.turns} turns. The computer answers each one, and only your own points count.`,
                'Pressing Start uses one run, whatever happens after.',
            ],
            facts,
            primary: attempts && attempts.left > 0 ? { text: 'Start', onClick: startOnline } : null,
            leave: leave(),
        });
    }

    async function startOnline() {
        table.panel({ title: 'Getting your run…' });

        const answer = await api.start();
        const data = answer.data;

        if (answer.ok && data.started) {
            attempts = { allowed: data.attempt.allowed, left: data.attempt.left };
            pendingRun.remember({ token: data.token });

            // The round may be in another language than the page was drawn for.
            if (cleanSettings(data.game).words_url !== settings.words_url && !(await loadWords(cleanSettings(data.game).words_url))) {
                closeRun('The word list could not be loaded', 'Check the connection and try again.', data.token);

                return;
            }

            begin(data.game, data.game.limit_ms, data.token);

            return;
        }

        if (data.refusal) {
            table.panel({ eyebrow: config.challenge, title: 'No run can be started just now', lines: [data.refusal.message], leave: leave() });

            return;
        }

        if (answer.status === 419 || answer.status === 401) {
            table.panel({ title: 'You have been signed out', lines: ['Go back to the challenge and sign in again. No run was used.'], leave: leave() });

            return;
        }

        table.panel({
            title: answer.status === 429 ? 'Too many tries at once' : 'The server could not be reached',
            lines: [answer.status === 429 ? 'Wait a few seconds and try again. No run was used.' : 'Check the connection and try again. No run was used.'],
            primary: { text: 'Try again', onClick: onlineMenu },
            leave: leave(),
        });
    }

    async function send(result, ending) {
        const body = { result, trace: game.record() };
        const token = run.token;

        phase = 'sending';
        table.panel({ title: 'Sending your points…', big: `${result}` });

        const answer = await api.finish(token, body);
        const data = answer.data;

        if (answer.status === 0 || answer.status >= 500 || answer.status === 429) {
            phase = 'over';
            table.panel({
                title: 'Your points have not been sent yet',
                big: `${result}`,
                lines: ['The connection dropped at the end. Stay on this page and send them again.'],
                primary: { text: 'Send again', onClick: () => send(result, ending) },
            });

            return;
        }

        phase = 'over';
        pendingRun.forget();
        run.token = null;

        if (Number.isInteger(data.attempts_left)) {
            attempts.left = data.attempts_left;
        }

        const again = attempts.left > 0 && data.entries_open ? { text: 'Play again', onClick: () => window.location.reload() } : null;

        if (!answer.ok || !data.recorded) {
            table.panel({ title: 'This game could not be recorded', lines: [data.message || 'The server did not accept this game.'], primary: again, leave: leave() });

            return;
        }

        if (!data.counted || data.result === undefined || data.result === null) {
            table.panel({ title: 'This game does not count', lines: [data.message || 'This game could not be verified.'], facts: [runsLeft()], primary: again, leave: leave() });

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

        table.panel({
            eyebrow: data.is_best ? 'Your best this round' : 'Finished',
            title: ending,
            big: data.result_text || `${result}`,
            facts,
            primary: again,
            secondary: { text: 'Look at the board', onClick: () => table.panel(null) },
            leave: leave(),
        });
    }

    /** A run that ended with no result. The server is told, so the player is not left waiting on it. */
    async function closeRun(title, line, token = run?.token) {
        table.panel({ title, lines: [line] });

        if (token) {
            if (run) {
                run.token = null;
            }

            pendingRun.forget();

            const answer = await api.abandon(token);

            if (Number.isInteger(answer.data.attempts_left)) {
                attempts.left = answer.data.attempts_left;
            }
        }

        table.panel({
            title,
            lines: [line],
            facts: attempts ? [runsLeft()] : [],
            primary: attempts && attempts.left > 0 ? { text: 'Play again', onClick: () => window.location.reload() } : null,
            leave: leave(),
        });
    }

    async function bootOnline() {
        // A run this tab was in the middle of when the page was reloaded cannot
        // be picked up again, so it is ended properly instead of left to time out.
        const left = pendingRun.take();

        if (left) {
            const answer = await api.abandon(left.token);

            if (Number.isInteger(answer.data.attempts_left)) {
                attempts.left = answer.data.attempts_left;
            }
        }

        window.addEventListener('pagehide', () => {
            if (run && run.token && (phase === 'play' || phase === 'reply')) {
                api.abandonOnExit(run.token);
                pendingRun.forget();
            }
        });

        onlineMenu();
    }

    /* -------------------------------------------------------------------
     | A replay, for staff
     ------------------------------------------------------------------- */

    function showReplay() {
        const replay = config.replay ?? {};
        const moves = Array.isArray(replay.trace?.moves) ? replay.trace.moves : [];
        let board = emptyBoard(settings.size);
        const scores = [0, 0];
        const turns = [];
        let last = null;

        // Laid out again from the recording with the same rules. No word is looked up: the server did that.
        for (const [who, type, what] of moves) {
            const name = who === 0 ? (replay.player ?? 'Player') : 'Computer';

            if (type === 'p' && Array.isArray(what)) {
                const judged = judge(board, settings.size, what, settings.language, settings.bonus);

                if (judged.error) {
                    turns.push({ who: name, what: 'A turn the board does not allow', pts: '' });
                    break;
                }

                board = judged.board;
                scores[who] += judged.score;
                last = what;
                turns.push({ who: name, what: judged.words.map(([word]) => word).join(', '), pts: `+${judged.score}` });
            } else {
                turns.push({ who: name, what: type === 's' ? 'Changed letters' : 'Passed', pts: '' });
            }
        }

        table.setView({
            title: `Replay · ${replay.player ?? 'Player'}`,
            sub: `${replay.challenge ?? ''} · Round ${replay.round ?? ''} · Run ${replay.run ?? ''} · ${replay.verdict ?? ''}`,
            exitHref,
            exitLabel: 'Back to the leaderboard',
            language: settings.language,
            size: settings.size,
            look: settings.look,
            bonus: settings.bonus,
            board,
            last,
            players: [
                { name: replay.player ?? 'Player', score: scores[0], on: false, tag: replay.result ? `Recorded: ${replay.result}` : 'No result' },
                { name: 'Computer', score: scores[1], on: false, tag: LEVEL_NAMES[settings.level] },
            ],
            rack: null,
            myTurn: false,
            canAct: false,
            canSwap: false,
            bag: 0,
            info: 'The board as the game ended, laid out again from the recording.',
            note: 'On a wide screen every turn is listed beside the board, in the order it was played.',
            turns,
            unseen: null,
        });
    }

    /* -------------------------------------------------------------------
     | Go
     ------------------------------------------------------------------- */

    async function loadWords(url) {
        try {
            const response = await fetch(url, { credentials: 'same-origin' });

            if (!response.ok) {
                return false;
            }

            words = createWords(await response.text());
            settings.words_url = url;

            return words.size > 0;
        } catch {
            return false;
        }
    }

    async function go() {
        if (isReplay) {
            showReplay();

            return;
        }

        show();
        table.panel({ title: 'Getting the word list…' });

        if (!(await loadWords(settings.words_url))) {
            table.panel({
                title: 'The word list could not be loaded',
                lines: ['Check the connection and try again. No run was used.'],
                primary: { text: 'Try again', onClick: go },
                leave: leave(),
            });

            return;
        }

        if (online) {
            bootOnline();
        } else {
            offlineMenu();
        }
    }

    go();

    // For looking at the game from the browser's console while working on it. Test Drive only.
    if (!online && !isReplay) {
        window.__words = { game: () => game, phase: () => phase, table };
    }
}
