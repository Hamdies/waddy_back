// The full product form (RD-7): photos, words, sizes with their prices, questions to the customer. Numbers are read by money.js, the main photo is made smaller by grow.js.
(() => {
    'use strict';
    const form = document.getElementById('pf');
    const start = JSON.parse(document.getElementById('pf-start').textContent);
    const { csrf, text } = JSON.parse(document.getElementById('wd-config').textContent);
    const { read } = window.wmForms;
    const at = (part, within = form) => within.querySelector(`[data-${part}]`);
    const all = (part, within = form) => [...within.querySelectorAll(`[data-${part}]`)];
    const from = (id) => document.getElementById(id).content.firstElementChild.cloneNode(true);
    const plain = (value) => String(value ?? '').replace(/[٠-٩]/g, (digit) => '٠١٢٣٤٥٦٧٨٩'.indexOf(digit)).replace(/٫/g, '.').replace(/[٬,\s]/g, '');
    const shown = (number) => (number === null || number === undefined ? '' : String(Number(number)));
    let changed = false;

    // ---------------------------------------------------------------- words
    const wordsOf = (box) => [...box.querySelectorAll('.pf-word')].map((one) => one.dataset.word);
    const addWord = (box, typed) => {
        const field = box.querySelector('input:not([type=hidden])');
        for (const word of typed.split(/[,،\n]/).map((one) => one.replace(/\|/g, ' ').trim()).filter(Boolean)) {
            if (wordsOf(box).some((one) => one.toLowerCase() === word.toLowerCase())) continue;
            const chip = from('pf-word');
            chip.dataset.word = word;
            chip.prepend(word);
            const list = box.closest('[data-words]')?.dataset.words;
            if (list) chip.append(Object.assign(document.createElement('input'), { type: 'hidden', name: `${list}[]`, value: word }));
            field.before(chip);
        }
        field.value = '';
    };
    for (const chip of form.querySelectorAll('.pf-word')) chip.dataset.word = chip.querySelector('input').value;
    const settle = (field) => {
        const box = field.closest('.pf-words');
        if (!box || !field.value.trim()) return;
        addWord(box, field.value);
        after(box);
    };
    const after = (box) => { changed = true; if (box.closest('[data-choice]')) variants(); };

    // ---------------------------------------------------- sizes and colours
    const choices = at('choices');
    const kept = new Map(start.variants.map((one) => [one.type, { price: shown(one.price), stock: shown(one.stock) }]));
    const key = (words) => words.map((word) => word.replace(/\s+/g, '')).join('-');
    const chosen = () => all('choice', choices).map((box) => ({ id: Number(at('kind', box).value), options: wordsOf(box) }));
    const remember = () => { for (const row of form.querySelectorAll('tr[data-type]')) kept.set(row.dataset.type, { price: at('price', row).value, stock: at('stock', row)?.value ?? '' }); };
    const variants = () => {
        remember();
        const table = at('variants');
        const sets = chosen().map((one) => one.options).filter((options) => options.length);
        const rows = sets.length ? sets.reduce((made, options) => made.flatMap((one) => options.map((option) => [...one, option])), [[]]) : [];
        table.hidden = !rows.length;
        table.replaceChildren();
        if (rows.length) {
            table.append(from('pf-variants'));
            const price = form.elements.price?.value ?? '';
            table.querySelector('tbody').append(...rows.slice(0, start.variantsMost).map((words) => {
                const row = from('pf-variant');
                row.dataset.type = key(words);
                row.cells[0].textContent = words.join(' · ');
                const had = kept.get(row.dataset.type);
                at('price', row).value = had?.price ?? price;
                if (at('stock', row)) at('stock', row).value = had?.stock ?? '';
                return row;
            }));
        }
        const used = choices.children.length > 0;
        for (const field of all('single')) field.hidden = used;
        if (at('with-choices')) at('with-choices').hidden = !used;
        at('add-choice').hidden = choices.children.length >= Math.min(4, start.attributes.length);
        pays();
    };
    const addChoice = (one) => {
        const box = from('pf-choice');
        const used = chosen().map((other) => other.id);
        at('kind', box).value = one?.id ?? start.attributes.find((attribute) => !used.includes(attribute.id)).id;
        choices.append(box);
        for (const word of one?.options ?? []) addWord(box.querySelector('.pf-words'), word);
        return box;
    };

    // ------------------------------------------------ questions to customers
    const options = at('options');
    const addValue = (box, value) => {
        const row = from('pf-value');
        at('label', row).value = value?.label ?? '';
        at('price', row).value = Number(value?.optionPrice) ? shown(value.optionPrice) : '';
        at('values', box).append(row);
        lines(box);
        return row;
    };
    const lines = (box) => {
        for (const field of all('counts', box)) field.hidden = at('type', box).value !== 'multi';
        const rows = [...at('values', box).children];
        for (const row of rows) at('less', row).hidden = rows.length === 1;
    };
    const addOption = (one) => {
        const box = from('pf-option');
        at('title', box).value = one?.name ?? '';
        at('type', box).value = one?.type === 'multi' ? 'multi' : 'single';
        at('min', box).value = Number(one?.min) ? one.min : '';
        at('max', box).value = Number(one?.max) ? one.max : '';
        at('required', box).checked = one ? one.required === 'on' : true;
        options.append(box);
        (one?.values ?? [null, null]).forEach((value) => addValue(box, value));
        return box;
    };

    // ---------------------------------------------------------------- photos
    const small = async (file) => {
        const picture = await createImageBitmap(file);
        const scale = Math.min(1, 1600 / Math.max(picture.width, picture.height));
        const paper = Object.assign(document.createElement('canvas'), { width: Math.max(1, Math.round(picture.width * scale)), height: Math.max(1, Math.round(picture.height * scale)) });
        const draw = paper.getContext('2d');
        draw.fillStyle = '#fff';
        draw.fillRect(0, 0, paper.width, paper.height);
        draw.drawImage(picture, 0, 0, paper.width, paper.height);
        return new Promise((done) => { paper.toBlob(done, 'image/jpeg', 0.86); });
    };
    const pictures = at('pictures');
    const files = new Map();
    const removed = [];
    const room = () => { pictures.lastElementChild.hidden = pictures.children.length > start.pictures; };
    const takePictures = async (input) => {
        const picked = [...input.files];
        input.value = '';
        wrong('item_images', '');
        for (const file of picked) {
            if (pictures.children.length > start.pictures) break;
            try {
                const photo = await small(file);
                const image = Object.assign(new Image(), { alt: '', src: URL.createObjectURL(photo) });
                const drop = from('pf-word').querySelector('button');
                drop.className = 'wp-x';
                drop.dataset.drop = '';
                const place = document.createElement('span');
                place.className = 'pf-shot';
                place.append(image, drop);
                files.set(place, photo);
                pictures.lastElementChild.before(place);
            } catch { wrong('item_images', start.photoWrong); }
        }
        room();
    };

    // --------------------------------------------- what the customer pays
    const pays = () => {
        const line = at('pay');
        if (!line) return;
        const price = Number(plain(form.elements.price.value));
        const off = Number(plain(form.elements.discount.value));
        const now = form.elements.discount_type.value === 'amount' ? price - off : price * (1 - off / 100);
        line.hidden = !(price > 0 && off > 0 && now > 0) || (choices?.children.length ?? 0) > 0;
        line.querySelector('b').textContent = now.toLocaleString('en', { maximumFractionDigits: 2 });
    };

    // --------------------------------------------------------------- events
    // A corrected field no longer says what was wrong with it.
    const quiet = (field) => {
        const said = field.closest('.wm-field, section')?.querySelector('.wp-wrong:not([hidden])');
        if (said) said.hidden = true;
    };
    form.addEventListener('input', (event) => {
        changed = true;
        const field = event.target;
        if (['price', 'discount', 'discount_type'].includes(field.name)) pays();
        if (field.matches('.pf-words input') && /[,،]/.test(field.value)) settle(field);
        quiet(field);
    });
    form.addEventListener('change', (event) => {
        const field = event.target;
        changed = true;
        quiet(field);
        if (field.matches('.pf-words input')) settle(field);
        else if (field.matches('select[data-type]')) lines(field.closest('[data-option]'));
        else if (field.matches('[data-more-pictures]')) takePictures(field);
    });
    form.addEventListener('keydown', (event) => {
        const field = event.target;
        if (event.key === 'Enter' && field.matches('input') && !event.isComposing) {
            event.preventDefault(); // Enter ends a word or a scan; it does not send half a form
            settle(field);
        } else if (event.key === 'Backspace' && field.matches('.pf-words input') && !field.value) {
            const last = field.previousElementSibling;
            if (last) { last.remove(); after(field.closest('.pf-words')); }
        }
    });
    form.addEventListener('click', (event) => {
        const on = (selector) => event.target.closest(selector);
        let button;
        if ((button = on('.pf-word button'))) {
            event.preventDefault();
            const box = button.closest('.pf-words');
            button.closest('.pf-word').remove();
            after(box);
            box.querySelector('input:not([type=hidden])').focus();
        } else if ((button = on('[data-add-choice]'))) {
            addChoice().querySelector('[data-value]').focus();
            variants();
        } else if ((button = on('[data-add-option]'))) at('title', addOption()).focus();
        else if ((button = on('[data-add-value]'))) at('label', addValue(button.closest('[data-option]'))).focus();
        else if ((button = on('[data-less]'))) {
            const box = button.closest('[data-option]');
            button.closest('.pf-value').remove();
            lines(box);
        } else if ((button = on('[data-remove]'))) {
            remember();
            button.closest('.pf-box').remove();
            if (choices) variants();
        } else if ((button = on('[data-drop]'))) {
            const shot = button.closest('.pf-shot');
            if (shot.dataset.name) removed.push(shot.dataset.name);
            files.delete(shot);
            shot.remove();
            room();
        } else return;
        changed = true;
    });

    // --------------------------------------------------------------- saving
    const wrong = (name, words) => {
        const line = form.querySelector(`.wp-wrong[data-wrong="${name}"]`) || form.querySelector('.wp-wrong[data-wrong=refused]');
        line.textContent = words;
        line.hidden = !words;
        return line;
    };
    const questions = () => all('option', options).map((box) => ({
        name: at('title', box).value, type: at('type', box).value, required: at('required', box).checked,
        min: plain(at('min', box).value) || null, max: plain(at('max', box).value) || null,
        values: [...at('values', box).children].map((row) => ({ label: at('label', row).value, price: plain(at('price', row).value) || 0 })),
    }));
    const prices = () => [...at('variants').querySelectorAll('tr[data-type]')].map((row) => ({ type: row.dataset.type, price: plain(at('price', row).value), stock: plain(at('stock', row)?.value) || 0 }));

    // On the upload page the same boxes write the cells of the file.
    const cells = () => {
        const written = choices ? {
            Variations: prices().map(({ type, price, stock }) => ({ type, price: Number(price), stock: Number(stock) })),
            ChoiceOptions: chosen().map((one) => ({ name: `choice_${one.id}`, title: start.attributes.find(({ id }) => id === one.id).name, options: one.options })),
            Attributes: chosen().map((one) => String(one.id)),
        } : { Variations: questions().map((one) => ({ name: one.name, type: one.type, min: one.type === 'multi' ? Number(one.min) || (one.required ? 1 : 0) : 0, max: one.type === 'multi' ? Number(one.max) || one.values.length : 0, required: one.required ? 'on' : 'off', values: one.values.map(({ label, price }) => ({ label, optionPrice: String(price) })) })) };
        const empty = choices ? !written.Variations.length || prices().some(({ price }) => !(Number(price) > 0)) : !written.Variations.length || questions().some((one) => !one.name.trim() || one.values.some(({ label }) => !label.trim()));
        for (const place of all('cell')) {
            place.hidden = empty;
            place.querySelector('textarea').value = JSON.stringify(written[place.dataset.cell]);
        }
        wrong('refused', empty ? start.cellsEmpty : '');
        changed = false;
    };
    if ('cells' in form.dataset) form.addEventListener('click', async (event) => {
        const button = event.target.closest('[data-copy-cell]');
        if (!button) return;
        const place = button.closest('[data-cell]').querySelector('textarea');
        place.select();
        try { await navigator.clipboard.writeText(place.value); wdToast(button.dataset.said); } catch { /* it is selected, ready to copy by hand */ }
    });

    form.addEventListener('submit', async (event) => {
        event.preventDefault();
        if ('cells' in form.dataset) {
            for (const field of form.querySelectorAll('.pf-words input:not([type=hidden])')) settle(field);
            return cells();
        }
        const button = form.querySelector('.pf-save .wp-go');
        if (button.disabled) return;
        for (const field of form.querySelectorAll('.pf-words input:not([type=hidden])')) settle(field);
        for (const line of form.querySelectorAll('.wp-wrong')) line.hidden = true;
        const data = read(form);
        if (!data.get('image')?.size) data.delete('image');
        for (const name of removed) data.append('removed[]', name);
        for (const photo of files.values()) data.append('item_images[]', photo, 'photo.jpg');
        if (choices) {
            data.set('choices', JSON.stringify(chosen()));
            data.set('variants', JSON.stringify(prices()));
        } else data.set('options', JSON.stringify(questions()));
        button.disabled = true;
        try {
            const answer = await fetch(form.action, { method: 'POST', body: data, headers: { Accept: 'application/json', 'X-CSRF-TOKEN': csrf } });
            const body = await answer.json().catch(() => ({}));
            if (body.to) {
                changed = false;
                sessionStorage.setItem('wm-said', body.message);
                location.href = body.to;
                return;
            }
            const lines = (body.errors ?? [{ code: 'refused', message: text.failed }]).map(({ code, message }) => wrong(code, message));
            lines[0].closest('.wm-field, .ws-card, footer').scrollIntoView({ block: 'center', behavior: 'smooth' });
            lines[0].closest('.wm-field')?.querySelector('input, select, textarea')?.focus({ preventScroll: true });
        } catch { wrong('refused', text.failed); }
        button.disabled = false;
    });
    addEventListener('beforeunload', (event) => { if (changed) event.preventDefault(); });

    // ---------------------------------------------------------------- start
    if (choices) {
        start.choices.forEach(addChoice);
        variants();
    } else if (options) start.options.forEach(addOption);
    if (pictures) room();
    pays();
    changed = false;
})();
