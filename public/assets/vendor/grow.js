// The Grow pages (RD-5): windows that open filled in, switches, pictures, ready answers. Forms are sent by money.js.
(() => {
    'use strict';
    const { send, read } = window.wmForms;
    const { text } = JSON.parse(document.getElementById('wd-config').textContent);
    const on = (event, selector) => event.target.closest?.(selector);

    // ------------------------------------------------------------ the windows

    /** Shows what belongs to the chosen kind and the ticked boxes. */
    const sync = (form) => {
        const kind = form.querySelector('.wg-seg :checked')?.value;
        for (const part of form.querySelectorAll('[data-for]')) part.hidden = !part.dataset.for.split(' ').includes(kind);
        for (const box of form.querySelectorAll('[data-shows]')) document.getElementById(box.dataset.shows).hidden = !box.checked;
    };

    const plus = (day, days) => new Date(Date.parse(`${day}T00:00:00Z`) + days * 864e5).toISOString().slice(0, 10);
    const first = (form) => form.elements.start_date ?? form.elements.from;
    const last = (form) => form.elements.end_date ?? form.elements.expire_date ?? form.elements.until;

    const fill = (button) => {
        const dialog = document.getElementById(button.dataset.open);
        const form = dialog.querySelector('form');
        const title = dialog.querySelector('h2');
        form.dataset.first ??= form.getAttribute('action');
        title.dataset.first ??= title.textContent;
        form.reset();
        form.action = button.dataset.action ?? form.dataset.first;
        title.textContent = button.dataset.title ?? title.dataset.first;
        if (form.elements._method) form.elements._method.value = button.dataset.method ?? 'POST';
        form.querySelector('[role=alert]').hidden = true;

        const values = JSON.parse(button.dataset.fill);
        for (const [name, value] of Object.entries(values)) {
            const field = form.elements[name];
            if (!field) continue;
            if (field.type === 'checkbox') field.checked = Boolean(value);
            else field.value = value;
        }
        if (values.days) last(form).value = plus(first(form).value, values.days - 1);
        if (values.start_time) form.elements.hours.checked = true;
        for (const more of form.querySelectorAll('details')) more.open = [...more.querySelectorAll('input')].some((field) => field.value !== '');

        const pictures = JSON.parse(button.dataset.pictures ?? '{}');
        for (const box of form.querySelectorAll('[data-picture]')) show(box, pictures[box.dataset.picture]);
        if ('code' in button.dataset) make(form.querySelector('[data-make]'));
        if ('reply' in button.dataset) answer(form, button.dataset);
        sync(form);
        preview(form, 0);
    };

    // Before money.js opens the window.
    document.addEventListener('click', (event) => {
        const button = on(event, '[data-open][data-fill]');
        if (button) fill(button);
    }, true);

    document.addEventListener('click', (event) => {
        let button;
        if ((button = on(event, '[data-set]'))) {
            const field = button.closest('form').elements[button.dataset.set];
            field.value = button.dataset.value;
            preview(button.closest('form'), 0);
        } else if ((button = on(event, '[data-length]'))) {
            const form = button.closest('form');
            last(form).value = plus(first(form).value, Number(button.dataset.length) - 1);
            preview(form, 0);
        } else if ((button = on(event, '[data-make]'))) {
            make(button);
        } else if ((button = on(event, '[data-copy]'))) {
            copy(button);
        }
    });

    document.addEventListener('input', (event) => {
        const form = on(event, '.wg-dialog form');
        if (!form) return;
        sync(form);
        // The last day follows the first when it would come before it.
        if (event.target === first(form) && event.target.value && last(form).value < event.target.value) last(form).value = event.target.value;
        preview(form, 300);
    });

    // --------------------------------------------- what customers will see

    let timer;
    let round = 0;
    const preview = (form, wait) => {
        if (!form.dataset.preview) return;
        clearTimeout(timer);
        const mine = ++round;
        timer = setTimeout(async () => {
            const seen = form.querySelector('[data-seen]');
            const answer = await send(form.dataset.preview, { method: 'POST', body: read(form) }).catch(() => ({}));
            if (mine !== round) return;
            seen.hidden = !answer.title;
            for (const part of seen.querySelectorAll('[data-say]')) {
                part.textContent = answer[part.dataset.say] ?? '';
                part.hidden = !part.textContent;
            }
        }, wait);
    };

    // ------------------------------------------------------- codes, switches

    const make = async (button) => {
        const field = button.closest('form').elements.code;
        button.disabled = true;
        try {
            const { code } = await send(button.dataset.make, {});
            field.value = code;
        } catch (error) {
            wdToast(error instanceof TypeError ? text.failed : error.message);
        }
        button.disabled = false;
    };

    const copy = async (button) => {
        try {
            await navigator.clipboard.writeText(button.dataset.copy);
            wdToast(button.dataset.said);
        } catch {
            getSelection().selectAllChildren(button); // the browser said no: ready to copy by hand
        }
    };

    document.addEventListener('change', async (event) => {
        const box = event.target;
        if (box.matches('[data-switch]')) {
            const data = new FormData();
            data.set('status', box.checked ? 1 : 0);
            box.disabled = true;
            try {
                const { message, to } = await send(box.dataset.switch, { method: 'POST', body: data });
                if (to) {
                    sessionStorage.setItem('wm-said', message); // money.js says it on the next page
                    return location.assign(to);
                }
                wdToast(message);
            } catch (error) {
                box.checked = !box.checked;
                wdToast(error instanceof TypeError ? text.failed : error.message);
            }
            box.disabled = false;
        } else if (box.matches('[data-picture] input')) {
            take(box);
        } else if (box.matches('[type=file][data-max]') && box.files[0]?.size > box.dataset.max * 1024) {
            box.value = '';
            wrong(box.form, box.dataset.wrong);
        }
    });

    const wrong = (form, words) => {
        const line = form.querySelector('[role=alert]');
        line.textContent = words;
        line.hidden = !words;
    };

    // -------------------------------------------------------------- pictures

    const show = (box, url) => {
        const image = box.querySelector('img');
        image.hidden = !url;
        if (url) image.src = url;
        else image.removeAttribute('src');
    };

    /** Phone photos are far larger than the app shows, and than the server takes. A clear picture keeps its empty background. */
    const small = async (file, clear) => {
        const picture = await createImageBitmap(file);
        const scale = Math.min(1, 1600 / Math.max(picture.width, picture.height));
        const paper = Object.assign(document.createElement('canvas'), { width: Math.max(1, Math.round(picture.width * scale)), height: Math.max(1, Math.round(picture.height * scale)) });
        const draw = paper.getContext('2d');
        draw.fillStyle = '#fff';
        if (!clear) draw.fillRect(0, 0, paper.width, paper.height);
        draw.drawImage(picture, 0, 0, paper.width, paper.height);
        const blob = await new Promise((done) => { paper.toBlob(done, clear ? 'image/png' : 'image/jpeg', 0.86); });
        return new File([blob], clear ? 'picture.png' : 'picture.jpg', { type: blob.type });
    };

    const take = async (input) => {
        if (!input.files[0]) return;
        const button = input.form.querySelector('.wp-go');
        button.disabled = true;
        wrong(input.form, '');
        try {
            const files = new DataTransfer();
            files.items.add(await small(input.files[0], 'clear' in input.closest('[data-picture]').dataset && input.files[0].type !== 'image/jpeg'));
            input.files = files.files;
            show(input.closest('[data-picture]'), URL.createObjectURL(files.files[0]));
        } catch {
            input.value = '';
            wrong(input.form, input.closest('[data-picture]').dataset.wrong);
        }
        button.disabled = false;
    };

    // The ad form is read by the server as the old one was: a main title, and both days in one field.
    document.querySelector('form[data-ad]')?.addEventListener('formdata', ({ formData }) => {
        const own = (name) => formData.get(`${name}[1]`).trim() || formData.get(`${name}[2]`).trim();
        const day = (name) => formData.get(name).split('-').slice(1).concat(formData.get(name).slice(0, 4)).join('/');
        formData.set('title[0]', own('title'));
        formData.set('description[0]', own('description'));
        formData.set('dates', `${day('from')} - ${day('until')}`);
        for (const name of ['cover_image', 'profile_image', 'video_attachment']) {
            if (!formData.get(name)?.size) formData.delete(name);
        }
    });

    // ---------------------------------------------------------- ready answers

    const answer = (form, { who, stars, comment, replies }) => {
        const quote = form.querySelector('blockquote');
        quote.querySelector('b').textContent = who;
        quote.querySelector('span').textContent = stars;
        quote.querySelector('p').textContent = comment;
        form.querySelector('[data-ready]').replaceChildren(...JSON.parse(replies).map((words) => {
            const choice = Object.assign(document.createElement('button'), { type: 'button', textContent: words, dir: 'auto' });
            choice.addEventListener('click', () => {
                form.elements.reply.value = words;
                form.elements.reply.focus();
            });
            return choice;
        }));
    };

    document.querySelector('[data-press]')?.click();
})();
