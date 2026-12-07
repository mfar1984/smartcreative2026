/*
 | A picture to try the puzzle with when there is no server to send one.
 |
 | Drawn here, by code, so Test Drive needs no file and borrows nobody's
 | artwork. It is busy on purpose: bands of colour, rings and numbers, so that
 | no two pieces of it look alike.
 */

const WIDTH = 1200;
const HEIGHT = 1600;

export function samplePicture() {
    const canvas = document.createElement('canvas');

    canvas.width = WIDTH;
    canvas.height = HEIGHT;

    const ctx = canvas.getContext('2d');

    // Bands, top to bottom.
    const bands = ['#0f2a5f', '#1d4ed8', '#0891b2', '#16a34a', '#eab308', '#ea580c', '#be123c', '#7e22ce'];

    bands.forEach((colour, index) => {
        ctx.fillStyle = colour;
        ctx.fillRect(0, (HEIGHT / bands.length) * index, WIDTH, HEIGHT / bands.length + 1);
    });

    // Slanted stripes over the bands.
    ctx.save();
    ctx.globalAlpha = 0.14;
    ctx.fillStyle = '#ffffff';
    ctx.rotate(-0.35);

    for (let x = -HEIGHT; x < WIDTH * 2; x += 150) {
        ctx.fillRect(x, -200, 60, HEIGHT * 2);
    }

    ctx.restore();

    // Rings, each a different size and place.
    const rings = [
        [260, 300, 190, '#fde047'],
        [900, 520, 250, '#f8fafc'],
        [380, 980, 300, '#22d3ee'],
        [880, 1260, 210, '#fb7185'],
    ];

    for (const [x, y, radius, colour] of rings) {
        ctx.lineWidth = 46;
        ctx.strokeStyle = colour;
        ctx.globalAlpha = 0.85;
        ctx.beginPath();
        ctx.arc(x, y, radius, 0, Math.PI * 2);
        ctx.stroke();
    }

    ctx.globalAlpha = 1;

    // A number in every part of the picture.
    ctx.font = '700 84px system-ui, sans-serif';
    ctx.textAlign = 'center';
    ctx.textBaseline = 'middle';

    let number = 1;

    for (let row = 0; row < 8; row++) {
        for (let col = 0; col < 6; col++) {
            ctx.fillStyle = (row + col) % 2 === 0 ? 'rgba(255,255,255,0.9)' : 'rgba(11,18,32,0.75)';
            ctx.fillText(String(number++), 100 + col * 200, 100 + row * 200);
        }
    }

    // The name across the middle.
    ctx.fillStyle = 'rgba(11,18,32,0.82)';
    ctx.fillRect(0, HEIGHT / 2 - 90, WIDTH, 180);
    ctx.fillStyle = '#ffffff';
    ctx.font = '800 120px system-ui, sans-serif';
    ctx.fillText('SMART PUZZLE', WIDTH / 2, HEIGHT / 2 + 6);

    return { source: canvas, width: WIDTH, height: HEIGHT };
}

/** Load a picture from an address. Resolves to the same shape as samplePicture(). */
export function loadPicture(url) {
    return new Promise((resolve, reject) => {
        const image = new Image();

        image.decoding = 'async';
        image.onload = () => resolve({ source: image, width: image.naturalWidth, height: image.naturalHeight });
        image.onerror = () => reject(new Error('The picture could not be loaded.'));
        image.src = url;
    });
}
