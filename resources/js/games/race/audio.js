/*
 | The game's sound, made as it plays.
 |
 | No sound files: an engine is two oscillators through a filter, tyres are
 | noise through a band of frequencies, a rocket is the same noise swept, an
 | explosion is noise dropped low and let go. Like the pictures, nothing to
 | download and nothing that belongs to anybody else.
 |
 | Browsers allow sound only after the player has pressed something, so nothing
 | is made until unlock() is called from a press. The player's choice of sound on
 | or off is remembered on this device.
 */

const STORE = 'race-sound';

const GEARS = 5;
const IDLE_HZ = 55;
const TOP_HZ = 190;

export function createSound() {
    let context = null;
    let master = null;
    let engine = null;
    let tyres = null;
    let road = null;
    let noise = null;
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
        noise = noiseBuffer(context);

        // The engine: a rasp and a growl an octave under it, through a filter
        // that opens with the throttle. A small engine, so pitched higher than
        // a rally car's.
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

        growlLevel.gain.value = 0.45;
        engine.rasp.connect(engine.filter);
        engine.growl.connect(growlLevel).connect(engine.filter);
        engine.filter.connect(engine.level).connect(master);
        engine.rasp.start();
        engine.growl.start();

        tyres = band(2100, 6);
        road = band(260, 0.9);
    }

    function band(frequency, q) {
        const source = context.createBufferSource();
        const filter = context.createBiquadFilter();
        const level = context.createGain();

        source.buffer = noise;
        source.loop = true;
        filter.type = 'bandpass';
        filter.frequency.value = frequency;
        filter.Q.value = q;
        level.gain.value = 0;
        source.connect(filter).connect(level).connect(master);
        source.start();

        return { source, filter, level };
    }

    const live = () => context && context.state === 'running';

    /**
     | Once a frame.
     |
     | @param state  { speed: 0..1 of top speed (more on nitro), throttle: 0..1, slip: m/s sideways, moving: bool }
     */
    function update(state) {
        if (!live()) {
            return;
        }

        const now = context.currentTime;
        const speed = Math.min(Math.max(state.speed || 0, 0), 1.3);
        const throttle = state.moving ? Math.min(Math.max(state.throttle || 0, 0), 1) : 0;

        // Up through the gears: the note climbs, drops at each change, climbs again.
        const geared = Math.min(speed, 0.999) * GEARS;
        const gear = Math.min(Math.floor(geared), GEARS - 1);
        const within = geared - gear;
        const rev = gear === 0 ? within : 0.35 + within * 0.65;
        const hz = (IDLE_HZ + (TOP_HZ - IDLE_HZ) * rev * (0.8 + gear * 0.05)) * (speed > 1 ? 1 + (speed - 1) * 0.8 : 1);

        engine.rasp.frequency.setTargetAtTime(hz, now, 0.04);
        engine.growl.frequency.setTargetAtTime(hz / 2, now, 0.04);
        engine.filter.frequency.setTargetAtTime(420 + throttle * 1500 + speed * 700, now, 0.06);
        engine.level.gain.setTargetAtTime(state.moving === false && speed < 0.01 ? 0.04 : 0.06 + throttle * 0.06, now, 0.08);

        const sliding = Math.min(Math.max((Math.abs(state.slip || 0) - 1.6) / 4, 0), 1) * Math.min(speed * 4, 1);

        tyres.level.gain.setTargetAtTime(sliding * 0.12, now, 0.05);
        road.level.gain.setTargetAtTime(Math.min(speed * 1.4, 1) * 0.07, now, 0.1);
    }

    /** A plain tone that starts and dies away. */
    function tone(from, to, seconds, level = 0.25, type = 'sine') {
        if (!live()) {
            return;
        }

        const now = context.currentTime;
        const voice = context.createOscillator();
        const gain = context.createGain();

        voice.type = type;
        voice.frequency.setValueAtTime(from, now);
        voice.frequency.exponentialRampToValueAtTime(Math.max(to, 1), now + seconds);
        gain.gain.setValueAtTime(0, now);
        gain.gain.linearRampToValueAtTime(level, now + 0.01);
        gain.gain.exponentialRampToValueAtTime(0.0001, now + seconds);
        voice.connect(gain).connect(master);
        voice.start(now);
        voice.stop(now + seconds + 0.05);
    }

    /** A burst of noise through a filter that moves. */
    function rush(from, to, seconds, level = 0.3, q = 1, kind = 'bandpass') {
        if (!live()) {
            return;
        }

        const now = context.currentTime;
        const source = context.createBufferSource();
        const filter = context.createBiquadFilter();
        const gain = context.createGain();

        source.buffer = noise;
        source.loop = true;
        filter.type = kind;
        filter.Q.value = q;
        filter.frequency.setValueAtTime(from, now);
        filter.frequency.exponentialRampToValueAtTime(Math.max(to, 20), now + seconds);
        gain.gain.setValueAtTime(0, now);
        gain.gain.linearRampToValueAtTime(level, now + 0.015);
        gain.gain.exponentialRampToValueAtTime(0.0001, now + seconds);
        source.connect(filter).connect(gain).connect(master);
        source.start(now, Math.random());
        source.stop(now + seconds + 0.05);
    }

    /** A start-light beep; `high` for the one that means go. */
    function beep(high = false) {
        if (!live()) {
            return;
        }

        const now = context.currentTime;
        const voice = context.createOscillator();
        const level = context.createGain();

        voice.type = 'sine';
        voice.frequency.value = high ? 1320 : 660;
        level.gain.setValueAtTime(0, now);
        level.gain.linearRampToValueAtTime(0.28, now + 0.01);
        level.gain.setTargetAtTime(0, now + (high ? 0.45 : 0.18), 0.04);
        voice.connect(level).connect(master);
        voice.start(now);
        voice.stop(now + 1);
    }

    const effects = {
        pickup() {
            tone(660, 990, 0.12, 0.2, 'triangle');
            setTimeout(() => tone(990, 1480, 0.16, 0.2, 'triangle'), 90);
        },
        fire: () => rush(2600, 500, 0.5, 0.34, 1.2),
        mine: () => tone(300, 120, 0.18, 0.22, 'square'),
        shield: () => tone(330, 880, 0.45, 0.16, 'sine'),
        blocked: () => tone(1200, 500, 0.25, 0.2, 'triangle'),
        nitro: () => rush(500, 3200, 0.9, 0.28, 0.8),
        splash: () => rush(3800, 1200, 0.4, 0.2, 0.6),
        bump() {
            rush(500, 120, 0.16, 0.4, 0.8, 'lowpass');
            tone(140, 60, 0.14, 0.3, 'square');
        },
        crash() {
            rush(1400, 90, 0.7, 0.55, 0.7, 'lowpass');
            tone(180, 40, 0.5, 0.35, 'sawtooth');
        },
        /** @param near  1 beside the player, down to 0 far away */
        boom(near = 1) {
            rush(900, 50, 0.9, 0.12 + 0.5 * near, 0.6, 'lowpass');
            tone(110, 32, 0.7, 0.1 + 0.3 * near, 'sine');
        },
        lap: () => {
            tone(880, 880, 0.12, 0.2);
            setTimeout(() => tone(1175, 1175, 0.2, 0.2), 130);
        },
        finish() {
            [660, 880, 1100, 1320].forEach((hz, i) => setTimeout(() => tone(hz, hz, 0.22, 0.22, 'triangle'), i * 120));
        },
    };

    /** Everything quiet, for between races. The engine stays at idle. */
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

    return { unlock, update, beep, hush, toggle, pause, isMuted: () => muted, ...effects };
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
