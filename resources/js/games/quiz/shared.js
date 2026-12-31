/*
 | What the quiz's two pages have in common: the four answers' colours and
 | shapes, a player's icon, small helpers for building the page, and the one
 | way either of them asks the server how the session stands.
 |
 | Every piece of text a player typed (a name) goes on the page as text, never
 | as markup.
 */
import qrcode from 'qrcode-generator';

const SVG = 'http://www.w3.org/2000/svg';

/**
 | The four answers. Each has a colour AND a shape, so they can be told apart
 | without seeing colour; `ink` is the text colour that reads on it.
 */
export const ANSWERS = [
    { letter: 'A', name: 'hexagon', colour: '#FFB627', ink: '#231942', path: 'M12 2l8.66 5v10L12 22l-8.66-5V7z' },
    { letter: 'B', name: 'star', colour: '#2F5FE8', ink: '#FFFFFF', path: 'M12 2l3.09 6.26L22 9.27l-5 4.87 1.18 6.88L12 17.77l-6.18 3.25L7 14.14 2 9.27l6.91-1.01z' },
    { letter: 'C', name: 'crescent', colour: '#C72C8E', ink: '#FFFFFF', path: 'M20.5 14.2A9 9 0 1 1 9.8 3.5a7.2 7.2 0 1 0 10.7 10.7z' },
    { letter: 'D', name: 'plus', colour: '#2FD3A0', ink: '#231942', path: 'M9 3h6v6h6v6h-6v6H9v-6H3V9h6z' },
];

export function make(tag, className, text) {
    const node = document.createElement(tag);

    if (className) {
        node.className = className;
    }

    if (text !== undefined && text !== null) {
        node.textContent = String(text);
    }

    return node;
}

/** An answer's shape, drawn in the text colour of its tile. */
export function shape(index, className = 'qz-shape') {
    const answer = ANSWERS[index] ?? ANSWERS[0];
    const svg = document.createElementNS(SVG, 'svg');
    const path = document.createElementNS(SVG, 'path');

    svg.setAttribute('viewBox', '0 0 24 24');
    svg.setAttribute('aria-hidden', 'true');
    svg.setAttribute('class', className);
    path.setAttribute('d', answer.path);
    path.setAttribute('fill', 'currentColor');
    svg.append(path);

    return svg;
}

/** A player's icon; a player without one gets the first letter of their name on a disc. */
export function avatar(config, player, className = 'qz-avatar') {
    const number = Number(player?.avatar);

    if (number >= 1 && config.avatars?.names?.[number]) {
        const image = make('img', className);

        image.src = `${config.avatars.base}/avatar-${String(number).padStart(2, '0')}.svg`;
        image.alt = '';
        image.decoding = 'async';

        return image;
    }

    return make('span', `${className} qz-avatar-letter`, (player?.name ?? '?').trim().charAt(0).toUpperCase() || '?');
}

/** 1 → "1st", 2 → "2nd", 11 → "11th". */
export function ordinal(number) {
    const n = Number(number);
    const tail = n % 100;

    if (tail >= 11 && tail <= 13) {
        return `${n}th`;
    }

    return `${n}${['th', 'st', 'nd', 'rd'][n % 10] ?? 'th'}`;
}

export function points(number) {
    return Number(number || 0).toLocaleString('en');
}

/**
 | Ask how the session stands. Always resolves: the state, or null when the
 | server could not be reached or said something else.
 */
export async function ask(url, token) {
    try {
        const response = await fetch(url, {
            credentials: 'omit',
            cache: 'no-store',
            headers: { Accept: 'application/json', ...(token ? { 'X-Quiz-Token': token } : {}) },
        });

        if (!response.ok) {
            return response.status === 404 ? { gone: true } : null;
        }

        return await response.json();
    } catch {
        return null;
    }
}

/** A QR code as an SVG, black on white with the blank margin a camera needs. */
export function qr(text, label) {
    const holder = make('div', 'qz-qr');

    try {
        const code = qrcode(0, 'M');

        code.addData(text);
        code.make();

        const count = code.getModuleCount();
        const size = count + 8;
        const svg = document.createElementNS(SVG, 'svg');
        const paper = document.createElementNS(SVG, 'rect');
        const ink = document.createElementNS(SVG, 'path');
        let squares = '';

        for (let row = 0; row < count; row += 1) {
            for (let column = 0; column < count; column += 1) {
                if (code.isDark(row, column)) {
                    squares += `M${column + 4} ${row + 4}h1v1h-1z`;
                }
            }
        }

        svg.setAttribute('viewBox', `0 0 ${size} ${size}`);
        svg.setAttribute('role', 'img');
        svg.setAttribute('aria-label', label);
        svg.setAttribute('shape-rendering', 'crispEdges');
        paper.setAttribute('width', String(size));
        paper.setAttribute('height', String(size));
        paper.setAttribute('fill', '#ffffff');
        ink.setAttribute('d', squares);
        ink.setAttribute('fill', '#000000');
        svg.append(paper, ink);
        holder.append(svg);
    } catch {
        // An address too long for a code. The address and the digits beside it still work.
    }

    return holder;
}
