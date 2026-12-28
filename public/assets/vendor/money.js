// The Money and Grow pages (RD-4, RD-5): windows, forms that answer in place, and the words over a chart.
(() => {
    'use strict';
    const config = JSON.parse(document.getElementById('wd-config').textContent);
    const KEPT = 'wm-said';

    // What the last form did, said on the page that follows it.
    const said = sessionStorage.getItem(KEPT);
    if (said) {
        sessionStorage.removeItem(KEPT);
        wdToast(said);
    }

    const send = async (url, options) => {
        const answer = await fetch(url, { ...options, headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest', 'X-CSRF-TOKEN': config.csrf, ...options.headers } });
        const body = await answer.json().catch(() => ({}));
        if (body.errors?.[0]?.message) throw new Error(body.errors[0].message);
        if (!answer.ok || answer.redirected) throw Object.assign(new Error(answer.status === 422 && body.message ? body.message : config.text.failed), { field: body.field });
        return body;
    };

    // A form as it is sent. Arabic digits and separators are numbers too.
    const read = (form) => {
        const data = new FormData(form);
        for (const { name } of form.querySelectorAll('[inputmode=decimal], [inputmode=numeric], [type=tel]')) {
            if (data.has(name)) data.set(name, data.get(name).replace(/[٠-٩]/g, (digit) => '٠١٢٣٤٥٦٧٨٩'.indexOf(digit)).replace(/٫/g, '.').replace(/[٬,\s]/g, ''));
        }
        return data;
    };
    window.wmForms = { send, read };

    document.addEventListener('submit', async (event) => {
        const form = event.target.closest('form[data-send]');
        if (!form) return;
        event.preventDefault();
        if (form.dataset.busy || (form.dataset.ask && !window.confirm(form.dataset.ask))) return;
        const button = form.querySelector('button:not([type])');
        const wrong = form.querySelector('[role=alert]');
        form.dataset.busy = '1';
        button.disabled = true;
        if (wrong) wrong.hidden = true;
        const data = read(form);
        try {
            const { message, to } = await send(form.action, { method: 'POST', body: data });
            sessionStorage.setItem(KEPT, message);
            if (to) location.href = to;
            else location.reload();
        } catch (error) {
            const words = error instanceof TypeError ? config.text.failed : error.message;
            if (wrong) {
                wrong.textContent = words;
                wrong.hidden = false;
            } else {
                wdToast(words);
            }
            delete form.dataset.busy;
            button.disabled = false;
            form.dispatchEvent(new CustomEvent('wm-wrong', { detail: error.field }));
        }
    });

    const types = () => {
        const chosen = document.querySelector('[data-type]:checked')?.value;
        for (const fields of document.querySelectorAll('[data-fields]')) {
            fields.hidden = fields.disabled = fields.dataset.fields !== chosen;
        }
    };
    document.addEventListener('change', (event) => {
        if (event.target.matches('[data-type]')) types();
    });

    document.addEventListener('click', (event) => {
        const on = (selector) => event.target.closest(selector);
        let button;
        if ((button = on('[data-open]'))) document.getElementById(button.dataset.open).showModal();
        else if ((button = on('[data-close]'))) button.closest('dialog').close();
        else if (event.target.matches('dialog')) event.target.close();
        else if ((button = on('[data-amount]'))) button.closest('form').elements.amount.value = Number(button.dataset.amount);
        else if ((button = on('[data-days]'))) {
            const days = document.querySelector('.wm-days');
            days.hidden = !days.hidden;
            button.setAttribute('aria-expanded', !days.hidden);
            if (!days.hidden) days.querySelector('input[type=date]').focus();
        } else if ((button = on('[data-hide]'))) hide(button);
    });

    // A product that does not sell leaves the menu, and can come right back.
    const status = (button, on) => send(button.dataset.url, { method: 'PUT', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify({ ids: [Number(button.dataset.hide)], status: on, for: 'manual' }) });
    const words = JSON.parse(document.getElementById('wm-words')?.textContent ?? '{}');
    const hide = async (button) => {
        button.disabled = true;
        try {
            await status(button, false);
            const row = button.closest('li');
            row.hidden = true;
            wdToast(words.hidden.replace(':name', `\u2068${button.dataset.name}\u2069`), {
                label: words.undo,
                run: async () => {
                    try {
                        await status(button, true);
                        row.hidden = false;
                        button.disabled = false;
                    } catch (error) {
                        wdToast(error.message);
                    }
                },
            });
        } catch (error) {
            wdToast(error.message);
            button.disabled = false;
        }
    };

    // Words over a bar or a cell, by mouse, pen or a tap.
    const tip = document.createElement('div');
    tip.className = 'wm-tip';
    tip.hidden = true;
    document.body.append(tip);
    document.addEventListener('pointerover', (event) => {
        const mark = event.target.closest('[data-tip]');
        tip.hidden = !mark;
        if (!mark) return;
        tip.textContent = mark.dataset.tip;
        const box = mark.getBoundingClientRect();
        const left = box.left + box.width / 2 - tip.offsetWidth / 2;
        tip.style.left = `${Math.min(Math.max(8, left), innerWidth - tip.offsetWidth - 8)}px`;
        const above = box.top - tip.offsetHeight - 6;
        tip.style.top = `${above > 8 ? above : box.bottom + 6}px`;
    });
    addEventListener('scroll', () => { tip.hidden = true; }, { passive: true, capture: true });

    document.querySelector('dialog[data-now]')?.showModal();
})();
