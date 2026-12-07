/*
 | Which way up the screen is, and telling everything else when that changes.
 |
 | The game follows whatever the device reports. It never asks for the phone to
 | be turned, for two reasons that are both facts about browsers rather than
 | preferences: a web page cannot lock orientation on an iPhone at all, and a
 | phone whose owner has locked rotation stays upright however it is held, so a
 | "please rotate" screen would never go away.
 |
 | Orientation is read from the shape of the game's own box, not from
 | screen.orientation. The box is what is actually being drawn into, and it is
 | right in every case the other gets wrong: a desktop window dragged narrow, a
 | split-screen tablet, an embedded frame.
 */
export function watchLayout(root, onChange) {
    let last = '';

    function measure() {
        const width = root.clientWidth;
        const height = root.clientHeight;

        if (width === 0 || height === 0) {
            return;
        }

        const orientation = height > width ? 'portrait' : 'landscape';
        const key = `${width}x${height}`;

        if (key === last) {
            return;
        }

        const turned = root.dataset.orient !== undefined && root.dataset.orient !== orientation;

        last = key;
        root.dataset.orient = orientation;
        onChange({ width, height, orientation, turned });
    }

    // ResizeObserver catches every case; the two events are there because some
    // phones report the new size a moment after the turn, and visualViewport is
    // the only thing that moves when the browser's address bar slides away.
    new ResizeObserver(measure).observe(root);
    window.addEventListener('orientationchange', () => setTimeout(measure, 120));
    window.visualViewport?.addEventListener('resize', measure);

    measure();
}

/** Whether the device's main way of pointing is a finger. */
export function isCoarse() {
    return window.matchMedia?.('(pointer: coarse)').matches ?? false;
}
