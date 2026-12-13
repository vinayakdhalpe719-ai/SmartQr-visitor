'use strict';

const form = document.querySelector('[data-registration]');
const reasonSection = form.querySelector('[data-custom-reason]');
const reason = form.elements.custom_reason;

function validateReason() {
    const value = reason.value.trim();
    const valid = Array.from(value).length <= Number(reason.dataset.maxLength)
        && /[\p{L}\p{N}]/u.test(value) && !/\p{C}/u.test(value);
    reason.setCustomValidity(reason.disabled || valid ? '' : 'Enter a reason with a letter or number, up to 160 characters.');
}

function updatePurpose() {
    const other = form.elements.purpose.value === 'Other';
    reasonSection.hidden = !other;
    reason.disabled = !other;
    reason.required = other;
    validateReason();
}

form.querySelectorAll('input[name="purpose"]').forEach(input => input.addEventListener('change', updatePurpose));
reason.addEventListener('input', validateReason);
updatePurpose();
