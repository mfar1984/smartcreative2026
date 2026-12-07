/*
 | Everything drawn over the game that is not the game: the clock, the sectors,
 | the speed, the countdown, and the panels before and after a run.
 |
 | Plain DOM over the canvas, so text stays sharp while the scene behind it is
 | drawn small and stretched.
 */

const SECTORS = 5;

export function createHud(root) {
    const hud = el('div', 'rl-hud');

    hud.innerHTML = `
        <div class="rl-top">
            <div class="rl-sectors">${'<span class="rl-sector"></span>'.repeat(SECTORS)}</div>
            <div class="rl-clock">0:00.000</div>
        </div>
        <div class="rl-speed"><b>0</b><span>km/h</span></div>
        <div class="rl-banner" hidden></div>
        <div class="rl-lights" hidden><i></i><i></i><i></i></div>
        <div class="rl-debug"></div>
        <div class="rl-panel" hidden>
            <p class="rl-eyebrow"></p>
            <h1 class="rl-title"></h1>
            <p class="rl-note"></p>
            <div class="rl-body"></div>
            <button type="button" class="rl-go"></button>
            <p class="rl-hint"></p>
            <a class="rl-leave" hidden></a>
        </div>
    `;

    root.append(hud);

    const find = (selector) => hud.querySelector(selector);
    const clock = find('.rl-clock');
    const speed = find('.rl-speed b');
    const banner = find('.rl-banner');
    const lights = find('.rl-lights');
    const debug = find('.rl-debug');
    const panel = find('.rl-panel');
    const go = find('.rl-go');
    const sectors = [...hud.querySelectorAll('.rl-sector')];

    let shownClock = '';
    let shownSpeed = -1;
    let onGo = () => {};

    go.addEventListener('click', () => onGo());

    return {
        /** Only touches the DOM when the text actually changes. */
        clock(ms) {
            const text = formatTime(ms);

            if (text !== shownClock) {
                clock.textContent = text;
                shownClock = text;
            }
        },

        speed(metresPerSecond) {
            const kmh = Math.round(Math.abs(metresPerSecond) * 3.6);

            if (kmh !== shownSpeed) {
                speed.textContent = kmh;
                shownSpeed = kmh;
            }
        },

        /**
         | Fill a sector in as it is crossed.
         |
         | @param delta  ms against the best run so far, or null when there is none
         */
        sector(index, ms, delta) {
            const chip = sectors[index];

            chip.textContent = delta === null ? formatTime(ms) : formatDelta(delta);
            chip.className = 'rl-sector ' + (delta === null ? 'is-set' : delta <= 0 ? 'is-up' : 'is-down');
        },

        clearSectors() {
            for (const chip of sectors) {
                chip.textContent = '';
                chip.className = 'rl-sector';
            }
        },

        banner(text) {
            banner.hidden = !text;
            banner.textContent = text || '';
        },

        /** @param lit  how many of the three start lights are on; -1 hides them */
        lights(lit) {
            lights.hidden = lit < 0;

            [...lights.children].forEach((light, index) => light.classList.toggle('is-lit', index < lit));
        },

        debug(text) {
            debug.textContent = text;
        },

        /**
         | @param content  { eyebrow, title, note, rows: [[label, value, tone]], choices, button, hint, leave: { text, href } }
         |                 `note` is a sentence or two under the title. With no
         |                 `button` the panel has none, for a moment the player
         |                 can only wait through. `leave` is a plain link out.
         |                 `choices` are drop-downs under the rows (Test Drive
         |                 only): [{ label, value, options: [[value, text]], change }].
         | @param action   called when the button is pressed
         */
        panel(content, action) {
            panel.hidden = false;
            find('.rl-eyebrow').textContent = content.eyebrow || '';
            find('.rl-title').textContent = content.title;
            find('.rl-note').textContent = content.note || '';
            find('.rl-hint').textContent = content.hint || '';
            go.hidden = !content.button;
            go.textContent = content.button || '';
            onGo = (content.button && action) || (() => {});

            const leave = find('.rl-leave');

            leave.hidden = !content.leave;
            leave.textContent = content.leave ? content.leave.text : '';

            if (content.leave) {
                leave.href = content.leave.href;
            } else {
                leave.removeAttribute('href');
            }

            const body = find('.rl-body');

            body.replaceChildren(
                ...(content.rows || []).map(([label, value, tone]) => {
                    const row = el('div', 'rl-row' + (tone ? ` is-${tone}` : ''));

                    row.append(el('span', '', label), el('b', '', value));

                    return row;
                }),
                ...(content.choices || []).map((choice) => {
                    const row = el('label', 'rl-row rl-choice');
                    const select = document.createElement('select');

                    for (const [value, text] of choice.options) {
                        const option = document.createElement('option');

                        option.value = value;
                        option.textContent = text;
                        option.selected = value === choice.value;
                        select.append(option);
                    }

                    select.addEventListener('change', () => choice.change(select.value));
                    row.append(el('span', '', choice.label), select);

                    return row;
                }),
            );
        },

        hidePanel() {
            panel.hidden = true;
        },

        panelOpen: () => !panel.hidden,
        pressGo: () => onGo(),
    };
}

/** 82917 → "1:22.917" */
export function formatTime(ms) {
    const whole = Math.max(0, Math.round(ms));
    const minutes = Math.floor(whole / 60000);
    const seconds = Math.floor((whole % 60000) / 1000);
    const thousandths = whole % 1000;

    return `${minutes}:${String(seconds).padStart(2, '0')}.${String(thousandths).padStart(3, '0')}`;
}

/** -1234 → "−1.234", 250 → "+0.250" */
export function formatDelta(ms) {
    const sign = ms <= 0 ? '−' : '+';

    return sign + (Math.abs(ms) / 1000).toFixed(3);
}

function el(tag, className, text) {
    const node = document.createElement(tag);

    if (className) {
        node.className = className;
    }

    if (text !== undefined) {
        node.textContent = text;
    }

    return node;
}
