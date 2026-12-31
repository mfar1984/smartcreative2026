/*
 | The table a game of Smart Words is played at: the board, the two players,
 | the hand and the buttons, and on a wide screen the words played so far.
 |
 | It draws what it is told (setView) and reports what the player does (the
 | handlers). It keeps to itself only what belongs to a turn that has not been
 | played yet: where the letters of the hand have been put down, their order
 | in the hand, and which are marked to be changed. It does not know whether
 | the game is against the computer or another person.
 |
 | Putting a letter down: tap it in the hand and then tap a square, or drag
 | it there. Tap a letter on the board that is not played yet to take it back.
 */
import { HAND, LANGUAGES, MESSAGES, judge, layout, values } from '../core/rules.js';

const SVG = (inner) => `<svg aria-hidden="true" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">${inner}</svg>`;

const ICONS = {
    back: SVG('<path d="M15 5l-7 7 7 7"></path>'),
    zoom: SVG('<circle cx="11" cy="11" r="6.5"></circle><path d="M16 16l4.5 4.5M11 8.5v5M8.5 11h5"></path>'),
    flag: SVG('<path d="M5 21V4M5 4h11l-2 4 2 4H5"></path>'),
    swap: SVG('<path d="M4 8h14l-3.5-3.5M20 16H6l3.5 3.5"></path>'),
    pass: SVG('<path d="M5 5l8 7-8 7zM18 5v14"></path>'),
    shuffle: SVG('<path d="M3 7h4l10 10h4M3 17h4l3-3M14 10l3-3h4M18.5 4.5L21 7l-2.5 2.5M18.5 14.5L21 17l-2.5 2.5"></path>'),
    undo: SVG('<path d="M8 5L4 9l4 4"></path><path d="M4 9h10a5 5 0 0 1 0 10h-3"></path>'),
    bag: SVG('<path d="M7 9h10l1.5 10.5h-13zM9 9V7.5a3 3 0 0 1 6 0V9"></path>'),
    star: '<svg aria-hidden="true" viewBox="0 0 24 24"><path fill="currentColor" d="M12 2.5l2.9 6 6.6.9-4.8 4.6 1.2 6.5L12 17.4 6.1 20.5l1.2-6.5L2.5 9.4l6.6-.9z"></path></svg>',
};

const BONUS_LABEL = { L2: 'L×2', L3: 'L×3', W2: 'W×2', W3: 'W×3' };
const BONUS_NAME = { L2: 'Letter ×2', L3: 'Letter ×3', W2: 'Word ×2', W3: 'Word ×3' };

/** How far a finger has to move before a press is a drag and not a tap. */
const DRAG_FROM_PX = 8;

function el(tag, props = {}, ...children) {
    const node = document.createElement(tag);

    for (const [key, value] of Object.entries(props)) {
        if (value === null || value === undefined || value === false) {
            continue;
        }

        if (key === 'class') {
            node.className = value;
        } else if (key === 'text') {
            node.textContent = value;
        } else if (key === 'html') {
            // Only ever the icons above: nothing a player or staff typed.
            node.innerHTML = value;
        } else if (key.startsWith('on')) {
            node.addEventListener(key.slice(2), value);
        } else {
            node.setAttribute(key, value === true ? '' : String(value));
        }
    }

    for (const child of children.flat(Infinity)) {
        if (child !== null && child !== undefined && child !== false) {
            node.append(child);
        }
    }

    return node;
}

/** 461000 → "7:41". */
export function formatClock(ms) {
    const total = Math.max(0, Math.ceil(ms / 1000));

    return `${Math.floor(total / 60)}:${String(total % 60).padStart(2, '0')}`;
}

export function createTable(root, handlers = {}) {
    let view = null;
    let viewAt = 0;

    // The hand in the order the player keeps it: [{ id, letter }]. An id stays with its letter while it is held.
    let slots = [];
    let nextId = 1;
    // Letters put down this turn: square => slot id.
    const pending = new Map();
    let picked = null;
    let swapping = false;
    const marked = new Set();
    let busy = false;
    let bad = false;
    let alert = null;
    let zoom = false;
    let drag = null;
    let stale = false;
    let panelSpec = null;

    root.replaceChildren();
    root.classList.add('sw');

    const titleEl = el('div', { class: 'sw-title' });
    const subEl = el('div', { class: 'sw-sub' });
    const backEl = el('a', { class: 'sw-icon', href: '#', html: ICONS.back });
    const zoomEl = el('button', { class: 'sw-icon', type: 'button', 'data-act': 'zoom', 'aria-label': 'Make the board bigger', 'aria-pressed': 'false', html: ICONS.zoom, onclick: () => { zoom = !zoom; draw(); } });
    const flagEl = el('button', { class: 'sw-icon', type: 'button', 'aria-label': 'Give up this game', html: ICONS.flag, onclick: askResign });
    const playersEl = el('div', { class: 'sw-players' });
    const boardEl = el('div', { class: 'sw-board' });
    const wrapEl = el('div', { class: 'sw-board-wrap' }, boardEl);
    const infoEl = el('div', { class: 'sw-info', 'aria-live': 'polite' });
    const alertEl = el('div', { class: 'sw-alert', role: 'alert', hidden: true });
    const rackEl = el('div', { class: 'sw-rack', 'aria-label': 'Your letters' });
    const actionsEl = el('div', { class: 'sw-actions' });
    const hintEl = el('p', { class: 'sw-hint' });
    const sideEl = el('aside', { class: 'sw-side' });
    const veilEl = el('div', { class: 'sw-veil', hidden: true });

    root.append(
        el('header', { class: 'sw-top' }, backEl, el('div', { class: 'sw-heading' }, titleEl, subEl), zoomEl, flagEl),
        el('div', { class: 'sw-body' }, el('div', { class: 'sw-main' }, playersEl, wrapEl, infoEl, alertEl, rackEl, actionsEl, hintEl), sideEl),
        veilEl,
    );

    /* -------------------------------------------------------------------
     | The hand
     ------------------------------------------------------------------- */

    const tally = (letters) => {
        const counts = {};

        for (const letter of letters) {
            counts[letter] = (counts[letter] ?? 0) + 1;
        }

        return counts;
    };

    /** Bring the hand kept here in line with the hand the game says is held, moving as little as possible. */
    function takeHand(letters) {
        const want = tally(letters ?? '');
        const kept = [];

        for (const slot of slots) {
            if (want[slot.letter] > 0) {
                want[slot.letter]--;
                kept.push(slot);
            }
        }

        const keptIds = new Set(kept.map((slot) => slot.id));

        for (const [square, id] of pending) {
            if (!keptIds.has(id)) {
                pending.delete(square);
            }
        }

        for (const [letter, count] of Object.entries(want)) {
            for (let i = 0; i < count; i++) {
                kept.push({ id: nextId++, letter });
            }
        }

        slots = kept;

        if (picked !== null && !slots.some((slot) => slot.id === picked)) {
            picked = null;
        }

        for (const id of marked) {
            if (!slots.some((slot) => slot.id === id)) {
                marked.delete(id);
            }
        }
    }

    const slotOf = (id) => slots.find((slot) => slot.id === id);
    const isDown = (id) => [...pending.values()].includes(id);

    const pendingTiles = () => [...pending].map(([square, id]) => [Math.floor(square / view.size), square % view.size, slotOf(id).letter]);

    function recall() {
        pending.clear();
        picked = null;
    }

    /* -------------------------------------------------------------------
     | Drawing
     ------------------------------------------------------------------- */

    function tile(letter, props = {}) {
        return el('div', { class: 'sw-tile', ...props }, letter, el('i', { text: String(values(view.language)[letter] ?? 0) }));
    }

    function drawPlayers() {
        playersEl.replaceChildren(...view.players.map((player, index) => el('div', { class: 'sw-player', 'data-on': player.on ? 'true' : 'false' },
            el('div', { class: 'sw-face' }, player.icon ? el('img', { src: player.icon, alt: '' }) : (player.name || '?').trim().charAt(0).toUpperCase()),
            el('div', { class: 'sw-who' }, el('div', { class: 'sw-name', text: player.name }), el('div', { class: 'sw-tag', text: player.tag ?? '' })),
            el('div', { class: 'sw-score' },
                el('div', { class: 'sw-points', text: String(player.score) }),
                player.clockMs === null || player.clockMs === undefined ? null : el('div', { class: 'sw-clock', 'data-clock': index }),
            ),
        )));

        tick();
    }

    function tick() {
        if (!view) {
            return;
        }

        view.players.forEach((player, index) => {
            const node = playersEl.querySelector(`[data-clock="${index}"]`);

            if (!node) {
                return;
            }

            const left = player.clockMs - (player.ticking ? performance.now() - viewAt : 0);

            node.textContent = formatClock(left);
            node.dataset.low = left < 60000 ? 'true' : 'false';
        });
    }

    function drawBoard() {
        const size = view.size;
        const bonuses = layout(size);
        const centre = Math.floor(size / 2) * size + Math.floor(size / 2);
        const last = new Set((view.last ?? []).map(([row, column]) => row * size + column));
        const cells = [];

        for (let square = 0; square < size * size; square++) {
            const letter = view.board[square];
            const kind = bonuses[square];
            const cell = el('div', { class: 'sw-cell', 'data-square': square, 'data-bonus': kind });

            if (letter && letter !== '.') {
                cell.dataset.letter = letter;
                cell.append(tile(letter, { 'data-kind': last.has(square) ? 'last' : null }));
            } else if (pending.has(square)) {
                const slot = slotOf(pending.get(square));

                cell.append(tile(slot.letter, { 'data-kind': bad ? 'bad' : 'new', 'data-slot': slot.id, 'data-ghost': drag?.id === slot.id ? 'true' : null }));
            } else if (square === centre) {
                cell.innerHTML = ICONS.star;
            } else if (kind) {
                cell.textContent = BONUS_LABEL[kind];
            }

            cells.push(cell);
        }

        boardEl.style.setProperty('--n', String(size));
        boardEl.classList.toggle('sw-open', view.rack !== null);
        boardEl.replaceChildren(...cells);
        wrapEl.dataset.zoom = zoom ? 'true' : 'false';
        zoomEl.setAttribute('aria-pressed', zoom ? 'true' : 'false');
    }

    /** What the letters put down would make: { tiles, judged } or null when none are down. */
    function looked() {
        if (pending.size === 0) {
            return null;
        }

        const tiles = pendingTiles();

        return { tiles, judged: judge(view.board, view.size, tiles, view.language, view.bonus) };
    }

    function drawInfo(now) {
        const bagEl = el('span', { class: 'sw-info-bag', html: ICONS.bag });

        bagEl.append(el('span', {}, el('b', { text: String(view.bag) }), view.bag === 1 ? ' letter left' : ' letters left'));

        if (now && !now.judged.error) {
            const [word] = now.judged.words[0];
            const extra = now.judged.words.length > 1 ? ` and ${now.judged.words.length - 1} more` : '';

            infoEl.replaceChildren(
                el('span', {}, el('span', { class: 'sw-word', text: word }), `${now.judged.score} points${extra}`),
                bagEl,
            );
        } else {
            infoEl.replaceChildren(el('span', { text: now ? MESSAGES[now.judged.error] : (view.info ?? '') }), bagEl);
        }

        alertEl.hidden = alert === null;

        if (alert) {
            alertEl.replaceChildren(el('b', { text: alert.strong }), alert.rest ? ` ${alert.rest}` : '');
        }
    }

    function drawRack() {
        rackEl.hidden = view.rack === null;

        if (view.rack === null) {
            return;
        }

        const tiles = [];

        for (let i = 0; i < HAND; i++) {
            const slot = slots[i];
            const slotEl = el('div', { class: 'sw-slot', 'data-place': i });

            if (slot && !isDown(slot.id)) {
                slotEl.append(tile(slot.letter, {
                    'data-slot': slot.id,
                    'data-picked': picked === slot.id ? 'true' : null,
                    'data-marked': marked.has(slot.id) ? 'true' : null,
                    'data-ghost': drag?.id === slot.id ? 'true' : null,
                    role: 'button',
                    tabindex: '0',
                    'aria-label': `Letter ${slot.letter}`,
                }));
            }

            tiles.push(slotEl);
        }

        rackEl.replaceChildren(...tiles);
    }

    function button(icon, text, onclick, disabled = false) {
        const node = el('button', { class: 'sw-btn', type: 'button', html: icon, onclick, disabled });

        node.append(text);

        return node;
    }

    function drawActions(now) {
        const playing = view.rack !== null && view.canAct;

        actionsEl.hidden = view.rack === null;
        hintEl.hidden = view.rack === null && !view.note;
        flagEl.hidden = !(playing && handlers.resign);

        if (view.rack === null) {
            hintEl.textContent = view.note ?? '';

            return;
        }

        const mine = playing && view.myTurn && !busy;

        if (swapping) {
            actionsEl.replaceChildren(
                button(ICONS.undo, 'Cancel', () => { swapping = false; marked.clear(); draw(); }),
                el('button', {
                    class: 'sw-btn sw-go', type: 'button', disabled: marked.size === 0 || !mine,
                    text: marked.size === 0 ? 'Swap' : `Swap ${marked.size}`,
                    onclick: doSwap,
                }),
            );
            hintEl.textContent = 'Tap the letters you want to change. Swapping uses your turn.';

            return;
        }

        const ready = now !== null && !now.judged.error;

        actionsEl.replaceChildren(
            pending.size > 0
                ? button(ICONS.undo, 'Take back', () => { recall(); alert = null; draw(); })
                : button(ICONS.swap, 'Swap', () => { swapping = true; picked = null; alert = null; draw(); }, !mine || !view.canSwap),
            button(ICONS.pass, 'Pass', askPass, !mine),
            button(ICONS.shuffle, 'Shuffle', shuffleHand),
            el('button', {
                class: 'sw-btn sw-go', type: 'button', disabled: !(mine && ready),
                text: busy ? 'Checking…' : ready ? `Play +${now.judged.score}` : 'Play',
                onclick: doPlay,
            }),
        );

        hintEl.textContent = view.note
            ?? (pending.size > 0
                ? 'The points are shown before you play. The word is checked when you press Play.'
                : 'Tap a letter, then tap a square. Or drag it. Tap a letter on the board to take it back.');
    }

    function drawSide() {
        const cards = [];

        if (view.sponsors?.length) {
            cards.push(el('section', { class: 'sw-card' }, el('h2', { text: 'With thanks to' }),
                el('div', { class: 'sw-sponsors' }, view.sponsors.map((one) => el('img', { src: one.url, alt: one.name })))));
        }

        const turns = view.turns ?? [];

        cards.push(el('section', { class: 'sw-card' }, el('h2', { text: view.counter ?? 'Words played' }),
            turns.length === 0
                ? el('p', { class: 'sw-empty', text: 'No word has been played yet.' })
                : el('ol', { class: 'sw-turns' }, turns.map((turn) => el('li', {},
                    el('span', { class: 'sw-t-who', text: turn.who }),
                    el('span', { class: 'sw-t-what', text: turn.what }),
                    el('span', { class: 'sw-t-pts', text: turn.pts }),
                )))));

        if (view.unseen !== null && view.unseen !== undefined) {
            const counts = tally(view.unseen);

            cards.push(el('section', { class: 'sw-card' }, el('h2', { text: view.rack === null ? 'Letters not on the board' : 'Letters you have not seen' }),
                Object.keys(counts).length === 0
                    ? el('p', { class: 'sw-empty', text: 'Every letter is out.' })
                    : el('div', { class: 'sw-unseen' }, Object.keys(counts).sort().map((letter) => el('span', {}, letter, el('i', { text: `×${counts[letter]}` }))))));
        }

        cards.push(el('section', { class: 'sw-card' }, el('h2', { text: 'Bonus squares' }),
            el('div', { class: 'sw-unseen' }, Object.entries(BONUS_NAME).map(([kind, name]) => el('span', {}, BONUS_LABEL[kind], el('i', { text: name }))))));

        sideEl.replaceChildren(...cards);

        const list = sideEl.querySelector('.sw-turns');

        if (list) {
            list.scrollTop = list.scrollHeight;
        }
    }

    function drawPanel() {
        veilEl.hidden = panelSpec === null;

        if (panelSpec === null) {
            veilEl.replaceChildren();

            return;
        }

        const spec = panelSpec;
        const buttons = [];

        if (spec.primary) {
            buttons.push(el('button', { class: 'sw-primary', type: 'button', text: spec.primary.text, onclick: spec.primary.onClick }));
        }

        if (spec.secondary) {
            buttons.push(el('button', { class: 'sw-second', type: 'button', text: spec.secondary.text, onclick: spec.secondary.onClick }));
        }

        if (spec.leave) {
            buttons.push(el('a', { class: 'sw-second', href: spec.leave.href, text: spec.leave.text }));
        }

        veilEl.replaceChildren(el('div', { class: 'sw-panel', role: 'dialog', 'aria-modal': 'true' },
            spec.eyebrow ? el('div', { class: 'sw-eyebrow', text: spec.eyebrow }) : null,
            el('h1', { text: spec.title }),
            spec.big ? el('div', { class: 'sw-big', text: spec.big }) : null,
            (spec.lines ?? []).map((line) => el('p', { class: 'sw-line', text: line })),
            spec.facts?.length ? el('dl', { class: 'sw-facts' }, spec.facts.map(([name, value]) => [el('dt', { text: name }), el('dd', { text: value })])) : null,
            buttons.length ? el('div', { class: 'sw-panel-btns' }, buttons) : null,
        ));

        veilEl.querySelector('button, a')?.focus();
    }

    function draw() {
        if (!view) {
            drawPanel();

            return;
        }

        // A redraw would pull the letter out from under the finger carrying it.
        if (drag?.moving) {
            stale = true;

            return;
        }

        const now = looked();

        root.dataset.look = view.look;
        root.dataset.screen = view.screen ? 'true' : 'false';
        titleEl.textContent = view.title ?? '';
        subEl.textContent = view.sub ?? `${LANGUAGES[view.language]} · ${view.size} × ${view.size}`;
        backEl.href = view.exitHref ?? '#';
        backEl.setAttribute('aria-label', view.exitLabel ?? 'Leave');
        backEl.hidden = !view.exitHref;

        drawPlayers();
        drawBoard();
        drawInfo(now);
        drawRack();
        drawActions(now);
        drawSide();
        drawPanel();
    }

    /* -------------------------------------------------------------------
     | What the player does
     ------------------------------------------------------------------- */

    const freeSquare = (square) => view.board[square] === '.' && !pending.has(square);

    function putDown(id, square) {
        for (const [at, held] of pending) {
            if (held === id) {
                pending.delete(at);
            }
        }

        pending.set(square, id);
        picked = null;
        alert = null;
    }

    function pickUp(id) {
        for (const [at, held] of pending) {
            if (held === id) {
                pending.delete(at);
            }
        }
    }

    function moveInHand(id, place) {
        const from = slots.findIndex((slot) => slot.id === id);

        if (from < 0 || place < 0) {
            return;
        }

        const [slot] = slots.splice(from, 1);

        slots.splice(Math.min(place, slots.length), 0, slot);
    }

    function shuffleHand() {
        const down = slots.filter((slot) => isDown(slot.id));
        const held = slots.filter((slot) => !isDown(slot.id));

        for (let i = held.length - 1; i > 0; i--) {
            const j = Math.floor(Math.random() * (i + 1));

            [held[i], held[j]] = [held[j], held[i]];
        }

        slots = [...held, ...down];
        picked = null;
        draw();
    }

    function tapped(id, onBoard) {
        if (onBoard) {
            pickUp(id);
        } else if (swapping) {
            marked.has(id) ? marked.delete(id) : marked.add(id);
        } else if (picked === id) {
            picked = null;
        } else if (picked !== null) {
            // Two letters of the hand tapped one after the other change places.
            const a = slots.findIndex((slot) => slot.id === picked);
            const b = slots.findIndex((slot) => slot.id === id);

            [slots[a], slots[b]] = [slots[b], slots[a]];
            picked = null;
        } else {
            picked = id;
        }

        draw();
    }

    function dropped(id, x, y) {
        const under = document.elementFromPoint(x, y);
        const cell = under?.closest?.('.sw-cell');
        const slotEl = under?.closest?.('.sw-slot');

        if (cell && boardEl.contains(cell) && !swapping) {
            const square = Number(cell.dataset.square);

            if (freeSquare(square) || pending.get(square) === id) {
                putDown(id, square);
            }
        } else if (slotEl || under?.closest?.('.sw-rack')) {
            pickUp(id);

            if (slotEl) {
                moveInHand(id, Number(slotEl.dataset.place));
            }
        }
    }

    function onPointerDown(event) {
        const node = event.target.closest?.('.sw-tile[data-slot]');

        if (!node || !view || view.rack === null || busy || (event.button !== undefined && event.button > 0)) {
            return;
        }

        drag = { id: Number(node.dataset.slot), onBoard: boardEl.contains(node), x: event.clientX, y: event.clientY, moving: false, pointer: event.pointerId, flying: null, node };
    }

    function onPointerMove(event) {
        if (!drag || event.pointerId !== drag.pointer) {
            return;
        }

        if (!drag.moving) {
            if (Math.hypot(event.clientX - drag.x, event.clientY - drag.y) < DRAG_FROM_PX || swapping) {
                return;
            }

            drag.flying = tile(slotOf(drag.id).letter, { class: 'sw-tile sw-flying' });
            root.append(drag.flying);
            // Marked where it lies, with no redraw: the letter under the finger has to stay in the page.
            drag.node.dataset.ghost = 'true';
            drag.moving = true;
        }

        drag.flying.style.left = `${event.clientX}px`;
        drag.flying.style.top = `${event.clientY}px`;

        boardEl.querySelector('[data-drop]')?.removeAttribute('data-drop');

        const cell = document.elementFromPoint(event.clientX, event.clientY)?.closest?.('.sw-cell');

        if (cell && boardEl.contains(cell) && freeSquare(Number(cell.dataset.square))) {
            cell.dataset.drop = 'true';
        }

        event.preventDefault();
    }

    function onPointerUp(event) {
        if (!drag || event.pointerId !== drag.pointer) {
            return;
        }

        const ended = drag;

        drag = null;
        ended.flying?.remove();

        if (ended.moving) {
            if (event.type !== 'pointercancel') {
                dropped(ended.id, event.clientX, event.clientY);
            }

            stale = false;
            draw();
        } else if (event.type !== 'pointercancel') {
            tapped(ended.id, ended.onBoard);
        }
    }

    root.addEventListener('pointerdown', onPointerDown);
    window.addEventListener('pointermove', onPointerMove, { passive: false });
    window.addEventListener('pointerup', onPointerUp);
    window.addEventListener('pointercancel', onPointerUp);

    // A square tapped with a letter of the hand picked: the letter goes there.
    boardEl.addEventListener('click', (event) => {
        const cell = event.target.closest('.sw-cell');

        if (!cell || !view || view.rack === null || picked === null || swapping || busy) {
            return;
        }

        const square = Number(cell.dataset.square);

        if (freeSquare(square)) {
            putDown(picked, square);
            draw();
        }
    });

    // For a keyboard: Enter or Space on a letter of the hand is a tap.
    rackEl.addEventListener('keydown', (event) => {
        const node = event.target.closest?.('.sw-tile[data-slot]');

        if (node && (event.key === 'Enter' || event.key === ' ')) {
            event.preventDefault();
            tapped(Number(node.dataset.slot), false);
        }
    });

    const wait = (ms) => new Promise((resolve) => setTimeout(resolve, ms));

    async function doPlay() {
        const now = looked();

        if (!now || now.judged.error || busy || !handlers.play) {
            return;
        }

        busy = true;
        alert = null;
        draw();

        const answer = await handlers.play(now.tiles);

        busy = false;

        if (answer?.made) {
            pending.clear();
        } else if (answer?.rejected?.length) {
            // Shown in red for a moment, then back in the hand.
            bad = true;
            alert = {
                strong: `${answer.rejected.join(', ')} is not in the word list.`,
                rest: answer.lost ? 'Your letters are back in your hand, and the turn is lost.' : 'Your letters are back in your hand. You keep your turn.',
            };
            draw();
            await wait(1300);
            bad = false;
            recall();
        } else {
            alert = { strong: answer?.message ?? 'That turn could not be played. Try again.' };
        }

        draw();
    }

    async function doSwap() {
        if (marked.size === 0 || busy || !handlers.swap) {
            return;
        }

        const letters = slots.filter((slot) => marked.has(slot.id)).map((slot) => slot.letter).join('');

        busy = true;
        recall();
        draw();

        const answer = await handlers.swap(letters);

        busy = false;
        swapping = false;
        marked.clear();
        alert = answer?.made ? null : { strong: answer?.message ?? 'The letters could not be changed. Try again.' };
        draw();
    }

    function askPass() {
        panelSpec = {
            title: 'Pass this turn?',
            lines: ['You make no word and the turn goes to the other side.'],
            primary: {
                text: 'Pass',
                onClick: async () => {
                    panelSpec = null;
                    busy = true;
                    recall();
                    draw();

                    const answer = await handlers.pass?.();

                    busy = false;
                    alert = answer?.made === false ? { strong: answer.message ?? 'The turn could not be passed. Try again.' } : null;
                    draw();
                },
            },
            secondary: { text: 'Keep playing', onClick: () => { panelSpec = null; draw(); } },
        };
        draw();
    }

    function askResign() {
        panelSpec = {
            title: 'Give up this game?',
            lines: [view?.resignNote ?? 'The game ends now and the other player wins it.'],
            primary: { text: 'Give up', onClick: () => { panelSpec = null; draw(); handlers.resign?.(); } },
            secondary: { text: 'Keep playing', onClick: () => { panelSpec = null; draw(); } },
        };
        draw();
    }

    const ticker = setInterval(tick, 500);

    return {
        /** Show the game as it now stands. */
        setView(next) {
            view = next;
            viewAt = performance.now();

            if (view.rack !== null) {
                takeHand(view.rack);
            } else {
                slots = [];
                pending.clear();
            }

            // A square the other side has just used cannot hold a letter put down early.
            for (const square of [...pending.keys()]) {
                if (view.board[square] !== '.') {
                    pending.delete(square);
                }
            }

            if (!view.canAct) {
                swapping = false;
                marked.clear();
            }

            draw();
        },

        /** A panel over the table, or null to take it away. */
        panel(spec) {
            panelSpec = spec;
            draw();
        },

        hasPanel: () => panelSpec !== null,

        /** A line in the red box over the hand, or null to clear it. */
        say(strong, rest = '') {
            alert = strong ? { strong, rest } : null;
            draw();
        },

        destroy() {
            clearInterval(ticker);
            root.removeEventListener('pointerdown', onPointerDown);
            window.removeEventListener('pointermove', onPointerMove);
            window.removeEventListener('pointerup', onPointerUp);
            window.removeEventListener('pointercancel', onPointerUp);
        },
    };
}
