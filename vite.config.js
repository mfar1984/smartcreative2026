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
                // The chess game: three.js again, in a bundle of its own.
                'resources/js/games/chess/main.js',
                // Chess between two players (Open Play): the same board, with the
                // server keeping the game.
                'resources/js/games/chess/match.js',
                // The list of live games of a chess tournament: no three.js at all.
                'resources/js/games/chess/live.js',
                // Smart Quiz: the phone's page and the big screen. Plain DOM, no three.js.
                'resources/js/games/quiz/play.js',
                'resources/js/games/quiz/screen.js',
                // Smart Words: against the computer, between two players, and the
                // list of a tournament's live games. Plain DOM, no three.js.
                'resources/js/games/words/main.js',
                'resources/js/games/words/match.js',
                'resources/js/games/words/live.js',
                // Smart Racing: three.js once more, in a bundle of its own.
                'resources/js/games/race/main.js',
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
