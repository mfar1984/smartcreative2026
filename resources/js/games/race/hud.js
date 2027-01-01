/*
 | Everything drawn over the game that is not the game: place, lap, clock,
 | speed, what the car is carrying, the circuit from above, the countdown, and
 | the panels before and after a race.
 |
 | Plain DOM over the canvas, so text stays sharp while the scene behind it is
 | drawn small and stretched.
 */

/** A small picture for each thing a crate can hand out. */
export const ITEM_ART = {
    rocket: '<svg viewBox="0 0 40 40" aria-hidden="true"><path d="M8 32l5-11L27 7c3-1 5-1 6 0 1 1 1 3 0 6L19 27z"/><path d="M13 21l-6 1 5-7 5 1M19 27l-1 6 7-5-1-5"/><circle cx="25" cy="15" r="2.4"/></svg>',
    homing: '<svg viewBox="0 0 40 40" aria-hidden="true"><circle cx="20" cy="20" r="13"/><circle cx="20" cy="20" r="6"/><path d="M20 3v8M20 29v8M3 20h8M29 20h8"/></svg>',
    shield: '<svg viewBox="0 0 40 40" aria-hidden="true"><path d="M20 4l13 5v9c0 9-5 15-13 18C12 33 7 27 7 18V9z"/><path d="M14 20l4 4 8-9"/></svg>',
    boost: '<svg viewBox="0 0 40 40" aria-hidden="true"><path d="M6 30l11-10L6 10M19 30l11-10-11-10"/><path d="M33 12v16"/></svg>',
    mine: '<svg viewBox="0 0 40 40" aria-hidden="true"><circle cx="20" cy="21" r="9"/><circle cx="20" cy="21" r="2.5"/><path d="M20 6v6M20 30v5M6 21h5M29 21h5M10 11l4 4M30 11l-4 4M10 31l4-4M30 31l-4-4"/></svg>',
};

export function createHud(root, circuit) {
    const hud = el('div', 'rc-hud');

    hud.innerHTML = `
        <div class="rc-standing">
            <div class="rc-place"><b>–</b><span></span></div>
            <div class="rc-lap"></div>
        </div>
        <div class="rc-top">
            <div class="rc-clock">0:00.000</div>
            <div class="rc-feed"></div>
        </div>
        <canvas class="rc-map" width="300" height="300"></canvas>
        <div class="rc-speed"><b>0</b><span>km/h</span></div>
        <div class="rc-item"><span class="rc-item-art"></span><span class="rc-item-name"><span></span><small></small></span></div>
        <div class="rc-flash"></div>
        <div class="rc-banner" hidden></div>
        <div class="rc-lights" hidden><i></i><i></i><i></i></div>
        <div class="rc-debug"></div>
        <div class="rc-panel" hidden>
            <p class="rc-eyebrow"></p>
            <h1 class="rc-title"></h1>
            <p class="rc-note"></p>
            <div class="rc-body"></div>
            <button type="button" class="rc-go"></button>
            <p class="rc-hint"></p>
            <a class="rc-leave" hidden></a>
        </div>
    `;

    root.append(hud);

    const find = (selector) => hud.querySelector(selector);
    const clock = find('.rc-clock');
    const speed = find('.rc-speed b');
    const banner = find('.rc-banner');
    const lights = find('.rc-lights');
    const debug = find('.rc-debug');
    const panel = find('.rc-panel');
    const go = find('.rc-go');
    const placeNumber = find('.rc-place b');
    const placeOf = find('.rc-place span');
    const lap = find('.rc-lap');
    const feed = find('.rc-feed');
    const item = find('.rc-item');
    const flash = find('.rc-flash');
    const map = find('.rc-map');
    const ink = map.getContext('2d');

    let shownClock = '';
    let shownSpeed = -1;
    let shownPlace = '';
    let shownLap = '';
    let shownItem = '?';
    let feedTimer = 0;
    let flashTimer = 0;
    let onGo = () => {};

    go.addEventListener('click', () => onGo());

    /*
     | The circuit from above, drawn once onto a picture of its own and copied
     | under the dots each frame. Forward at the start line is up; left is
     | left, which in the driving model's numbers means x is turned round.
     */
    const SIZE = 300;
    const xs = circuit.points.map((point) => point[0]);
    const zs = circuit.points.map((point) => point[1]);
    const midX = (Math.min(...xs) + Math.max(...xs)) / 2;
    const midZ = (Math.min(...zs) + Math.max(...zs)) / 2;
    const reach = Math.max(Math.max(...xs) - Math.min(...xs), Math.max(...zs) - Math.min(...zs)) / 2 + circuit.half + 6;
    const scale = SIZE / 2 / reach;
    const mapX = (x) => SIZE / 2 - (x - midX) * scale;
    const mapY = (z) => SIZE / 2 - (z - midZ) * scale;
    const road = document.createElement('canvas');

    road.width = road.height = SIZE;

    const pen = road.getContext('2d');

    pen.lineJoin = 'round';
    pen.beginPath();
    circuit.points.forEach(([x, z], index) => (index ? pen.lineTo(mapX(x), mapY(z)) : pen.moveTo(mapX(x), mapY(z))));
    pen.closePath();
    pen.strokeStyle = 'rgba(255,255,255,0.9)';
    pen.lineWidth = Math.max(circuit.half * 2 * scale, 9);
    pen.stroke();
    pen.strokeStyle = '#1b2333';
    pen.lineWidth = Math.max(circuit.half * 2 * scale, 9) - 4;
    pen.stroke();

    // The start line.
    const line = circuit.pointAt(0);

    pen.fillStyle = '#fff';
    pen.fillRect(mapX(line.x) - 7, mapY(line.z) - 1.5, 14, 3);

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

        place(position, of) {
            const key = `${position}/${of}`;

            if (key !== shownPlace) {
                placeNumber.textContent = ordinal(position);
                placeNumber.classList.toggle('is-first', position === 1);
                placeOf.textContent = `of ${of}`;
                shownPlace = key;
            }
        },

        lap(number, of) {
            const text = `LAP ${Math.min(number, of)} / ${of}`;

            if (text !== shownLap) {
                lap.textContent = text;
                shownLap = text;
            }
        },

        /** @param key  one of ITEM_ART's, or null for an empty slot */
        item(key, name) {
            if (key === shownItem) {
                return;
            }

            shownItem = key;
            item.classList.toggle('is-held', Boolean(key));
            find('.rc-item-art').innerHTML = key ? ITEM_ART[key] : ITEM_ART.rocket;
            find('.rc-item-name span').textContent = key ? name : 'No weapon';
            find('.rc-item-name small').textContent = key ? 'SPACE TO USE' : 'DRIVE THROUGH A CRATE';
        },

        /** A line under the clock that goes away by itself. `tone` is 'good', 'bad' or ''. */
        feed(text, tone = '') {
            feed.textContent = text;
            feed.className = 'rc-feed is-on' + (tone ? ` is-${tone}` : '');
            clearTimeout(feedTimer);
            feedTimer = setTimeout(() => feed.classList.remove('is-on'), 2200);
        },

        /** The edge of the screen lights up for a moment: red for a hit, blue for a shield. */
        flash(blue = false) {
            flash.classList.toggle('is-blue', blue);
            flash.classList.add('is-on');
            clearTimeout(flashTimer);
            flashTimer = setTimeout(() => flash.classList.remove('is-on'), 60);
        },

        /** @param karts  the race's cars, the player first */
        map(karts) {
            ink.clearRect(0, 0, SIZE, SIZE);
            ink.drawImage(road, 0, 0);

            for (let index = karts.length - 1; index >= 0; index--) {
                const { x, z } = karts[index].car;

                ink.beginPath();
                ink.arc(mapX(x), mapY(z), index === 0 ? 9 : 6, 0, Math.PI * 2);
                ink.fillStyle = index === 0 ? '#f5a524' : '#e5e7eb';
                ink.fill();

                if (index === 0) {
                    ink.lineWidth = 3;
                    ink.strokeStyle = '#0b1220';
                    ink.stroke();
                }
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
         |                 `choices` are drop-downs under the rows:
         |                 [{ label, value, options: [[value, text]], change }].
         | @param action   called when the button is pressed
         */
        panel(content, action) {
            panel.hidden = false;
            find('.rc-eyebrow').textContent = content.eyebrow || '';
            find('.rc-title').textContent = content.title;
            find('.rc-note').textContent = content.note || '';
            find('.rc-hint').textContent = content.hint || '';
            go.hidden = !content.button;
            go.textContent = content.button || '';
            onGo = (content.button && action) || (() => {});

            const leave = find('.rc-leave');

            leave.hidden = !content.leave;
            leave.textContent = content.leave ? content.leave.text : '';

            if (content.leave) {
                leave.href = content.leave.href;
            } else {
                leave.removeAttribute('href');
            }

            const body = find('.rc-body');

            body.replaceChildren(
                ...(content.rows || []).map(([label, value, tone]) => {
                    const row = el('div', 'rc-row' + (tone ? ` is-${tone}` : ''));

                    row.append(el('span', '', label), el('b', '', value));

                    return row;
                }),
                ...(content.choices || []).map((choice) => {
                    const row = el('label', 'rc-row rc-choice');
                    const select = document.createElement('select');

                    for (const [value, text] of choice.options) {
                        const option = document.createElement('option');

                        option.value = value;
                        option.textContent = text;
                        option.selected = String(value) === String(choice.value);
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

/** 1 → "1st", 2 → "2nd", 11 → "11th", 23 → "23rd" */
export function ordinal(place) {
    if (!Number.isInteger(place)) {
        return '–';
    }

    const tens = place % 100;
    const suffix = tens >= 11 && tens <= 13 ? 'th' : ['th', 'st', 'nd', 'rd'][place % 10] || 'th';

    return place + suffix;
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
