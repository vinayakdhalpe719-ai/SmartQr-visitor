'use strict';

const field = document.querySelector('[data-invitation-token]');
const invitation = location.hash.slice(1);
if (/^[0-9a-f]{64}$/.test(invitation)) {
    history.replaceState(null, '', location.pathname);
    if (field) {
        field.value = invitation;
        field.type = 'hidden';
        document.querySelector('[data-invitation-field]').hidden = true;
    }
}
