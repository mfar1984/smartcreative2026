import { defineConfig } from 'vite';

/*
 | Runs the rally game on its own, with no Laravel behind it:
 |
 |   npm run dev:rally
 |   http://localhost:5199/resources/js/games/rally/dev/
 |
 | Kept apart from vite.config.js on purpose. That one loads the Laravel plugin,
 | which writes public/hot while it runs, and a public/hot left behind makes the
 | whole site look for a dev server that is no longer there. This one writes
 | nothing. It is for working on the game; it is never part of a build.
 */
export default defineConfig({
    appType: 'mpa',
    server: {
        port: 5199,
        strictPort: true,
        // So a phone on the same Wi-Fi can open it.
        host: true,
    },
});
