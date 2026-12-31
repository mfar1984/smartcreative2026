/*
 | The phone's page of one quiz session.
 |
 | One page for the whole quiz. What it shows follows how the session stands:
 | a name to join with, waiting in the lobby, get ready, the four answers,
 | "answer sent", correct or wrong, and the place at the end.
 |
 | The server is asked about once a second, and once more at the very moment a
 | question opens and closes. Every countdown runs on the server's clock, so a
 | phone whose own clock is out still shows what the big screen shows.
 |
 | Who this phone is, is a token handed over when it joined. It is kept for a
 | reload (by the server, in this browser's session, and here in storage).
 */
import './quiz.css';
import { readConfig } from '../shared/api.js';
import { createClock } from '../shared/clock.js';
import { ANSWERS, ask, avatar, make, ordinal, points, shape } from './shared.js';

const ROOT_ID = 'quiz-play-root';

const root = document.getElementById(ROOT_ID);
const config = readConfig();

if (root && config && config.urls) {
    boot(root, config);
}

function stored(code) {
    try {
        return localStorage.getItem(`quiz.${code}`);
    } catch {
        return null;
    }
}

function store(code, token) {
    try {
        if (token) {
            localStorage.setItem(`quiz.${code}`, token);
        } else {
            localStorage.removeItem(`quiz.${code}`);
        }
    } catch {
        // Private browsing. The server's session still remembers.
    }
}

function boot(mount, config) {
    const clock = createClock(config.initial?.server_now);
    const avatarCount = Object.keys(config.avatars?.names ?? {}).length || 24;

    let token = config.token || stored(config.code);
    let state = config.initial ?? {};
    let asked = Boolean(state.me) || !token;
    let shown = null;
    let sent = null;
    let timer = null;
    let extra = [];

    const join = {
        name: '',
        avatar: 1 + Math.floor(Math.random() * avatarCount),
        choosing: false,
        busy: false,
        error: '',
    };

    mount.className = 'qz qz-phone';

    /* -----------------------------------------------------------------
     | Which screen, from how the session stands
     * -------------------------------------------------------------- */

    function chosen() {
        if (state.me && state.me.choice !== null && state.me.choice !== undefined) {
            return state.me.choice;
        }

        return sent && sent.index === state.index ? sent.choice : null;
    }

    function screenNow() {
        if (state.gone) {
            return 'gone';
        }

        if (!asked) {
            return 'loading';
        }

        const me = state.me;

        if (!me) {
            return state.status === 'finished' ? 'over' : 'join';
        }

        if (me.removed) {
            return 'removed';
        }

        if (state.status === 'finished') {
            return 'final';
        }

        if (state.status !== 'playing' || !state.question) {
            return `wait:${state.players ?? 0}`;
        }

        if (state.phase !== 'question') {
            return `result:${state.index}`;
        }

        if (clock.now() < state.question.opens_at) {
            return `ready:${state.index}`;
        }

        if (chosen() !== null) {
            return `sent:${state.index}:${chosen()}`;
        }

        if (clock.now() >= state.question.closes_at) {
            return `closing:${state.index}`;
        }

        return `answer:${state.index}:${state.question.answers ? 'q' : 'w'}`;
    }

    /* -----------------------------------------------------------------
     | Drawing
     * -------------------------------------------------------------- */

    function bar() {
        const head = make('header', 'qz-bar');

        head.append(make('span', 'qz-bar-name', config.name));

        if (state.me && !state.me.removed) {
            const who = make('span', 'qz-bar-me');

            who.append(avatar(config, state.me, 'qz-avatar qz-avatar-s'), make('span', 'qz-bar-who', state.me.name), make('span', 'qz-bar-score', points(state.me.score)));
            head.append(who);
        }

        return head;
    }

    function message(title, lines = [], extraClass = '') {
        const box = make('main', `qz-centre ${extraClass}`);

        box.append(make('h1', 'qz-title', title));

        for (const line of lines) {
            box.append(make('p', 'qz-note', line));
        }

        return box;
    }

    function drawJoin() {
        const box = make('main', 'qz-centre');
        const form = make('form', 'qz-join');

        box.append(make('h1', 'qz-title', 'Join the quiz'));

        if (config.registered && !config.known) {
            box.append(make('p', 'qz-note', 'This quiz is for registered players. Sign in with your e-mail first, then you come straight back here.'));

            const link = make('a', 'qz-button', 'Sign In To Join');

            link.href = config.urls.signin;
            box.append(link);

            return box;
        }

        if (config.icons) {
            const face = make('div', 'qz-face');
            const picture = avatar(config, { avatar: join.avatar, name: '' }, 'qz-avatar qz-avatar-xl');

            face.append(picture);

            if (config.choose) {
                const shuffle = make('button', 'qz-chip', 'Shuffle');

                shuffle.type = 'button';
                shuffle.addEventListener('click', () => {
                    join.avatar = 1 + ((join.avatar - 1 + 1 + Math.floor(Math.random() * (avatarCount - 1))) % avatarCount);
                    draw(true);
                });

                const pick = make('button', 'qz-chip', join.choosing ? 'Close' : 'Choose');

                pick.type = 'button';
                pick.setAttribute('aria-expanded', String(join.choosing));
                pick.addEventListener('click', () => {
                    join.choosing = !join.choosing;
                    draw(true);
                });

                const buttons = make('div', 'qz-face-buttons');

                buttons.append(shuffle, pick);
                face.append(make('p', 'qz-face-name', `Your icon: ${config.avatars.names[join.avatar] ?? ''}`), buttons);
            }

            form.append(face);

            if (config.choose && join.choosing) {
                const grid = make('div', 'qz-icons');

                for (let number = 1; number <= avatarCount; number += 1) {
                    const option = make('button', `qz-icon${number === join.avatar ? ' is-on' : ''}`);

                    option.type = 'button';
                    option.setAttribute('aria-label', config.avatars.names[number] ?? `Icon ${number}`);
                    option.setAttribute('aria-pressed', String(number === join.avatar));
                    option.append(avatar(config, { avatar: number, name: '' }, 'qz-avatar'));
                    option.addEventListener('click', () => {
                        join.avatar = number;
                        join.choosing = false;
                        draw(true);
                    });
                    grid.append(option);
                }

                form.append(grid);
            }
        }

        if (config.registered) {
            form.append(make('p', 'qz-note', `You are joining as ${config.known}.`));
        } else {
            const label = make('label', 'qz-label', 'Display name');
            const input = make('input', 'qz-input');

            input.type = 'text';
            input.id = 'qz-name';
            input.maxLength = config.longest ?? 14;
            input.autocomplete = 'nickname';
            input.autocapitalize = 'words';
            input.spellcheck = false;
            input.required = true;
            input.placeholder = 'Your name';
            input.value = join.name;
            input.addEventListener('input', () => {
                join.name = input.value;
            });
            label.htmlFor = 'qz-name';
            form.append(label, input);
        }

        if (join.error) {
            const error = make('p', 'qz-error', join.error);

            error.setAttribute('role', 'alert');
            form.append(error);
        }

        const go = make('button', 'qz-button', join.busy ? 'Joining…' : 'Join');

        go.type = 'submit';
        go.disabled = join.busy;
        form.append(go);

        if (!config.registered) {
            form.append(make('p', 'qz-small', 'No e-mail or password needed.'));
        }

        form.addEventListener('submit', (event) => {
            event.preventDefault();
            sendJoin();
        });

        box.append(form);

        return box;
    }

    function drawWait() {
        const box = make('main', 'qz-centre');

        box.append(avatar(config, state.me, 'qz-avatar qz-avatar-xl qz-bob'), make('h1', 'qz-title', "You're in!"), make('p', 'qz-lead', state.me.name));
        box.append(make('p', 'qz-note', state.status === 'lobby' ? 'See your name on the big screen. The quiz starts when the host is ready.' : 'The next question is on its way.'));

        if (state.players) {
            box.append(make('p', 'qz-pill', `${state.players} ${state.players === 1 ? 'player' : 'players'} so far`));
        }

        return box;
    }

    function drawReady() {
        const box = make('main', 'qz-centre');
        const count = make('p', 'qz-count');

        box.append(make('p', 'qz-kicker', `Question ${state.index + 1} of ${state.total}`), make('h1', 'qz-title', 'Get ready'), count);
        box.dataset.countdown = 'opens';

        return box;
    }

    function drawAnswers() {
        const box = make('main', 'qz-answers-page');
        const top = make('div', 'qz-answers-top');
        const track = make('div', 'qz-time');
        const fill = make('div', 'qz-time-fill');
        const grid = make('div', 'qz-answers');

        track.append(fill);
        top.append(make('p', 'qz-kicker', `Question ${state.index + 1} of ${state.total}`), make('p', 'qz-status', `${state.me.name}, choose an answer`), track);
        box.append(top);

        ANSWERS.forEach((answer, index) => {
            const text = state.question.answers?.[index];

            // A question with fewer answers than four shows only its own.
            if (state.question.answers && text === undefined) {
                return;
            }

            const button = make('button', 'qz-answer');
            const label = make('span', 'qz-answer-text', text ?? answer.letter);

            button.type = 'button';
            button.style.setProperty('--tile', answer.colour);
            button.style.setProperty('--ink', answer.ink);
            button.setAttribute('aria-label', `${answer.letter}: ${text ?? answer.name}`);
            button.append(shape(index), label);
            button.addEventListener('click', () => sendAnswer(index));
            grid.append(button);
        });

        box.append(grid);
        box.dataset.countdown = 'closes';

        return box;
    }

    function drawSent() {
        const answer = ANSWERS[chosen()] ?? ANSWERS[0];
        const box = message('Answer sent', ['Waiting for the others. Look at the big screen.']);
        const tile = make('div', 'qz-sent-tile');

        tile.style.setProperty('--tile', answer.colour);
        tile.style.setProperty('--ink', answer.ink);
        tile.append(shape(chosen()), make('span', 'qz-answer-text', state.question.answers?.[chosen()] ?? answer.letter));
        box.prepend(tile);

        return box;
    }

    function drawResult() {
        const me = state.me;
        const answered = me.choice !== null && me.choice !== undefined;
        const right = me.correct === true;
        const box = make('main', `qz-centre qz-result ${right ? 'is-right' : 'is-wrong'}`);
        const facts = make('div', 'qz-facts');

        box.append(make('div', 'qz-mark', right ? '✓' : (answered ? '✕' : '…')));
        box.append(make('h1', 'qz-title', right ? 'Correct!' : (answered ? 'Wrong' : "Time's up")));

        if (right && me.gain > 0) {
            box.append(make('p', 'qz-gain', `+${points(me.gain)}`));
        }

        if (!right && state.question?.answers && state.question.correct !== undefined) {
            box.append(make('p', 'qz-note', `The answer was ${state.question.answers[state.question.correct]}.`));
        }

        const fact = (label, value) => {
            const item = make('div', 'qz-fact');

            item.append(make('span', 'qz-fact-value', value), make('span', 'qz-fact-label', label));
            facts.append(item);
        };

        fact('Points', points(me.score));

        if (me.standing) {
            fact('Place', ordinal(me.standing));
        }

        if (me.streak > 1) {
            fact('In a row', String(me.streak));
        }

        box.append(facts);

        return box;
    }

    function drawFinal() {
        const me = state.me;
        const won = me.place && state.prize_places && me.place <= state.prize_places;
        const box = make('main', 'qz-centre');

        box.append(avatar(config, me, 'qz-avatar qz-avatar-xl'));
        box.append(make('p', 'qz-kicker', 'The quiz is over'));
        box.append(make('h1', 'qz-title', me.place ? `You finished ${ordinal(me.place)}` : 'Thanks for playing'));
        box.append(make('p', 'qz-gain', `${points(me.score)} points`));
        box.append(make('p', 'qz-note', won ? 'You are on the podium! Look at the big screen.' : 'Well played. The podium is on the big screen.'));

        return box;
    }

    function drawOver() {
        const box = message('This quiz is over', ['Thanks for coming.']);

        for (const winner of (state.podium ?? []).slice(0, 3)) {
            const row = make('p', 'qz-pill');

            row.textContent = `${ordinal(winner.standing)} · ${winner.name} · ${points(winner.score)}`;
            box.append(row);
        }

        return box;
    }

    function draw(force = false) {
        const now = screenNow();

        if (!force && now === shown) {
            return;
        }

        shown = now;

        const kind = now.split(':')[0];
        const body = {
            gone: () => message('This quiz is closed', ['Check the code on the big screen.']),
            loading: () => message('One moment…'),
            join: drawJoin,
            over: drawOver,
            removed: () => message('You have been removed', ['The host took you out of this quiz.']),
            wait: drawWait,
            ready: drawReady,
            answer: drawAnswers,
            sent: drawSent,
            closing: () => message("Time's up", ['Look at the big screen.']),
            result: drawResult,
            final: drawFinal,
        }[kind]();

        mount.replaceChildren(bar(), body);

        tick();
    }

    /** The parts that move between two answers from the server. */
    function tick() {
        const page = mount.querySelector('[data-countdown]');

        if (page && state.question) {
            if (page.dataset.countdown === 'opens') {
                const left = Math.ceil(clock.until(state.question.opens_at) / 1000);
                const count = page.querySelector('.qz-count');

                if (count) {
                    count.textContent = String(Math.max(1, left));
                }
            } else {
                const whole = Math.max(1, state.question.closes_at - state.question.opens_at);
                const fill = page.querySelector('.qz-time-fill');

                if (fill) {
                    fill.style.transform = `scaleX(${Math.max(0, Math.min(1, clock.until(state.question.closes_at) / whole))})`;
                }
            }
        }

        if (screenNow() !== shown) {
            draw();
        }
    }

    /* -----------------------------------------------------------------
     | Talking to the server
     * -------------------------------------------------------------- */

    function take(next) {
        if (!next) {
            return;
        }

        if (next.gone) {
            state = { gone: true };
            draw();

            return;
        }

        clock.sync(next.server_now);

        // A token the server does not know (the session was deleted, or this
        // is storage left over from another quiz with the same code).
        if (token && !next.me && asked === false) {
            token = null;
            store(config.code, null);
        }

        state = next;
        asked = true;

        if (sent && (state.index !== sent.index || state.phase !== 'question')) {
            sent = null;
        }

        schedule();
        draw();
    }

    /** Ask again at the very moment the question opens and closes, not up to a second later. */
    function schedule() {
        extra.forEach(clearTimeout);
        extra = [];

        if (state.status === 'playing' && state.phase === 'question' && state.question) {
            for (const moment of [state.question.opens_at + 80, state.question.closes_at + 600]) {
                const wait = moment - clock.now();

                if (wait > 0 && wait < 120000) {
                    extra.push(setTimeout(poll, wait));
                }
            }
        }
    }

    async function poll() {
        take(await ask(config.urls.state, token));
    }

    function loop() {
        clearTimeout(timer);

        const every = state.status === 'playing' ? 1000 : (state.status === 'finished' || state.gone ? 6000 : 2000);

        timer = setTimeout(async () => {
            if (!document.hidden) {
                await poll();
            }

            loop();
        }, every);
    }

    async function sendJoin() {
        if (join.busy) {
            return;
        }

        join.busy = true;
        join.error = '';
        draw(true);

        let response = null;
        let data = {};

        try {
            response = await fetch(config.urls.join, {
                method: 'POST',
                credentials: 'same-origin',
                headers: { Accept: 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': config.csrf, 'X-Requested-With': 'XMLHttpRequest' },
                body: JSON.stringify({ name: join.name, avatar: config.choose ? join.avatar : null }),
            });
            data = await response.json();
        } catch {
            // Fell over on the way, or answered with a page instead of JSON.
        }

        join.busy = false;

        if (response && response.status === 419) {
            // The page sat open until its form went stale. A fresh page has a fresh one.
            window.location.reload();

            return;
        }

        if (!response || !response.ok || !data.joined) {
            join.error = data.message
                ?? (response && response.status === 429 ? 'Too many tries. Wait a moment and try again.' : 'That did not go through. Check the Wi-Fi and try again.');
            draw(true);

            return;
        }

        token = data.token;
        store(config.code, token);
        asked = true;
        take(data.state);
    }

    async function sendAnswer(choice) {
        if (chosen() !== null) {
            return;
        }

        sent = { index: state.index, choice };
        draw();

        let data = null;

        // Tried twice: a hall's Wi-Fi drops things, and an answer is worth a second go.
        for (let attempt = 0; attempt < 2 && data === null; attempt += 1) {
            try {
                const response = await fetch(config.urls.answer, {
                    method: 'POST',
                    credentials: 'omit',
                    headers: { Accept: 'application/json', 'Content-Type': 'application/json', 'X-Quiz-Token': token ?? '' },
                    body: JSON.stringify({ choice }),
                });

                data = await response.json();
            } catch {
                data = null;
            }
        }

        if (data && data.state) {
            // Refused (too late, already answered): the server's state says what really stands.
            if (!data.taken) {
                sent = null;
            }

            take(data.state);
        }
    }

    document.addEventListener('visibilitychange', () => {
        if (!document.hidden) {
            poll();
        }
    });

    setInterval(tick, 200);
    schedule();
    draw();

    if (!asked) {
        poll();
    }

    loop();
}
