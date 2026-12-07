/*
 | Touch driving: four buttons on the glass.
 |
 | Steer left, steer right, brake, handbrake. There is no accelerator: on touch
 | the car drives itself forward unless the brake is held. Three fingers at once
 | is a lot to ask of somebody playing for the first time, standing up, on their
 | own phone.
 |
 | Where the buttons sit is decided in CSS from the screen's orientation. This
 | file only knows which of them is being pressed.
 */

const BUTTONS = [
    { name: 'left', label: '◀' },
    { name: 'right', label: '▶' },
    { name: 'brake', label: 'BRAKE' },
    { name: 'handbrake', label: 'SLIDE' },
];

export function createTouch(root) {
    const pad = document.createElement('div');

    pad.className = 'rl-touch';
    root.append(pad);

    // Which pointers are on which button. A button is down while any pointer is.
    const held = { left: new Set(), right: new Set(), brake: new Set(), handbrake: new Set() };
    let used = false;

    for (const { name, label } of BUTTONS) {
        const button = document.createElement('button');

        button.type = 'button';
        button.className = `rl-pad rl-pad-${name}`;
        button.textContent = label;
        button.setAttribute('aria-label', name);
        pad.append(button);

        const press = (event) => {
            event.preventDefault();
            used = true;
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
                steer: (held.right.size > 0 ? 1 : 0) - (held.left.size > 0 ? 1 : 0),
                throttle: brake ? 0 : 1,
                brake: brake ? 1 : 0,
                handbrake: held.handbrake.size > 0,
            };
        },
        wasUsed: () => used,

        /*
         | Let go of everything.
         |
         | Called when the screen is turned. The buttons move, so a thumb that was
         | on "left" is now on nothing, and the pointerup that would have released
         | it may land on a different element or not arrive at all. Without this
         | the car steers one way until the button is found and tapped again.
         */
        release() {
            for (const name of Object.keys(held)) {
                held[name].clear();
            }

            pad.querySelectorAll('.is-down').forEach((button) => button.classList.remove('is-down'));
        },

        show(visible) {
            pad.hidden = !visible;
        },
    };
}
