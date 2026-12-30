/*
 | Playing a recorded game back, for staff.
 |
 | A recording is every move of both sides with the time it was made. The moves
 | are made again on the board at the times they were made, so somebody looking
 | at a flagged result sees what the server saw: how the game went, and how long
 | each move was thought about.
 |
 | Nothing here can change the game. No tap reaches the board in this mode.
 */
import { legalMoves, notation, play, startPosition } from './core/rules.js';

const SPEEDS = [1, 4, 16, 64];

/** How long a piece takes to cross to its square, at ordinary speed. */
const SLIDE_MS = 240;

/**
 | @param tools  { show(position, last), slide(move, after, ms, done), busy(), said(list) } from main.js
 */
export function playReplay(hud, config, tools) {
    const replay = config.replay || {};
    const recorded = Array.isArray(replay.trace?.moves)
        ? replay.trace.moves.filter((move) => Array.isArray(move) && move.length === 2 && move.every(Number.isInteger))
        : [];

    const verdict = replay.verdict ? ` · ${String(replay.verdict)}` : '';
    const who = `${replay.player ?? 'A player'} · Round ${replay.round ?? '?'}, run ${replay.run ?? '?'} · ${replay.result ?? 'no result'}${verdict}`;
    const leave = { text: 'Back to the board', href: config.urls?.exit ?? '#' };

    hud.banner(who);

    if (recorded.length === 0) {
        hud.panel({ title: 'Nothing to play back', lines: ['This run has no recording that can be read.'], leave });

        return;
    }

    const end = recorded[recorded.length - 1][1];

    let position = startPosition();
    let said = [];
    let next = 0;
    let time = 0;
    let speed = 1;
    let running = true;
    let previous = null;
    let broken = false;

    function restart() {
        position = startPosition();
        said = [];
        next = 0;
        time = 0;
        running = true;
        previous = null;
        broken = false;
        hud.banner(who);
        hud.setTurn('');
        tools.show(position, null);
        tools.said(said);
    }

    function advance() {
        while (next < recorded.length && !tools.busy() && !broken) {
            const [move, at] = recorded[next];

            if (time < at) {
                break;
            }

            // A recording that was refused can say anything. Stop where it
            // stops being chess, and say so.
            if (!legalMoves(position).includes(move)) {
                broken = true;
                hud.banner(`${who} · the recording stops being a legal game at move ${Math.floor(next / 2) + 1}`);

                break;
            }

            const after = play(position, move);

            said.push(notation(position, move));
            tools.said(said);
            position = after;
            next++;

            // At speed, pieces jump: nobody watches a slide a sixteenth of a second long.
            tools.slide(move, after, speed > 4 ? 0 : SLIDE_MS / speed, () => {});
        }
    }

    const done = () => broken || (next >= recorded.length && !tools.busy());

    const [pause, faster] = hud.controls([
        {
            text: 'Pause',
            onClick() {
                if (done()) {
                    restart();
                } else {
                    running = !running;
                    previous = null;
                }
            },
        },
        {
            text: 'Speed ×1',
            onClick() {
                speed = SPEEDS[(SPEEDS.indexOf(speed) + 1) % SPEEDS.length];
            },
        },
        { text: 'Restart', onClick: restart },
        {
            text: 'Back',
            onClick() {
                window.location.href = config.urls?.exit ?? '/';
            },
        },
    ]);

    function frame(stamp) {
        if (running && !done()) {
            if (previous !== null) {
                // A tab that was in the background comes back with one very
                // long frame. Never jump more than a quarter of a second of it.
                time = Math.min(end, time + Math.min(250, stamp - previous) * speed);
            }

            previous = stamp;
            advance();
        }

        if (done()) {
            hud.setFinal(broken ? time : end);
            pause.textContent = 'Play again';
        } else {
            hud.setClock(time);
            pause.textContent = running ? 'Pause' : 'Play';
        }

        faster.textContent = `Speed ×${speed}`;
        requestAnimationFrame(frame);
    }

    restart();
    hud.setLimit(0);
    requestAnimationFrame(frame);
}
