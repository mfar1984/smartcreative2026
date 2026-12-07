/*
 | Keyboard driving: arrows or WASD, Space for the handbrake.
 |
 | Reports which keys are down and nothing more. Winding the steering on and off
 | is the driving model's job, so a keyboard and a touch screen feel the same.
 */

const STEER_LEFT = ['ArrowLeft', 'KeyA'];
const STEER_RIGHT = ['ArrowRight', 'KeyD'];
const THROTTLE = ['ArrowUp', 'KeyW'];
const BRAKE = ['ArrowDown', 'KeyS'];
const HANDBRAKE = ['Space'];

const DRIVING = [...STEER_LEFT, ...STEER_RIGHT, ...THROTTLE, ...BRAKE, ...HANDBRAKE];

export function createKeyboard(target = window) {
    const down = new Set();
    let used = false;

    target.addEventListener('keydown', (event) => {
        if (DRIVING.includes(event.code)) {
            // Arrows and Space would otherwise scroll the page under the game.
            event.preventDefault();
            down.add(event.code);
            used = true;
        }
    });

    target.addEventListener('keyup', (event) => down.delete(event.code));

    // A key held while the window loses focus never sends its keyup.
    target.addEventListener('blur', () => down.clear());

    const any = (codes) => codes.some((code) => down.has(code));

    return {
        read() {
            return {
                steer: (any(STEER_RIGHT) ? 1 : 0) - (any(STEER_LEFT) ? 1 : 0),
                throttle: any(THROTTLE) ? 1 : 0,
                brake: any(BRAKE) ? 1 : 0,
                handbrake: any(HANDBRAKE),
            };
        },
        wasUsed: () => used,
        release: () => down.clear(),
    };
}
