import './race.css';

import circuitC01 from '../../../games/race/circuit.json';

import { createApi, pendingRun, readConfig } from '../shared/api.js';
import { createClock, formatCountdown } from '../shared/clock.js';
import { createSound } from './audio.js';
import { ITEM_ART, createHud, formatDelta, formatTime, ordinal } from './hud.js';
import { createKeyboard } from './input/keyboard.js';
import { createTouch } from './input/touch.js';
import { isCoarse, watchLayout } from './layout.js';
import { playReplay } from './replay.js';
import { createAi } from './sim/ai.js';
import { Circuit } from './sim/circuit.js';
import { BOOST_TOP, DT, forwardSpeedOf, speedOf, wrapAngle } from './sim/kart.js';
import { LEVELS, SPIN_STEPS, WOBBLE_STEPS, createRace, elapsedMs, stepRace } from './sim/race.js';
import { CARS, CAR_KEYS, DRIVERS, DRIVER_KEYS, ITEMS, PAINTS, PAINT_NAMES } from './sim/specs.js';
import { createTrace } from './sim/trace.js';
import { createView, supportsWebGL } from './view/scene.js';
import { TIMES } from './view/track.js';

/*
 | The racing game's page: one circuit, a grid of cars, weapons on the road.
 |
 | The player starts at the back of a grid of cars driven by the computer and
 | races them for a number of laps. Crates on the road hand out one weapon at
 | a time; puddles and other cars are in the way. What is scored is the
 | player's TIME over the laps. Where they came among the computer's cars is
 | told but not scored: a round's table is every player's best time.
 |
 | It runs in one of two ways, and which one is decided by the page it is on.
 | (A third, Replay, plays a recorded race back for staff: see replay.js.)
 |
 | ON A CHALLENGE (the page carries a block of settings from the server, see
 | shared/api.js). The laps, the cars against, their level and the time limit
 | are the round's. Pressing Start asks the server for a race, which is the
 | moment an attempt is spent; the race is recorded as it is driven, and at the
 | line the time and the recording are sent back to be checked.
 |
 | ON ITS OWN (Test Drive in the admin, and the dev page). No server, nothing
 | recorded, race as often as you like. The start panel offers the choices,
 | and these work:
 |
 |   ?laps=1..4   ?cars=1..15   ?level=easy|medium|hard   ?time=day|dusk|night
 |   ?auto=1      the automatic driver takes the wheel
 |   ?limit=20    time limit in seconds, to see what running out looks like
 |
 | Either way:
 |
 |   ?quality=low|high        shadows never, or shadows whatever the frame rate
 |   ?debug=1                 the frame rate line, on a challenge (always on otherwise)
 */

const CIRCUITS = { c01: circuitC01 };

const LIGHT_SECONDS = 1; // each of the three start lights
const GO_SECONDS = 0.9; // how long "GO" stays up

/**
 | A gap between frames longer than this ends the race. Every frame runs as
 | many steps as real time has moved on, so a slow phone gets a jerky picture
 | of a race that still takes as long as it took. What cannot be made up is a
 | long freeze: nobody was steering during it.
 */
const STALL_MS = 1000;

/*
 | Before a race is asked for, the game watches itself draw for this long.
 | Fewer frames a second than this and the player is told, and no run is used.
 */
const CHECK_MS = 1000;
const FEWEST_FRAMES = 15;

/** What a refusal is headed, by its reason. The sentence under it comes from the server. */
const REFUSAL_TITLES = {
    none_left: 'No runs left',
    entries_closed: 'Entries closed',
    paused: 'Paused',
    in_progress: 'Race in progress',
    not_started: 'Not started yet',
    over: 'All rounds finished',
    closed: 'Challenge finished',
    signed_out: 'Signed out',
};

const IDLE = { steer: 0, throttle: 0, brake: 0.5, use: false };
const TIME_NAMES = { day: 'Day', dusk: 'Dusk', night: 'Night' };
const LEVEL_NAMES = { easy: 'Easy', medium: 'Medium', hard: 'Hard' };
const WEAPON_NAMES = { rocket: 'rocket', homing: 'homing missile', mine: 'mine' };
const GARAGE = 'race-garage';

const root = document.getElementById('race-root');

if (root) {
    boot(root);
}

function boot(root) {
    root.classList.add('rc-root');

    // Said before anything is asked of the server, so it costs nobody a run.
    if (!supportsWebGL()) {
        say(root, 'This game needs WebGL 2, which this browser does not have switched on. Try a current version of Chrome, Safari, Edge or Firefox.');

        return;
    }

    const query = new URLSearchParams(window.location.search);
    const config = readConfig();
    const online = config?.mode === 'challenge';
    const replaying = config?.mode === 'replay';
    const told = online || replaying ? config.game : null;

    if ((online || replaying) && !CIRCUITS[told?.circuit]) {
        say(root, replaying ? 'This race\'s circuit is not on record, so it cannot be played back.' : 'There is no round to play at the moment. Go back to the challenge page.');

        return;
    }

    const circuit = new Circuit(CIRCUITS[told ? told.circuit : 'c01']);
    const pick = (value, allowed, fallback) => (allowed.includes(value) ? value : fallback);
    const whole = (value, low, high, fallback) => (Number.isInteger(Number(value)) && Number(value) >= low && Number(value) <= high ? Number(value) : fallback);

    /*
     | On a challenge, what is raced is what the round says, and nothing in the
     | address bar is read for it.
     */
    const time = pick(told ? told.time : query.get('time'), TIMES, 'day');
    const laps = whole(told ? told.laps : query.get('laps'), 1, 4, 2);
    const opponents = whole(told ? told.opponents : query.get('cars'), 1, 15, 7);
    const level = pick(told ? told.level : query.get('level'), LEVELS, 'medium');
    const seed = whole(told ? told.seed : query.get('seed'), 1, 2147483646, 7);
    const auto = query.get('auto') === '1' && (!online || import.meta.env.DEV);
    const showDebug = !online || query.get('debug') === '1';
    const quality = pick(query.get('quality'), ['low', 'high'], 'auto');

    const canvas = document.createElement('canvas');

    canvas.className = 'rc-canvas';
    root.append(canvas);

    const view = createView(canvas, circuit, { coarse: isCoarse(), quality, time });
    const hud = createHud(root, circuit);

    // A recorded race, played back for staff. Its own small loop: nothing is
    // driven, nothing is asked of the server.
    if (replaying) {
        watchLayout(root, (layout) => view.resize(layout.width, layout.height, layout.orientation));
        playReplay({ root, circuit, view, hud, config, say });

        return;
    }

    const clock = createClock(config?.server_now);
    const api = online ? createApi(config, clock) : null;
    const sound = createSound();
    const touch = createTouch(root);
    const keyboard = createKeyboard(window);

    let limitMs = online ? told.limit_ms : Number(query.get('limit')) > 0 ? Number(query.get('limit')) * 1000 : laps * 150000;
    let orientation = 'landscape';
    let controls = isCoarse() ? 'touch' : 'keys';
    let garage = readGarage();

    /*
     | ready        the start panel is up
     | checking     watching the frame rate, before a race is asked for (challenge)
     | starting     waiting for the server to hand out a race (challenge)
     | countdown    the three lights
     | running      racing
     | finished     over the line
     | timeout      the time limit ran out
     | interrupted  the page was put in the background
     | blocked      the server said no, and why is on the screen (challenge)
     */
    let phase = 'ready';
    let race = null;
    let driver = null;

    // The quickest race so far: this visit on its own, this round on a challenge.
    let best = online && config.best ? { ms: config.best.result } : null;

    // Challenge only. `token` is the race in progress, and is what its result
    // is sent under; it is null whenever no race is owed to the server.
    let attempts = online ? { ...config.attempts } : null;
    let round = online ? config.round : null;
    let token = null;
    let trace = null;
    let unsent = null; // a finished race the server has not yet been heard from about
    let coasting = false;
    let check = null; // { frames, ms } while the device is being watched
    let reloadAt = 0; // on the server's clock; 0 for never

    let last = performance.now();
    let owed = 0; // seconds of racing not yet stepped
    let phaseClock = 0; // seconds in the current phase
    let debugClock = 0;
    let litShown = 0; // start lights already beeped for
    let bannerUntil = 0; // on phaseClock
    let wrongWay = 0; // seconds spent pointing against the race
    let input = IDLE; // what the player's car was last told, for the engine note
    let shownItem; // undefined until the slot has been drawn once

    // Every car one step ago and now, so the picture can sit between the two.
    let before = [];
    let now = [];
    let poses = [];

    root.dataset.controls = controls;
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

        if (event.repeat || event.target?.tagName === 'SELECT') {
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

    // The page is going: closed, reloaded, or left for another. A race still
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
        full.className = 'rc-full';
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
    soundButton.className = 'rc-full rc-sound';
    soundButton.innerHTML =
        '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M4 9h4l5-4v14l-5-4H4z"/>' +
        '<path class="rc-on" d="M16.5 8.5a5 5 0 0 1 0 7M19 6a8.5 8.5 0 0 1 0 12"/>' +
        '<path class="rc-off" d="M16 9l5 6M21 9l-5 6"/></svg>';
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
     |   __race.advance(12)   run twelve seconds of game, then draw
     |
     | A page that is not in front gets few frames or none, which makes a race
     | impossible to look at from a script. This is stripped from a build.
     */
    let byHand = false;

    if (import.meta.env.DEV) {
        window.__race = {
            advance(seconds) {
                byHand = true;

                for (let left = Math.round(seconds * 60); left > 0; left--) {
                    tick(1000 / 60);
                }

                const me = race.karts[0];

                return { phase, ms: elapsedMs(race), lap: me.lap, place: me.place, travel: Math.round(me.travel), lateral: +me.lateral.toFixed(2), kmh: Math.round(speedOf(me.car) * 3.6), item: me.item };
            },
            // On a challenge this asks the server for a race, skipping only the
            // look at the frame rate, which a page nobody is watching fails.
            start: online ? request : start,
            state: () => ({ phase, attempts, round, running: token !== null, unsent: unsent !== null }),
            race: () => race,
            view,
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
            root.dataset.controls = kind;
            touch.show(kind === 'touch');
        }
    }

    /** Put a fresh grid on the line and wait to be told to go. */
    function reset() {
        race = createRace(circuit, { laps, limitMs, seed, level, opponents, player: garage });
        driver = auto ? createAi(race, race.karts[0], 'hard') : null;
        trace = online ? createTrace(race) : null;
        coasting = false;
        owed = 0;
        litShown = 0;
        bannerUntil = 0;
        wrongWay = 0;
        input = IDLE;

        view.setField(race.karts);
        before = race.karts.map(snapshot);
        now = race.karts.map(snapshot);
        poses = race.karts.map(() => ({}));
        capture(now);
        capture(before);
        view.snap();

        hud.clock(0);
        hud.speed(0);
        hud.place(race.karts[0].place, race.karts.length);
        hud.lap(1, laps);
        hud.map(race.karts);
        hud.banner('');
        hud.lights(-1);
        showItem(null);
        touch.release();
        keyboard.release();
    }

    /** The car, the driver and the colour: the player's own, on every page. */
    function garageChoices() {
        const change = (key) => (value) => {
            garage = { ...garage, [key]: value };
            writeGarage(garage);
            ready();
        };

        return [
            { label: 'Car', value: garage.car, options: CAR_KEYS.map((key) => [key, CARS[key].name]), change: change('car') },
            { label: 'Driver', value: garage.driver, options: DRIVER_KEYS.map((key) => [key, DRIVERS[key]]), change: change('driver') },
            { label: 'Colour', value: garage.paint, options: PAINTS.map((key) => [key, PAINT_NAMES[key]]), change: change('paint') },
        ];
    }

    function drivingHint() {
        if (auto) {
            return 'The automatic driver is at the wheel.';
        }

        return controls === 'touch'
            ? 'The car accelerates by itself. Steer with your thumbs, brake for the bends, and press FIRE to use a weapon.'
            : 'Arrows or WASD to drive. Space uses the weapon you are carrying.';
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
                eyebrow: 'Test drive',
                title: circuit.name,
                rows: [
                    ['Circuit', (circuit.length / 1000).toFixed(2) + ' km'],
                    ...(best ? [['Your best', formatTime(best.ms), 'up']] : []),
                ],
                choices: [
                    ...garageChoices(),
                    { label: 'Laps', value: laps, options: [1, 2, 3, 4].map((n) => [n, String(n)]), change: (n) => reopenWith('laps', n) },
                    { label: 'Cars against you', value: opponents, options: [3, 5, 7, 9, 11, 15].map((n) => [n, String(n)]), change: (n) => reopenWith('cars', n) },
                    { label: 'Their level', value: level, options: LEVELS.map((key) => [key, LEVEL_NAMES[key]]), change: (key) => reopenWith('level', key) },
                    { label: 'Time', value: time, options: TIMES.map((key) => [key, TIME_NAMES[key]]), change: (key) => reopenWith('time', key) },
                ],
                button: 'Start',
                hint: drivingHint() + (controls === 'touch' ? '' : ' R restarts.'),
            },
            start,
        );
    }

    /** Test Drive: the same page with one thing changed. */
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
        flashBanner('GO', GO_SECONDS);
    }

    function flashBanner(text, seconds) {
        hud.banner(text);
        bannerUntil = phaseClock + seconds;
    }

    function finish() {
        phase = 'finished';
        phaseClock = 0;
        coasting = true;
        sound.finish();

        const me = race.karts[0];
        const placed = ['Finished', `${ordinal(me.place)} of ${race.karts.length}`, me.place === 1 ? 'up' : ''];

        if (online) {
            send(placed);

            return;
        }

        const ms = race.finishMs;
        const previous = best;

        if (!best || ms < best.ms) {
            best = { ms };
        }

        hud.clock(ms);
        hud.banner('');
        hud.panel(
            {
                eyebrow: previous && ms < previous.ms ? 'New best' : me.place === 1 ? 'You won' : 'Finished',
                title: formatTime(ms),
                rows: [
                    placed,
                    ...race.lapTimes.map((at, index) => [`Lap ${index + 1}`, formatTime(at - (index ? race.lapTimes[index - 1] : 0))]),
                    ...(previous ? [['Against your best', formatDelta(ms - previous.ms), ms <= previous.ms ? 'up' : 'down']] : []),
                ],
                button: 'Race again',
                hint: `${circuit.name} · ${laps} ${laps === 1 ? 'lap' : 'laps'} · ${TIME_NAMES[time]}`,
            },
            ready,
        );
    }

    function timeout() {
        phase = 'timeout';
        hud.banner('');

        const reached = `Lap ${Math.min(race.karts[0].lap + 1, laps)} of ${laps}`;

        if (online) {
            giveUp({
                eyebrow: 'Out of time',
                title: reached,
                note: 'The time limit ran out before the finish, so there is no time to record. This run has been used.',
            });

            return;
        }

        hud.panel({ eyebrow: 'Out of time', title: reached, rows: [['Time limit', formatTime(elapsedMs(race))]], button: 'Try again' }, ready);
    }

    function interrupt() {
        phase = 'interrupted';
        hud.banner('');
        hud.lights(-1);

        if (online) {
            giveUp({
                eyebrow: 'Race stopped',
                title: 'The game was put in the background',
                note: 'A race cannot be paused: the clock keeps going. This run has been used. Keep this page in front until the finish.',
            });

            return;
        }

        hud.panel(
            {
                eyebrow: 'Race stopped',
                title: 'The game was paused',
                button: 'Start again',
                hint: 'A race cannot be paused: the clock keeps going. Keep this page in front until the finish.',
            },
            ready,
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
        } else if (phase === 'running' || coasting) {
            drive(seconds);
        }

        pose();
        view.draw(race, poses, Math.max(seconds, 0.001));

        const me = race.karts[0];

        if (phase === 'running' || coasting) {
            sound.update({ speed: speedOf(me.car) / me.car.spec.top, throttle: input.throttle, slip: me.car.slip, moving: true });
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

    /** Step the race for as much time as has really passed. */
    function drive(seconds) {
        owed += seconds;

        const device = controls === 'touch' ? touch : keyboard;
        const held = device.read();
        // Pressed once, used once: on the first step that comes along.
        let fire = phase === 'running' && (touch.takeFire() || keyboard.takeFire());

        while (owed >= DT && race.status !== 'timeout') {
            owed -= DT;
            capture(before);
            input = phase !== 'running' ? IDLE : driver ? driver(race, race.karts[0]) : { ...held, use: fire };
            fire = false;
            stepRace(race, input);
            trace?.record(race);
            capture(now);

            if (race.status !== 'running' && phase === 'running') {
                break;
            }
        }

        hear();

        const me = race.karts[0];

        hud.clock(elapsedMs(race));
        hud.speed(speedOf(me.car));
        hud.place(me.place, race.karts.length);
        hud.lap(me.lap + 1, laps);
        hud.map(race.karts);
        showItem(me.item);

        if (phase !== 'running') {
            return;
        }

        // Facing back down the road for more than a moment: say so.
        const ahead = circuit.pointAt(me.distance).heading;
        const against = Math.cos(wrapAngle(me.car.heading - ahead)) < -0.3 && me.spin === 0 && speedOf(me.car) > 3;

        wrongWay = against ? wrongWay + seconds : 0;

        if (wrongWay > 1) {
            hud.banner('WRONG WAY');
            bannerUntil = phaseClock + 0.3;
        } else if (bannerUntil > 0 && phaseClock > bannerUntil) {
            bannerUntil = 0;
            hud.banner('');
        }

        if (race.status === 'finished') {
            finish();
        } else if (race.status === 'timeout') {
            timeout();
        }
    }

    /** What happened in the steps just run: for the ear, the feed and the picture. */
    function hear() {
        const me = race.karts[0];
        const nameOf = (id) => DRIVERS[race.karts.find((kart) => kart.id === id)?.driver] || 'Somebody';
        const near = (x, z) => Math.max(0, 1 - Math.hypot(x - me.car.x, z - me.car.z) / 90);

        for (const event of race.events) {
            const mine = event.kart === 0;
            const byMe = event.by === 0;
            const kart = event.kart === undefined ? null : race.karts.find((one) => one.id === event.kart);

            switch (event.type) {
                case 'pickup':
                    if (mine) {
                        sound.pickup();
                        hud.feed(`${ITEMS[event.item].name}!`, 'good');
                    }

                    break;
                case 'fire':
                    if (mine || near(kart.car.x, kart.car.z) > 0.4) {
                        sound.fire();
                    }

                    break;
                case 'mine':
                    if (mine) {
                        sound.mine();
                    }

                    break;
                case 'shield':
                    if (mine) {
                        sound.shield();
                    }

                    break;
                case 'boost':
                    if (mine) {
                        sound.nitro();
                    }

                    break;
                case 'burst':
                    view.burst(event.x, event.z, 'fire', 8);

                    if (near(event.x, event.z) > 0) {
                        sound.boom(near(event.x, event.z));
                    }

                    break;
                case 'hit':
                    if (mine) {
                        hud.flash();
                        hud.feed(byMe ? 'Caught by your own mine' : `Hit by ${nameOf(event.by)}'s ${WEAPON_NAMES[event.weapon]}`, 'bad');
                    } else if (byMe) {
                        hud.feed(`Your ${WEAPON_NAMES[event.weapon]} hit ${nameOf(event.kart)}`, 'good');
                    }

                    break;
                case 'blocked':
                    if (mine) {
                        sound.blocked();
                        hud.flash(true);
                        hud.feed('Your shield took it', 'good');
                    } else if (byMe) {
                        hud.feed(`${nameOf(event.kart)}'s shield took it`);
                    }

                    break;
                case 'crash':
                    view.burst(kart.car.x, kart.car.z, 'fire', 4);

                    if (mine) {
                        sound.crash();
                        hud.flash();
                        hud.feed(`Rammed by ${nameOf(event.by)}`, 'bad');
                    } else if (byMe) {
                        sound.crash();
                        hud.feed(`You rammed ${nameOf(event.kart)} off line`, 'good');
                    }

                    break;
                case 'bump':
                    if (mine || byMe) {
                        sound.bump();
                    }

                    break;
                case 'wall':
                    if (mine) {
                        sound.bump();
                    }

                    break;
                case 'splash':
                    view.burst(kart.car.x, kart.car.z, 'water', 6);

                    if (mine) {
                        sound.splash();
                        hud.feed('Puddle!', 'bad');
                    }

                    break;
                case 'lap':
                    if (mine) {
                        sound.lap();
                        flashBanner(event.last ? 'FINAL LAP' : `LAP ${event.lap}`, 1.6);
                    }

                    break;
                default:
                    break;
            }
        }

        race.events.length = 0;
    }

    function showItem(item) {
        if (item === shownItem) {
            return;
        }

        shownItem = item;
        hud.item(item, item ? ITEMS[item].name : '');
        touch.item(item ? ITEM_ART[item] : '');
    }

    /* --------------------------------------------------------------------
     | On a challenge
     * ----------------------------------------------------------------- */

    /**
     | The page has just opened.
     |
     | If this tab was reloaded with a race in progress, that race is still open
     | on the server and its player could not start another until it timed
     | out. So it is ended first. The one exception is a race handed out for a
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
                title: circuit.name,
                rows: [
                    ['Runs left this round', `${attempts.left} of ${attempts.allowed}`, attempts.left > 0 ? '' : 'down'],
                    ['Race', `${laps} ${laps === 1 ? 'lap' : 'laps'} · ${opponents} cars against you · ${TIME_NAMES[time]}`],
                    ...(best ? [['Your best this round', formatTime(best.ms), 'up']] : []),
                ],
                choices: garageChoices(),
                button: 'Start Race',
                hint: 'Starting uses one of your runs, and a race cannot be paused or restarted. Your time over the laps is what counts. ' + drivingHint(),
                leave: { text: 'Back to the challenge', href: config.urls.exit },
            },
            begin,
        );
    }

    /** Start was pressed. Nothing is spent yet. */
    function begin() {
        // What this page was built for has moved on: the round is over, or it
        // has stopped taking runs. A fresh page says it with the right round on it.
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

    /** Ask the server for a race. This is where an attempt is spent. */
    async function request() {
        check = null;
        phase = 'starting';
        hud.panel({ eyebrow: 'One moment', title: 'Starting your race' });

        const answer = await api.start();
        const data = answer.data;

        if (answer.ok && data.started) {
            attempts = { allowed: data.attempt.allowed, left: data.attempt.left };
            round = data.round || round;

            if (data.best) {
                best = { ms: data.best.result };
            }

            const handed = { token: data.token, setupKey: data.setup_key, deadlineAt: data.attempt.deadline_at };

            /*
             | The race is for a round this page is not showing: one round became
             | the next between the page opening and Start being pressed. The
             | run is real and already spent, so it is kept, the page is loaded
             | again with the right round on it, and arrive() takes it from there.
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
                        : 'Check the connection, then try again. If a race did get started, it will be shown as in progress.',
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
        // next round has begun, or a race elsewhere has timed out.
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
            root.querySelector('.rc-hint').textContent = waitingLine();
        }
    }

    /** Over the line: send the time and the recording, and say how it went. */
    async function send(placed) {
        const ms = race.finishMs;

        unsent = {
            token,
            ms,
            placed,
            body: { result: ms, splits: [...race.lapTimes], trace: trace.finish(race) },
        };
        token = null;

        hud.clock(ms);
        hud.banner('');

        await deliver();
    }

    async function deliver() {
        const { ms, placed } = unsent;

        hud.panel({ eyebrow: 'Finished', title: formatTime(ms), note: 'Sending your time…' });

        const answer = await api.finish(unsent.token, unsent.body);
        const data = answer.data;

        // Not reached, or the server fell over, after every retry. The race is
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
                            ? 'This race has been recorded. Your place is on the challenge page.'
                            : 'This race is not known to the server, so it could not be recorded.',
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
                    note: data.message || 'This race could not be verified, so it does not count.',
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
            best = { ms };
        }

        hud.panel(
            {
                eyebrow: data.is_best && previous ? 'New best' : 'Finished',
                title: data.result_text || formatTime(ms),
                rows: [
                    ['Place this round', ordinal(data.place), data.place === 1 ? 'up' : ''],
                    ['Against the computer', placed[1], placed[2]],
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

    /** A race that ended with no time: out of time, or put in the background. */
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
        return { x: 0, z: 0, heading: 0, steer: 0, forward: 0 };
    }

    function capture(into) {
        for (let i = 0; i < race.karts.length; i++) {
            const car = race.karts[i].car;
            const one = into[i];

            one.x = car.x;
            one.z = car.z;
            one.heading = car.heading;
            one.steer = car.steer;
            one.forward = forwardSpeedOf(car);
        }
    }

    /** Where to draw every car: part-way between its last two steps. */
    function pose() {
        const t = phase === 'running' || coasting ? Math.min(owed / DT, 1) : 1;

        for (let i = 0; i < race.karts.length; i++) {
            const kart = race.karts[i];
            const a = before[i];
            const b = now[i];
            const into = poses[i];
            const forward = a.forward + (b.forward - a.forward) * t;
            const steer = a.steer + (b.steer - a.steer) * t;

            into.x = a.x + (b.x - a.x) * t;
            into.z = a.z + (b.z - a.z) * t;
            into.heading = a.heading + wrapAngle(b.heading - a.heading) * t;
            into.steer = steer;
            into.forward = forward;
            // Rolled out of the bend it is steering into.
            into.lean = steer * 0.06 * Math.min(1, Math.abs(forward) / 18) + (kart.wobble > 0 ? Math.sin(race.step * 0.7) * 0.09 * (kart.wobble / WOBBLE_STEPS) : 0);
            // Nose down under braking, up under power.
            into.dip = Math.max(-0.08, Math.min(0.08, ((a.forward - b.forward) / DT) * 0.004));
            // Hit: twice round, quick at first and slowing, ending the way it is really pointing.
            into.spin = kart.spin > 0 ? (1 - (kart.spin / SPIN_STEPS) ** 2) * Math.PI * 4 : 0;
            into.shield = kart.shield > 0;
            into.nitro = kart.nitro > 0;
            into.rush = Math.abs(forward) / (kart.car.spec.top * (into.nitro ? 1 : BOOST_TOP * 0.82));
        }
    }
}

function readGarage() {
    let kept = {};

    try {
        kept = JSON.parse(window.localStorage.getItem(GARAGE)) || {};
    } catch {
        // Nothing kept, or nowhere to keep it.
    }

    return {
        car: CAR_KEYS.includes(kept.car) ? kept.car : 'kart',
        driver: DRIVER_KEYS.includes(kept.driver) ? kept.driver : 'singa',
        paint: PAINTS.includes(kept.paint) ? kept.paint : 'merah',
    };
}

function writeGarage(garage) {
    try {
        window.localStorage.setItem(GARAGE, JSON.stringify(garage));
    } catch {
        // Private browsing: remembered for this visit only.
    }
}

/** A sentence in place of the game, for when the game cannot be shown. */
function say(root, text) {
    const sorry = document.createElement('p');

    sorry.className = 'rc-sorry';
    sorry.textContent = text;
    root.append(sorry);
}
