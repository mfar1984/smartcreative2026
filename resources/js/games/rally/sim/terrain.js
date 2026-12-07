/*
 | The height of the ground at any point, as a pure function of position.
 |
 | The road is laid on this surface and the hills around it are drawn from it, so
 | the two always agree: wherever the road goes, the ground is already there.
 |
 | Three slow waves, added. No noise table and no state, so the stage builder in
 | Node and the game in a phone get the same hill from the same seed.
 */
export function makeTerrain(seed) {
    const random = mulberry32(seed);
    const phase = [random(), random(), random(), random()].map((value) => value * Math.PI * 2);

    return function heightAt(x, z) {
        return (
            7 * Math.sin(x * 0.015 + phase[0]) * Math.cos(z * 0.0131 + phase[1]) +
            4 * Math.sin((x + z) * 0.0241 + phase[2]) +
            1.5 * Math.sin(x * 0.0449 - z * 0.0397 + phase[3])
        );
    };
}

/**
 | A small seeded generator.
 |
 | Used for scenery as well as terrain. Math.random would put the trees somewhere
 | different on every load, and on a stage people race more than once the trees
 | are landmarks.
 */
export function mulberry32(seed) {
    let state = seed >>> 0;

    return function next() {
        state = (state + 0x6d2b79f5) >>> 0;

        let mixed = state;
        mixed = Math.imul(mixed ^ (mixed >>> 15), mixed | 1);
        mixed ^= mixed + Math.imul(mixed ^ (mixed >>> 7), mixed | 61);

        return ((mixed ^ (mixed >>> 14)) >>> 0) / 4294967296;
    };
}
