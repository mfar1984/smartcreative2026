/*
 | The circuit: a closed line down the middle of a road, and the questions
 | asked of it.
 |
 | The line is sampled at a fixed spacing, so point i is always i × step metres
 | round from the start line, and after the last point comes the first again.
 | "How far round is this car" is then a matter of finding the nearest piece of
 | the line, not of adding lengths up.
 |
 | Across the road is measured from the middle, POSITIVE TO THE LEFT of the way
 | the race runs. Heading is measured so that forward is (sin h, cos h).
 |
 | The server reads the same file to check a recorded race
 | (app/Games/Race/CircuitCatalogue.php), which is why nothing here invents
 | data the file does not carry.
 */
export class Circuit {
    constructor(data) {
        this.id = data.id;
        this.name = data.name;
        this.length = data.length_m;
        this.step = data.step_m;
        this.half = data.half_width_m;
        this.wall = data.wall_m;
        this.fastest = data.fastest_mps;
        this.points = data.centreline;
        this.count = this.points.length;
        this.crates = data.crates;
        this.pads = data.pads;
        this.puddles = data.puddles;

        if (Math.abs(this.count * this.step - this.length) > 0.01) {
            throw new Error(`Circuit ${this.id}: the line does not add up to its length.`);
        }
    }

    /** A distance brought back into one lap: 0 up to, not including, the length. */
    wrap(distance) {
        const wrapped = distance % this.length;

        return wrapped < 0 ? wrapped + this.length : wrapped;
    }

    /**
     | The road at a distance round from the start line, and optionally a
     | number of metres to the left of its middle.
     */
    pointAt(distance, across = 0) {
        const along = this.wrap(distance) / this.step;
        const index = Math.min(Math.floor(along), this.count - 1);
        const a = this.points[index];
        const b = this.points[(index + 1) % this.count];
        const t = along - index;
        const dx = b[0] - a[0];
        const dz = b[1] - a[1];
        const span = Math.hypot(dx, dz);

        return {
            x: a[0] + dx * t + (dz / span) * across,
            z: a[1] + dz * t - (dx / span) * across,
            heading: Math.atan2(dx, dz),
        };
    }

    /**
     | Where a position is relative to the road.
     |
     | `hint` is the piece of the line the car was on last time. Only a window
     | round it is searched, reaching further forwards than back: the nearest
     | tarmac to a car is not always the tarmac it is on, and a search of the
     | whole circuit would let one jump across to another part of it.
     |
     | Pass -1 to search everything, for a position with no history.
     |
     | @returns {{ distance: number, lateral: number, index: number }}
     */
    project(x, z, hint = -1) {
        const from = hint < 0 ? 0 : hint - 5;
        const to = hint < 0 ? this.count - 1 : hint + 16;

        let best = Infinity;
        let bestIndex = 0;
        let bestAlong = 0;
        let bestLateral = 0;

        for (let raw = from; raw <= to; raw++) {
            const index = ((raw % this.count) + this.count) % this.count;
            const a = this.points[index];
            const b = this.points[(index + 1) % this.count];
            const dx = b[0] - a[0];
            const dz = b[1] - a[1];
            const along = clamp01(((x - a[0]) * dx + (z - a[1]) * dz) / (dx * dx + dz * dz));
            const px = a[0] + dx * along;
            const pz = a[1] + dz * along;
            const distanceSquared = (x - px) * (x - px) + (z - pz) * (z - pz);

            if (distanceSquared < best) {
                best = distanceSquared;
                bestIndex = index;
                bestAlong = along;
                // Which side of the line: left of the way it runs is positive.
                bestLateral = Math.sqrt(distanceSquared) * ((x - px) * dz - (z - pz) * dx >= 0 ? 1 : -1);
            }
        }

        return { distance: (bestIndex + bestAlong) * this.step, lateral: bestLateral, index: bestIndex };
    }

    /**
     | How sharply the road bends at each point, in radians a metre, smoothed
     | over a few points. Positive bends to the left.
     */
    curvatures() {
        if (this.cachedCurvatures) {
            return this.cachedCurvatures;
        }

        const raw = new Float32Array(this.count);
        const at = (index) => this.points[((index % this.count) + this.count) % this.count];

        for (let index = 0; index < this.count; index++) {
            const before = at(index - 1);
            const here = at(index);
            const after = at(index + 1);

            let turn = Math.atan2(after[0] - here[0], after[1] - here[1]) - Math.atan2(here[0] - before[0], here[1] - before[1]);

            if (turn > Math.PI) {
                turn -= Math.PI * 2;
            } else if (turn < -Math.PI) {
                turn += Math.PI * 2;
            }

            raw[index] = turn / this.step;
        }

        const smooth = new Float32Array(this.count);

        for (let index = 0; index < this.count; index++) {
            let sum = 0;

            for (let k = -3; k <= 3; k++) {
                sum += raw[((index + k) % this.count + this.count) % this.count];
            }

            smooth[index] = sum / 7;
        }

        this.cachedCurvatures = smooth;

        return smooth;
    }
}

function clamp01(value) {
    return value < 0 ? 0 : value > 1 ? 1 : value;
}
