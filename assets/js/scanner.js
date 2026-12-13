'use strict';

const workspace = document.querySelector('[data-workspace]');
const capture = workspace.querySelector('.station-capture');
const toggle = capture.querySelector('[data-camera-toggle]');
const cameraLabel = capture.querySelector('[data-camera-label]');
const video = capture.querySelector('[data-scanner-video]');
const cameraStatus = capture.querySelector('[data-camera-status]');
const cameraChoice = capture.querySelector('[data-camera-choice]');
const cameraSelect = capture.querySelector('[data-camera-select]');
const verifyForm = capture.querySelector('[data-verify]');
const passInput = verifyForm.elements.code;
const keyboard = verifyForm.querySelector('[data-keyboard]');
const feedback = workspace.querySelector('[data-feedback]');
const recover = workspace.querySelector('[data-recover]');
const canvas = document.createElement('canvas');
const drawing = canvas.getContext('2d', { willReadFrequently: true });

let stream = null;
let timer = null;
let cameraGeneration = 0;
let lastCameraCode = null;
let clearFrames = 0;
let busy = false;
let sessionBlocked = false;
let uncertainReview = null;

function useFullKeyboard(full) {
    passInput.inputMode = full ? 'text' : 'numeric';
    keyboard.setAttribute('aria-pressed', String(full));
}

if (keyboard) {
    keyboard.hidden = false;
    useFullKeyboard(false);
    keyboard.addEventListener('click', () => {
        useFullKeyboard(keyboard.getAttribute('aria-pressed') !== 'true');
        passInput.focus();
    });
    passInput.addEventListener('input', () => {
        if (/^(?:r-)?[a-f0-9]{64}$/i.test(passInput.value.trim())) {
            useFullKeyboard(true);
        }
    });
}

function reviewForm() {
    return workspace.querySelector('[data-review]');
}

function setControls() {
    const paused = busy || sessionBlocked || uncertainReview !== null;
    workspace.querySelector('[data-result]').setAttribute('aria-busy', String(busy));
    for (const button of workspace.querySelectorAll('form button[type="submit"]')) {
        button.disabled = paused;
    }
    passInput.disabled = paused;
    if (keyboard) keyboard.disabled = paused;
    recover.disabled = busy;
    recover.hidden = uncertainReview === null || sessionBlocked;
}

async function submitStation(data) {
    if (busy || sessionBlocked || (uncertainReview !== null && data.get('action') !== 'reconcile')) {
        return;
    }
    const action = data.get('action');
    const context = data.get('context');
    busy = true;
    if (action === 'verify') {
        passInput.value = '';
        workspace.querySelector('[data-result]').replaceChildren();
    }
    feedback.textContent = action === 'verify' ? 'Verifying pass…' : 'Contacting the server…';
    setControls();

    const controller = new AbortController();
    const timeout = window.setTimeout(() => controller.abort(), 12000);
    try {
        const response = await fetch(verifyForm.getAttribute('action'), {
            method: 'POST', body: data, credentials: 'same-origin', redirect: 'manual',
            cache: 'no-store', signal: controller.signal,
        });
        if (response.type === 'opaqueredirect' || response.status === 403) {
            stopCamera();
            feedback.textContent = 'Staff session unavailable. Reload the workspace and sign in if needed.';
            sessionBlocked = true;
            return;
        }
        const documentFragment = new DOMParser().parseFromString(await response.text(), 'text/html');
        const regions = ['[data-metrics]', '[data-result]', '[data-activity]'];
        const replacements = regions.map(selector => documentFragment.querySelector(selector));
        if (replacements.some(region => !region)) {
            throw new Error('Workspace response unavailable');
        }
        regions.forEach((selector, index) => workspace.querySelector(selector).replaceWith(replacements[index]));

        uncertainReview = null;
        feedback.textContent = '';
        if (action === 'cancel_review' && keyboard) useFullKeyboard(false);
    } catch {
        uncertainReview = context;
        feedback.textContent = context
            ? 'Outcome unknown. Check current state before taking another action.'
            : 'Could not verify the pass. Check the connection and present or enter the pass again.';
        if (stream && action === 'verify') {
            cameraStatus.textContent = 'Move this pass out of view before scanning it again.';
        }
    } finally {
        window.clearTimeout(timeout);
        busy = false;
        setControls();
        if (sessionBlocked) {
            feedback.focus();
        } else if (uncertainReview !== null) {
            recover.focus();
        } else if (feedback.textContent) {
            feedback.focus();
        } else if (action === 'cancel_review') {
            passInput.focus();
        } else {
            workspace.querySelector('[data-result-message]')?.focus();
        }
    }
}

workspace.addEventListener('submit', event => {
    if (!event.target.matches('[data-review], [data-verify]')) {
        return;
    }
    event.preventDefault();
    if (busy || sessionBlocked || uncertainReview !== null) {
        return;
    }

    const data = new FormData(event.target, event.submitter);
    if (event.target === verifyForm) {
        data.set('action', 'verify');
        if (stream) {
            lastCameraCode = passInput.value.trim().toLowerCase();
        }
    }
    submitStation(data);
});

recover.addEventListener('click', () => {
    const data = new FormData();
    data.set('action', 'reconcile');
    data.set('context', uncertainReview);
    data.set('csrf', verifyForm.elements.csrf.value);
    submitStation(data);
});

function stopCamera() {
    cameraGeneration++;
    window.clearTimeout(timer);
    stream?.getTracks().forEach(track => track.stop());
    stream = null;
    video.srcObject = null;
    video.hidden = true;
    cameraLabel.textContent = 'Start camera';
    lastCameraCode = null;
    clearFrames = 0;
}

function scanFrame() {
    if (!stream) {
        return;
    }
    if (!busy && !sessionBlocked && uncertainReview === null && !reviewForm() && !passInput.value && video.videoWidth && drawing) {
        canvas.width = Math.min(video.videoWidth, 640);
        canvas.height = Math.round(video.videoHeight * canvas.width / video.videoWidth);
        drawing.drawImage(video, 0, 0, canvas.width, canvas.height);
        const pixels = drawing.getImageData(0, 0, canvas.width, canvas.height);
        drawing.clearRect(0, 0, canvas.width, canvas.height);
        const result = jsQR(pixels.data, pixels.width, pixels.height, { inversionAttempts: 'dontInvert' });
        if (result && /^(?:r-)?[a-f0-9]{64}$/.test(result.data)) {
            clearFrames = 0;
            if (result.data !== lastCameraCode) {
                lastCameraCode = result.data;
                const data = new FormData(verifyForm);
                data.set('code', result.data);
                data.set('action', 'verify');
                submitStation(data);
            }
        } else if (++clearFrames >= 3) {
            lastCameraCode = null;
        }
    }
    timer = window.setTimeout(scanFrame, 160);
}

async function startCamera() {
    if (!navigator.mediaDevices?.getUserMedia) {
        cameraStatus.textContent = 'Camera access requires HTTPS or localhost. Enter the pass code manually.';
        return;
    }

    stopCamera();
    const generation = cameraGeneration;
    toggle.disabled = true;
    cameraSelect.disabled = true;
    try {
        const deviceId = cameraSelect.value;
        const acquired = await navigator.mediaDevices.getUserMedia({
            video: deviceId ? { deviceId: { exact: deviceId } } : { facingMode: { ideal: 'environment' } },
        });
        if (generation !== cameraGeneration) {
            acquired.getTracks().forEach(track => track.stop());
            return;
        }
        stream = acquired;
        for (const track of stream.getVideoTracks()) {
            track.addEventListener('ended', () => {
                if (stream !== acquired) return;
                stopCamera();
                cameraStatus.textContent = 'Camera disconnected. Enter the pass code manually.';
            });
        }
        video.srcObject = stream;
        video.hidden = false;
        await video.play();
        if (generation !== cameraGeneration) return;
        cameraLabel.textContent = 'Stop camera';
        cameraStatus.textContent = 'Hold the QR in view. Scanning pauses during visit review.';
        scanFrame();

        const devices = await navigator.mediaDevices.enumerateDevices().catch(() => []);
        const cameras = devices.filter(device => device.kind === 'videoinput' && device.deviceId);
        if (generation === cameraGeneration && cameras.length > 1) {
            const selected = stream.getVideoTracks()[0]?.getSettings().deviceId;
            cameraSelect.replaceChildren(...cameras.map((device, index) =>
                new Option(device.label || `Camera ${index + 1}`, device.deviceId)));
            if (cameras.some(device => device.deviceId === selected)) {
                cameraSelect.value = selected;
            }
            cameraChoice.hidden = false;
        }
    } catch (error) {
        if (generation === cameraGeneration) {
            stopCamera();
            cameraStatus.textContent = error.name === 'NotFoundError'
                ? 'No camera is available. Enter the pass code manually.'
                : 'Could not open the camera. Check permissions or enter the pass code manually.';
        }
    } finally {
        toggle.disabled = false;
        cameraSelect.disabled = false;
    }
}

toggle.addEventListener('click', () => {
    if (stream) {
        stopCamera();
        cameraStatus.textContent = 'Camera stopped. Enter a code or start the camera again.';
    } else {
        startCamera();
    }
});
cameraSelect.addEventListener('change', startCamera);
window.addEventListener('pagehide', stopCamera);
document.addEventListener('visibilitychange', () => {
    if (document.hidden) {
        stopCamera();
        cameraStatus.textContent = 'Camera off. Start it to resume scanning.';
    }
});
