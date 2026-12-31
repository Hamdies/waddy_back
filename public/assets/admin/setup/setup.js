// The settings pages (AD-8): settings that depend on another one, and the setting that search led to.
(() => {
    'use strict';
    const form = document.querySelector('.st-form');
    if (form) {
        // A setting shows while the one before it has the right value, and that one shows too. A hidden one is not sent.
        const parts = [...form.querySelectorAll('[data-when]')];
        const shown = (part) => {
            const [name, ...values] = part.dataset.when.split(' ');
            const field = form.querySelector(`input[name="${name}"]:checked, select[name="${name}"]`);
            const before = document.getElementById(name);
            return values.includes(field?.value ?? '0') && (!before?.dataset.when || shown(before));
        };
        const sync = () => {
            for (const part of parts) part.hidden = part.disabled = !shown(part);
            for (const card of form.querySelectorAll('.as-side > section')) card.hidden = !card.querySelector('.st-one:not([hidden])');
        };
        form.addEventListener('change', sync);
        sync();

        form.addEventListener('wm-wrong', ({ detail }) => {
            const place = detail && document.getElementById(detail);
            const field = place?.querySelector('input:not([type=hidden]), select, textarea') ?? form.elements[detail];
            field?.focus();
            place?.scrollIntoView({ block: 'center' });
        });
    }

    // Clean database: how much there is of each age, and nothing to press until something is chosen.
    const clean = document.querySelector('form.st-clean');
    if (clean) {
        const button = clean.querySelector('.wp-go');
        const count = () => {
            const days = clean.elements.days.value;
            for (const place of clean.querySelectorAll('[data-many]')) {
                const [many, words] = JSON.parse(place.dataset.many)[days];
                const tick = place.parentElement.querySelector('input');
                place.textContent = words;
                tick.disabled = !many;
                if (!many) tick.checked = false;
            }
            button.disabled = !clean.querySelector('[name="groups[]"]:checked');
        };
        clean.addEventListener('change', count);
        count();
    }

    // Found by search: the setting, or the switch that brings it back.
    const show = () => {
        let place = location.hash.length > 1 && document.getElementById(decodeURIComponent(location.hash.slice(1)));
        while (place?.hidden && place.dataset.when) place = document.getElementById(place.dataset.when.split(' ')[0]);
        if (!place) return;
        for (const old of document.querySelectorAll('.st-found')) old.classList.remove('st-found');
        place.classList.add('st-found');
        requestAnimationFrame(() => place.scrollIntoView({ block: 'center' }));
    };
    addEventListener('hashchange', show);
    show();
})();
