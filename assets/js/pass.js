'use strict';

const ticket = document.querySelector('[data-ticket]');
const find = selector => ticket.querySelector(selector);
const statusLine = find('[data-ticket-status]');
const body = find('[data-ticket-body]');
const manual = find('[data-ticket-manual]');
const refresh = find('[data-ticket-refresh]');
const printButton = document.querySelector('[data-print]');
const fallback = find('[data-ticket-fallback]');
const credential = location.hash.slice(1);
let terminal = false;
let timer;
let deadline = 0;
const labels = {
    awaiting: 'Awaiting approval', approved: 'Approved', checked_in: 'Checked in',
    completed: 'Visit completed', declined: 'Declined', expired: 'Expired', revoked: 'Revoked',
};

function showFallback(message) {
    manual.hidden = true;
    find('[data-pass-code]').textContent = '';
    find('[data-manual-note]').textContent = message;
    find('[data-ticket-full]').textContent = credential;
    fallback.hidden = false;
}

function updateCountdown() {
    if (manual.hidden || document.hidden) return;
    const seconds = Math.ceil((deadline - performance.now()) / 1000);
    if (seconds <= 0) {
        showFallback('Manual code expired. Use the original QR.');
        find('[data-copy-status]').textContent = 'Manual code expired.';
        return;
    }
    find('[data-countdown]').textContent = `${Math.floor(seconds / 60)}:${String(seconds % 60).padStart(2, '0')} remaining`;
}

function scheduleRefresh() {
    clearTimeout(timer);
    if (!terminal && !document.hidden) timer = setTimeout(refreshTicket, 15000);
}

async function refreshTicket() {
    if (refresh.disabled) return;
    clearTimeout(timer);
    refresh.disabled = true;
    const requestedAt = performance.now();
    if (body.hidden) statusLine.textContent = 'Checking pass status…';

    try {
        const response = await fetch('pass.php', {
            method: 'POST',
            credentials: 'same-origin',
            cache: 'no-store',
            signal: AbortSignal.timeout(10000),
            body: new URLSearchParams({ credential }),
        });
        const pass = await response.json();
        terminal = Boolean(pass.terminal) || response.status === 404;
        if (!response.ok && !terminal) throw new Error('Status unavailable');
        statusLine.dataset.state = pass.state ?? 'unavailable';
        const message = [labels[pass.state] ?? pass.status, pass.credential_state].filter(Boolean).join(' · ');
        if (statusLine.textContent !== message) statusLine.textContent = message;
        body.hidden = !pass.name;
        printButton.hidden = !pass.can_verify;
        const qr = find('[data-qr-fragment]');
        find('[data-ticket-credentials]').hidden = !pass.can_verify;
        find('[data-ticket-validity]').hidden = !pass.can_verify;
        if (!pass.can_verify) qr.replaceChildren();
        manual.hidden = !pass.manual;
        fallback.hidden = true;
        find('[data-manual-note]').textContent = '';
        find('[data-pass-code]').textContent = '';
        find('[data-ticket-full]').textContent = '';
        if (!pass.name) return;

        for (const field of ['name', 'host', 'purpose', 'reason', 'date', 'scheduled', 'departure', 'issued', 'expires', 'reference']) {
            find(`[data-ticket-${field}]`).textContent = pass[field] ?? '';
        }
        find('[data-ticket-reason-row]').hidden = !pass.reason;
        find('[data-ticket-scheduled-row]').hidden = !pass.scheduled;
        find('[data-ticket-departure-row]').hidden = !pass.departure;
        if (pass.can_verify && !qr.firstChild) drawQr(qr, credential);
        if (pass.manual) {
            deadline = requestedAt + (pass.manual.expiry_epoch - pass.server_time) * 1000;
            find('[data-pass-code]').textContent = pass.manual.value;
            find('[data-ticket-code-expiry]').textContent = `Expires ${pass.manual.expires}`;
            updateCountdown();
        } else if (pass.can_verify) {
            showFallback('Manual code unavailable. Use the original QR.');
        }
    } catch {
        body.hidden = true;
        manual.hidden = true;
        printButton.hidden = true;
        find('[data-qr-fragment]').replaceChildren();
        find('[data-pass-code]').textContent = '';
        find('[data-ticket-full]').textContent = '';
        statusLine.dataset.state = 'unavailable';
        statusLine.textContent = 'Temporarily unable to verify status. Refresh or ask reception.';
    } finally {
        refresh.disabled = false;
        scheduleRefresh();
    }
}

if (/^[a-f0-9]{64}$/.test(credential)) {
    refresh.hidden = false;
    refresh.addEventListener('click', refreshTicket);
    find('[data-copy]').addEventListener('click', async () => {
        updateCountdown();
        if (manual.hidden) return;
        try {
            await navigator.clipboard.writeText(find('[data-pass-code]').textContent);
            find('[data-copy-status]').textContent = 'Manual code copied.';
        } catch {
            find('[data-copy-status]').textContent = 'Copy unavailable. Select the code to copy it.';
        }
    });
    document.addEventListener('visibilitychange', () => {
        if (document.hidden) clearTimeout(timer);
        else if (!terminal) refreshTicket();
    });
    setInterval(updateCountdown, 1000);
    refreshTicket();
}
