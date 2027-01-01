/*
 | Touch driving: four buttons on the glass.
 |
 | Steer left, steer right, brake, fire. There is no accelerator: on touch the
 | car drives itself forward unless the brake is held. Three fingers at once is
 | a lot to ask of somebody playing for the first time, standing up, on their
 | own phone.
 |
 | Where the buttons sit is decided in CSS from the screen's orientation. This
 | file only knows which of them is being pressed.
 */

const BUTTONS = [
    { name: 'left', label: '◀' },
    { name: 'right', label: '▶' },
    { name: 'brake', label: 'BRAKE' },
    { name: 'fire', label: 'FIRE' },
];

export function createTouch(root) {
    const pad = document.createElement('div');

    pad.className = 'rc-touch';
    root.append(pad);

    // Which pointers are on which button. A button is down while any pointer is.
    const held = { left: new Set(), right: new Set(), brake: new Set(), fire: new Set() };
    const buttons = {};
    let used = false;
    let fired = false;

    for (const { name, label } of BUTTONS) {
        const button = document.createElement('button');

        button.type = 'button';
        button.className = `rc-pad rc-pad-${name}`;
        button.textContent = label;
        button.setAttribute('aria-label', name);
        pad.append(button);
        buttons[name] = button;

        const press = (event) => {
            event.preventDefault();
            used = true;

            if (name === 'fire' && held.fire.size === 0) {
                fired = true;
            }

            held[name].add(event.pointerId);
            button.classList.add('is-down');

            // Keep receiving this pointer's events even if the thumb slides off
            // the button, so a release outside it is still seen. A browser that
            // refuses is no worse off than one without capture.
            try {
                button.setPointerCapture(event.pointerId);
            } catch {
                // Nothing to do.
            }
        };

        const lift = (event) => {
            held[name].delete(event.pointerId);

            if (held[name].size === 0) {
                button.classList.remove('is-down');
            }
        };

        button.addEventListener('pointerdown', press);
        button.addEventListener('pointerup', lift);
        button.addEventListener('pointercancel', lift);
        button.addEventListener('lostpointercapture', lift);
        button.addEventListener('contextmenu', (event) => event.preventDefault());
    }

    return {
        read() {
            const brake = held.brake.size > 0;

            return {
                // Counted the way the road is: positive is to the left.
                steer: (held.left.size > 0 ? 1 : 0) - (held.right.size > 0 ? 1 : 0),
                throttle: brake ? 0 : 1,
                brake: brake ? 1 : 0,
            };
        },

        /** Whether FIRE was pressed since this was last asked. */
        takeFire() {
            const was = fired;

            fired = false;

            return was;
        },

        wasUsed: () => used,

        /** Let go of everything: the buttons move when the screen is turned. */
        release() {
            for (const name of Object.keys(held)) {
                held[name].clear();
            }

            fired = false;
            pad.querySelectorAll('.is-down').forEach((button) => button.classList.remove('is-down'));
        },

        show(visible) {
            pad.hidden = !visible;
        },

        /** Put what the car is carrying on the FIRE button. `svg` is its picture, or '' for nothing. */
        item(svg) {
            buttons.fire.classList.toggle('is-armed', Boolean(svg));
            buttons.fire.innerHTML = svg || 'FIRE';
        },
    };
}
