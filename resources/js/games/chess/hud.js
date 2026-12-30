/*
 | Everything on the chess page that is not the board: the bar across the top,
 | the line of moves along the bottom, the countdown, the choice of piece when a
 | pawn reaches the far side, and the panels before and after a game.
 |
 | Built with elements and textContent only. A challenge's name and a player's
 | name are shown here, and neither may ever be read as markup.
 */

function element(tag, className, text) {
    const node = document.createElement(tag);

    if (className) {
        node.className = className;
    }

    if (text !== undefined && text !== null) {
        node.textContent = text;
    }

    return node;
}

function button(className, text, label) {
    const node = element('button', className, text);

    node.type = 'button';

    if (label) {
        node.setAttribute('aria-label', label);
    }

    return node;
}

/** 61234 → "1:01.2" while the clock runs. */
export function formatRunning(ms) {
    const total = Math.max(0, ms);
    const minutes = Math.floor(total / 60000);
    const seconds = Math.floor((total % 60000) / 1000);
    const tenths = Math.floor((total % 1000) / 100);

    return `${minutes}:${String(seconds).padStart(2, '0')}.${tenths}`;
}

/** 61234 → "1:01.234", the way a result is written. */
export function formatResult(ms) {
    const total = Math.max(0, Math.round(ms));
    const minutes = Math.floor(total / 60000);
    const seconds = Math.floor((total % 60000) / 1000);

    return `${minutes}:${String(seconds).padStart(2, '0')}.${String(total % 1000).padStart(3, '0')}`;
}

/** 600000 → "10:00". */
export function formatLimit(ms) {
    const total = Math.max(0, Math.round(ms / 1000));

    return `${Math.floor(total / 60)}:${String(total % 60).padStart(2, '0')}`;
}

export function createHud(root) {
    root.classList.add('cz');

    const stage = element('div', 'cz-stage');
    const solid = element('canvas', 'cz-canvas');
    const flat = element('canvas', 'cz-canvas');
    const bar = element('div', 'cz-bar');
    const quit = button('cz-btn', '✕', 'Give up');
    const clock = element('div', 'cz-clock');
    const time = element('span', 'cz-time', '0:00.0');
    const limit = element('span', 'cz-limit');
    const turn = element('div', 'cz-turn');
    const view = button('cz-btn cz-btn--wide', '2D');
    const sound = button('cz-btn');
    const foot = element('div', 'cz-foot');
    const moves = element('div', 'cz-moves');
    const number = element('div', 'cz-number');
    const banner = element('div', 'cz-banner');
    const controls = element('div', 'cz-controls');
    const choose = element('div', 'cz-choose');
    const panel = element('div', 'cz-panel');
    const plates = { top: plate('cz-plate cz-plate--top'), bottom: plate('cz-plate cz-plate--bottom') };

    function plate(className) {
        const node = element('div', className);
        const picture = element('img', 'cz-plate-icon');
        const name = element('span', 'cz-plate-name');
        const left = element('span', 'cz-plate-time', '0:00');

        picture.alt = '';
        node.hidden = true;
        node.append(picture, name, left);

        return { node, picture, name, left, text: '' };
    }

    for (const hidden of [number, banner, controls, choose, panel, quit, flat]) {
        hidden.hidden = true;
    }

    stage.append(solid, flat);
    clock.append(time, limit);
    bar.append(quit, clock, turn, view, sound);
    foot.append(moves);
    root.append(stage, bar, plates.top.node, plates.bottom.node, foot, banner, controls, number, choose, panel);

    let lastTime = '';

    return {
        /** The element the two boards are drawn in, and the two canvases. */
        stage,
        solid,
        flat,

        onQuit(handler) {
            quit.addEventListener('click', handler);
        },

        onSound(handler) {
            sound.addEventListener('click', handler);
        },

        onView(handler) {
            view.addEventListener('click', handler);
        },

        showQuit(show) {
            quit.hidden = !show;
        },

        setSound(muted) {
            sound.textContent = muted ? '🔇' : '🔊';
            sound.setAttribute('aria-label', muted ? 'Turn sound on' : 'Turn sound off');
            sound.setAttribute('aria-pressed', muted ? 'true' : 'false');
        },

        /**
         | Which board is showing. The button names the other one.
         |
         | @param only  true where there is no other board to change to
         */
        setView(isFlat, only = false) {
            solid.hidden = isFlat;
            flat.hidden = !isFlat;
            view.hidden = only;
            view.textContent = isFlat ? '3D' : '2D';
            view.setAttribute('aria-label', isFlat ? 'Show the board in 3D' : 'Show the board from above');
        },

        setClock(ms) {
            const text = formatRunning(ms);

            if (text !== lastTime) {
                time.textContent = text;
                lastTime = text;
            }
        },

        setFinal(ms) {
            lastTime = formatResult(ms);
            time.textContent = lastTime;
        },

        setLimit(ms) {
            limit.textContent = ms ? `Limit ${formatLimit(ms)}` : '';
        },

        /**
         | Two players, one above the board and one below, each with a clock.
         | The single clock in the bar is put away: here time counts down, twice.
         |
         | @param top, bottom  { name, icon } or null for a seat nobody is in
         */
        setPlayers(top, bottom) {
            root.classList.add('cz--match');
            clock.hidden = true;

            for (const [where, who] of [['top', top], ['bottom', bottom]]) {
                const one = plates[where];

                one.node.hidden = false;
                one.name.textContent = who?.name ?? 'Waiting…';
                one.picture.hidden = !who?.icon;

                if (who?.icon && one.picture.getAttribute('src') !== who.icon) {
                    one.picture.src = who.icon;
                }
            }
        },

        /**
         | What a player has left. Minutes and seconds; tenths in the last twenty seconds.
         |
         | @param running  it is this player's clock that is going
         */
        setPlayerClock(where, ms, running) {
            const one = plates[where];
            const left = Math.max(0, ms);
            const text = left < 20000 ? formatRunning(left) : formatLimit(Math.ceil(left / 1000) * 1000);

            if (text !== one.text) {
                one.left.textContent = text;
                one.text = text;
            }

            one.node.classList.toggle('cz-plate--running', running);
            one.node.classList.toggle('cz-plate--low', left < 20000);
        },

        /** Whose move it is, in a word or two. `alert` for check. */
        setTurn(text, alert = false) {
            turn.textContent = text ?? '';
            turn.classList.toggle('cz-turn--alert', alert);
        },

        /** The moves so far, as written on a score sheet. The latest are kept in sight. */
        setMoves(list) {
            const parts = [];

            for (let i = 0; i < list.length; i += 2) {
                parts.push(`${i / 2 + 1}. ${list[i]}${list[i + 1] ? ` ${list[i + 1]}` : ''}`);
            }

            moves.textContent = parts.length ? parts.join('   ') : 'Tap a piece, then tap where it goes. Drag the board to turn it.';
            moves.scrollLeft = moves.scrollWidth;
        },

        /** The big number of the countdown; null takes it away. */
        number(text) {
            number.hidden = text === null;
            number.textContent = text ?? '';
        },

        /** One line under the bar, for a replay: whose game, and what was made of it. */
        banner(text) {
            banner.hidden = !text;
            banner.textContent = text ?? '';
        },

        /**
         | Buttons along the bottom, for a replay.
         |
         | @param buttons  [{ text, onClick }], or null to take them away
         | @returns the button elements, so their text can be changed
         */
        controls(buttons) {
            controls.replaceChildren();
            controls.hidden = !buttons;
            foot.classList.toggle('cz-foot--raised', Boolean(buttons));

            return (buttons || []).map((one) => {
                const node = button('cz-button cz-button--quiet', one.text);

                node.addEventListener('click', () => one.onClick(node));
                controls.append(node);

                return node;
            });
        },

        /**
         | What a pawn that has reached the far side becomes.
         |
         | @param options  [[value, text], …]
         | @param onPick   called with the value chosen, or null when it is put back
         */
        choose(options, onPick) {
            const card = element('div', 'cz-choose-card');
            const done = (value) => {
                choose.hidden = true;
                choose.replaceChildren();
                onPick(value);
            };

            card.append(element('p', 'cz-eyebrow', 'The pawn becomes'));

            for (const [value, text] of options) {
                const node = button('cz-button', text);

                node.addEventListener('click', () => done(value));
                card.append(node);
            }

            const back = button('cz-button cz-button--quiet', 'Take the move back');

            back.addEventListener('click', () => done(null));
            card.append(back);
            choose.replaceChildren(card);
            choose.hidden = false;
        },

        hidePanel() {
            panel.hidden = true;
            panel.replaceChildren();
        },

        /**
         | @param content.eyebrow  small line above the title
         | @param content.title
         | @param content.big      one large figure: a time
         | @param content.lines    paragraphs
         | @param content.facts    [[label, value], …]
         | @param content.choices  [{ label, value, options: [[value, text], …], onChange }]
         | @param content.primary  { text, onClick }
         | @param content.second   { text, onClick }
         | @param content.leave    { text, href }
         */
        panel(content) {
            const card = element('div', 'cz-card');

            if (content.eyebrow) {
                card.append(element('p', 'cz-eyebrow', content.eyebrow));
            }

            card.append(element('h1', 'cz-title', content.title));

            if (content.big) {
                card.append(element('p', 'cz-big', content.big));
            }

            for (const line of content.lines || []) {
                card.append(element('p', 'cz-line', line));
            }

            if (content.facts && content.facts.length) {
                const list = element('dl', 'cz-facts');

                for (const [label, value] of content.facts) {
                    list.append(element('dt', null, label), element('dd', null, value));
                }

                card.append(list);
            }

            for (const choice of content.choices || []) {
                const label = element('label', 'cz-choice');
                const select = element('select');

                for (const [value, text] of choice.options) {
                    const option = element('option', null, text);

                    option.value = value;
                    option.selected = String(value) === String(choice.value);
                    select.append(option);
                }

                select.addEventListener('change', () => choice.onChange(select.value));
                label.append(element('span', null, choice.label), select);
                card.append(label);
            }

            const actions = element('div', 'cz-actions');

            if (content.primary) {
                const node = button('cz-button', content.primary.text);

                node.addEventListener('click', () => {
                    node.disabled = true;
                    content.primary.onClick();
                });
                actions.append(node);
            }

            if (content.second) {
                const node = button('cz-button cz-button--quiet', content.second.text);

                node.addEventListener('click', content.second.onClick);
                actions.append(node);
            }

            if (content.leave) {
                const link = element('a', 'cz-button cz-button--quiet', content.leave.text);

                link.href = content.leave.href;
                actions.append(link);
            }

            card.append(actions);
            panel.replaceChildren(card);
            panel.hidden = false;
        },
    };
}
