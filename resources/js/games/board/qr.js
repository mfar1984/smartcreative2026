/*
 | Draws a QR code in every element that asks for one.
 |
 |   <div data-qr="https://…" data-qr-label="QR code to join"></div>
 |
 | Drawn here, in the browser, as an SVG: the site has no QR generator on the
 | server, and a booth needs one picture. Used by the big screen and by the
 | staff's challenge page, which show the same code.
 |
 | The code is built from the address in the attribute and nothing else; nothing
 | is sent anywhere to make it.
 */
import qrcode from 'qrcode-generator';

const SVG = 'http://www.w3.org/2000/svg';

/** The blank margin a scanner needs around a code, in modules. The standard says four. */
const QUIET = 4;

function draw(element) {
    const text = element.dataset.qr;

    if (!text) {
        return;
    }

    let code;

    try {
        // 0 lets the library choose the smallest size the address fits in.
        // M is the middle error-correction level: readable off a screen across
        // a room, without making the code denser than it needs to be.
        code = qrcode(0, 'M');
        code.addData(text);
        code.make();
    } catch {
        // An address too long for any QR code. The link beside it still works.
        return;
    }

    const count = code.getModuleCount();
    const size = count + QUIET * 2;

    const svg = document.createElementNS(SVG, 'svg');
    svg.setAttribute('viewBox', `0 0 ${size} ${size}`);
    svg.setAttribute('role', 'img');
    svg.setAttribute('aria-label', element.dataset.qrLabel || 'QR code');
    // Without this a browser smooths the edges of the squares when it scales
    // them, and a camera reads grey where it should read black or white.
    svg.setAttribute('shape-rendering', 'crispEdges');
    svg.style.display = 'block';
    svg.style.width = '100%';
    svg.style.height = 'auto';

    // Always black on white, whatever the page around it looks like. A code in
    // the page's own colours is one some phones will not read.
    const paper = document.createElementNS(SVG, 'rect');
    paper.setAttribute('width', String(size));
    paper.setAttribute('height', String(size));
    paper.setAttribute('fill', '#ffffff');

    let squares = '';

    for (let row = 0; row < count; row += 1) {
        for (let column = 0; column < count; column += 1) {
            if (code.isDark(row, column)) {
                squares += `M${column + QUIET} ${row + QUIET}h1v1h-1z`;
            }
        }
    }

    const ink = document.createElementNS(SVG, 'path');
    ink.setAttribute('d', squares);
    ink.setAttribute('fill', '#000000');

    svg.append(paper, ink);
    element.replaceChildren(svg);
}

for (const element of document.querySelectorAll('[data-qr]')) {
    draw(element);
}
