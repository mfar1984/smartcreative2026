/*
 | Load rehearsal for the leaderboard feed (spec task 69).
 |
 |     npm run games:load -- --url https://example.com/games/my-challenge/board.json
 |
 | Pretends to be a crowd of phones and booth screens with a challenge page open:
 | each one asks for the feed the way resources/js/games/board/main.js does (no
 | cookies, JSON only), once every few seconds, for a set number of minutes. At
 | the end it prints how long the answers took and every error it got back.
 |
 | Options, all optional except --url:
 |
 |   --url       the board.json of an OPEN challenge on the site being tested
 |   --clients   how many pretend phones (default 100)
 |   --every     seconds between one phone's asks (default 10, the default poll)
 |   --minutes   how long to keep going (default 10)
 |
 | Run it from a computer that is NOT on the hosting itself, so the network is in
 | the measurement as it is for a real phone. Tell the hosting company first if
 | their terms ask for that; a hundred clients every ten seconds is ten requests
 | a second, which is the point.
 |
 | The thirty runs in the rehearsal are driven by people, on phones, at the same
 | time: a run needs a signed-in player, and this script deliberately signs
 | nobody in and sends no e-mail.
 |
 | Nothing is written anywhere. Copy the summary into the rehearsal notes.
 */

const options = parse(process.argv.slice(2));

if (!options.url || !/^https?:\/\/.+\/board\.json$/.test(options.url)) {
    console.error('Give the feed to test: --url https://<site>/games/<challenge>/board.json');
    process.exit(2);
}

const clients = whole(options.clients, 100, 1, 1000);
const every = whole(options.every, 10, 1, 120);
const minutes = whole(options.minutes, 10, 1, 120);
const until = Date.now() + minutes * 60_000;

const timings = [];
const errors = new Map();
let minute = { asked: 0, slow: 0, failed: 0, total: 0 };
let minuteNumber = 1;

console.log(`${clients} clients, one ask every ${every} s each, for ${minutes} min, against ${options.url}`);
console.log('minute  asked  failed  avg ms  slowest ms');

const report = setInterval(() => {
    const average = minute.asked - minute.failed > 0 ? Math.round(minute.total / (minute.asked - minute.failed)) : 0;

    console.log(
        `${String(minuteNumber).padStart(6)}  ${String(minute.asked).padStart(5)}  ${String(minute.failed).padStart(6)}  ` +
            `${String(average).padStart(6)}  ${String(minute.slow).padStart(10)}`,
    );

    minuteNumber++;
    minute = { asked: 0, slow: 0, failed: 0, total: 0 };
}, 60_000);

// Spread the first asks over one interval, as phones opening the page at
// different moments would be.
await Promise.all(Array.from({ length: clients }, (_, index) => client((index / clients) * every * 1000)));

clearInterval(report);
summarise();

async function client(delay) {
    await sleep(delay);

    while (Date.now() < until) {
        const started = Date.now();

        await ask();

        // A little jitter, like real phones whose timers drift apart.
        const wait = every * 1000 * (0.9 + Math.random() * 0.2) - (Date.now() - started);

        await sleep(Math.max(0, wait));
    }
}

async function ask() {
    const started = performance.now();

    minute.asked++;

    try {
        const response = await fetch(options.url, {
            headers: { Accept: 'application/json', 'User-Agent': 'games-load-rehearsal' },
            signal: AbortSignal.timeout(15_000),
        });

        await response.arrayBuffer();

        const ms = Math.round(performance.now() - started);

        if (!response.ok) {
            fail(`HTTP ${response.status}`);

            return;
        }

        timings.push(ms);
        minute.total += ms;
        minute.slow = Math.max(minute.slow, ms);
    } catch (error) {
        fail(error.name === 'TimeoutError' ? 'no answer within 15 s' : error.cause?.code || error.message);
    }
}

function fail(reason) {
    minute.failed++;
    errors.set(reason, (errors.get(reason) || 0) + 1);
}

function summarise() {
    const sorted = [...timings].sort((a, b) => a - b);
    const at = (fraction) => (sorted.length ? sorted[Math.min(sorted.length - 1, Math.floor(sorted.length * fraction))] : 0);
    const failed = [...errors.values()].reduce((sum, count) => sum + count, 0);
    const asked = sorted.length + failed;

    console.log('');
    console.log(`Asked ${asked} times; ${sorted.length} answered, ${failed} failed (${asked ? ((failed / asked) * 100).toFixed(2) : '0.00'}%).`);
    console.log(`Answer time: median ${at(0.5)} ms, 95th percentile ${at(0.95)} ms, 99th ${at(0.99)} ms, slowest ${at(1)} ms.`);

    for (const [reason, count] of errors) {
        console.log(`  ${count} × ${reason}`);
    }

    console.log('');
    console.log(
        'Read it like this: the median should stay well under a second and nothing should fail. ' +
            'If the 95th percentile climbs past two seconds, or errors appear, raise "board poll seconds" in Games Settings and run it again.',
    );

    process.exitCode = failed > 0 ? 1 : 0;
}

function parse(args) {
    const parsed = {};

    for (let index = 0; index < args.length; index++) {
        if (args[index].startsWith('--')) {
            parsed[args[index].slice(2)] = args[index + 1];
            index++;
        }
    }

    return parsed;
}

function whole(value, fallback, low, high) {
    const number = Number.parseInt(value, 10);

    return Number.isFinite(number) ? Math.min(Math.max(number, low), high) : fallback;
}

function sleep(ms) {
    return new Promise((resolve) => setTimeout(resolve, ms));
}
