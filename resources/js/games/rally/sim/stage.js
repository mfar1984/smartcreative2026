/*
 | A stage: a line down the middle of a road, and the questions asked of it.
 |
 | The centreline is sampled at a fixed spacing, so point i is always i × step
 | metres from the start. That is what makes "how far along is the car" a matter
 | of finding the nearest segment rather than adding lengths up.
 |
 | Read by the game to draw the road, by the driving loop to know where the car
 | is, and by the stage builder. The server reads the same JSON to check a run,
 | which is why nothing here invents data the file does not carry.
 */
export class Stage {
    constructor(data) {
        this.id = data.id;
        this.name = data.name;
        this.surface = data.surface;
        this.length = data.length_m;
        this.width = data.width_m;
        this.step = data.step_m;
        this.points = data.centreline;
        this.sectors = data.sectors;
        this.parMs = data.par_ms;
        this.seed = data.scenery_seed;
        this.last = this.points.length - 1;

        if (Math.abs(this.last * this.step - this.length) > 0.01) {
            throw new Error(`Stage ${this.id}: the centreline does not add up to its length.`);
        }
    }

    /**
     | The road at a distance from the start.
     |
     | Runs straight on past either end, so the car has somewhere to stand behind
     | the start line and somewhere to go after the finish.
     */
    pointAt(distance) {
        const index = clampInt(Math.floor(distance / this.step), 0, this.last - 1);
        const a = this.points[index];
        const b = this.points[index + 1];
        const along = (distance - index * this.step) / this.step;

        return {
            x: a[0] + (b[0] - a[0]) * along,
            z: a[1] + (b[1] - a[1]) * along,
            y: a[2] + (b[2] - a[2]) * clamp01(along),
            heading: Math.atan2(b[0] - a[0], b[1] - a[1]),
        };
    }

    /**
     | Where a position is relative to the road.
     |
     | `hint` is the segment the car was on last time. Only a window around it is
     | searched, and it reaches further forwards than back. That is deliberate and
     | not just for speed: where the road doubles back on itself, the nearest
     | piece of tarmac can be the far leg of the hairpin, and a search of the
     | whole stage would let a car jump across to it.
     |
     | Pass -1 to search everything, for a position with no history.
     |
     | @returns {{ distance: number, lateral: number, index: number }}
     |          lateral is positive to the right of the direction of travel
     */
    project(x, z, hint = -1) {
        const from = hint < 0 ? 0 : Math.max(0, hint - 4);
        const to = hint < 0 ? this.last - 1 : Math.min(this.last - 1, hint + 14);

        let best = Infinity;
        let bestIndex = from;
        let bestAlong = 0;
        let bestLateral = 0;

        for (let index = from; index <= to; index++) {
            const a = this.points[index];
            const b = this.points[index + 1];
            const dx = b[0] - a[0];
            const dz = b[1] - a[1];
            const lengthSquared = dx * dx + dz * dz;

            let along = ((x - a[0]) * dx + (z - a[1]) * dz) / lengthSquared;

            // The two end segments are left open, so a car behind the start reads
            // as a negative distance and a car past the finish as more than the
            // length. Every segment in between is closed.
            if (index > 0 && along < 0) {
                along = 0;
            }

            if (index < this.last - 1 && along > 1) {
                along = 1;
            }

            const px = a[0] + dx * along;
            const pz = a[1] + dz * along;
            const distanceSquared = (x - px) * (x - px) + (z - pz) * (z - pz);

            if (distanceSquared < best) {
                best = distanceSquared;
                bestIndex = index;
                bestAlong = along;

                // Cross product of the road's direction and the offset: which side.
                const side = dz * (x - px) - dx * (z - pz);
                bestLateral = Math.sqrt(distanceSquared) * (side >= 0 ? 1 : -1);
            }
        }

        return {
            distance: (bestIndex + bestAlong) * this.step,
            lateral: bestLateral,
            index: bestIndex,
        };
    }

    /**
     | How sharply the road bends at each point, in radians per metre.
     |
     | Signed: positive bends right. Used to work out how fast a corner can be
     | taken, and by the scenery to know which side of a bend is the outside.
     */
    curvatures() {
        if (this.cachedCurvatures) {
            return this.cachedCurvatures;
        }

        const result = new Float32Array(this.points.length);

        for (let index = 1; index < this.last; index++) {
            const before = this.points[index - 1];
            const here = this.points[index];
            const after = this.points[index + 1];
            const incoming = Math.atan2(here[0] - before[0], here[1] - before[1]);
            const outgoing = Math.atan2(after[0] - here[0], after[1] - here[1]);

            let turn = outgoing - incoming;

            if (turn > Math.PI) {
                turn -= Math.PI * 2;
            } else if (turn < -Math.PI) {
                turn += Math.PI * 2;
            }

            result[index] = turn / this.step;
        }

        this.cachedCurvatures = result;

        return result;
    }
}

function clampInt(value, low, high) {
    return value < low ? low : value > high ? high : value;
}

function clamp01(value) {
    return value < 0 ? 0 : value > 1 ? 1 : value;
}
