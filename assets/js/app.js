'use strict';

function setupNavigation(button) {
    const sidebar = document.getElementById('sidebar');
    const narrow = window.matchMedia('(max-width: 760px)');

    function setExpanded(expanded) {
        sidebar.classList.toggle('open', expanded);
        sidebar.inert = narrow.matches && !expanded;
        button.setAttribute('aria-expanded', String(expanded));
        button.setAttribute('aria-label', expanded ? 'Close navigation' : 'Open navigation');
    }

    button.addEventListener('click', () => {
        const expanded = button.getAttribute('aria-expanded') === 'true';
        setExpanded(!expanded);
        if (!expanded) {
            sidebar.querySelector('a').focus();
        }
    });
    narrow.addEventListener('change', () => setExpanded(false));
    document.addEventListener('keydown', (event) => {
        if (event.key === 'Escape' && button.getAttribute('aria-expanded') === 'true') {
            setExpanded(false);
            button.focus();
        }
    });
    document.addEventListener('click', (event) => {
        if (!sidebar.contains(event.target) && !button.contains(event.target)) {
            setExpanded(false);
        }
    });
    setExpanded(false);
}

const menu = document.querySelector('.menu-button');
if (menu) {
    setupNavigation(menu);
}

for (const button of document.querySelectorAll('[data-print]')) {
    button.addEventListener('click', () => window.print());
}
for (const form of document.querySelectorAll('[data-confirm]')) {
    form.addEventListener('submit', (event) => {
        if (!window.confirm(form.dataset.confirm)) {
            event.preventDefault();
        }
    });
}
