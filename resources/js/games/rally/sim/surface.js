/*
 | How much the tyres can hold, by what the road is made of and what has fallen
 | on it.
 |
 | 1.00 is dry tarmac. Everything else is a fraction of it, and the fraction is
 | applied to braking, to traction and to cornering alike, so a wet road is slower
 | everywhere rather than only in the bends.
 |
 | Fog is mostly something to see through, but it leaves the road damp, so it
 | takes a little off as well.
 |
 | The four weathers are the four the server rotates a challenge's rounds
 | through (RallyGame::WEATHERS). They are tuned by hand, here and nowhere else;
 | after changing one, run "npm run build:stages", which checks that every stage
 | can still be finished in every weather inside a round's time limit.
 */
const GRIP = {
    tarmac: { clear: 1.0, rain: 0.75, fog: 0.9, snow: 0.5 },
    gravel: { clear: 0.7, rain: 0.6, fog: 0.66, snow: 0.45 },
};

/** What is left of the grip once the car has left the road. */
export const OFF_ROAD_GRIP = 0.55;

export const SURFACES = Object.keys(GRIP);
export const WEATHERS = Object.keys(GRIP.tarmac);

export function gripFor(surface, weather = 'clear') {
    const row = GRIP[surface];

    if (row === undefined) {
        throw new Error(`Unknown surface "${surface}".`);
    }

    const grip = row[weather];

    if (grip === undefined) {
        throw new Error(`Unknown weather "${weather}".`);
    }

    return grip;
}
