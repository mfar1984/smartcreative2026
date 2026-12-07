import { defineConfig } from 'vite';
import laravel from 'laravel-vite-plugin';
import tailwindcss from '@tailwindcss/vite';

export default defineConfig({
    plugins: [
        laravel({
            input: [
                'resources/css/app.css',
                'resources/js/app.js',
                // The rally game: its own bundle, loaded only by the pages that
                // show the game, so three.js never reaches the rest of the site.
                'resources/js/games/rally/main.js',
                // The public leaderboards: asks the feed again every few seconds
                // and redraws. Loaded by the challenge page and the big screen.
                'resources/js/games/board/main.js',
                // Draws a QR code in the browser. The big screen and the staff's
                // challenge page, and nowhere else.
                'resources/js/games/board/qr.js',
                // The puzzle game: plain canvas, its own small bundle.
                'resources/js/games/puzzle/main.js',
            ],
            refresh: true,
        }),
        tailwindcss(),
    ],
    server: {
        watch: {
            ignored: ['**/storage/framework/views/**'],
        },
    },
});
