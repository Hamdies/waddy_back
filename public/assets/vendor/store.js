// The Store pages (RD-6): the week, roles, and small forms that can be saved once something changed. Windows are filled by grow.js, forms sent by money.js.
(() => {
    'use strict';
    const on = (event, selector) => event.target.closest?.(selector);

    document.addEventListener('input', (event) => {
        const form = on(event, 'form[data-edit]');
        if (form && !event.target.matches('[data-switch]')) form.querySelector('.wp-go').disabled = false;
    });

    // A setting found by search may be folded away.
    const place = location.hash.length > 1 && document.getElementById(location.hash.slice(1));
    const fold = place && place.querySelector('details');
    if (fold) fold.open = true;

    // ----------------------------------------------------- one day of the week

    const day = document.getElementById('ws-day');
    const rows = day?.querySelector('[data-rows]');
    const more = day?.querySelector('[data-range]');
    const copies = day ? [...day.querySelectorAll('.ws-copy input')] : [];

    const check = () => {
        for (const row of rows.children) {
            const [from, to] = [...row.querySelectorAll('input')].map((field) => field.value);
            row.querySelector('small').hidden = !from || !to || to === '00:00' || to >= from;
            row.querySelector('[data-less]').hidden = rows.children.length === 1;
        }
        more.hidden = rows.children.length >= Number(day.dataset.most);
    };
    const add = ({ from, to }) => {
        rows.append(day.querySelector('template').content.cloneNode(true));
        const [first, last] = rows.lastElementChild.querySelectorAll('input');
        first.value = from;
        last.value = to;
        check();
    };

    // ------------------------------------------------------------------- roles

    const role = document.getElementById('ws-role');
    const pages = (box) => [...box.closest('.ws-perm').querySelectorAll('details input')];
    const total = (perm) => {
        const own = pages(perm);
        if (!own.length) return;
        const ticked = own.filter((box) => box.checked).length;
        perm.checked = ticked === own.length;
        perm.indeterminate = ticked > 0 && ticked < own.length;
        perm.disabled = own.every((box) => box.disabled);
    };

    // After grow.js filled the window.
    document.addEventListener('click', (event) => {
        let button;
        if ((button = on(event, '[data-ranges]'))) {
            rows.replaceChildren();
            const ranges = JSON.parse(button.dataset.ranges);
            (ranges.length ? ranges : [{ from: '10:00', to: '22:00' }]).forEach(add);
            const own = String(JSON.parse(button.dataset.fill).day);
            for (const box of copies) box.closest('label').hidden = box.value === own;
        } else if ((button = on(event, '[data-parts]'))) {
            const parts = JSON.parse(button.dataset.parts);
            for (const box of role.querySelectorAll('[name="parts[]"]')) box.checked = parts.includes(box.value);
            for (const perm of role.querySelectorAll('[data-perm]')) total(perm);
            for (const single of role.querySelectorAll('details')) single.open = single.closest('.ws-perm').querySelector('[data-perm]').indeterminate;
        } else if ((button = on(event, '[data-kept]'))) {
            document.querySelector('[data-kept-note]').hidden = !button.dataset.kept;
        }
    }, true);

    document.addEventListener('click', (event) => {
        let button;
        if (on(event, '[data-range]')) {
            add({ from: '', to: '' });
            rows.lastElementChild.querySelector('input').focus();
        } else if ((button = on(event, '[data-less]'))) {
            button.closest('.ws-range').remove();
            check();
        } else if (on(event, '[data-all]')) {
            const shown = copies.filter((box) => !box.closest('label').hidden);
            const all = shown.every((box) => box.checked);
            for (const box of shown) box.checked = !all;
        }
    });

    rows?.addEventListener('input', check);
    role?.addEventListener('change', ({ target }) => {
        if (target.matches('[data-perm]')) {
            for (const box of pages(target)) if (!box.disabled) box.checked = target.checked;
            total(target);
        } else if (target.matches('details input')) {
            total(target.closest('.ws-perm').querySelector('[data-perm]'));
        }
    });
})();
