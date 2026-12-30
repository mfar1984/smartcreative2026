/*
 | The chess game's sounds: a piece put down, a piece taken, check, the
 | countdown, and the end of the game either way.
 |
 | All of it is made here from plain tones. There is no sound file to load and
 | nobody's recording is used.
 |
 | Browsers allow no sound until the page has been touched, so nothing is built
 | until unlock() is called from a tap or a key.
 */

const STORE_KEY = 'chess-sound';

function storedMuted() {
    try {
        return localStorage.getItem(STORE_KEY) === 'off';
    } catch {
        return false;
    }
}

export function createSound() {
    let context = null;
    let muted = storedMuted();

    function tone(frequency, length, { type = 'sine', gain = 0.12, delay = 0, slideTo = null } = {}) {
        if (muted || context === null) {
            return;
        }

        const start = context.currentTime + delay;
        const oscillator = context.createOscillator();
        const volume = context.createGain();

        oscillator.type = type;
        oscillator.frequency.setValueAtTime(frequency, start);

        if (slideTo !== null) {
            oscillator.frequency.exponentialRampToValueAtTime(slideTo, start + length);
        }

        volume.gain.setValueAtTime(0.0001, start);
        volume.gain.exponentialRampToValueAtTime(gain, start + 0.008);
        volume.gain.exponentialRampToValueAtTime(0.0001, start + length);

        oscillator.connect(volume).connect(context.destination);
        oscillator.start(start);
        oscillator.stop(start + length + 0.02);
    }

    return {
        /** Call from a tap or a key press. Safe to call again. */
        unlock() {
            if (context === null) {
                const Context = window.AudioContext || window.webkitAudioContext;

                if (!Context) {
                    return;
                }

                try {
                    context = new Context();
                } catch {
                    context = null;

                    return;
                }
            }

            if (context.state === 'suspended') {
                context.resume().catch(() => {});
            }
        },

        /** A piece put down on an empty square. */
        move() {
            tone(300, 0.06, { type: 'triangle', gain: 0.1, slideTo: 210 });
        },

        /** A piece taken. */
        capture() {
            tone(360, 0.05, { type: 'square', gain: 0.06, slideTo: 180 });
            tone(170, 0.1, { type: 'triangle', gain: 0.1, delay: 0.04, slideTo: 110 });
        },

        check() {
            tone(740, 0.09, { type: 'triangle', gain: 0.09 });
            tone(990, 0.12, { type: 'triangle', gain: 0.08, delay: 0.08 });
        },

        beep(high) {
            tone(high ? 880 : 440, high ? 0.3 : 0.14, { type: 'square', gain: 0.07 });
        },

        /** The computer is mated. */
        win() {
            [523, 659, 784, 1047].forEach((frequency, index) => {
                tone(frequency, 0.22, { type: 'triangle', gain: 0.11, delay: index * 0.11 });
            });
        },

        /** Mated, drawn or out of time. */
        lose() {
            [392, 330, 262].forEach((frequency, index) => {
                tone(frequency, 0.26, { type: 'triangle', gain: 0.09, delay: index * 0.16 });
            });
        },

        toggle() {
            muted = !muted;

            try {
                localStorage.setItem(STORE_KEY, muted ? 'off' : 'on');
            } catch {
                // Storage is switched off. The choice lasts for this page.
            }

            return muted;
        },

        isMuted: () => muted,
    };
}
