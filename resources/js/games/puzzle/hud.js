/*
 | Everything on the puzzle's page that is not the puzzle: the bar across the
 | top, the countdown, and the panels before and after a run.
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

/** 480000 → "8:00". */
export function formatLimit(ms) {
    const total = Math.max(0, Math.round(ms / 1000));

    return `${Math.floor(total / 60)}:${String(total % 60).padStart(2, '0')}`;
}

export function createHud(root) {
    root.classList.add('pz');

    const canvas = element('canvas', 'pz-canvas');
    const bar = element('div', 'pz-bar');
    const quit = element('button', 'pz-btn pz-quit', '✕');
    const clock = element('div', 'pz-clock');
    const time = element('span', 'pz-time', '0:00.0');
    const limit = element('span', 'pz-limit');
    const count = element('div', 'pz-count');
    const sound = element('button', 'pz-btn pz-sound');
    const number = element('div', 'pz-number');
    const banner = element('div', 'pz-banner');
    const controls = element('div', 'pz-controls');
    const panel = element('div', 'pz-panel');

    quit.type = 'button';
    quit.setAttribute('aria-label', 'Give up');
    sound.type = 'button';
    number.hidden = true;
    banner.hidden = true;
    controls.hidden = true;
    panel.hidden = true;
    quit.hidden = true;

    clock.append(time, limit);
    bar.append(quit, clock, count, sound);
    root.append(canvas, bar, banner, controls, number, panel);

    let lastTime = '';

    return {
        canvas,

        /** How tall the bar is, so the board can start under it. */
        barHeight: () => bar.getBoundingClientRect().height || 52,

        onQuit(handler) {
            quit.addEventListener('click', handler);
        },

        onSound(handler) {
            sound.addEventListener('click', handler);
        },

        showQuit(show) {
            quit.hidden = !show;
        },

        setSound(muted) {
            sound.textContent = muted ? '🔇' : '🔊';
            sound.setAttribute('aria-label', muted ? 'Turn sound on' : 'Turn sound off');
            sound.setAttribute('aria-pressed', muted ? 'true' : 'false');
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

        setCount(done, total) {
            count.textContent = `${done} / ${total}`;
        },

        /** The big number of the countdown; null takes it away. */
        number(text) {
            number.hidden = text === null;
            number.textContent = text ?? '';
        },

        /** One line under the bar, for a replay: whose run, and what was made of it. */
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

            return (buttons || []).map((button) => {
                const node = element('button', 'pz-button pz-button--quiet', button.text);

                node.type = 'button';
                node.addEventListener('click', () => button.onClick(node));
                controls.append(node);

                return node;
            });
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
         | @param content.warning  a paragraph that stands out
         | @param content.choices  [{ label, value, options: [[value, text], …], onChange }]
         | @param content.primary  { text, onClick }
         | @param content.second   { text, onClick }
         | @param content.leave    { text, href }
         */
        panel(content) {
            const card = element('div', 'pz-card');

            if (content.eyebrow) {
                card.append(element('p', 'pz-eyebrow', content.eyebrow));
            }

            card.append(element('h1', 'pz-title', content.title));

            if (content.big) {
                card.append(element('p', 'pz-big', content.big));
            }

            for (const line of content.lines || []) {
                card.append(element('p', 'pz-line', line));
            }

            if (content.facts && content.facts.length) {
                const list = element('dl', 'pz-facts');

                for (const [label, value] of content.facts) {
                    list.append(element('dt', null, label), element('dd', null, value));
                }

                card.append(list);
            }

            if (content.warning) {
                card.append(element('p', 'pz-warning', content.warning));
            }

            for (const choice of content.choices || []) {
                const label = element('label', 'pz-choice');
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

            const actions = element('div', 'pz-actions');

            if (content.primary) {
                const button = element('button', 'pz-button', content.primary.text);

                button.type = 'button';
                button.addEventListener('click', () => {
                    button.disabled = true;
                    content.primary.onClick();
                });
                actions.append(button);
            }

            if (content.second) {
                const button = element('button', 'pz-button pz-button--quiet', content.second.text);

                button.type = 'button';
                button.addEventListener('click', content.second.onClick);
                actions.append(button);
            }

            if (content.leave) {
                const link = element('a', 'pz-button pz-button--quiet', content.leave.text);

                link.href = content.leave.href;
                actions.append(link);
            }

            card.append(actions);
            panel.replaceChildren(card);
            panel.hidden = false;
        },
    };
}
