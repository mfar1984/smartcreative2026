/*
 | The big screen of one quiz session: for a projector in a hall.
 |
 | It shows the lobby (the QR code in the middle, everybody who has joined
 | floating around and behind it), each question with its clock, the right
 | answer with how many chose each, the leaderboard, and the podium.
 |
 | Laid out on a stage of 1280 by 720 and scaled to whatever it is shown on, so
 | a projector, a television and a laptop all show the same picture. The server
 | is asked about once a second; the clock counts on the server's time.
 |
 | Nobody answers from here, and nothing here is secret: the right answer only
 | arrives once the question has closed.
 */
import './quiz.css';
import { readConfig } from '../shared/api.js';
import { createClock } from '../shared/clock.js';
import { ANSWERS, ask, avatar, make, ordinal, points, qr, shape } from './shared.js';

const ROOT_ID = 'quiz-screen-root';
const WIDTH = 1280;
const HEIGHT = 720;

/**
 | Where a chip may sit, as the centre of it on the stage: three columns each
 | side of the card, five rows. The inner columns sit a little behind the
 | card's edge, which is drawn over them. A chip is about 90 high and up to 150
 | wide, so the rows and columns are spaced to keep names off one another.
 |
 | Filled in a scattered order, so the first arrivals spread out around the
 | card instead of filling one corner.
 */
const SLOTS = (() => {
    const rows = [128, 240, 352, 464, 576];
    const columns = [95, 1185, 250, 1030, 388, 892];
    const slots = [];

    rows.forEach((y, row) => {
        columns.forEach((x, column) => {
            const index = row * columns.length + column;

            slots.push({ x: x + ((index * 37) % 21) - 10, y: y + ((index * 29) % 15) - 7, order: (index * 7) % (rows.length * columns.length) });
        });
    });

    return slots.sort((a, b) => a.order - b.order);
})();

/** How many of the lobby float on the screen; the newest. The pill at the top counts everybody. */
const CHIPS = SLOTS.length;

const root = document.getElementById(ROOT_ID);
const config = readConfig();

if (root && config && config.urls) {
    boot(root, config);
}

function boot(mount, config) {
    const clock = createClock(config.initial?.server_now);
    const stage = make('div', 'qs-stage');

    let state = config.initial ?? {};
    let shown = null;
    let extra = [];

    /** id → { node, slot } for the lobby's chips. */
    const chips = new Map();
    let firstLobby = true;
    let toastTimer = null;

    mount.className = 'qz qs';
    mount.append(stage);

    function fit() {
        const scale = Math.min(window.innerWidth / WIDTH, window.innerHeight / HEIGHT);

        stage.style.transform = `translate(-50%, -50%) scale(${scale})`;
    }

    window.addEventListener('resize', fit);
    fit();

    function screenNow() {
        if (state.gone) {
            return 'gone';
        }

        if (state.status === 'lobby') {
            return 'lobby';
        }

        if (state.status === 'finished') {
            return 'podium';
        }

        if (state.status !== 'playing' || !state.question) {
            return 'lobby';
        }

        if (state.phase === 'question') {
            return clock.now() < state.question.opens_at || !state.question.answers ? `ready:${state.index}` : `question:${state.index}`;
        }

        return `${state.phase}:${state.index}`;
    }

    /* -----------------------------------------------------------------
     | Pieces
     * -------------------------------------------------------------- */

    function head(right) {
        const bar = make('header', 'qs-head');

        bar.append(make('span', 'qs-brand', config.name));

        if (state.status === 'playing') {
            bar.append(make('span', 'qs-progress', `Question ${state.index + 1} of ${state.total}`));
        }

        if (right) {
            bar.append(right);
        }

        return bar;
    }

    function questionText() {
        const text = state.question.text ?? '';
        const size = text.length <= 60 ? 'is-large' : (text.length <= 130 ? 'is-medium' : 'is-small');

        return make('h1', `qs-question ${size}`, text);
    }

    function tile(index, extraClass = '') {
        const answer = ANSWERS[index];
        const node = make('div', `qs-tile ${extraClass}`);

        node.style.setProperty('--tile', answer.colour);
        node.style.setProperty('--ink', answer.ink);
        node.append(shape(index, 'qs-tile-shape'), make('span', 'qs-tile-text', state.question.answers[index]));

        return node;
    }

    /* -----------------------------------------------------------------
     | Lobby
     * -------------------------------------------------------------- */

    function drawLobby() {
        const page = make('section', 'qs-page qs-lobby');
        const card = make('div', 'qs-card');
        const count = make('span', 'qs-pill');
        const toast = make('div', 'qs-toast');

        count.dataset.players = '';
        toast.dataset.toast = '';
        toast.setAttribute('aria-live', 'polite');

        card.append(
            make('p', 'qs-card-title', 'Scan to join'),
            qr(config.urls.join, 'QR code to join the quiz'),
            make('p', 'qs-card-or', `or open ${config.urls.short}`),
            make('p', 'qs-card-code-label', 'Code'),
            make('p', 'qs-card-code', config.spaced),
        );

        const floor = make('div', 'qs-chips');

        floor.dataset.chips = '';
        page.append(head(count), floor, card, toast, make('footer', 'qs-foot', 'Your name and icon appear here when you join. The quiz starts when the host is ready.'));

        chips.clear();
        firstLobby = true;

        return page;
    }

    function updateLobby() {
        const floor = stage.querySelector('[data-chips]');
        const count = stage.querySelector('[data-players]');

        if (!floor) {
            return;
        }

        const players = (state.lobby ?? []).slice(-CHIPS);
        const wanted = new Set(players.map((player) => player.id));
        const arrived = [];

        if (count) {
            count.textContent = `${state.players ?? players.length} ${(state.players ?? players.length) === 1 ? 'player' : 'players'}`;
        }

        for (const [id, chip] of chips) {
            if (!wanted.has(id)) {
                chip.node.remove();
                chips.delete(id);
            }
        }

        const taken = new Set([...chips.values()].map((chip) => chip.slot));

        for (const player of players) {
            if (chips.has(player.id)) {
                continue;
            }

            const slot = SLOTS.findIndex((_, index) => !taken.has(index));

            if (slot === -1) {
                break;
            }

            taken.add(slot);

            const node = make('div', `qs-chip${firstLobby ? '' : ' is-new'}`);
            const inner = make('div', 'qs-chip-in');

            node.style.left = `${SLOTS[slot].x}px`;
            node.style.top = `${SLOTS[slot].y}px`;
            inner.style.animationDelay = `${-(slot * 0.37) % 4}s`;
            inner.append(avatar(config, player, 'qz-avatar qs-chip-face'), make('span', 'qs-chip-name', player.name));
            node.append(inner);
            floor.append(node);
            chips.set(player.id, { node, slot });
            arrived.push(player);
        }

        if (!firstLobby && arrived.length > 0) {
            const toast = stage.querySelector('[data-toast]');
            const last = arrived[arrived.length - 1];

            toast.textContent = arrived.length === 1 ? `${last.name} just joined!` : `${last.name} and ${arrived.length - 1} more just joined!`;
            toast.classList.add('is-up');
            clearTimeout(toastTimer);
            toastTimer = setTimeout(() => toast.classList.remove('is-up'), 2600);
        }

        firstLobby = false;
    }

    /* -----------------------------------------------------------------
     | A question
     * -------------------------------------------------------------- */

    function drawReady() {
        const page = make('section', 'qs-page qs-ready');
        const count = make('p', 'qs-ready-count');

        count.dataset.opens = '';
        page.append(head(), make('p', 'qs-ready-kicker', `Question ${state.index + 1} of ${state.total}`), make('h1', 'qs-ready-title', 'Get ready'), count);

        return page;
    }

    function drawQuestion() {
        const page = make('section', 'qs-page qs-ask');
        const answered = make('span', 'qs-pill');
        const top = make('div', 'qs-ask-top');
        const ring = make('div', 'qs-ring');
        const grid = make('div', 'qs-tiles');

        answered.dataset.answered = '';
        ring.dataset.ring = '';
        ring.innerHTML = '<svg viewBox="0 0 120 120" aria-hidden="true"><circle class="qs-ring-track" cx="60" cy="60" r="52"></circle><circle class="qs-ring-left" cx="60" cy="60" r="52" pathLength="100"></circle></svg>';
        ring.append(make('span', 'qs-ring-number'), make('span', 'qs-ring-word', 'seconds'));

        top.append(ring, questionText());

        if (state.question.image) {
            const picture = make('img', 'qs-picture');

            picture.src = state.question.image;
            picture.alt = '';
            top.append(picture);
        }

        state.question.answers.forEach((_, index) => grid.append(tile(index)));
        page.append(head(answered), top, grid);

        return page;
    }

    function drawReveal() {
        const page = make('section', 'qs-page qs-reveal');
        const bars = make('div', 'qs-bars');
        const grid = make('div', 'qs-tiles');
        const counts = state.counts ?? [];
        const most = Math.max(1, ...counts);
        const total = counts.reduce((sum, count) => sum + count, 0);

        state.question.answers.forEach((_, index) => {
            const answer = ANSWERS[index];
            const right = index === state.question.correct;
            const column = make('div', `qs-bar${right ? ' is-right' : ''}`);
            const fill = make('div', 'qs-bar-fill');

            fill.style.setProperty('--tile', answer.colour);
            fill.style.height = `${12 + Math.round(((counts[index] ?? 0) / most) * 138)}px`;
            column.style.setProperty('--ink', answer.ink);
            column.append(make('span', 'qs-bar-count', counts[index] ?? 0), fill);
            bars.append(column);

            const node = tile(index, right ? 'is-right' : 'is-dim');

            if (right) {
                node.append(make('span', 'qs-tile-badge', 'Correct'));
            }

            grid.append(node);
        });

        page.append(head(make('span', 'qs-pill', `${total} ${total === 1 ? 'answer' : 'answers'}`)), questionText(), bars, grid);

        return page;
    }

    /* -----------------------------------------------------------------
     | Leaderboard and podium
     * -------------------------------------------------------------- */

    function drawScores() {
        const page = make('section', 'qs-page qs-scores');
        const list = make('ol', 'qs-board');

        for (const player of state.top ?? []) {
            const row = make('li', `qs-row is-${Math.min(player.standing, 4)}`);
            const move = make('span', `qs-move${player.move > 0 ? ' is-up' : (player.move < 0 ? ' is-down' : '')}`, player.move > 0 ? '▲' : (player.move < 0 ? '▼' : '–'));

            move.setAttribute('aria-label', player.move > 0 ? 'moved up' : (player.move < 0 ? 'moved down' : 'same place'));
            row.append(
                make('span', 'qs-row-place', player.standing),
                avatar(config, player, 'qz-avatar qs-row-face'),
                make('span', 'qs-row-name', player.name),
                move,
                make('span', 'qs-row-gain', player.gain > 0 ? `+${points(player.gain)}` : ''),
                make('span', 'qs-row-score', points(player.score)),
            );
            list.append(row);
        }

        page.append(head(), make('h1', 'qs-heading', 'Leaderboard'), list);

        if (state.fastest) {
            const fastest = make('p', 'qs-fastest');

            fastest.append(make('span', 'qs-fastest-label', 'Fastest'), make('span', 'qs-fastest-name', state.fastest.name),
                make('span', 'qs-fastest-time', `${(state.fastest.ms / 1000).toFixed(1)} seconds`));
            page.append(fastest);
        }

        return page;
    }

    function drawPodium() {
        const page = make('section', 'qs-page qs-podium');
        const steps = make('div', 'qs-steps');
        const rest = make('div', 'qs-rest');
        const top = state.podium ?? [];
        const wins = state.prize_places ?? 3;

        // Second, first, third: the winner stands in the middle.
        for (const place of [2, 1, 3]) {
            const player = top.find((one) => one.standing === place);

            if (!player) {
                continue;
            }

            const step = make('div', `qs-step is-${place}`);

            step.append(
                avatar(config, player, 'qz-avatar qs-step-face'),
                make('p', 'qs-step-name', player.name),
                make('p', 'qs-step-score', `${points(player.score)} points`),
                make('div', 'qs-step-block', ordinal(place)),
            );
            steps.append(step);
        }

        for (const player of top.filter((one) => one.standing > 3)) {
            const pill = make('p', `qs-rest-pill${player.standing <= wins ? ' is-win' : ''}`);

            pill.append(make('span', 'qs-rest-place', ordinal(player.standing)), avatar(config, player, 'qz-avatar qz-avatar-s'),
                make('span', 'qs-rest-name', player.name), make('span', 'qs-rest-score', points(player.score)));
            rest.append(pill);
        }

        page.append(head(), make('h1', 'qs-heading', top.length ? 'Congratulations!' : 'The quiz is over'), steps, rest);

        return page;
    }

    /* -----------------------------------------------------------------
     | Drawing, and the parts that move in between
     * -------------------------------------------------------------- */

    function draw() {
        const now = screenNow();

        if (now !== shown) {
            shown = now;

            const kind = now.split(':')[0];

            stage.replaceChildren({
                gone: () => {
                    const page = make('section', 'qs-page qs-ready');

                    page.append(make('h1', 'qs-ready-title', 'This quiz is closed'));

                    return page;
                },
                lobby: drawLobby,
                ready: drawReady,
                question: drawQuestion,
                reveal: drawReveal,
                scores: drawScores,
                podium: drawPodium,
            }[kind]());
        }

        if (shown === 'lobby') {
            updateLobby();
        }

        const answered = stage.querySelector('[data-answered]');

        if (answered && state.answered !== undefined) {
            answered.textContent = `${state.answered} of ${state.players ?? 0} answered`;
        }

        tick();
    }

    function tick() {
        if (state.question) {
            const opens = stage.querySelector('[data-opens]');
            const ring = stage.querySelector('[data-ring]');

            if (opens) {
                opens.textContent = String(Math.max(1, Math.ceil(clock.until(state.question.opens_at) / 1000)));
            }

            if (ring) {
                const whole = Math.max(1, state.question.closes_at - state.question.opens_at);
                const left = clock.until(state.question.closes_at);

                ring.querySelector('.qs-ring-left').style.strokeDashoffset = String(100 - Math.max(0, Math.min(100, (left / whole) * 100)));
                ring.querySelector('.qs-ring-number').textContent = String(Math.ceil(left / 1000));
                ring.classList.toggle('is-low', left <= 5000);
            }
        }

        if (screenNow() !== shown) {
            draw();
        }
    }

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
        state = next;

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

        draw();
    }

    async function poll() {
        take(await ask(config.urls.state, null));
    }

    setInterval(tick, 100);
    setInterval(poll, 1000);
    take(state);
}
