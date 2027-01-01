/*
 | Writes the recordings the PHP tests check the server's validator against
 | (tests/Fixtures/race).
 |
 |   npm run build:race-fixtures
 |
 | Each is a whole race, driven in Node by the game's own driving model with
 | the automatic driver at the player's wheel, and written out exactly as a
 | browser would send it. Everything is seeded, so running this again writes
 | the same files.
 |
 |   race-c01-one-lap.json    1 lap against 7 cars: what the feature tests play
 |   race-c01-two-laps.json   2 laps against 11 cars: a middle lap line to check
 */
import { mkdirSync, readFileSync, writeFileSync } from 'node:fs';
import { dirname, resolve } from 'node:path';
import { fileURLToPath } from 'node:url';

import { createAi } from '../sim/ai.js';
import { Circuit } from '../sim/circuit.js';
import { createRace, stepRace } from '../sim/race.js';
import { createTrace } from '../sim/trace.js';

const here = dirname(fileURLToPath(import.meta.url));
const out = resolve(here, '../../../../../tests/Fixtures/race');
const circuit = new Circuit(JSON.parse(readFileSync(resolve(here, '../../../../games/race/circuit.json'), 'utf8')));

mkdirSync(out, { recursive: true });

for (const [name, laps, opponents, seed] of [['one-lap', 1, 7, 2027], ['two-laps', 2, 11, 515]]) {
    const race = createRace(circuit, { laps, opponents, seed, level: 'medium', limitMs: laps * 150000 });
    const driver = createAi(race, race.karts[0], 'hard');
    const trace = createTrace(race);

    while (race.status === 'running') {
        stepRace(race, driver(race, race.karts[0]));
        trace.record(race);
        race.events.length = 0;
    }

    if (race.status !== 'finished') {
        throw new Error(`${name}: the automatic driver did not finish.`);
    }

    const file = { laps, opponents, result: race.finishMs, splits: [...race.lapTimes], trace: trace.finish(race) };

    writeFileSync(resolve(out, `race-c01-${name}.json`), JSON.stringify(file) + '\n');
    console.log(`${name}: ${race.finishMs} ms, ${file.trace.samples.length} samples, place ${file.trace.place} of ${file.trace.field}`);
}
