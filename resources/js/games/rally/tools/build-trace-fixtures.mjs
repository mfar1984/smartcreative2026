/*
 | Records two real runs for the server's tests to check against.
 |
 |     npm run build:trace-fixtures
 |
 | The server decides whether a recording is a run that could have been driven
 | (App\Games\Rally\TraceValidator). Its tests need recordings that really were
 | driven, by this driving model, so that "a clean run passes" means something.
 | These are made here, by the automatic driver, and committed under
 | tests/Fixtures/rally. Each test then spoils one thing in a copy and expects
 | exactly that to be caught.
 |
 |   clean   the automatic driver, start to finish, never leaving the road
 |   reset   the same, except that it is steered off the road once on purpose,
 |           so the recording holds a return to the road and the two seconds
 |           standing still that follow
 |
 | Run it again after changing anything in sim/ that changes how the car moves,
 | or after rebuilding the stages. The tests read what is on disk.
 */
import { mkdirSync, readFileSync, writeFileSync } from 'node:fs';
import { dirname, resolve } from 'node:path';
import { fileURLToPath } from 'node:url';

import { createDriver } from '../sim/driver.js';
import { Stage } from '../sim/stage.js';
import { createRun, stepRun } from '../sim/step.js';
import { gripFor } from '../sim/surface.js';
import { createTrace } from '../trace.js';

const HERE = dirname(fileURLToPath(import.meta.url));
const STAGES = resolve(HERE, '../../../../games/rally/stages');
const OUTPUT = resolve(HERE, '../../../../../tests/Fixtures/rally');

const STAGE_ID = 's01';

/** Steps during which the reset run is steered off the road: from 14 s in, until it has been put back. */
const DETOUR_FROM = 14 * 60;

function record(detour) {
    const stage = new Stage(JSON.parse(readFileSync(resolve(STAGES, `${STAGE_ID}.json`), 'utf8')));
    const run = createRun(stage, { weather: 'clear', limitMs: 10 * 60 * 1000 });
    const driver = createDriver(stage, gripFor(stage.surface, 'clear'));
    const trace = createTrace(run);

    while (run.status === 'running') {
        const offTheRoad = detour && run.step >= DETOUR_FROM && run.resets.length === 0;

        stepRun(run, offTheRoad ? { steer: 1, throttle: 1, brake: 0, handbrake: false } : driver(run));
        trace.record(run);
    }

    if (run.status !== 'finished') {
        throw new Error(`The ${detour ? 'reset' : 'clean'} run did not finish: ${run.status}.`);
    }

    if (detour && run.resets.length !== 1) {
        throw new Error(`The reset run was meant to leave the road once and left it ${run.resets.length} times.`);
    }

    if (!detour && run.resets.length !== 0) {
        throw new Error('The clean run left the road.');
    }

    return {
        stage: STAGE_ID,
        weather: 'clear',
        result: run.finishMs,
        splits: [...run.splits],
        trace: trace.finish(run),
    };
}

mkdirSync(OUTPUT, { recursive: true });

for (const [name, detour] of [['clean', false], ['reset', true]]) {
    const fixture = record(detour);
    const file = resolve(OUTPUT, `trace-${STAGE_ID}-${name}.json`);

    writeFileSync(file, `${JSON.stringify(fixture)}\n`);

    console.log(
        `${name}: ${fixture.result} ms, ${fixture.trace.samples.length} samples, ` +
            `${fixture.trace.resets.length} reset(s), ${Math.round(JSON.stringify(fixture.trace).length / 1024)} KB`,
    );
}
