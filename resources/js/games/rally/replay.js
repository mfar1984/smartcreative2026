import { formatTime } from './hud.js';
import { createPlayback } from './playback.js';
import { rideHeight } from './view/ground.js';

/*
 | Replay: a recorded run played back on its stage, for staff.
 |
 | Opened from the Leaderboard screen. The page carries the round's stage and the
 | run's recording; the car is moved along the recording and nothing is asked of
 | the server or driven again (see playback.js).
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
 | @param parts  { root, stage, view, hud, config, say }
 */
export function playReplay({ root, stage, view, hud, config, say }) {
    const info = config.replay || {};
    let playback;

    try {
        playback = createPlayback(info.trace);
    } catch {
        say(root, 'This run\'s recording cannot be played back.');

        return;
    }

    const leave = config.urls?.exit ? { text: 'Back to the leaderboard', href: config.urls.exit } : undefined;
    const hint = 'Space or a tap pauses. 1, 2 and 4 set the speed. R starts again.';

    let state = 'ready'; // ready, playing, paused, done
    let ms = 0;
    let rate = 1;
    let last = performance.now();
    let projectHint = -1;
    let leg = -1;
    let shownSplits = 0;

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
        place();

        hud.panel(
            {
                eyebrow: 'Replay',
                title: info.player || 'Recorded run',
                rows: [
                    ['Challenge', info.challenge || '–'],
                    ['Round · run', `${info.round ?? '–'} · ${info.run ?? '–'}`],
                    ['Conditions', conditionsLabel(config.game)],
                    ['Result', info.result || formatTime(playback.total)],
                    ['Checked', VERDICTS[info.verdict] || info.verdict || '–', info.verdict === 'accepted' ? 'up' : info.verdict ? 'down' : ''],
                    ['Put back on the road', playback.resets === 0 ? 'Never' : playback.resets + '×'],
                ],
                button: 'Play',
                hint: `${stage.name}. The car follows the recording the server checked; nothing is driven again. ${hint}`,
                leave,
            },
            play,
        );
    }

    function play() {
        state = 'playing';
        ms = 0;
        shownSplits = 0;
        leg = -1;
        hud.hidePanel();
        hud.clearSectors();
        hud.banner('');
        place();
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
                title: info.result || formatTime(playback.total),
                rows: [['Player', info.player || '–']],
                button: 'Watch Again',
                hint,
                leave,
            },
            play,
        );
    }

    let flashUntil = 0;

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

            if (ms >= playback.duration) {
                ms = playback.duration;
                place();
                finish();
            }
        }

        if (flashUntil && time > flashUntil && state === 'playing') {
            flashUntil = 0;
            hud.banner('');
        }

        draw(gap / 1000);
    }

    /** The clock and the sectors for where the replay is. */
    function place() {
        hud.clock(Math.min(ms, playback.total));

        while (shownSplits < playback.splits.length && playback.splits[shownSplits] <= ms) {
            hud.sector(shownSplits, playback.splits[shownSplits], null);
            shownSplits++;
        }
    }

    function draw(seconds) {
        const car = playback.at(ms);

        // Lifted back onto the road: the picture is put there, not slid there.
        if (car.leg !== leg) {
            if (car.jump || leg === -1) {
                view.snap();
            }

            leg = car.leg;
        }

        const where = stage.project(car.x, car.z, projectHint);

        projectHint = where.index;

        const front = stage.pointAt(clampTo(where.distance + 2, 0, stage.length)).y;
        const rear = stage.pointAt(clampTo(where.distance - 2, 0, stage.length)).y;

        if (state === 'playing') {
            place();
            hud.speed(car.speed);
        }

        view.draw(
            {
                x: car.x,
                z: car.z,
                y: rideHeight(stage, view.heightAt, where.distance, where.lateral, car.x, car.z),
                heading: car.heading,
                pitch: Math.atan2(front - rear, 4),
                steer: car.steer,
                lean: car.steer * 0.05 * Math.min(1, car.speed / 20),
                dip: 0,
                speed: state === 'playing' ? car.speed : 0,
                forward: state === 'playing' ? car.speed : 0,
                braking: false,
            },
            Math.max(seconds, 0.001),
        );
    }
}

function clampTo(value, low, high) {
    return value < low ? low : value > high ? high : value;
}

/** "Night · Fog", from the round's setup. */
function conditionsLabel(game) {
    const times = { day: 'Day', dusk: 'Dusk', night: 'Night' };
    const weathers = { clear: 'Clear', rain: 'Rain', fog: 'Fog', snow: 'Snow' };

    return `${times[game?.time] || 'Day'} · ${weathers[game?.weather] || 'Clear'}`;
}
