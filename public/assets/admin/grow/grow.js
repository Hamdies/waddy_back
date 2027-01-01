// Offers of Waddy (AD-7): where a coupon works, what a banner opens, and choosing stores, products and customers by typing.
(() => {
    'use strict';

    // ------------------------------------------------------- what belongs together

    /** Parts with data-when="group value value" show while that group has one of the values. A hidden part is not sent. */
    const sync = (form) => {
        const chosen = (name) => form.querySelector(`[name="${name}"]:checked`)?.value;
        for (const part of form.querySelectorAll('[data-when]')) {
            const [group, ...values] = part.dataset.when.split(' ');
            part.hidden = !values.includes(chosen(group));
            if (part.matches('fieldset')) part.disabled = part.hidden;
        }
        const everywhere = chosen('kind') === 'free_delivery'; // a free delivery is for all stores
        for (const part of form.querySelectorAll('[data-not-free]')) {
            if (everywhere) part.hidden = true;
            else if (!part.dataset.when) part.hidden = false;
        }
        for (const part of form.querySelectorAll('[data-first]')) part.hidden = !everywhere && chosen('where') === part.dataset.first;
    };

    // -------------------------------------------------------------- the choices

    const chip = (box, row) => {
        const list = box.querySelector('.gr-chosen');
        if ([...list.querySelectorAll('input')].some((field) => field.value === String(row.id))) return;
        if ('one' in box.dataset) list.replaceChildren();
        const item = document.createElement('li');
        const name = Object.assign(document.createElement('span'), { textContent: row.text, dir: 'auto' });
        const kept = Object.assign(document.createElement('input'), { type: 'hidden', name: box.dataset.name, value: row.id });
        const away = Object.assign(document.createElement('button'), { type: 'button', innerHTML: '<svg class="wd-i" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" aria-hidden="true"><path d="M6 6l12 12M18 6L6 18"/></svg>' });
        away.setAttribute('aria-label', box.dataset.away.replace(':name', row.text));
        away.addEventListener('click', () => { item.remove(); box.querySelector('[type=search]').focus(); });
        item.append(name, kept, away);
        list.append(item);
    };

    for (const box of document.querySelectorAll('[data-pick]')) {
        const [field, found] = [box.querySelector('[type=search]'), box.querySelector('.gr-found')];
        let [timer, round, rows, at] = [0, 0, [], -1];

        const close = () => {
            round++;
            clearTimeout(timer);
            found.hidden = true;
            field.setAttribute('aria-expanded', 'false');
            field.removeAttribute('aria-activedescendant');
        };
        const mark = (next) => {
            at = next;
            [...found.children].forEach((item, i) => item.setAttribute('aria-selected', String(i === at)));
            field.setAttribute('aria-activedescendant', `${found.id}-${at}`);
            found.children[at]?.scrollIntoView({ block: 'nearest' });
        };
        const take = (row) => {
            chip(box, row);
            field.value = '';
            close();
            field.focus();
            box.scrollIntoView({ block: 'nearest' }); // the save button stands over the end of the window
        };
        const show = () => {
            found.replaceChildren(...rows.map((row, i) => {
                const item = Object.assign(document.createElement('li'), { id: `${found.id}-${i}` });
                item.setAttribute('role', 'option');
                item.append(Object.assign(document.createElement('b'), { textContent: row.text, dir: 'auto' }), Object.assign(document.createElement('small'), { textContent: row.small ?? '' }));
                item.addEventListener('pointerdown', (event) => event.preventDefault()); // the field keeps the focus
                item.addEventListener('click', () => take(row));
                return item;
            }));
            if (!rows.length) found.append(Object.assign(document.createElement('li'), { textContent: box.dataset.none }));
            found.hidden = false;
            field.setAttribute('aria-expanded', 'true');
            if (rows.length) mark(0);
            found.scrollIntoView({ block: 'nearest' });
        };

        field.addEventListener('input', () => {
            const typed = field.value.trim();
            close();
            if (!typed) return;
            const mine = ++round;
            timer = setTimeout(async () => {
                const answer = await window.wmForms.send(`${box.dataset.pick}?q=${encodeURIComponent(typed)}`, {}).catch(() => null);
                if (mine !== round || !answer) return;
                rows = answer.rows;
                show();
            }, 220);
        });
        field.addEventListener('keydown', (event) => {
            if (event.key === 'Enter') event.preventDefault(); // it chooses, it does not send the form
            if (found.hidden) return;
            if (event.key === 'Escape') {
                event.preventDefault();
                close();
            } else if (event.key === 'Enter' && rows[at]) {
                take(rows[at]);
            } else if (['ArrowDown', 'ArrowUp'].includes(event.key) && rows.length) {
                event.preventDefault();
                mark((at + (event.key === 'ArrowDown' ? 1 : rows.length - 1)) % rows.length);
            }
        });
        field.addEventListener('blur', close);
    }

    // On a page of its own, what was chosen before is there from the start.
    for (const box of document.querySelectorAll('[data-pick][data-now]')) for (const row of JSON.parse(box.dataset.now)) chip(box, row);

    // -------------------------------------------------------------- the windows

    // After grow.js of the stores filled the window in.
    document.addEventListener('click', ({ target }) => {
        const button = target.closest?.('[data-open][data-fill]');
        const form = button && document.getElementById(button.dataset.open).querySelector('form');
        if (!form) return;
        const picks = JSON.parse(button.dataset.picks ?? '{}');
        for (const box of form.querySelectorAll('[data-pick]')) {
            box.querySelector('.gr-chosen').replaceChildren();
            box.querySelector('[type=search]').value = '';
            const rows = picks[box.dataset.name.replace('[]', '')] ?? [];
            for (const row of rows) chip(box, row);
            const more = box.closest('details');
            if (more && rows.length) more.open = true;
        }
        const ticks = JSON.parse(button.dataset.ticks ?? 'null');
        if (ticks) for (const tick of form.querySelectorAll('.gr-ticks [type=checkbox]')) tick.checked = ticks.includes(Number(tick.value));
        sync(form);
    }, true);
    document.addEventListener('change', ({ target }) => { if (target.form?.matches('.gr-window form, form[data-parts]')) sync(target.form); });

    // --------------------------------------------- how a notification will look

    const phone = document.querySelector('form[data-phones]');
    const look = () => {
        const { who, zone } = phone.elements;
        for (const part of phone.querySelectorAll('[data-note]')) part.textContent = phone.elements[part.dataset.note].value.trim() || part.dataset.empty;
        phone.querySelector('[data-reached]').textContent = phone.dataset.reach.replace(':count', JSON.parse(phone.dataset.phones)[who.value][zone.value || 'all'] ?? 0);
    };
    if (phone) {
        phone.addEventListener('input', look);
        document.addEventListener('click', ({ target }) => { if (target.closest?.('[data-open=gr-push]')) look(); }, true);
        look();
    }

    // ------------------------------------------------ what the XP rules come to

    const rules = document.querySelector('form[data-example]');
    const digits = (field) => Number(field.value.replace(/[٠-٩]/g, (digit) => '٠١٢٣٤٥٦٧٨٩'.indexOf(digit)).replace(/٫/g, '.')) || 0;
    const count = () => {
        const { xp_per_order: order, xp_per_currency_unit: unit, happy, times } = rules.elements;
        rules.querySelector('.gr-happy').hidden = !happy.checked;
        for (const sum of rules.querySelectorAll('[data-sum]')) {
            const spent = 200 * digits(unit) * digits(rules.elements[sum.dataset.sum]) * (happy.checked ? digits(times) : 1);
            sum.textContent = rules.querySelector('[data-day]').dataset.day.replace(':count', (digits(order) + Math.floor(spent + 1e-9)).toLocaleString('en'));
        }
    };
    if (rules) {
        rules.addEventListener('input', count);
        count();
    }

    // ------------------------------------------------- winners in a box of cards

    const box = document.querySelector('form[data-mix]');
    const mix = () => {
        const [cards, free, less, value] = ['quantity', 'free', 'less', 'value'].map((name) => digits(box.elements[name]));
        const [said, cost] = [box.querySelector('[data-mix-said]'), box.querySelector('[data-mix-cost]')];
        box.querySelector('[data-less]').hidden = !less;
        said.textContent = free + less > cards ? box.dataset.over : box.dataset.mix.replace(':winners', (free + less).toLocaleString('en')).replace(':cards', cards.toLocaleString('en')).replace(':part', cards ? Math.round((free + less) * 100 / cards) : 0);
        cost.hidden = !less || !value;
        cost.textContent = box.dataset.most.replace(':amount', (less * value).toLocaleString('en'));
    };
    if (box) {
        box.addEventListener('input', mix);
        document.addEventListener('click', ({ target }) => { if (target.closest?.('[data-open=gr-box]')) mix(); }, true);
        mix();
    }

    // --------------------------------------------------------- a vet clinic's page

    const times = (day) => { day.querySelector('span').hidden = day.querySelector('select').value !== 'hours'; };
    document.addEventListener('change', ({ target }) => {
        if (target.matches('[data-day] select')) times(target.closest('[data-day]'));
        if (target.matches('[data-shows]')) target.closest('li').querySelector('input:not([type=checkbox])').hidden = !target.checked;
    });
    document.addEventListener('click', ({ target }) => {
        if (target.closest?.('[data-week-copy]')) { // the first day for the whole week
            const [first, ...others] = target.closest('[data-week]').querySelectorAll('[data-day]');
            const said = [...first.querySelectorAll('select, input')].map((field) => field.value);
            for (const day of others) {
                day.querySelectorAll('select, input').forEach((field, i) => { field.value = said[i]; });
                times(day);
            }
        }
        const moment = target.closest?.('[data-moment]'); // "3 days" fills the date in
        if (moment) moment.form.elements[moment.dataset.moment].value = moment.dataset.value;
        const more = target.closest?.('[data-next-row]');
        const [next, after] = more ? more.parentElement.querySelectorAll(`${more.dataset.nextRow}[hidden]`) : [];
        if (next) {
            next.hidden = false;
            more.hidden = !after;
            next.querySelector('input').focus();
        }
    });

    // Opened by its address: the click came before this script listened.
    for (const dialog of document.querySelectorAll('.gr-window')) sync(dialog.querySelector('form'));
})();
