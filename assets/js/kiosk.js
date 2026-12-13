'use strict';

const kioskRoot = document.querySelector('[data-kiosk]');
if (kioskRoot) {
    // The pass script keeps the proof only in this page's memory.
    if (location.hash) history.replaceState(null, '', location.pathname + '?kiosk=1');
    let idle;
    function clearKiosk() {
        const form = kioskRoot.querySelector('form');
        if (form) form.reset();
        kioskRoot.replaceChildren();
    }
    function resetKiosk() {
        clearKiosk();
        location.replace('kiosk.php');
    }
    function restartIdleTimer() {
        clearTimeout(idle);
        idle = setTimeout(resetKiosk, 90000);
    }
    for (const event of ['pointerdown', 'keydown', 'input']) {
        kioskRoot.addEventListener(event, restartIdleTimer);
    }
    kioskRoot.querySelector('[data-kiosk-done]')?.addEventListener('click', event => {
        event.preventDefault();
        resetKiosk();
    });
    addEventListener('pagehide', clearKiosk);
    addEventListener('pageshow', event => { if (event.persisted) resetKiosk(); });
    restartIdleTimer();
}
