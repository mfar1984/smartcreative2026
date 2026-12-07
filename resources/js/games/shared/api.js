/*
 | Talking to the server about a run: start it, finish it, give it up.
 |
 | Shared by every game. A game's own code decides what a result and a recording
 | are; this only carries them.
 |
 | The page says where to send things, in a block of JSON the server wrote into
 | it (see resources/views/layouts/game.blade.php). A page without that block is
 | a game being tried out with no server behind it, and readConfig() says so by
 | returning null.
 */

const CONFIG_ID = 'game-config';

/** How many times a finished run is sent before giving up, and the waits between. */
const FINISH_WAITS = [0, 1500, 4000, 8000];

/** What the server put on the page for the game, or null when there is nothing. */
export function readConfig() {
    const block = document.getElementById(CONFIG_ID);

    if (!block) {
        return null;
    }

    try {
        const config = JSON.parse(block.textContent);

        return config && typeof config === 'object' ? config : null;
    } catch {
        return null;
    }
}

/**
 | @param config  what readConfig() returned
 | @param clock   a clock from clock.js; every answer's server time is given to it
 */
export function createApi(config, clock) {
    const { urls } = config;
    const forToken = (url, token) => url.replace('__TOKEN__', encodeURIComponent(token));

    /**
     | One call. Always resolves, never throws:
     |
     |   { ok, status, data }   the server answered (data is {} when it sent no JSON)
     |   { ok: false, status: 0, data: {} }   it could not be reached at all
     */
    async function call(url, body, { csrf = false, keepalive = false } = {}) {
        try {
            const response = await fetch(url, {
                method: 'POST',
                credentials: 'same-origin',
                keepalive,
                headers: {
                    Accept: 'application/json',
                    'Content-Type': 'application/json',
                    'X-Requested-With': 'XMLHttpRequest',
                    ...(csrf ? { 'X-CSRF-TOKEN': config.csrf } : {}),
                },
                body: JSON.stringify(body ?? {}),
            });

            let data = {};

            try {
                data = await response.json();
            } catch {
                // A page of HTML, or nothing: an error page, or a session that ended.
            }

            clock.sync(data.server_now);

            return { ok: response.ok, status: response.status, data };
        } catch {
            return { ok: false, status: 0, data: {} };
        }
    }

    return {
        /**
         | Ask for a run. THIS IS WHAT SPENDS AN ATTEMPT, so it is called once,
         | when the player has said go and the device has been found able.
         */
        start() {
            return call(urls.start, {}, { csrf: true });
        },

        /**
         | Send a finished run.
         |
         | Tried again when the server could not be reached or fell over, because
         | the run was driven and a dropped connection at the line should not cost
         | it. Not tried again once the server has given an answer of its own,
         | whatever the answer: a result is taken once.
         */
        async finish(token, body) {
            let answer = { ok: false, status: 0, data: {} };

            for (const wait of FINISH_WAITS) {
                if (wait > 0) {
                    await new Promise((resolve) => setTimeout(resolve, wait));
                }

                answer = await call(forToken(urls.finish, token), body, { keepalive: true });

                if (answer.status !== 0 && answer.status < 500 && answer.status !== 429) {
                    break;
                }
            }

            return answer;
        },

        /** The player quit, restarted, ran out of time or was interrupted. */
        abandon(token) {
            return call(forToken(urls.abandon, token), {}, { keepalive: true });
        },

        /**
         | The same, for a page that is being closed. A request made the ordinary
         | way is cancelled when the page goes; a beacon is not.
         */
        abandonOnExit(token) {
            const url = forToken(urls.abandon, token);

            if (!(navigator.sendBeacon && navigator.sendBeacon(url))) {
                call(url, {}, { keepalive: true });
            }
        },
    };
}

/*
 | A run that has been handed out but not yet ended, remembered for this tab.
 |
 | If the page is reloaded in the middle of one, the next page finds it here and
 | can end it properly instead of leaving the player waiting for it to time out.
 | sessionStorage, so it is never shared between tabs and is gone when the tab
 | is. A browser that refuses storage loses only that courtesy.
 */
const PENDING_KEY = 'games.pending-run';

export const pendingRun = {
    remember(run) {
        try {
            sessionStorage.setItem(PENDING_KEY, JSON.stringify(run));
        } catch {
            // Private browsing, or storage switched off.
        }
    },

    take() {
        try {
            const stored = sessionStorage.getItem(PENDING_KEY);

            sessionStorage.removeItem(PENDING_KEY);

            const run = stored ? JSON.parse(stored) : null;

            return run && typeof run.token === 'string' ? run : null;
        } catch {
            return null;
        }
    },

    forget() {
        try {
            sessionStorage.removeItem(PENDING_KEY);
        } catch {
            // Nothing to forget.
        }
    },
};
