/*
 | One frame.
 |
 | Bottom to top: the board and its guide, the pieces already in place, pieces
 | lying loose on the board, the tray, and last the piece in the player's hand.
 | Drawn only when something has changed (see main.js): a puzzle nobody is
 | touching costs nothing.
 */

/** How long a piece glows after it locks, in milliseconds. */
export const FLASH_MS = 260;

export function drawFrame(game, now) {
    const { ctx, ratio, layout, board, pieces, view } = game;

    ctx.setTransform(ratio, 0, 0, ratio, 0, 0);
    ctx.clearRect(0, 0, view.w, view.h);

    if (!layout) {
        return false;
    }

    const { board: rect, tray, cell } = layout;

    // The board.
    if (game.guide) {
        ctx.drawImage(game.guide, rect.x, rect.y, rect.w, rect.h);
    }

    if (game.phase === 'preview' && game.picture) {
        ctx.drawImage(game.picture.source, rect.x, rect.y, rect.w, rect.h);
    } else if (game.locked) {
        ctx.drawImage(game.locked.canvas, rect.x, rect.y, rect.w, rect.h);
    }

    ctx.lineWidth = 2;
    ctx.strokeStyle = 'rgba(255,255,255,0.28)';
    ctx.strokeRect(rect.x - 1, rect.y - 1, rect.w + 2, rect.h + 2);

    // The tray.
    ctx.fillStyle = 'rgba(255,255,255,0.06)';
    ctx.fillRect(tray.x, tray.y, tray.w, tray.h);
    ctx.fillStyle = 'rgba(255,255,255,0.16)';

    if (tray.axis === 'x') {
        ctx.fillRect(tray.x, tray.y, tray.w, 1);
    } else {
        ctx.fillRect(tray.x, tray.y, 1, tray.h);
    }

    let animating = false;

    if (board && pieces && game.phase !== 'preview') {
        // Loose on the board.
        for (const id of board.loose) {
            const at = layout.toScreen(board.pieces[id].x, board.pieces[id].y);

            pieces.draw(ctx, id, at.x, at.y, cell.w, cell.h);
        }

        // A glow on whatever has just locked.
        for (let index = game.flashes.length - 1; index >= 0; index--) {
            const flash = game.flashes[index];
            const left = flash.until - now;

            if (left <= 0) {
                game.flashes.splice(index, 1);
                continue;
            }

            const at = layout.toScreen(board.pieces[flash.id].x, board.pieces[flash.id].y);

            ctx.save();
            ctx.globalCompositeOperation = 'lighter';
            ctx.globalAlpha = 0.75 * (left / FLASH_MS);
            pieces.draw(ctx, flash.id, at.x, at.y, cell.w, cell.h);
            ctx.restore();

            animating = true;
        }

        // Waiting in the tray.
        ctx.save();
        ctx.beginPath();
        ctx.rect(tray.x, tray.y, tray.w, tray.h);
        ctx.clip();

        const { w: bodyW, h: bodyH } = layout.trayPiece;

        board.tray.forEach((id, index) => {
            const at = layout.slotCentre(index, game.scroll);

            if (
                at.x < tray.x - layout.slot ||
                at.x > tray.x + tray.w + layout.slot ||
                at.y < tray.y - layout.slot ||
                at.y > tray.y + tray.h + layout.slot
            ) {
                return;
            }

            pieces.draw(ctx, id, at.x, at.y, bodyW, bodyH);
        });

        ctx.restore();

        // Pieces a replay is moving, and the piece in the player's hand.
        for (const flying of game.flying) {
            pieces.draw(ctx, flying.id, flying.x, flying.y, cell.w, cell.h);
        }

        if (game.drag) {
            ctx.save();
            ctx.shadowColor = 'rgba(0,0,0,0.55)';
            ctx.shadowBlur = 14;
            ctx.shadowOffsetY = 6;
            pieces.draw(ctx, game.drag.id, game.drag.x, game.drag.y, cell.w * 1.05, cell.h * 1.05);
            ctx.restore();
        }
    }

    return animating;
}
