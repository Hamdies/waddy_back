// The team pages (AD-6): what the chosen role may open, and the password that a new email asks for.
(() => {
    'use strict';
    const role = document.querySelector('[data-abouts]');
    const about = role && JSON.parse(role.dataset.abouts);
    const say = () => {
        const line = role.parentElement.querySelector('[data-about]');
        line.textContent = about[role.value] ?? '';
        line.hidden = !line.textContent;
    };
    role?.addEventListener('change', say);
    // After grow.js filled the window.
    document.addEventListener('click', ({ target }) => { if (role && target.closest?.('[data-open="ws-person"]')) say(); });

    const email = document.querySelector('[data-was]');
    email?.addEventListener('input', () => {
        const ask = document.querySelector('[data-needs-password]');
        ask.hidden = email.value.trim() === email.dataset.was;
        if (ask.hidden) ask.querySelector('input').value = '';
    });
})();
