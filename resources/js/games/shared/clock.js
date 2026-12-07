/*
 | The server's clock, as read from this device.
 |
 | Every answer from the server says what time it is there. The first one fixes
 | how far this device's clock is from it, and from then on anything that counts
 | down (to the end of a round, to when entries close) counts on the server's
 | time. A phone whose clock is three minutes out then shows the same time left
 | as the screen at the booth, which is the only clock a round is decided by.
 |
 | Shared by every game. Nothing here knows what is being played.
 */
export function createClock(serverNow = null) {
    let offset = 0;

    function sync(reported) {
        if (Number.isFinite(reported) && reported > 0) {
            offset = reported - Date.now();
        }
    }

    sync(serverNow);

    return {
        /** Take the time from an answer. Safe to call with anything. */
        sync,

        /** The server's time now, in milliseconds since 1970. */
        now: () => Date.now() + offset,

        /** Milliseconds from now until a moment on the server's clock; never below zero. */
        until: (moment) => Math.max(0, moment - (Date.now() + offset)),

        /** Whether a moment on the server's clock has come. */
        reached: (moment) => Date.now() + offset >= moment,
    };
}

/** 754000 → "12:34"; 59000 → "0:59"; over an hour, "1:02:03". */
export function formatCountdown(ms) {
    const total = Math.max(0, Math.ceil(ms / 1000));
    const hours = Math.floor(total / 3600);
    const minutes = Math.floor((total % 3600) / 60);
    const seconds = String(total % 60).padStart(2, '0');

    return hours > 0 ? `${hours}:${String(minutes).padStart(2, '0')}:${seconds}` : `${minutes}:${seconds}`;
}
