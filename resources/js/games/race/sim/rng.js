/*
 | Chance that is the same every time.
 |
 | Which weapon a crate hands out and what a computer driver decides are both
 | drawn from this, never from Math.random, so a race with the same start and
 | the same steering is the same race on every device.
 */
export function createRng(seed) {
    let state = (seed >>> 0) % 2147483647;

    if (state === 0) {
        state = 20261231;
    }

    const next = () => {
        state = (state * 16807) % 2147483647;

        return state / 2147483647;
    };

    return {
        /** 0 up to, not including, 1. */
        next,

        /** A whole number from 0 up to, not including, `count`. */
        below: (count) => Math.floor(next() * count),

        /** One of a list, by weight: [[value, weight], ...]. */
        pick(weighted) {
            let total = 0;

            for (const [, weight] of weighted) {
                total += weight;
            }

            let roll = next() * total;

            for (const [value, weight] of weighted) {
                roll -= weight;

                if (roll < 0) {
                    return value;
                }
            }

            return weighted[weighted.length - 1][0];
        },
    };
}
