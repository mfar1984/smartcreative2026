/*
 | The puzzle's sounds: picking a piece up, a piece locking, the countdown and
 | the finish.
 |
 | All of it is made here from plain tones. There is no sound file to load and
 | nobody's recording is used.
 |
 | Browsers allow no sound until the page has been touched, so nothing is built
 | until unlock() is called from a tap or a key.
 */

const STORE_KEY = 'puzzle-sound';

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

        pick() {
            tone(520, 0.05, { type: 'triangle', gain: 0.05 });
        },

        /** A piece dropped, but not in its place. */
        miss() {
            tone(190, 0.07, { type: 'triangle', gain: 0.05, slideTo: 150 });
        },

        lock() {
            tone(660, 0.07, { type: 'triangle', gain: 0.11 });
            tone(990, 0.1, { type: 'sine', gain: 0.09, delay: 0.05 });
        },

        beep(high) {
            tone(high ? 880 : 440, high ? 0.3 : 0.14, { type: 'square', gain: 0.07 });
        },

        finish() {
            [523, 659, 784, 1047].forEach((frequency, index) => {
                tone(frequency, 0.22, { type: 'triangle', gain: 0.11, delay: index * 0.11 });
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
