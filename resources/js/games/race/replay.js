import { formatTime } from './hud.js';

/*
 | Replay: a recorded race played back on its circuit, for staff.
 |
 | Opened from the Leaderboard screen. The page carries the round's settings
 | and the race's recording; the player's car is moved along the recording and
 | nothing is asked of the server or driven again. Only the player's car was
 | recorded, so it is alone on the road: the computer's cars and the weapons
 | are not shown.
 |
 |   Space or a tap   pause and carry on
 |   1, 2, 4          speed
 |   R                from the start
 */

const SPEEDS = { Digit1: 1, Digit2: 2, Digit4: 4, Numpad1: 1, Numpad2: 2, Numpad4: 4 };

const VERDICTS = {
    accepted: 'Accepted',
    flagged: 'Flagged',
    rejected: 'Not counted',
    voided: 'Voided by staff',
};

/**
 | @param parts  { root, circuit, view, hud, config, say }
 */
export function playReplay({ root, circuit, view, hud, config, say }) {
    const info = config.replay || {};
    const trace = info.trace;
    const samples = Array.isArray(trace?.samples) ? trace.samples.filter((sample) => Array.isArray(sample) && sample.length >= 4) : [];

    if (samples.length < 2) {
        say(root, 'This race\'s recording cannot be played back.');

        return;
    }

    const duration = samples[samples.length - 1][0];
    const lapTimes = Array.isArray(trace.laps) ? trace.laps : [];
    const laps = config.game?.laps || lapTimes.length || 1;
    const kart = {
        carKey: trace.car || 'kart',
        driver: trace.driver || 'singa',
        paint: 'merah',
        number: 1,
        car: { x: 0, z: 0 },
    };
    // Nothing on the road but the crates, all of them there.
    const still = { step: 0, crates: circuit.crates.map(() => ({ back: 0 })), shots: [], mines: [] };
    const leave = config.urls?.exit ? { text: 'Back to the leaderboard', href: config.urls.exit } : undefined;
    const hint = 'Space or a tap pauses. 1, 2 and 4 set the speed. R starts again.';

    view.setField([kart]);
    hud.item(null, '');

    let state = 'ready'; // ready, playing, paused, done
    let ms = 0;
    let rate = 1;
    let last = performance.now();
    let at = 0; // the sample the replay is past
    let flashUntil = 0;

    showStart();
    requestAnimationFrame(frame);

    window.addEventListener('keydown', (event) => {
        if (event.repeat) {
            return;
        }

        if (event.code === 'Enter' && hud.panelOpen()) {
            event.preventDefault();
            hud.pressGo();
        } else if (event.code === 'Space') {
            event.preventDefault();

            if (hud.panelOpen()) {
                hud.pressGo();
            } else {
                toggle();
            }
        } else if (event.code === 'KeyR') {
            play();
        } else if (SPEEDS[event.code]) {
            rate = SPEEDS[event.code];
            flash(rate === 1 ? '' : `${rate}× speed`);
        }
    });

    // A tablet at the booth has no keyboard: a tap on the picture pauses.
    root.addEventListener('pointerdown', (event) => {
        if (!hud.panelOpen() && event.target.tagName === 'CANVAS') {
            toggle();
        }
    });

    function showStart() {
        state = 'ready';
        ms = 0;
        at = 0;
        view.snap();
        hud.panel(
            {
                eyebrow: 'Replay',
                title: info.player || 'Recorded race',
                rows: [
                    ['Challenge', info.challenge || '–'],
                    ['Round · run', `${info.round ?? '–'} · ${info.run ?? '–'}`],
                    ['Result', info.result || formatTime(duration)],
                    ['Checked', VERDICTS[info.verdict] || info.verdict || '–', info.verdict === 'accepted' ? 'up' : info.verdict ? 'down' : ''],
                    ...(Number.isInteger(trace.place) ? [['Against the computer', `${trace.place} of ${trace.field ?? '–'} (as the player's page told it)`]] : []),
                ],
                button: 'Play',
                hint: `${circuit.name}. The car follows the recording the server checked; the computer's cars are not shown. ${hint}`,
                leave,
            },
            play,
        );
    }

    function play() {
        state = 'playing';
        ms = 0;
        at = 0;
        hud.hidePanel();
        hud.banner('');
        view.snap();
    }

    function toggle() {
        if (state === 'playing') {
            state = 'paused';
            hud.banner('Paused');
        } else if (state === 'paused') {
            state = 'playing';
            hud.banner('');
        }
    }

    function finish() {
        state = 'done';
        hud.banner('');
        hud.panel(
            {
                eyebrow: 'Replay over',
                title: info.result || formatTime(duration),
                rows: [['Player', info.player || '–']],
                button: 'Watch Again',
                hint,
                leave,
            },
            play,
        );
    }

    function flash(text) {
        hud.banner(text);
        flashUntil = text ? performance.now() + 1200 : 0;
    }

    function frame(time) {
        requestAnimationFrame(frame);

        const gap = Math.min(Math.max(time - last, 0), 250);

        last = time;

        if (state === 'playing') {
            ms += gap * rate;

            if (ms >= duration) {
                ms = duration;
                finish();
            }
        }

        if (flashUntil && time > flashUntil && state === 'playing') {
            flashUntil = 0;
            hud.banner('');
        }

        draw(gap / 1000);
    }

    function draw(seconds) {
        while (at < samples.length - 2 && samples[at + 1][0] <= ms) {
            at++;
        }

        const a = samples[at];
        const b = samples[at + 1];
        const span = Math.max(b[0] - a[0], 1);
        const t = Math.min(Math.max((ms - a[0]) / span, 0), 1);
        const headingA = (a[3] * Math.PI) / 1800;
        let turn = (b[3] * Math.PI) / 1800 - headingA;

        while (turn > Math.PI) {
            turn -= Math.PI * 2;
        }

        while (turn < -Math.PI) {
            turn += Math.PI * 2;
        }

        const x = (a[1] + (b[1] - a[1]) * t) / 100;
        const z = (a[2] + (b[2] - a[2]) * t) / 100;
        const speed = state === 'playing' ? Math.hypot(b[1] - a[1], b[2] - a[2]) / 100 / (span / 1000) : 0;

        kart.car.x = x;
        kart.car.z = z;

        hud.clock(ms);
        hud.speed(speed);
        hud.lap(lapTimes.filter((moment) => moment <= ms).length + 1, laps);
        hud.map([kart]);

        view.draw(
            still,
            [{
                x,
                z,
                heading: headingA + turn * t,
                steer: Math.max(-1, Math.min(1, (turn / (span / 1000)) * 0.6)),
                forward: speed,
                lean: 0,
                dip: 0,
                spin: 0,
                shield: false,
                nitro: false,
                rush: speed / 34,
            }],
            Math.max(seconds, 0.001),
        );
    }
}
