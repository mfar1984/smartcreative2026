import * as THREE from 'three';

/*
 | How the time of day and the weather look.
 |
 | One plain object, worked out once when the stage is built, that every other
 | part of the picture reads: the sky's colours, where the light comes from and
 | how strong it is, how thick the fog is, whether the road is wet or under snow,
 | whether the car needs its lamps, and what is falling.
 |
 | The time of day sets the light. The weather then greys it over, pulls the fog
 | in and adds what falls. That way the twelve pairings are three times and four
 | weathers, and none of them has to be drawn by hand.
 |
 | How slippery the road is belongs to the driving model (sim/surface.js), not to
 | this file. What is here only has to look like what the car feels.
 */

export const TIMES = ['day', 'dusk', 'night'];
export const WEATHERS = ['clear', 'rain', 'fog', 'snow'];

const TIME = {
    day: {
        horizon: 0xbfe0ee,
        zenith: 0x3f86c9,
        glow: 0xfff3d6,
        cloud: 0xffffff,
        sun: [0.55, 0.8, 0.3],
        sunColour: 0xfff0d0,
        sunPower: 2.6,
        skyLight: 0xdcefff,
        groundLight: 0x6b7a4a,
        ambient: 1.5,
        exposure: 0.95,
        brightness: 1,
        stars: 0,
        lamps: 0,
    },
    dusk: {
        horizon: 0xf0a878,
        zenith: 0x3d4f86,
        glow: 0xffb066,
        cloud: 0xffc9a8,
        // Low, and ahead and to the side of most of the road: long shadows, and
        // a glare on the bends that face it.
        sun: [0.78, 0.17, 0.6],
        sunColour: 0xffa45c,
        sunPower: 2.2,
        skyLight: 0xffc8a6,
        groundLight: 0x4d4a3c,
        ambient: 0.85,
        exposure: 1.0,
        brightness: 0.62,
        stars: 0,
        lamps: 0.55,
    },
    night: {
        horizon: 0x1b2440,
        zenith: 0x03060f,
        glow: 0xc9d6ff,
        cloud: 0x2a3348,
        // The moon. Enough to see the shape of the hills, not the road.
        sun: [-0.42, 0.62, 0.48],
        sunColour: 0x9db0e0,
        sunPower: 0.32,
        skyLight: 0x34466e,
        groundLight: 0x0d110f,
        ambient: 0.32,
        exposure: 1.2,
        brightness: 0.13,
        stars: 1,
        lamps: 1,
    },
};

const WEATHER = {
    clear: { overcast: 0, tone: 0xffffff, cover: 0, fogNear: 70, fogFar: 300, sun: 1, falling: null },
    // Grey and wet: the road shines, the far hills go.
    rain: { overcast: 0.82, tone: 0x7c8792, cover: 0.85, fogNear: 35, fogFar: 190, sun: 0.3, falling: 'rain' },
    // The one that hides the road. Bends come out of it rather than being seen
    // from far off, which is the whole of what fog is for.
    fog: { overcast: 0.95, tone: 0xc3c9cf, cover: 1, fogNear: 4, fogFar: 72, sun: 0.35, falling: null },
    snow: { overcast: 0.78, tone: 0xd6dde5, cover: 0.8, fogNear: 25, fogFar: 160, sun: 0.45, falling: 'snow' },
};

/**
 | @param time     day | dusk | night; anything else is day
 | @param weather  clear | rain | fog | snow; anything else is clear
 */
export function makeConditions(time, weather) {
    const light = TIME[time] || TIME.day;
    const sky = WEATHER[weather] || WEATHER.clear;

    // Grey over the sky in the weather's own colour, dimmed to the time of day.
    const grey = new THREE.Color(sky.tone).multiplyScalar(light.brightness);
    const horizon = new THREE.Color(light.horizon).lerp(grey, sky.overcast);
    const zenith = new THREE.Color(light.zenith).lerp(grey.clone().multiplyScalar(0.82), sky.overcast);

    // Night fog is not grey, it is the dark the lamps run into.
    const fog = horizon.clone();

    return {
        time: TIME[time] ? time : 'day',
        weather: WEATHER[weather] ? weather : 'clear',

        horizon,
        zenith,
        glow: new THREE.Color(light.glow).multiplyScalar(1 - sky.overcast * 0.85),
        cloud: new THREE.Color(light.cloud).lerp(grey, sky.overcast * 0.6),
        cover: sky.cover,
        stars: light.stars * (1 - sky.overcast),

        sun: new THREE.Vector3(...light.sun).normalize(),
        sunColour: new THREE.Color(light.sunColour),
        sunPower: light.sunPower * sky.sun,
        // Under cloud there is no hard shadow, only a darker patch.
        shadow: sky.overcast > 0.5 ? 0.45 : 1,

        skyLight: new THREE.Color(light.skyLight).lerp(grey, sky.overcast * 0.5),
        groundLight: new THREE.Color(light.groundLight),
        ambient: light.ambient * (1 - sky.overcast * 0.15),
        exposure: light.exposure,

        fog,
        fogNear: sky.fogNear,
        fogFar: sky.fogFar,

        lamps: light.lamps,
        wet: weather === 'rain',
        snow: weather === 'snow',
        falling: sky.falling,
    };
}
