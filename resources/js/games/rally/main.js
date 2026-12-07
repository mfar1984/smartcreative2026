import './rally.css';

import catalogue from '../../../games/rally/stages.json';

import { createApi, pendingRun, readConfig } from '../shared/api.js';
import { createSound } from './audio.js';
import { createClock, formatCountdown } from '../shared/clock.js';
import { createHud, formatDelta, formatTime } from './hud.js';
import { createKeyboard } from './input/keyboard.js';
import { createTouch } from './input/touch.js';
import { isCoarse, watchLayout } from './layout.js';
import { playReplay } from './replay.js';
import { DT, TOP_SPEED, forwardSpeedOf, speedOf, stepCar, wrapAngle } from './sim/car.js';
import { createDriver } from './sim/driver.js';
import { Stage } from './sim/stage.js';
import { createRun, elapsedMs, stepRun } from './sim/step.js';
import { WEATHERS } from './sim/surface.js';
import { createTrace } from './trace.js';
import { rideHeight } from './view/ground.js';
import { TIMES } from './view/conditions.js';
import { createView, supportsWebGL } from './view/scene.js';

/*
 | The rally game's page: one stage, one car, against the clock.
 |
 | It runs in one of two ways, and which one is decided by the page it is on.
 | (A third, Replay, plays a recorded run back for staff: see replay.js.)
 |
 | ON A CHALLENGE (the page carries a block of settings from the server, see
 | shared/api.js). The stage, the weather and the time limit are the round's.
 | Pressing Start asks the server for a run, which is the moment an attempt is
 | spent; the run is recorded as it is driven, and at the line the time and the
 | recording are sent back to be checked. Nothing typed into the address bar
 | changes any of it.
 |
 | ON ITS OWN (Test Drive in the admin, and the dev page). No server, nothing
 | recorded, drive as often as you like. The start panel offers every stage,
 | time of day and weather, and these work:
 |
 |   ?stage=s01..s12            which stage (each is fetched only when asked for)
 |   ?time=day|dusk|night
 |   ?weather=clear|rain|fog|snow
 |   ?auto=1                    the automatic driver takes the wheel
 |   ?limit=20                  time limit in seconds, to see what running out looks like
 |
 | Either way:
 |
 |   ?quality=low|high        shadows never, or shadows whatever the frame rate
 |   ?debug=1                 the frame rate line, on a challenge (always on otherwise)
 */

const LIGHT_SECONDS = 1; // each of the three start lights
const GO_SECONDS = 0.9; // how long "GO" stays up

/**
 | A gap between frames longer than this ends the run.
 |
 | The clock is a count of steps, and every frame runs as many steps as real
 | time has moved on, so a slow phone gets a jerky picture of a run that still
 | takes as long as it took. What cannot be made up is a long freeze: nobody was
 | steering during it. Switching to another app and back is the usual cause.
 */
const STALL_MS = 1000;

/*
 | Before a run is asked for, the game watches itself draw for this long. Fewer
 | frames a second than this and the player is told, and no run is used: a car
 | that moves in jumps this big cannot be steered, and finding that out should
 | not cost somebody one of three goes.
 */
const CHECK_MS = 1000;
const FEWEST_FRAMES = 15;

/** What a refusal is headed, by its reason. The sentence under it comes from the server. */
const REFUSAL_TITLES = {
    none_left: 'No runs left',
    entries_closed: 'Entries closed',
    paused: 'Paused',
    in_progress: 'Run in progress',
    not_started: 'Not started yet',
    over: 'All rounds finished',
    closed: 'Challenge finished',
    signed_out: 'Signed out',
};

const AFTER_FINISH = { steer: 0, throttle: 0, brake: 0.7, handbrake: false };
const WEATHER_NAMES = { clear: 'Clear', rain: 'Rain', fog: 'Fog', snow: 'Snow' };
const TIME_NAMES = { day: 'Day', dusk: 'Dusk', night: 'Night' };

/*
 | Every stage, for Test Drive. The list of names is small and is in the page;
 | each road is its own file in the build, fetched when it is picked. A player
 | on a challenge is handed their round's stage by the server and downloads
 | none of them.
 */
const STAGE_FILES = import.meta.glob('../../../games/rally/stages/*.json', { import: 'default' });
const STAGE_IDS = catalogue.stages.map((stage) => stage.id);
const STAGE_NAMES = Object.fromEntries(catalogue.stages.map((stage) => [stage.id, stage.name]));

const root = document.getElementById('rally-root');

if (root) {
    boot(root);
}

async function boot(root) {
    root.classList.add('rl-root');

    // Said before anything is asked of the server, so it costs nobody a run.
    if (!supportsWebGL()) {
        say(root, 'This game needs WebGL 2, which this browser does not have switched on. Try a current version of Chrome, Safari, Edge or Firefox.');

        return;
    }

    const query = new URLSearchParams(window.location.search);
    const config = readConfig();
    const online = config?.mode === 'challenge';

    if (online && !config.game?.stage) {
        say(root, 'There is no round to play at the moment. Go back to the challenge page.');

        return;
    }

    // A recorded run, played back for staff. Its own small loop: nothing is
    // driven, nothing is asked of the server. See replay.js.
    if (config?.mode === 'replay') {
        if (!config.game?.stage) {
            say(root, 'This run\'s stage is not on record, so it cannot be played back.');

            return;
        }

        const replayStage = new Stage(config.game.stage);
        const replayCanvas = document.createElement('canvas');

        replayCanvas.className = 'rl-canvas';
        root.append(replayCanvas);

        const replayView = createView(replayCanvas, replayStage, {
            coarse: isCoarse(),
            quality: 'auto',
            time: config.game.time,
            weather: config.game.weather,
        });

        watchLayout(root, (layout) => replayView.resize(layout.width, layout.height, layout.orientation));
        playReplay({ root, stage: replayStage, view: replayView, hud: createHud(root), config, say });

        return;
    }

    const clock = createClock(config?.server_now);
    const api = online ? createApi(config, clock) : null;

    /*
     | On a challenge, what is driven is what the round says, and nothing in
     | the address bar is read for it. (The automatic driver is left reachable
     | in a development build only, to try the whole journey without driving
     | it; a built page does not contain that branch at all.)
     */
    const asked = WEATHERS.includes(query.get('weather')) ? query.get('weather') : 'clear';
    const weather = online ? (WEATHERS.includes(config.game.weather) ? config.game.weather : 'clear') : asked;
    const askedTime = TIMES.includes(query.get('time')) ? query.get('time') : 'day';
    const time = online ? (TIMES.includes(config.game.time) ? config.game.time : 'day') : askedTime;
    const auto = query.get('auto') === '1' && (!online || import.meta.env.DEV);
    const showDebug = !online || query.get('debug') === '1';

    let limitMs = online
        ? config.game.limit_ms
        : Number(query.get('limit')) > 0 ? Number(query.get('limit')) * 1000 : undefined;

    let stage;

    if (online) {
        stage = new Stage(config.game.stage);
    } else {
        const id = STAGE_IDS.includes(query.get('stage')) ? query.get('stage') : STAGE_IDS[0];

        try {
            stage = new Stage(await STAGE_FILES[`../../../games/rally/stages/${id}.json`]());
        } catch {
            say(root, 'The stage could not be loaded. Check the connection and reload the page.');

            return;
        }
    }

    const canvas = document.createElement('canvas');

    canvas.className = 'rl-canvas';
    root.append(canvas);

    const quality = ['low', 'high'].includes(query.get('quality')) ? query.get('quality') : 'auto';
    const view = createView(canvas, stage, { coarse: isCoarse(), quality, time, weather });
    const hud = createHud(root);
    const sound = createSound({ surface: stage.surface, weather });
    const touch = createTouch(root);
    const keyboard = createKeyboard(window);

    let orientation = 'landscape';
    let controls = isCoarse() ? 'touch' : 'keys';

    /*
     | ready        the start panel is up
     | checking     watching the frame rate, before a run is asked for (challenge)
     | starting     waiting for the server to hand out a run (challenge)
     | countdown    the three lights
     | running      driving
     | finished     over the line
     | timeout      the time limit ran out
     | interrupted  the page was put in the background
     | blocked      the server said no, and why is on the screen (challenge)
     */
    let phase = 'ready';
    let run = createRun(stage, { weather, limitMs });
    let driver = null;

    // The quickest run so far: this visit on its own, this round on a challenge.
    let best = online && config.best ? { ms: config.best.result, splits: config.best.splits || [] } : null;

    // Challenge only. `token` is the run in progress, and is what its result is
    // sent under; it is null whenever no run is owed to the server.
    let attempts = online ? { ...config.attempts } : null;
    let round = online ? config.round : null;
    let token = null;
    let trace = null;
    let unsent = null; // a finished run the server has not yet been heard from about
    let coasting = false;
    let check = null; // { frames, ms } while the device is being watched
    let reloadAt = 0; // on the server's clock; 0 for never

    let last = performance.now();
    let owed = 0; // seconds of driving not yet stepped
    let phaseClock = 0; // seconds in the current phase
    let shownSplits = 0;
    let seenResets = 0;
    let debugClock = 0;
    let litShown = 0; // start lights already beeped for
    let input = AFTER_FINISH; // what the car was last told, for the engine note

    // The car one step ago and now, so the picture can sit between the two.
    const before = snapshot();
    const now = snapshot();

    touch.show(controls === 'touch');

    watchLayout(root, (layout) => {
        orientation = layout.orientation;
        view.resize(layout.width, layout.height, layout.orientation);

        if (layout.turned) {
            touch.release();
            keyboard.release();
        }
    });

    // Whichever the player reached for last is the one on screen. Any press
    // is also what a browser needs before it lets the page make a sound.
    root.addEventListener('pointerdown', (event) => {
        sound.unlock();

        if (event.pointerType === 'touch') {
            useControls('touch');
        }
    });

    window.addEventListener('keydown', (event) => {
        sound.unlock();

        if (event.repeat) {
            return;
        }

        if (event.code === 'KeyM') {
            toggleSound();

            return;
        }

        if (event.code === 'Enter' || (event.code === 'Space' && hud.panelOpen())) {
            if (hud.panelOpen()) {
                event.preventDefault();
                hud.pressGo();
            }

            return;
        }

        // Restarting and backing out are free on a test drive. On a challenge
        // a run is spent when it starts, and one key should not end it.
        if (event.code === 'KeyR' && !online) {
            start();
        } else if (event.code === 'Escape' && !online) {
            ready();
        } else if (event.code.startsWith('Arrow') || event.code.startsWith('Key') || event.code === 'Space') {
            useControls('keys');
        }
    });

    document.addEventListener('visibilitychange', () => {
        if (!document.hidden) {
            return;
        }

        sound.pause();

        if (phase === 'running') {
            interrupt();
        } else if (phase === 'countdown') {
            // On a challenge the run was spent before the lights came on.
            if (online) {
                interrupt();
            } else {
                ready();
            }
        }
    });

    // The page is going: closed, reloaded, or left for another. A run still
    // in progress is given up properly, so its player is not left waiting
    // for it to time out before they can start their next.
    window.addEventListener('pagehide', () => {
        if (online && token) {
            api.abandonOnExit(token);
            pendingRun.forget();
            token = null;
        }
    });

    // Pinch and double-tap zoom on iOS, which touch-action alone does not stop.
    root.addEventListener('gesturestart', (event) => event.preventDefault());

    // Full screen, where the browser has it. An iPhone does not, and gets no
    // button rather than one that does nothing.
    if (document.fullscreenEnabled && root.requestFullscreen) {
        const full = document.createElement('button');

        full.type = 'button';
        full.className = 'rl-full';
        full.setAttribute('aria-label', 'Full screen');
        full.innerHTML = '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M4 9V4h5M15 4h5v5M20 15v5h-5M9 20H4v-5"/></svg>';

        full.addEventListener('click', () => {
            if (document.fullscreenElement) {
                document.exitFullscreen();
            } else {
                root.requestFullscreen({ navigationUI: 'hide' }).catch(() => {});
            }
        });

        root.append(full);
    }

    // Sound on and off. M does the same from a keyboard.
    const soundButton = document.createElement('button');

    soundButton.type = 'button';
    soundButton.className = 'rl-full rl-sound';
    soundButton.innerHTML =
        '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M4 9h4l5-4v14l-5-4H4z"/>' +
        '<path class="rl-on" d="M16.5 8.5a5 5 0 0 1 0 7M19 6a8.5 8.5 0 0 1 0 12"/>' +
        '<path class="rl-off" d="M16 9l5 6M21 9l-5 6"/></svg>';
    soundButton.addEventListener('click', toggleSound);
    root.append(soundButton);
    showSound();

    function toggleSound() {
        sound.unlock();
        sound.toggle();
        showSound();
    }

    function showSound() {
        soundButton.classList.toggle('is-muted', sound.isMuted());
        soundButton.setAttribute('aria-label', sound.isMuted() ? 'Sound on' : 'Sound off');
        soundButton.setAttribute('aria-pressed', sound.isMuted() ? 'true' : 'false');
    }

    /*
     | Development only: drive the frames by hand instead of by the screen.
     |
     |   __rally.advance(12)   run twelve seconds of game, then draw
     |
     | A page that is not in front gets few frames or none, which makes a run
     | impossible to look at from a script. This is stripped from a build.
     */
    let byHand = false;

    if (import.meta.env.DEV) {
        window.__rally = {
            advance(seconds) {
                byHand = true;

                for (let left = Math.round(seconds * 60); left > 0; left--) {
                    tick(1000 / 60);
                }

                return { phase, ms: elapsedMs(run), distance: Math.round(run.distance), lateral: +run.lateral.toFixed(2), kmh: Math.round(speedOf(run.car) * 3.6), resets: run.resets.length, splits: run.splits };
            },
            // On a challenge this asks the server for a run, skipping only the
            // look at the frame rate, which a page nobody is watching fails.
            start: online ? request : start,
            state: () => ({ phase, attempts, round, running: token !== null, unsent: unsent !== null }),
        };
    }

    requestAnimationFrame(frame);

    if (online) {
        arrive();
    } else {
        ready();
    }

    function useControls(kind) {
        if (controls !== kind) {
            controls = kind;
            touch.show(kind === 'touch');
        }
    }

    /** Put a fresh car on the line and wait to be told to go. */
    function reset() {
        run = createRun(stage, { weather, limitMs });
        driver = auto ? createDriver(stage, run.grip) : null;
        trace = online ? createTrace(run) : null;
        coasting = false;
        owed = 0;
        shownSplits = 0;
        seenResets = 0;
        litShown = 0;
        input = AFTER_FINISH;

        capture(now);
        capture(before);
        view.snap();

        hud.clock(0);
        hud.speed(0);
        hud.clearSectors();
        hud.banner('');
        hud.lights(-1);
        touch.release();
        keyboard.release();
    }

    function ready() {
        reset();
        phase = 'ready';

        if (online) {
            readyToRace();

            return;
        }

        hud.panel(
            {
                eyebrow: 'Driving prototype',
                title: stage.name,
                rows: [
                    ['Length', (stage.length / 1000).toFixed(2) + ' km'],
                    ['Surface', stage.surface === 'tarmac' ? 'Tarmac' : 'Gravel'],
                    ['Par', formatTime(stage.parMs)],
                    ...(best ? [['Your best', formatTime(best.ms), 'up']] : []),
                ],
                choices: [
                    { label: 'Stage', value: stage.id, options: STAGE_IDS.map((id) => [id, `${id.toUpperCase()} · ${STAGE_NAMES[id]}`]), change: (id) => reopenWith('stage', id) },
                    { label: 'Time', value: time, options: TIMES.map((key) => [key, TIME_NAMES[key]]), change: (key) => reopenWith('time', key) },
                    { label: 'Weather', value: weather, options: WEATHERS.map((key) => [key, WEATHER_NAMES[key]]), change: (key) => reopenWith('weather', key) },
                ],
                button: 'Start',
                hint: auto
                    ? 'The automatic driver is at the wheel.'
                    : controls === 'touch'
                        ? 'The car accelerates by itself. Steer with your thumbs; brake for the bends.'
                        : 'Arrows or WASD to drive. Space is the handbrake. R restarts.',
            },
            start,
        );
    }

    /** Test Drive: the same page with one thing changed. A new stage is a new world. */
    function reopenWith(key, value) {
        const next = new URLSearchParams(window.location.search);

        next.set(key, value);
        window.location.search = next.toString();
    }

    function start() {
        sound.unlock();
        reset();
        phase = 'countdown';
        phaseClock = 0;
        hud.hidePanel();
        hud.lights(0);
    }

    function go() {
        phase = 'running';
        phaseClock = 0;
        owed = 0;
        hud.lights(-1);
        hud.banner('GO');
    }

    function finish() {
        phase = 'finished';
        phaseClock = 0;
        coasting = true;

        if (online) {
            send();

            return;
        }

        const ms = run.finishMs;
        const previous = best;

        if (!best || ms < best.ms) {
            best = { ms, splits: [...run.splits] };
        }

        hud.clock(ms);
        hud.banner('');
        hud.panel(
            {
                eyebrow: previous && ms < previous.ms ? 'New best' : 'Finished',
                title: formatTime(ms),
                rows: [
                    ['Against par', formatDelta(ms - stage.parMs), ms <= stage.parMs ? 'up' : 'down'],
                    ...(previous ? [['Against your best', formatDelta(ms - previous.ms), ms <= previous.ms ? 'up' : 'down']] : []),
                    ['Put back on the road', run.resets.length === 0 ? 'Never' : run.resets.length + '×'],
                ],
                button: 'Drive again',
                hint: `${stage.name} · ${TIME_NAMES[time]} · ${WEATHER_NAMES[weather]}`,
            },
            start,
        );
    }

    function timeout() {
        phase = 'timeout';
        hud.banner('');

        if (online) {
            giveUp({
                eyebrow: 'Out of time',
                title: Math.round(Math.max(run.distance, 0)) + ' m of ' + stage.length + ' m',
                note: 'The time limit ran out before the finish, so there is no time to record. This run has been used.',
            });

            return;
        }

        hud.panel(
            {
                eyebrow: 'Out of time',
                title: Math.round(Math.max(run.distance, 0)) + ' m of ' + stage.length + ' m',
                rows: [['Time limit', formatTime(elapsedMs(run))]],
                button: 'Try again',
            },
            start,
        );
    }

    function interrupt() {
        phase = 'interrupted';
        hud.banner('');
        hud.lights(-1);

        if (online) {
            giveUp({
                eyebrow: 'Run stopped',
                title: 'The game was put in the background',
                note: 'A run cannot be paused: the clock keeps going. This run has been used. Keep this page in front until the finish.',
            });

            return;
        }

        hud.panel(
            {
                eyebrow: 'Run stopped',
                title: 'The game was paused',
                rows: [['Reached', Math.round(Math.max(run.distance, 0)) + ' m']],
                button: 'Start again',
                hint: 'A run cannot be paused: the clock keeps going. Keep this page in front until the finish.',
            },
            start,
        );
    }

    function frame(time) {
        requestAnimationFrame(frame);

        const gap = time - last;

        last = time;

        if (check) {
            watch(gap);
        }

        if (!byHand) {
            tick(gap);
        }
    }

    /** Everything that happens in one frame, `gap` milliseconds after the last. */
    function tick(gap) {
        if (phase === 'running' && gap > STALL_MS) {
            interrupt();
        }

        const seconds = Math.min(Math.max(gap, 0), STALL_MS) / 1000;

        phaseClock += seconds;

        if (phase === 'countdown') {
            const lit = Math.floor(phaseClock / LIGHT_SECONDS) + 1;

            if (lit > 3) {
                sound.beep(true);
                go();
            } else {
                if (lit > litShown) {
                    litShown = lit;
                    sound.beep(false);
                }

                hud.lights(lit);
            }
        } else if (phase === 'running') {
            drive(seconds);
        } else if (coasting) {
            coast(seconds);
        }

        view.draw(pose(), Math.max(seconds, 0.001));

        if (phase === 'running' || coasting) {
            sound.update({
                speed: speedOf(run.car) / TOP_SPEED,
                throttle: input.throttle,
                slip: run.car.slip,
                moving: true,
            });
        } else {
            sound.hush();
        }

        debugClock += seconds;

        if (debugClock >= 0.5) {
            debugClock = 0;

            if (reloadAt > 0) {
                waitToReload();
            }

            const stats = view.stats();

            hud.debug(!showDebug ? '' : `${stats.fps} fps · ${stats.width}×${stats.height} · ${orientation} · ${Math.round(stats.triangles / 1000)}k tri · ${stats.calls} calls · shadows ${stats.shadows ? 'on' : 'off'}`);
        }
    }

    /** Step the run for as much time as has really passed. */
    function drive(seconds) {
        owed += seconds;

        const held = controls === 'touch' ? touch.read() : keyboard.read();

        while (owed >= DT && run.status === 'running') {
            owed -= DT;
            capture(before);
            input = driver ? driver(run) : held;
            stepRun(run, input);
            trace?.record(run);
            capture(now);

            if (run.resets.length > seenResets) {
                // Lifted back onto the road. Sliding the picture across the
                // grass to get there would look like the car drove it.
                seenResets = run.resets.length;
                capture(before);
                view.snap();
            }
        }

        while (shownSplits < run.splits.length) {
            const ms = run.splits[shownSplits];

            hud.sector(shownSplits, ms, best ? ms - best.splits[shownSplits] : null);
            shownSplits++;
        }

        hud.clock(elapsedMs(run));
        hud.speed(speedOf(run.car));

        if (run.hold > 0) {
            hud.banner('Back on the road');
        } else if (phaseClock > GO_SECONDS || run.resets.length > 0) {
            hud.banner('');
        }

        if (run.status === 'finished') {
            finish();
        } else if (run.status === 'timeout') {
            timeout();
        }
    }

    /** After the line the run is over, but a car that froze there would look broken. */
    function coast(seconds) {
        owed += seconds;

        input = AFTER_FINISH;

        while (owed >= DT) {
            owed -= DT;
            capture(before);
            stepCar(run.car, AFTER_FINISH, run.grip);

            const place = stage.project(run.car.x, run.car.z, run.index);

            run.distance = place.distance;
            run.lateral = place.lateral;
            run.index = place.index;
            capture(now);
        }

        hud.speed(speedOf(run.car));
    }

    /* --------------------------------------------------------------------
     | On a challenge
     * ----------------------------------------------------------------- */

    /**
     | The page has just opened.
     |
     | If this tab was reloaded with a run in progress, that run is still open
     | on the server and its player could not start another until it timed
     | out. So it is ended first. The one exception is a run handed out for a
     | round this page was not showing (see request()): that one is waiting to
     | be driven here.
     */
    function arrive() {
        const left = pendingRun.take();

        if (!left) {
            ready();

            return;
        }

        const stillTime = clock.until(left.deadlineAt) > limitMs + (3 * LIGHT_SECONDS + 2) * 1000;

        if (left.resume && left.setupKey === config.setup_key && stillTime) {
            token = left.token;
            pendingRun.remember({ ...left, resume: false });
            start();

            return;
        }

        reset();
        phase = 'starting';
        hud.panel({ eyebrow: 'One moment', title: 'Getting ready' });

        api.abandon(left.token).then((answer) => {
            if (Number.isInteger(answer.data.attempts_left)) {
                attempts.left = answer.data.attempts_left;
            }

            ready();
        });
    }

    function readyToRace() {
        if (config.refusal) {
            refuse(config.refusal);

            return;
        }

        hud.panel(
            {
                eyebrow: round ? `${config.challenge} · Round ${round.number} of ${round.of}` : config.challenge,
                title: stage.name,
                rows: [
                    ['Runs left this round', `${attempts.left} of ${attempts.allowed}`, attempts.left > 0 ? '' : 'down'],
                    ['Conditions', `${TIME_NAMES[time]} · ${WEATHER_NAMES[weather] || weather}`],
                    ['Length', (stage.length / 1000).toFixed(2) + ' km'],
                    ...(best ? [['Your best this round', formatTime(best.ms), 'up']] : []),
                ],
                button: 'Start Run',
                hint:
                    'Starting uses one of your runs, and a run cannot be paused or restarted. ' +
                    (auto
                        ? 'The automatic driver is at the wheel.'
                        : controls === 'touch'
                            ? 'The car accelerates by itself. Steer with your thumbs; brake for the bends.'
                            : 'Arrows or WASD to drive. Space is the handbrake.'),
                leave: { text: 'Back to the challenge', href: config.urls.exit },
            },
            begin,
        );
    }

    /** Start was pressed. Nothing is spent yet. */
    function begin() {
        // What this page was built for has moved on: the round is over, or it
        // has stopped taking runs. The server would only say so; a fresh page
        // says it with the right round on it.
        if (round && clock.reached(round.entries_close_at)) {
            window.location.reload();

            return;
        }

        phase = 'checking';
        check = { frames: 0, ms: 0 };
        hud.panel({
            eyebrow: 'One moment',
            title: 'Checking this device',
            note: 'Making sure the game runs well enough here before one of your runs is used.',
        });
    }

    /** Count the frames really drawn while the device is being watched. */
    function watch(gap) {
        check.frames++;
        check.ms += Math.max(gap, 0);

        if (check.ms < CHECK_MS) {
            return;
        }

        const rate = Math.round((check.frames * 1000) / check.ms);

        check = null;

        if (rate >= FEWEST_FRAMES) {
            request();

            return;
        }

        phase = 'blocked';
        hud.panel(
            {
                eyebrow: 'Not started',
                title: 'This device is struggling',
                note:
                    `The game is only managing ${rate} frames a second here, which is too few to steer by. ` +
                    'None of your runs has been used. Close other apps and tabs and try again, or use another phone.',
                button: 'Try Again',
                leave: { text: 'Back to the challenge', href: config.urls.exit },
            },
            ready,
        );
    }

    /** Ask the server for a run. This is where an attempt is spent. */
    async function request() {
        check = null;
        phase = 'starting';
        hud.panel({ eyebrow: 'One moment', title: 'Starting your run' });

        const answer = await api.start();
        const data = answer.data;

        if (answer.ok && data.started) {
            attempts = { allowed: data.attempt.allowed, left: data.attempt.left };
            round = data.round || round;

            if (data.best) {
                best = { ms: data.best.result, splits: data.best.splits || [] };
            }

            const handed = { token: data.token, setupKey: data.setup_key, deadlineAt: data.attempt.deadline_at };

            /*
             | The run is for a round this page is not showing: one round became
             | the next between the page opening and Start being pressed. The
             | run is real and already spent, so it is kept, the page is loaded
             | again with the right stage on it, and arrive() takes it from there.
             */
            if (data.setup_key !== config.setup_key) {
                pendingRun.remember({ ...handed, resume: true });
                window.location.reload();

                return;
            }

            token = data.token;
            limitMs = data.game.limit_ms;
            pendingRun.remember({ ...handed, resume: false });
            start();

            return;
        }

        if (data.refusal) {
            refuse(data.refusal);

            return;
        }

        phase = 'blocked';

        if (answer.status === 419) {
            hud.panel(
                {
                    eyebrow: 'Not started',
                    title: 'This page has gone stale',
                    note: 'It was open for too long before Start was pressed. None of your runs has been used. Reload it and go again.',
                    button: 'Reload',
                },
                () => window.location.reload(),
            );

            return;
        }

        hud.panel(
            {
                eyebrow: 'Not started',
                title: answer.status === 429 ? 'Too many tries at once' : 'The server could not be reached',
                note:
                    answer.status === 429
                        ? 'Wait a minute, then try again.'
                        : 'Check the connection, then try again. If a run did get started, it will be shown as in progress.',
                button: 'Try Again',
                leave: { text: 'Back to the challenge', href: config.urls.exit },
            },
            ready,
        );
    }

    /** The server said no. Its own sentence says why. */
    function refuse(refusal) {
        phase = 'blocked';

        // Worth looking again when the thing being waited for has happened: the
        // next round has begun, or a run elsewhere has timed out.
        reloadAt = refusal.retry_at && !clock.reached(refusal.retry_at) ? refusal.retry_at + 1500 : 0;

        hud.panel({
            eyebrow: 'Not now',
            title: REFUSAL_TITLES[refusal.reason] || 'No run available',
            note: refusal.message,
            hint: reloadAt > 0 ? waitingLine() : '',
            leave: { text: 'Back to the challenge', href: config.urls.exit },
        });
    }

    function waitingLine() {
        return `This page will look again in ${formatCountdown(clock.until(reloadAt))}.`;
    }

    function waitToReload() {
        if (clock.reached(reloadAt)) {
            reloadAt = 0;
            window.location.reload();

            return;
        }

        if (phase === 'blocked') {
            root.querySelector('.rl-hint').textContent = waitingLine();
        }
    }

    /** Over the line: send the time and the recording, and say how it went. */
    async function send() {
        const ms = run.finishMs;

        unsent = {
            token,
            ms,
            splits: [...run.splits],
            body: { result: ms, splits: [...run.splits], trace: trace.finish(run) },
        };
        token = null;

        hud.clock(ms);
        hud.banner('');

        await deliver();
    }

    async function deliver() {
        const { ms } = unsent;

        hud.panel({ eyebrow: 'Finished', title: formatTime(ms), note: 'Sending your time…' });

        const answer = await api.finish(unsent.token, unsent.body);
        const data = answer.data;

        // Not reached, or the server fell over, after every retry. The run is
        // kept in hand and the player can send it again from here.
        if (answer.status === 0 || answer.status >= 500 || answer.status === 429) {
            hud.panel(
                {
                    eyebrow: 'Not sent yet',
                    title: formatTime(ms),
                    note: 'Your time could not be sent: the server could not be reached. Keep this page open, check the connection, and send it again.',
                    button: 'Send Again',
                },
                deliver,
            );

            return;
        }

        const splits = unsent.splits;

        unsent = null;
        pendingRun.forget();

        if (Number.isInteger(data.attempts_left)) {
            attempts.left = data.attempts_left;
        }

        round = data.round || round;

        const again = attempts.left > 0 && data.entries_open !== false;
        const runsLeft = ['Runs left this round', `${attempts.left} of ${attempts.allowed}`, attempts.left > 0 ? '' : 'down'];
        const leave = { text: 'Back to the challenge', href: config.urls.exit };

        // Taken already. The first answer was lost on the way back and this was
        // the retry, so the result is safe; only its details are not to hand.
        if (data.recorded === false) {
            hud.panel(
                {
                    eyebrow: 'Finished',
                    title: formatTime(ms),
                    note:
                        answer.status === 409
                            ? 'This run has been recorded. Your place is on the challenge page.'
                            : 'This run is not known to the server, so it could not be recorded.',
                    button: again ? 'Go Again' : '',
                    leave,
                },
                ready,
            );

            return;
        }

        // Told only that it does not count, never why. See AttemptController.
        if (!data.counted) {
            hud.panel(
                {
                    eyebrow: 'Not counted',
                    title: formatTime(ms),
                    note: data.message || 'This run could not be verified, so it does not count.',
                    rows: [runsLeft],
                    button: again ? 'Go Again' : '',
                    hint: again ? '' : nextRoundLine(),
                    leave,
                },
                ready,
            );

            return;
        }

        const previous = best;

        if (data.is_best) {
            best = { ms, splits };
        }

        hud.panel(
            {
                eyebrow: data.is_best && previous ? 'New best' : 'Finished',
                title: data.result_text || formatTime(ms),
                rows: [
                    ['Place this round', ordinal(data.place), data.place === 1 ? 'up' : ''],
                    ...(data.is_best ? [] : [['Your best this round', data.best_text, 'up']]),
                    ...(previous ? [['Against your best', formatDelta(ms - previous.ms), ms <= previous.ms ? 'up' : 'down']] : []),
                    runsLeft,
                ],
                button: again ? 'Go Again' : '',
                hint: again ? 'Places move until the round ends.' : nextRoundLine(),
                leave,
            },
            ready,
        );
    }

    /** A run that ended with no time: out of time, or put in the background. */
    async function giveUp(content) {
        const ended = token;

        token = null;
        pendingRun.forget();

        const leave = { text: 'Back to the challenge', href: config.urls.exit };
        const show = () => {
            // Only if this is still the screen: the answer can come back after
            // the player has moved on.
            if (phase !== 'timeout' && phase !== 'interrupted') {
                return;
            }

            hud.panel(
                {
                    ...content,
                    rows: [['Runs left this round', `${attempts.left} of ${attempts.allowed}`, attempts.left > 0 ? '' : 'down']],
                    button: attempts.left > 0 ? 'Go Again' : '',
                    hint: attempts.left > 0 ? '' : nextRoundLine(),
                    leave,
                },
                ready,
            );
        };

        show();

        if (!ended) {
            return;
        }

        const answer = await api.abandon(ended);

        if (Number.isInteger(answer.data.attempts_left)) {
            attempts.left = answer.data.attempts_left;
            show();
        }
    }

    function nextRoundLine() {
        if (!round || !round.next_round_at) {
            return '';
        }

        const at = new Date(round.next_round_at).toLocaleTimeString([], { hour: 'numeric', minute: '2-digit' });

        return `The next round starts at ${at}, with a fresh set of runs.`;
    }

    function snapshot() {
        return { x: 0, z: 0, heading: 0, steer: 0, slip: 0, distance: 0, lateral: 0, forward: 0 };
    }

    function capture(into) {
        const car = run.car;

        into.x = car.x;
        into.z = car.z;
        into.heading = car.heading;
        into.steer = car.steer;
        into.slip = car.slip;
        into.distance = run.distance;
        into.lateral = run.lateral;
        into.forward = forwardSpeedOf(car);
    }

    /** Where to draw the car: part-way between its last two steps. */
    function pose() {
        const t = phase === 'running' || coasting ? Math.min(owed / DT, 1) : 1;
        const mix = (a, b) => a + (b - a) * t;

        const x = mix(before.x, now.x);
        const z = mix(before.z, now.z);
        const distance = mix(before.distance, now.distance);
        const lateral = mix(before.lateral, now.lateral);
        const steer = mix(before.steer, now.steer);
        const slip = mix(before.slip, now.slip);
        const speed = Math.abs(mix(before.forward, now.forward));

        // Nose up on a climb and down on a descent, from the road either end of the car.
        const front = stage.pointAt(clampTo(distance + 2, 0, stage.length)).y;
        const rear = stage.pointAt(clampTo(distance - 2, 0, stage.length)).y;

        return {
            x,
            z,
            y: rideHeight(stage, view.heightAt, distance, lateral, x, z),
            heading: before.heading + wrapAngle(now.heading - before.heading) * t,
            pitch: Math.atan2(front - rear, 4),
            steer,
            // Out of the bend it is steering into, and further when it is sliding.
            lean: steer * 0.05 * Math.min(1, speed / 20) - slip * 0.03,
            // Nose down under braking, up under power.
            dip: ((before.forward - now.forward) / DT) * 0.004,
            speed,
            // Signed, for which way the wheels turn.
            forward: mix(before.forward, now.forward),
            // Slowing harder than lifting off does: about a third of a g.
            braking: (before.forward - now.forward) / DT > 3.2 && speed > 0.5,
        };
    }
}

function clampTo(value, low, high) {
    return value < low ? low : value > high ? high : value;
}

/** A sentence in place of the game, for when the game cannot be shown. */
function say(root, text) {
    const sorry = document.createElement('p');

    sorry.className = 'rl-sorry';
    sorry.textContent = text;
    root.append(sorry);
}

/** 1 → "1st", 2 → "2nd", 11 → "11th", 23 → "23rd" */
function ordinal(place) {
    if (!Number.isInteger(place)) {
        return '–';
    }

    const tens = place % 100;
    const suffix = tens >= 11 && tens <= 13 ? 'th' : ['th', 'st', 'nd', 'rd'][place % 10] || 'th';

    return place + suffix;
}
