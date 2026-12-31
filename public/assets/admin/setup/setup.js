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

    // Bank transfer: the window holds as many rows as an account has.
    const way = document.getElementById('st-way');
    if (way) {
        let next = 0;
        const add = (part, values = {}) => {
            const row = part.querySelector('template').content.firstElementChild.cloneNode(true);
            const at = next++;
            for (const field of row.querySelectorAll('[data-part]')) {
                field.name = `${part.dataset.rows}[${at}][${field.dataset.part}]`;
                if (field.type === 'checkbox') field.checked = values[field.dataset.part] ?? true;
                else field.value = values[field.dataset.part] ?? '';
            }
            part.querySelector('ul').append(row);
            part.querySelector('[data-more]').hidden = part.querySelectorAll('li').length >= 8;
            return row;
        };
        document.addEventListener('click', ({ target }) => {
            const on = (selector) => target.closest?.(selector);
            let button;
            if ((button = on('[data-way]'))) {
                const values = JSON.parse(button.dataset.way);
                const form = way.querySelector('form');
                form.reset();
                form.elements.id.value = values.id;
                form.elements.name.value = values.name;
                form.querySelector('[role=alert]').hidden = true;
                const title = document.getElementById('st-way-title');
                title.textContent = title.dataset[values.id ? 'old' : 'new'];
                for (const part of way.querySelectorAll('[data-rows]')) {
                    part.querySelector('ul').replaceChildren();
                    for (const row of values[part.dataset.rows].length ? values[part.dataset.rows] : [{}]) add(part, row);
                }
                way.showModal();
                form.elements.name.focus();
            } else if ((button = on('#st-way [data-more]'))) add(button.closest('[data-rows]')).querySelector('input').focus();
            else if ((button = on('#st-way [data-less]'))) {
                const part = button.closest('[data-rows]');
                button.closest('li').remove();
                part.querySelector('[data-more]').hidden = false;
            }
        });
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
