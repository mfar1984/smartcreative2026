/*
 | Playing a recorded run back, for staff.
 |
 | The recording says when each piece was picked up and put down, and whether it
 | locked. It does not say where a piece that missed was let go, so a miss is
 | shown as the piece leaving the tray, hovering over the board and going back.
 | That is enough to see the rhythm of a run, which is what a person looking at
 | a flagged result wants to see: steady as a metronome, or searching, stopping
 | and rushing the way people do.
 |
 | Nothing here can change the run. No input reaches the board in this mode.
 */
import { formatResult } from './hud.js';

const SPEEDS = [1, 2, 4, 8];

/**
 | @param tools  { fresh(), lock(id), draw() } from main.js
 */
export function playReplay(game, hud, config, tools) {
    const replay = config.replay || {};
    const moves = Array.isArray(replay.trace?.moves)
        ? replay.trace.moves.filter((move) => Array.isArray(move) && move.length >= 6 && move.every(Number.isFinite))
        : [];

    const verdict = replay.verdict ? ` · ${String(replay.verdict)}` : '';

    hud.banner(
        `${replay.player ?? 'A player'} · Round ${replay.round ?? '?'}, run ${replay.run ?? '?'} · ` +
            `${replay.result ?? 'no result'}${verdict}`,
    );

    if (moves.length === 0) {
        hud.panel({
            title: 'Nothing to play back',
            lines: ['This run has no recording that can be read.'],
            leave: { text: 'Back to the board', href: config.urls?.exit ?? '#' },
        });

        return;
    }

    const end = moves.reduce((latest, move) => Math.max(latest, move[2]), 0);

    let time = 0;
    let next = 0;
    let inAir = null;
    let speed = 1;
    let running = true;
    let previous = null;

    function restart() {
        tools.fresh();
        time = 0;
        next = 0;
        inAir = null;
        game.flying = [];
        running = true;
        previous = null;
    }

    /** Where a piece waiting in the tray is on screen, kept inside the tray. */
    function waitingAt(id) {
        const { layout, board } = game;
        const index = Math.max(0, board.tray.indexOf(id));
        const at = layout.slotCentre(index, game.scroll);
        const { tray } = layout;

        return {
            x: Math.min(Math.max(at.x, tray.x + 20), tray.x + tray.w - 20),
            y: Math.min(Math.max(at.y, tray.y + 20), tray.y + tray.h - 20),
        };
    }

    function advance() {
        const { layout, board } = game;

        game.flying = [];

        while (next < moves.length) {
            const [id, lifted, dropped, , , locked] = moves[next];

            if (time < lifted) {
                break;
            }

            if (inAir === null) {
                const piece = board.pieces[id];

                // A recording that was refused can say anything. Skip what the
                // board cannot do rather than stop.
                if (!piece || piece.where !== 'tray') {
                    next++;
                    continue;
                }

                inAir = { from: waitingAt(id) };
                board.lift(id, lifted);
            }

            const home = board.grid.home(id);
            const target = layout.toScreen(home.x, home.y);

            if (time >= dropped) {
                if (locked) {
                    board.drop({ x: home.x, y: home.y, onBoard: true, at: dropped, distance: 0, samples: 0 });
                    tools.lock(id);
                } else {
                    board.cancel();
                }

                inAir = null;
                next++;
                continue;
            }

            const span = Math.max(1, dropped - lifted);
            const through = Math.min(1, Math.max(0, (time - lifted) / span));

            // A miss goes most of the way out and comes back.
            const reach = locked ? through : 0.7 * Math.sin(Math.PI * through);

            game.flying = [
                {
                    id,
                    x: inAir.from.x + (target.x - inAir.from.x) * reach,
                    y: inAir.from.y + (target.y - inAir.from.y) * reach,
                },
            ];

            break;
        }
    }

    const [pause, faster] = hud.controls([
        {
            text: 'Pause',
            onClick() {
                if (time >= end) {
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
        if (running && time < end) {
            if (previous !== null) {
                // A tab that was in the background comes back with one very
                // long frame. Never jump more than a quarter of a second of it.
                time = Math.min(end, time + Math.min(250, stamp - previous) * speed);
            }

            previous = stamp;
            advance();
            tools.draw();
        }

        if (time >= end) {
            hud.setFinal(end);
            pause.textContent = 'Play again';
        } else {
            hud.setClock(time);
            pause.textContent = running ? 'Pause' : 'Play';
        }

        faster.textContent = `Speed ×${speed}`;

        requestAnimationFrame(frame);
    }

    hud.setLimit(0);
    hud.setFinal(0);
    requestAnimationFrame(frame);

    return { end: formatResult(end) };
}
