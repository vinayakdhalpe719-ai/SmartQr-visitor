'use strict';

function drawQr(container, text) {
    const code = qrcode(0, 'M');
    code.addData(text);
    code.make();
    const image = document.createElement('img');
    image.src = code.createDataURL(5, 20);
    image.alt = 'Scannable QR code';
    container.replaceChildren(image);
}

const entranceCode = document.querySelector('[data-qr-url]');
if (entranceCode) {
    drawQr(entranceCode, entranceCode.dataset.qrUrl);
}
