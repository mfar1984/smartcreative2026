/*
 | Builds the circuit the racing game is driven on.
 |
 |   npm run build:circuit
 |
 | Writes resources/games/race/circuit.json, the one file the browser and the
 | server both read: the line down the middle of the road, how wide the road
 | is, and where everything on it stands. The browser draws and drives it; the
 | server checks a recorded race against it (app/Games/Race).
 |
 | The line is a closed curve through a handful of hand-placed points. It is
 | sampled at equal distances, so point i is always i × step metres from the
 | start line, and the start line is point 0.
 */
import { writeFileSync } from 'node:fs';
import { dirname, resolve } from 'node:path';
import { fileURLToPath } from 'node:url';
import { CatmullRomCurve3, Vector3 } from 'three';

const here = dirname(fileURLToPath(import.meta.url));
const out = resolve(here, '../../../../games/race/circuit.json');

/** How much bigger the circuit is than the first drawing of it. */
const SCALE = 1.7;

/** Metres from the first control point to the start line, along the road. */
const START = 255;

const CONTROL = [
    [-150, -120], [0, -120], [150, -120], [228, -84], [243, -8], [202, 56], [116, 70], [48, 28],
    [-32, 42], [-72, 106], [-152, 126], [-222, 86], [-238, 8], [-214, -72],
];

const line = new CatmullRomCurve3(CONTROL.map(([x, z]) => new Vector3(x * SCALE, 0, z * SCALE)), true, 'centripetal');

// getSpacedPoints() measures the curve in 200 pieces unless told otherwise,
// which is not fine enough for points two metres apart.
line.arcLengthDivisions = 20000;
line.updateArcLengths();

const length = line.getLength();
const count = Math.round(length / 2);
const step = length / count;
const offset = START / length;

const centreline = [];

for (let index = 0; index < count; index++) {
    const point = line.getPointAt((offset + index / count) % 1);

    centreline.push([round(point.x, 3), round(point.z, 3)]);
}

/*
 | Everything on the road, by how far round from the start line it is and how
 | far to the left of the middle (negative is right).
 */
const half = 20;
const rows = (distances, lanes, gap) => distances.flatMap((metres) => lanes.map((lane) => [round(metres, 1), lane * gap]));

const circuit = {
    id: 'c01',
    name: 'Desert Ring',
    length_m: round(length, 4),
    step_m: round(step, 8),
    half_width_m: half,
    // Where the steel barrier stops the middle of a car.
    wall_m: half + 2.9,
    // No car is ever moving faster than this, whatever has hit it.
    fastest_mps: 46,
    centreline,
    // Rows of weapon crates across the road.
    crates: rows([187, 393, 799, 1411, 1904], [-4, -3, -2, -1, 0, 1, 2, 3, 4], 4),
    // Arrows on the road that give a short burst of speed: [metres, across].
    pads: [[102, 10], [102, -5], [510, -10], [1088, 7], [1088, -10], [1666, -7]],
    // Standing water: [metres, across, half its width, half its length].
    puddles: [[247, 0.5, 4.5, 6.5], [342, 3, 3, 4.5], [449.5, -10, 3.5, 5], [1020, 5, 4, 6], [1530, -6, 3.5, 5.5], [1760, 9, 3, 4.5]],
};

writeFileSync(out, JSON.stringify(circuit) + '\n');

console.log(`circuit ${circuit.id}: ${circuit.length_m} m, ${count} points, ${step.toFixed(4)} m apart -> ${out}`);

function round(value, places) {
    const scale = 10 ** places;

    return Math.round(value * scale) / scale;
}
