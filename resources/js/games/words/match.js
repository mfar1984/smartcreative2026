/*
 | One game of Smart Words between two players: Open Play, or a game of a
 | tournament. A player's own board, or the same game for anybody watching.
 |
 | The server keeps the game: the board, the bag, both hands, the scores and
 | the clocks. This page shows what it is told and sends what the player does.
 | It asks how the game stands about once a second, with no session; a
 | player's page sends the token it was given (X-Seat) so the answer has its
 | own letters in it. A page with no token sees the board and nobody's hand.
 */
import './words.css';
import { readConfig } from '../shared/api.js';
import { createTable } from './view/table.js';

const ROOT_ID = 'words-match-root';
const ASK_MS = 1200;
const ASK_HIDDEN_MS = 5000;

const root = document.getElementById(ROOT_ID);
const config = readConfig();

if (root && config && config.state) {
    boot(root, config);
}

const other = (seat) => (seat === 'host' ? 'guest' : 'host');

function boot(root, config) {
    let state = config.state;
    const me = state.me ?? null;
    const watching = me === null;
    const texts = config.texts ?? {};
    let endShown = false;
    let lost = false;

    const table = createTable(root, watching ? {} : {
        play: (tiles) => send(config.urls.move, { type: 'place', tiles }),
        swap: (letters) => send(config.urls.move, { type: 'swap', letters }),
        pass: () => send(config.urls.move, { type: 'pass' }),
        resign: () => send(config.urls.resign, {}),
    });

    const nameOf = (seat) => state[seat]?.name ?? 'Open seat';

    function leftFor(seat) {
        const running = state.status === 'playing' && state.turn === seat && state.turn_started_ms !== null;

        return state.clocks[seat] - (running ? state.server_now - state.turn_started_ms : 0);
    }

    function tagFor(seat) {
        if (state.status === 'finished') {
            return state.result === 'draw' ? 'Draw' : state.result === seat ? 'Won' : 'Lost';
        }

        if (state.status !== 'playing') {
            return 'Waiting';
        }

        if (state.turn === seat) {
            return seat === me ? 'Your turn' : 'Playing…';
        }

        return `${state.held[seat]} ${state.held[seat] === 1 ? 'letter' : 'letters'} in hand`;
    }

    function describe(turn) {
        const who = turn.by === me ? 'You' : nameOf(turn.by);

        switch (turn.type) {
            case 'place': return { who, what: turn.words.map(([word]) => word).join(', '), pts: `+${turn.score}` };
            case 'swap': return { who, what: `Changed ${turn.count} ${turn.count === 1 ? 'letter' : 'letters'}`, pts: '' };
            case 'lost': return { who, what: `${turn.words.map(([word]) => word).join(', ')}: not in the list`, pts: '0' };
            default: return { who, what: 'Passed', pts: '' };
        }
    }

    function infoLine() {
        if (lost) {
            return 'The connection is slow. Trying again…';
        }

        const last = state.turns[state.turns.length - 1];

        if (!last) {
            return `${nameOf(state.first)} goes first. The first word crosses the star.`;
        }

        const made = describe(last);

        return last.type === 'place' ? `${made.who} played ${made.what} for ${last.score}.` : `${made.who}: ${made.what.toLowerCase()}.`;
    }

    function show() {
        const order = watching ? ['host', 'guest'] : [me, other(me)];
        const playing = state.status === 'playing';

        table.setView({
            title: texts.title ?? 'Smart Words',
            exitHref: config.urls.exit,
            exitLabel: texts.leave ?? 'Leave',
            language: state.language,
            size: state.size,
            look: state.look,
            bonus: state.bonus,
            board: state.board,
            last: state.last,
            players: order.map((seat) => ({
                name: seat === me ? `${nameOf(seat)} (you)` : nameOf(seat),
                icon: state[seat]?.icon ?? null,
                score: state.scores[seat],
                on: playing && state.turn === seat,
                tag: tagFor(seat),
                clockMs: state.minutes > 0 ? leftFor(seat) : null,
                ticking: playing && state.turn === seat,
            })),
            rack: watching ? null : (state.rack ?? ''),
            myTurn: playing && state.turn === me,
            canAct: !watching && playing,
            canSwap: state.bag >= 7,
            bag: state.bag,
            info: infoLine(),
            note: watching ? (texts.note ?? 'You are watching this game.') : (playing && state.turn !== me ? 'You can set your letters out while you wait.' : undefined),
            turns: state.turns.map(describe),
            unseen: state.unseen,
            sponsors: config.screen?.sponsors ?? [],
            screen: watching && Boolean(config.screen),
            resignNote: 'The game ends now and the other player wins it.',
        });

        if (state.status === 'finished' && !endShown) {
            endShown = true;
            showEnd();
        }
    }

    const ENDINGS = {
        out: 'Every letter is out.',
        passes: 'Nobody could make another word.',
        timeout: 'The clock ran out.',
        resign: 'A player gave up.',
        walkover: 'The game was given by the staff.',
    };

    function showEnd() {
        const winner = state.result === 'draw' ? null : state.result;
        const title = winner === null
            ? 'A draw'
            : watching ? `${nameOf(winner)} wins` : winner === me ? 'You win' : 'You lose';
        const lines = [ENDINGS[state.ending] ?? 'The game is over.'];

        if (texts.note) {
            lines.push(texts.note);
        }

        table.panel({
            eyebrow: texts.title ?? 'Smart Words',
            title,
            big: `${state.scores.host} : ${state.scores.guest}`,
            lines,
            facts: [[nameOf('host'), String(state.scores.host)], [nameOf('guest'), String(state.scores.guest)]],
            secondary: { text: 'Look at the board', onClick: () => table.panel(null) },
            leave: { text: texts.leave ?? 'Leave', href: config.urls.exit },
        });
    }

    /** Take an answer about how the game stands, unless it is older than what is shown. */
    function take(next) {
        if (!next || typeof next !== 'object' || !Number.isInteger(next.version)) {
            return;
        }

        const newer = next.version > state.version || next.status !== state.status;

        // The feed without the token has no hand in it: never let it wipe one.
        if (!watching && next.rack === null) {
            return;
        }

        if (newer || next.version === state.version) {
            const redraw = newer || lost;

            state = next;
            lost = false;

            if (redraw) {
                show();
            }
        }
    }

    async function ask() {
        try {
            const headers = { Accept: 'application/json' };

            if (config.seat) {
                headers['X-Seat'] = config.seat;
            }

            const answer = await fetch(config.urls.state, { headers, cache: 'no-store' });

            if (answer.ok) {
                take(await answer.json());
            }
        } catch {
            if (!lost) {
                lost = true;
                show();
            }
        }
    }

    async function send(url, body) {
        try {
            const answer = await fetch(url, {
                method: 'POST',
                credentials: 'same-origin',
                headers: { Accept: 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': config.csrf },
                body: JSON.stringify(body),
            });

            if (answer.status === 419 || answer.status === 401) {
                return { made: false, message: 'You have been signed out. Reload this page and sign in again.' };
            }

            if (answer.status === 429) {
                return { made: false, message: 'Too fast. Wait a moment and try again.' };
            }

            const data = await answer.json();

            take(data.state);

            return data;
        } catch {
            return { made: false, message: 'The connection dropped. Your turn was not sent. Try again.' };
        }
    }

    function loop() {
        // A finished game changes no more.
        if (state.status === 'finished') {
            return;
        }

        ask().finally(() => setTimeout(loop, document.hidden ? ASK_HIDDEN_MS : ASK_MS));
    }

    show();
    setTimeout(loop, ASK_MS);
}
