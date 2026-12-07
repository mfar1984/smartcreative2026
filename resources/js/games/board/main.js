/*
 | The boards of one challenge, kept fresh without reloading the page.
 |
 | Used by the public challenge page and by the big screen at the booth. Both
 | are the same thing to this file: an element that says where the feed is, the
 | first answer already written into the page, and places to put the parts.
 |
 |   <div data-games-board data-url="/games/…/board.json" data-me="…" data-rows="10">
 |       <script type="application/json" data-b="initial">{ … }</script>
 |       … elements marked data-b="…", and <template>s for the lines …
 |   </div>
 |
 | WHAT THIS FILE DOES NOT DO is decide how anything looks or reads. Every word
 | comes from the server, in the answer. Every class is in the page's own
 | templates, which are copied and filled in. So the page and the feed cannot
 | disagree, and a name can never become markup: it is only ever set as text.
 |
 | No websocket and nothing held open: the feed is asked again every few
 | seconds, at the interval the answer itself names.
 */
import { formatCountdown } from '../shared/clock.js';

/** The first ask comes soon after the page, so the clock is set by a fresh answer. */
const FIRST_ASK_MS = 2000;

/** After a countdown reaches nothing, ask early: the round has just changed. */
const AFTER_ZERO_MS = 2500;

/** Failed asks in a row before the page says it has lost touch. */
const FAILS_BEFORE_SAYING = 3;

/** A sample this far below the best one means the device's own clock was changed. */
const CLOCK_JUMP_MS = 15000;

/** The last minute of a countdown is drawn differently. */
const URGENT_MS = 60000;

/*
 | The server's clock, as read from this device, from answers that may be a few
 | seconds old.
 |
 | Every answer says what time it was on the server when it was sent. An answer
 | can only ever arrive LATE (it travelled; it may have been kept and handed out
 | again for a few seconds), never early. So each one makes the server's clock
 | look a little behind where it is, and never ahead, and the truest reading is
 | the furthest-ahead one seen. Taking the newest instead would make every
 | countdown jump back a few seconds whenever a kept answer came round.
 */
function steadyClock() {
    let offset = null;

    return {
        sync(reported) {
            if (!Number.isFinite(reported) || reported <= 0) {
                return;
            }

            const sample = reported - Date.now();

            if (offset === null || sample > offset || sample < offset - CLOCK_JUMP_MS) {
                offset = sample;
            }
        },

        now: () => Date.now() + (offset ?? 0),
    };
}

function mount(root) {
    const url = root.dataset.url;
    const me = root.dataset.me || null;
    const limit = Number(root.dataset.rows) > 0 ? Number(root.dataset.rows) : Infinity;

    const clock = steadyClock();
    const drawn = new Map();

    let countdown = null;
    let zeroSeenFor = null;
    let pageKey = null;
    let pollMs = 10000;
    let failures = 0;
    let timer = null;
    let lastAsked = 0;

    /* -----------------------------------------------------------------
     | Small tools
     * -------------------------------------------------------------- */

    const all = (name) => root.querySelectorAll(`[data-b="${name}"]`);

    function setText(name, value) {
        for (const element of all(name)) {
            element.textContent = value ?? '';
        }
    }

    function show(name, on) {
        for (const element of all(name)) {
            element.hidden = !on;
        }
    }

    /** Whether a part of the answer differs from what is on the page. Unchanged parts are left alone. */
    function changed(part, value) {
        const text = JSON.stringify(value ?? null);

        if (drawn.get(part) === text) {
            return false;
        }

        drawn.set(part, text);

        return true;
    }

    /** A copy of one of the page's templates, or null if the page has none by that name. */
    function copy(name) {
        const template = root.querySelector(`template[data-b="${name}"]`);

        return template?.content.firstElementChild?.cloneNode(true) ?? null;
    }

    /** Do something to the parts of a copied block marked data-g="name". */
    function part(block, name, work) {
        if (block.matches(`[data-g="${name}"]`)) {
            work(block);
        }

        for (const element of block.querySelectorAll(`[data-g="${name}"]`)) {
            work(element);
        }
    }

    /**
     | One line of a board: a copy of the template, with each cell marked
     | data-c="key" given that key's value AS TEXT.
     |
     | A cell with nothing to say shows a dash, unless it is marked data-optional,
     | in which case it is taken away altogether.
     */
    function line(templateName, values) {
        const node = copy(templateName);

        if (!node) {
            return null;
        }

        const cells = [...node.querySelectorAll('[data-c]')];

        if (node.matches('[data-c]')) {
            cells.push(node);
        }

        for (const cell of cells) {
            const value = values[cell.dataset.c];

            if (value === null || value === undefined || value === '') {
                if (cell.hasAttribute('data-optional')) {
                    cell.hidden = true;
                } else {
                    cell.textContent = '—';
                }
            } else {
                cell.textContent = String(value);
            }
        }

        if (values.rank !== undefined) {
            node.dataset.rank = String(values.rank);
        }

        // The viewer's own line. Names are unique, so the name is enough, and
        // the feed stays the same for everybody.
        if (me !== null && values.name === me) {
            node.dataset.me = '';

            for (const mark of node.querySelectorAll('[data-you]')) {
                mark.hidden = false;
            }
        }

        return node;
    }

    function lines(templateName, rows) {
        return rows.map((row) => line(templateName, row)).filter(Boolean);
    }

    function more(element, count) {
        element.hidden = count <= 0;
        element.textContent = count > 0 ? `and ${count} more` : '';
    }

    /* -----------------------------------------------------------------
     | Drawing an answer
     * -------------------------------------------------------------- */

    function drawHeadline(headline) {
        for (const element of all('kicker')) {
            element.textContent = headline.kicker;
            element.dataset.tone = headline.tone;
        }

        setText('title', headline.title);
        setText('detail', headline.detail);
    }

    function drawRound(round) {
        show('round', Boolean(round));
        show('no-round', !round);

        if (!round) {
            return;
        }

        setText('round-title', round.title);
        setText('round-note', round.note);

        for (const badge of all('round-badge')) {
            badge.textContent = round.badge;
            badge.dataset.state = round.state;
        }

        const several = round.games.length > 1;

        for (const holder of all('round-games')) {
            const blocks = round.games.map((game) => {
                const block = copy('game-template');

                if (!block) {
                    return null;
                }

                const rows = game.rows.slice(0, limit);

                // A round being played has no points yet, and a column of
                // dashes says nothing. The page's own styles take it away.
                block.dataset.points = rows.some((row) => row.points !== null) ? 'on' : 'off';

                part(block, 'name', (element) => {
                    element.textContent = game.name;
                    element.hidden = !several;
                });
                part(block, 'result-label', (element) => {
                    element.textContent = game.result_label;
                });
                part(block, 'rows', (element) => element.replaceChildren(...lines('round-row-template', rows)));
                part(block, 'table', (element) => {
                    element.hidden = rows.length === 0;
                });
                part(block, 'empty', (element) => {
                    element.hidden = rows.length > 0;
                });
                part(block, 'more', (element) => more(element, game.total - rows.length));

                return block;
            });

            holder.replaceChildren(...blocks.filter(Boolean));
        }
    }

    function drawLastRound(last) {
        show('last', Boolean(last));

        if (!last) {
            return;
        }

        setText('last-title', last.title);
        setText('last-note', last.note);
        show('last-provisional', last.provisional);

        for (const holder of all('last-places')) {
            holder.replaceChildren(...lines('place-template', last.places));
        }
    }

    function drawCumulative(cumulative) {
        const rows = cumulative.rows.slice(0, limit);

        setText('cumulative-note', cumulative.note);
        show('cumulative-table', rows.length > 0);
        show('cumulative-empty', rows.length === 0);

        for (const holder of all('cumulative-rows')) {
            holder.replaceChildren(...lines('cumulative-row-template', rows));
        }

        for (const element of all('cumulative-more')) {
            more(element, cumulative.total - rows.length);
        }
    }

    function draw(answer) {
        if (!answer || typeof answer !== 'object') {
            return;
        }

        clock.sync(answer.server_now);

        if (Number.isFinite(answer.poll_seconds)) {
            pollMs = Math.max(5, answer.poll_seconds) * 1000;
        }

        // The parts of the page outside the boards (how many runs somebody has
        // left, whether they may play) were written for one round. When the
        // round changes they are out of date, and the page says so.
        pageKey ??= answer.key;
        show('stale', answer.key !== pageKey);

        if (answer.headline && changed('headline', answer.headline)) {
            drawHeadline(answer.headline);
        }

        countdown = answer.countdown ?? null;
        show('countdown-box', countdown !== null);
        setText('countdown-label', countdown?.label);
        tick();

        if (changed('round', answer.round)) {
            drawRound(answer.round);
        }

        if (changed('last', answer.last_round)) {
            drawLastRound(answer.last_round);
        }

        if (answer.cumulative && changed('cumulative', answer.cumulative)) {
            drawCumulative(answer.cumulative);
        }
    }

    /* -----------------------------------------------------------------
     | The countdown
     * -------------------------------------------------------------- */

    function tick() {
        if (countdown === null) {
            return;
        }

        const left = Math.max(0, countdown.to - clock.now());
        const text = formatCountdown(left);

        for (const element of all('countdown')) {
            if (element.textContent !== text) {
                element.textContent = text;
            }

            element.toggleAttribute('data-urgent', left <= URGENT_MS);
        }

        // The moment it runs out is the moment everything on the page changes,
        // so do not wait for the next turn to come round.
        if (left === 0 && zeroSeenFor !== countdown.to) {
            zeroSeenFor = countdown.to;
            askIn(AFTER_ZERO_MS);
        }
    }

    /* -----------------------------------------------------------------
     | Asking again
     * -------------------------------------------------------------- */

    function askIn(ms) {
        clearTimeout(timer);
        timer = setTimeout(ask, ms);
    }

    async function ask() {
        clearTimeout(timer);

        // A tab nobody is looking at asks nothing. It asks the moment it is
        // looked at again (see below).
        if (document.hidden) {
            return;
        }

        lastAsked = Date.now();

        try {
            // No cookies: the feed is the same for everybody and needs to know
            // nothing about who is asking.
            const response = await fetch(url, {
                credentials: 'omit',
                headers: { Accept: 'application/json' },
            });

            if (!response.ok) {
                throw new Error(String(response.status));
            }

            draw(await response.json());

            failures = 0;
            show('offline', false);
        } catch {
            // What is on the page stays; it is only getting older. Said after a
            // few misses in a row, not at the first dropped request.
            failures += 1;
            show('offline', failures >= FAILS_BEFORE_SAYING);
        }

        askIn(pollMs);
    }

    /* -----------------------------------------------------------------
     | Start
     * -------------------------------------------------------------- */

    try {
        draw(JSON.parse(root.querySelector('script[data-b="initial"]').textContent));
    } catch {
        // No first answer in the page. The first ask will fill it in.
    }

    setInterval(tick, 250);

    if (url) {
        askIn(FIRST_ASK_MS);

        document.addEventListener('visibilitychange', () => {
            if (!document.hidden) {
                askIn(Date.now() - lastAsked >= pollMs ? 0 : pollMs);
            }
        });

        // Come back to with the Back button: what is on the page is as old as
        // when it was left.
        window.addEventListener('pageshow', (event) => {
            if (event.persisted) {
                askIn(0);
            }
        });
    }
}

for (const root of document.querySelectorAll('[data-games-board]')) {
    mount(root);
}
