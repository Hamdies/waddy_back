// Products of all stores (AD-5): price, stock and on or off are saved in the row, each with an Undo.
(() => {
    'use strict';
    const config = JSON.parse(document.getElementById('ap-config').textContent);
    const { send } = window.wmForms;
    const { text } = config;
    const say = (key, values) => text[key].replace(/:([a-z]+)/g, (all, name) => (name in values ? values[name] : all));
    const digits = (typed) => typed.trim().replace(/[٠-٩]/g, (d) => d.charCodeAt(0) - 0x660).replace(/٫/g, '.').replace(/[,٬\s]/g, '');
    const read = {
        price: (typed) => (/^\d{1,12}(\.\d{0,2})?$/.test(digits(typed)) && Number(digits(typed)) > 0 ? Number(digits(typed)) : null),
        stock: (typed) => (/^\d{1,10}$/.test(digits(typed)) && Number(digits(typed)) <= 1e9 ? Number(digits(typed)) : null),
    };
    const put = (row, what, body) => send(config.url.replace('-store-', row.dataset.store).replace(/price$/, what), { method: 'PUT', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify(body) });
    const failed = (error) => wdToast(error.message);

    // What the row says about itself after a change; the exact words come with the next load.
    const state = (row, on, stock) => {
        row.classList.toggle('wp-off', !on);
        row.querySelector('[data-field=on]').checked = on;
        const word = stock !== null && stock <= 0 ? ['item_none', 'wp-bad'] : on ? null : ['item_hidden', 'wp-warm'];
        const at = row.querySelector('[data-state]');
        at.replaceChildren(...(word ? [' · ', Object.assign(document.createElement('span'), { className: word[1], textContent: text[word[0]] })] : []));
        row.classList.add('wp-saved');
        setTimeout(() => row.classList.remove('wp-saved'), 1200);
    };
    const stockOf = (row) => { const field = row.querySelector('[data-field=stock]'); return field ? read.stock(field.value) : null; };

    const save = {
        price: async (row, value) => {
            const { price } = await put(row, 'price', { id: Number(row.dataset.id), price: value });
            row.querySelector('[data-field=price]').value = price;
            state(row, !row.classList.contains('wp-off'), stockOf(row));
        },
        stock: async (row, value) => {
            const { saved } = await put(row, 'stock', { counts: [{ id: Number(row.dataset.id), stock: value }] });
            if (!saved.length) return location.reload();
            row.querySelector('[data-field=stock]').value = saved[0].stock;
            state(row, !!saved[0].status, saved[0].stock);
        },
        on: async (row, value) => {
            await put(row, 'status', { ids: [Number(row.dataset.id)], status: value, for: 'manual' });
            state(row, value, stockOf(row));
        },
    };

    for (const field of document.querySelectorAll('[data-field]')) {
        const kind = field.dataset.field;
        const row = field.closest('tr');
        const name = `\u2068${row.dataset.named}\u2069`;
        let was = field.value;
        const again = (value, words) => ({ label: text.undo, run: () => save[kind](row, value).then(() => { was = field.value; wdToast(words); }).catch(failed) });
        if (kind === 'on') {
            field.addEventListener('change', async () => {
                const on = field.checked;
                field.disabled = true;
                try {
                    await save.on(row, on);
                    wdToast(say(on ? 'shown_one' : 'hidden_one', { name }), again(!on, text.undone));
                } catch (error) {
                    field.checked = !on;
                    failed(error);
                }
                field.disabled = false;
            });
            continue;
        }
        const commit = async () => {
            const [old, value] = [read[kind](was), read[kind](field.value)];
            if (field.value.trim() === '' || value === old) { field.value = was; return; }
            if (value === null) { field.value = was; wdToast(text[kind === 'price' ? 'not_a_price' : 'not_a_stock']); return; }
            field.classList.add('wp-saving');
            try {
                await save[kind](row, value);
                was = field.value;
                wdToast(say(`${kind}_done`, { name, old, new: value, count: value }), again(old, text.undone));
            } catch (error) {
                field.value = was;
                failed(error);
            }
            field.classList.remove('wp-saving');
        };
        field.addEventListener('focus', () => { was = field.value; field.select(); });
        field.addEventListener('blur', commit);
        field.addEventListener('keydown', (event) => {
            if (event.isComposing) return;
            if (event.key === 'Escape') { field.value = was; field.select(); }
            const step = { Enter: 1, ArrowDown: 1, ArrowUp: -1 }[event.key];
            if (!step) return;
            event.preventDefault();
            const all = [...document.querySelectorAll(`[data-field=${kind}]`)];
            const next = all[all.indexOf(field) + step];
            if (next) next.focus(); else field.blur();
        });
    }
})();
