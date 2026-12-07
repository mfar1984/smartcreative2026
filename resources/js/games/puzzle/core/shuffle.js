/*
 | The order the pieces wait in the tray.
 |
 | From the round's seed, so everybody in a round starts from the same tray and
 | nobody is handed the corners first by luck.
 */
import { createRng } from './rng.js';

export function trayOrder(count, seed) {
    // A different stream from the one that cut the pieces, or the tray would
    // follow the cut.
    const random = createRng((seed ^ 0x7ac1e5) >>> 0);
    const order = Array.from({ length: count }, (_, id) => id);

    for (let last = count - 1; last > 0; last--) {
        const pick = Math.floor(random() * (last + 1));

        [order[last], order[pick]] = [order[pick], order[last]];
    }

    return order;
}
