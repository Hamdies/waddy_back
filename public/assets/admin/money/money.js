// Money in the admin (AD-4): the windows for cash and payout methods, filters that work at once, copying a bank number. Sending forms and refreshing the page is in orders.js.
(() => {
    'use strict';
    const $ = (id) => document.getElementById(id);
    const shell = JSON.parse($('wd-config').textContent);
    const digits = (value) => value.replace(/[٠-٩]/g, (digit) => '٠١٢٣٤٥٦٧٨٩'.indexOf(digit)).replace(/٫/g, '.').replace(/[٬,\s]/g, '');
    const [take, method] = [$('mo-take'), $('mo-method')];

    const fresh = () => `${Date.now().toString(36)}-${[...crypto.getRandomValues(new Uint32Array(3))].map((part) => part.toString(36)).join('')}`;
    const openTake = ({ id, name, amount, holds }) => {
        const form = take.querySelector('form');
        form.reset();
        form.elements.id.value = id;
        form.elements.once.value = fresh(); // one opened window books once
        form.elements.amount.value = amount;
        form.querySelector('[role=alert]').hidden = true;
        $('mo-take-name').textContent = name;
        take.querySelector('[data-holds]').textContent = holds;
        take.showModal();
        form.elements.amount.select();
    };

    const addField = ({ name = '', type = 'string', hint = '', needed = true } = {}) => {
        const node = $('mo-field').content.firstElementChild.cloneNode(true);
        const field = (key) => node.querySelector(`[data-name=${key}]`);
        [field('name').value, field('type').value, field('hint').value, field('needed').checked] = [name, type, hint, needed];
        if (!field('type').value) field('type').value = 'string';
        $('mo-fields').append(node);
        return node;
    };
    const openMethod = ({ id = '', name = '', fields = [{}] }) => {
        const form = $('mo-method-form');
        form.elements.id.value = id;
        form.elements.name.value = name;
        form.querySelector('[role=alert]').hidden = true;
        $('mo-method-name').textContent = $('mo-method-name').dataset[id ? 'old' : 'new'];
        $('mo-fields').replaceChildren();
        fields.forEach(addField);
        method.showModal();
        form.elements.name.focus();
    };
    $('mo-method-form')?.addEventListener('submit', async (event) => {
        event.preventDefault();
        const form = event.target;
        const [button, wrong] = [form.querySelector('.wp-go'), form.querySelector('[role=alert]')];
        const fields = [...$('mo-fields').children].map((node) => Object.fromEntries([...node.querySelectorAll('[data-name]')].map((field) => [field.dataset.name, field.type === 'checkbox' ? field.checked : field.value])));
        button.disabled = true;
        wrong.hidden = true;
        try {
            const answer = await fetch(form.dataset.to, { method: 'POST', headers: { Accept: 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': shell.csrf, 'X-Requested-With': 'XMLHttpRequest' }, body: JSON.stringify({ id: form.elements.id.value || null, name: form.elements.name.value, fields }) });
            const said = await answer.json().catch(() => ({}));
            if (!answer.ok) throw new Error(answer.status < 500 && said.message);
            method.close();
            wdToast(said.message);
            dispatchEvent(new Event('ao-again'));
        } catch (failed) {
            wrong.textContent = failed.message && failed.message !== 'false' && !(failed instanceof TypeError) ? failed.message : shell.text.failed;
            wrong.hidden = false;
        } finally {
            button.disabled = false;
        }
    });

    document.addEventListener('click', (event) => {
        const on = (selector) => event.target.closest?.(selector);
        let button;
        if ((button = on('[data-take]'))) openTake(JSON.parse(button.dataset.take));
        else if ((button = on('[data-method]'))) openMethod(JSON.parse(button.dataset.method));
        else if (on('#mo-more')) addField().querySelector('input').focus();
        else if ((button = on('[data-drop]'))) { if ($('mo-fields').children.length > 1) button.closest('fieldset').remove(); }
        else if (on('[data-shut]') || event.target.matches?.('.mo-dialog')) event.target.closest('dialog').close();
        else if ((button = on('[data-copy]'))) navigator.clipboard?.writeText(button.dataset.copy).then(() => wdToast(button.dataset.copied), () => { /* it can still be read */ });
    });
    // orders.js says it when a form was done
    addEventListener('wd-counts', () => { if (take?.open) take.close(); });
    // before orders.js reads the form
    document.addEventListener('submit', (event) => { for (const field of event.target.querySelectorAll('[name=amount]')) field.value = digits(field.value); }, true);

    for (const id of ['mo-filter', 'mo-rates']) $(id)?.addEventListener('change', (event) => { if (event.target.matches('select, [type=checkbox]')) event.currentTarget.requestSubmit(); });
    $('mo-filter')?.addEventListener('submit', (event) => { for (const field of event.target.elements) if (!field.value) field.disabled = true; });
    addEventListener('pageshow', () => { for (const field of $('mo-filter')?.elements ?? []) field.disabled = false; });
})();
