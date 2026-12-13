'use strict';

const progress = document.querySelector('.login-progress');

document.querySelectorAll('.login-form').forEach((form) => {
    const button = form.querySelector('[data-pending]');
    form.addEventListener('submit', () => {
        button.disabled = true;
        progress.textContent = button.dataset.pending;
    });
    window.addEventListener('pageshow', () => {
        button.disabled = false;
        progress.textContent = '';
    });
});
