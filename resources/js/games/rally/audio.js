/*
 | The game's sound, made as it plays.
 |
 | No sound files: an engine is two oscillators through a filter, tyres and
 | gravel are noise through a band of frequencies, rain is the same noise lower
 | down, and the start beeps are a plain tone. Like the pictures, nothing to
 | download and nothing that belongs to anybody else.
 |
 | Browsers allow sound only after the player has pressed something, so nothing
 | is made until unlock() is called from a press. The player's choice of sound on
 | or off is remembered on this device.
 */

const STORE = 'rally-sound';

const GEARS = 5;
const IDLE_HZ = 42;
const TOP_HZ = 150;

/**
 | @param options  { surface, weather }
 */
export function createSound(options = {}) {
    let context = null;
    let master = null;
    let engine = null;
    let tyres = null;
    let road = null;
    let muted = readMuted();
    let failed = false;

    function unlock() {
        if (failed) {
            return;
        }

        try {
            if (!context) {
                build();
            }

            if (context.state === 'suspended') {
                context.resume().catch(() => {});
            }
        } catch {
            // No Web Audio: the game is just quiet.
            failed = true;
        }
    }

    function build() {
        const Context = window.AudioContext || window.webkitAudioContext;

        context = new Context();
        master = context.createGain();
        master.gain.value = muted ? 0 : 0.8;
        master.connect(context.destination);

        const noise = noiseBuffer(context);

        // The engine: a rasp and a growl an octave under it, through a filter
        // that opens with the throttle.
        engine = {
            rasp: context.createOscillator(),
            growl: context.createOscillator(),
            filter: context.createBiquadFilter(),
            level: context.createGain(),
        };
        engine.rasp.type = 'sawtooth';
        engine.growl.type = 'square';
        engine.filter.type = 'lowpass';
        engine.filter.Q.value = 3;
        engine.level.gain.value = 0;

        const growlLevel = context.createGain();

        growlLevel.gain.value = 0.5;
        engine.rasp.connect(engine.filter);
        engine.growl.connect(growlLevel).connect(engine.filter);
        engine.filter.connect(engine.level).connect(master);
        engine.rasp.start();
        engine.growl.start();

        // The tyres when the car slides: a squeal on tarmac, a hiss on gravel.
        tyres = band(noise, options.surface === 'gravel' ? 900 : 2100, options.surface === 'gravel' ? 0.8 : 6);

        // What the road sounds like under the car at speed.
        road = band(noise, options.surface === 'gravel' ? 520 : 260, 0.9);

        // Rain on the roof, for as long as it is raining.
        if (options.weather === 'rain') {
            const rain = band(noise, 3200, 0.4);

            rain.level.gain.value = 0.05;
        }
    }

    function band(buffer, frequency, q) {
        const source = context.createBufferSource();
        const filter = context.createBiquadFilter();
        const level = context.createGain();

        source.buffer = buffer;
        source.loop = true;
        filter.type = 'bandpass';
        filter.frequency.value = frequency;
        filter.Q.value = q;
        level.gain.value = 0;
        source.connect(filter).connect(level).connect(master);
        source.start();

        return { source, filter, level };
    }

    /**
     | Once a frame.
     |
     | @param state  { speed: 0..1 of top speed, throttle: 0..1, slip: m/s sideways, moving: bool }
     */
    function update(state) {
        if (!context || context.state !== 'running') {
            return;
        }

        const now = context.currentTime;
        const speed = Math.min(Math.max(state.speed || 0, 0), 1);
        const throttle = state.moving ? Math.min(Math.max(state.throttle || 0, 0), 1) : 0;

        // Up through the gears: the note climbs, drops at each change, climbs again.
        const geared = speed * GEARS;
        const gear = Math.min(Math.floor(geared), GEARS - 1);
        const within = geared - gear;
        const rev = gear === 0 ? within : 0.35 + within * 0.65;
        const hz = IDLE_HZ + (TOP_HZ - IDLE_HZ) * rev * (0.8 + gear * 0.05);

        engine.rasp.frequency.setTargetAtTime(hz, now, 0.04);
        engine.growl.frequency.setTargetAtTime(hz / 2, now, 0.04);
        engine.filter.frequency.setTargetAtTime(380 + throttle * 1500 + speed * 600, now, 0.06);
        engine.level.gain.setTargetAtTime(state.moving === false && speed < 0.01 ? 0.05 : 0.07 + throttle * 0.07, now, 0.08);

        const sliding = Math.min(Math.max((Math.abs(state.slip || 0) - 1.6) / 4, 0), 1) * Math.min(speed * 4, 1);

        tyres.level.gain.setTargetAtTime(sliding * (options.surface === 'gravel' ? 0.22 : 0.12), now, 0.05);
        road.level.gain.setTargetAtTime(Math.min(speed * 1.4, 1) * (options.surface === 'gravel' ? 0.16 : 0.07), now, 0.1);
    }

    /** A start-light beep; `high` for the one that means go. */
    function beep(high = false) {
        if (!context || context.state !== 'running') {
            return;
        }

        const now = context.currentTime;
        const tone = context.createOscillator();
        const level = context.createGain();

        tone.type = 'sine';
        tone.frequency.value = high ? 1320 : 660;
        level.gain.setValueAtTime(0, now);
        level.gain.linearRampToValueAtTime(0.28, now + 0.01);
        level.gain.setTargetAtTime(0, now + (high ? 0.45 : 0.18), 0.04);
        tone.connect(level).connect(master);
        tone.start(now);
        tone.stop(now + 1);
    }

    /** Everything quiet, for between runs. The engine stays at idle. */
    function hush() {
        update({ speed: 0, throttle: 0, slip: 0, moving: false });
    }

    function toggle() {
        muted = !muted;

        try {
            window.localStorage.setItem(STORE, muted ? 'off' : 'on');
        } catch {
            // Private browsing: remembered for this visit only.
        }

        if (master) {
            master.gain.setTargetAtTime(muted ? 0 : 0.8, context.currentTime, 0.03);
        }

        return muted;
    }

    function pause() {
        context?.suspend().catch(() => {});
    }

    return { unlock, update, beep, hush, toggle, pause, isMuted: () => muted };
}

function readMuted() {
    try {
        return window.localStorage.getItem(STORE) === 'off';
    } catch {
        return false;
    }
}

/** Two seconds of white noise, looped by whatever plays it. */
function noiseBuffer(context) {
    const buffer = context.createBuffer(1, context.sampleRate * 2, context.sampleRate);
    const data = buffer.getChannelData(0);

    for (let index = 0; index < data.length; index++) {
        data[index] = Math.random() * 2 - 1;
    }

    return buffer;
}
