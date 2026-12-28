// Messages (RD-7), also in the admin's Support: sends in place, and asks for answers of Waddy support while the page is seen.
(() => {
    'use strict';
    const list = document.getElementById('ch-messages');
    const box = document.querySelector('.ch-scroll');
    const form = document.querySelector('.ch-write');
    const { csrf, text } = JSON.parse(document.getElementById('wd-config').textContent);
    const down = () => { box.scrollTop = box.scrollHeight; };
    down();
    // Photos get their height late; the page stays at the last message until someone scrolls.
    let still = true;
    for (const by of ['wheel', 'touchmove', 'keydown', 'pointerdown']) box.addEventListener(by, () => { still = false; }, { passive: true });
    list.addEventListener('load', () => { if (still) down(); }, true);
    if (!form) return;

    const { reply } = form.elements;
    const wrong = form.querySelector('[role=alert]');
    const shelf = form.querySelector('.ch-picked');
    const button = form.querySelector('.wp-go');
    const last = () => Number(list.lastElementChild?.dataset.id ?? 0);
    const say = (words) => { wrong.textContent = words; wrong.hidden = !words; };
    let photos = [];

    const add = (html) => {
        const low = box.scrollHeight - box.scrollTop - box.clientHeight < 80;
        const holder = document.createElement('template');
        holder.innerHTML = html;
        // An answer that was asked for twice is shown once.
        const fresh = [...holder.content.children].filter((one) => Number(one.dataset.id) > last());
        for (const one of fresh) one.classList.add('ch-new');
        list.append(...fresh);
        box.querySelector('.ch-none').hidden = list.children.length > 0;
        for (const image of list.querySelectorAll('.ch-new img')) image.addEventListener('load', () => { if (low) down(); }, { once: true });
        return low && fresh.length;
    };
    const ask = async (url, options = {}) => {
        const answer = await fetch(url, { ...options, headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest', 'X-CSRF-TOKEN': csrf } });
        const body = await answer.json().catch(() => ({}));
        if (!answer.ok || answer.redirected) throw new Error(answer.status === 422 ? Object.values(body.errors ?? {}).flat().map((one) => one.message ?? one)[0] ?? text.failed : text.failed);
        return body;
    };

    const show = () => {
        shelf.hidden = !photos.length;
        shelf.replaceChildren(...photos.map((photo) => {
            const drop = Object.assign(document.createElement('button'), { type: 'button', title: photo.name });
            drop.append(Object.assign(new Image(), { alt: photo.name, src: URL.createObjectURL(photo) }));
            drop.addEventListener('click', () => { photos = photos.filter((one) => one !== photo); show(); });
            return drop;
        }));
    };
    form.querySelector('input[type=file]').addEventListener('change', ({ target }) => {
        photos = [...photos, ...target.files];
        target.value = '';
        say(photos.length > Number(form.dataset.most) ? form.dataset.many : '');
        photos = photos.slice(0, Number(form.dataset.most));
        show();
    });
    reply.addEventListener('keydown', (event) => {
        // Enter sends where there is a real keyboard; on a phone it is a new line.
        if (event.key === 'Enter' && !event.shiftKey && !event.isComposing && matchMedia('(pointer: fine)').matches) {
            event.preventDefault();
            form.requestSubmit();
        }
    });
    form.addEventListener('submit', async (event) => {
        event.preventDefault();
        if (button.disabled || (!reply.value.trim() && !photos.length)) return reply.focus();
        button.disabled = true;
        say('');
        const data = new FormData(form); // which chat it is, in the admin
        data.set('reply', reply.value);
        data.set('after', last());
        for (const photo of photos) data.append('images[]', photo);
        try {
            const sent = await ask(form.action, { method: 'POST', body: data });
            if (sent.url) { reply.value = ''; return location.assign(sent.url); } // the first message made the chat
            add(sent.html);
            dispatchEvent(new Event('ch-sent'));
            photos = [];
            show();
            form.reset();
            down();
        } catch (error) {
            say(error instanceof TypeError ? text.failed : error.message);
        }
        button.disabled = false;
        reply.focus();
    });
    addEventListener('beforeunload', (event) => { if (reply.value.trim()) event.preventDefault(); });

    if (!list.dataset.news) return;
    const look = async () => {
        if (!document.hidden && !button.disabled) {
            try {
                if (add((await ask(`${list.dataset.news}?after=${last()}`)).html)) down();
            } catch { /* asked again below */ }
        }
    };
    const again = async () => { await look(); setTimeout(again, 8000); };
    setTimeout(again, 8000);
    addEventListener('wd-message', look); // the live connection was faster
})();
