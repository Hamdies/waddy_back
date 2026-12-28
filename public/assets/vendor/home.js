// Home (RD-2): keeps itself up to date, and does what its buttons say without leaving the page.
(() => {
    'use strict';
    const $ = (id) => document.getElementById(id);
    const { csrf, text } = JSON.parse($('wd-config').textContent);
    const config = JSON.parse($('wh-config').textContent);
    const home = $('wh-home');
    const spare = () => {
        for (const image of home.querySelectorAll('img[data-spare]')) {
            const swap = () => { image.onerror = null; image.src = image.dataset.spare; };
            image.onerror = swap;
            if (image.complete && !image.naturalWidth && image.currentSrc) swap();
        }
    };

    // Cards and bars come up once, when the page opens.
    home.classList.add('wh-first');
    setTimeout(() => home.classList.remove('wh-first'), 1200);
    spare();

    let shown = null; // what the server sent last
    let asked = Date.now();
    let round = 0;
    const refresh = async () => {
        const mine = ++round;
        asked = Date.now();
        try {
            const answer = await fetch(config.home, { headers: { 'X-Requested-With': 'XMLHttpRequest' }, signal: AbortSignal.timeout(15000) });
            if (answer.redirected) return location.reload(); // signed out
            if (!answer.ok) return;
            const html = await answer.text();
            if (mine !== round || html === shown) return;
            const key = home.contains(document.activeElement) ? document.activeElement.closest('[data-key]')?.dataset.key : null;
            shown = html;
            home.innerHTML = html;
            spare();
            if (key) home.querySelector(`[data-key="${CSS.escape(key)}"] .wh-do`)?.focus({ preventScroll: true });
        } catch { /* the next time */ }
    };
    // An order changed, or the store's status: soon. The clocks on the page: every half minute.
    let soon;
    const later = () => { clearTimeout(soon); soon = setTimeout(refresh, 400); };
    window.addEventListener('wd-changed', later);
    setInterval(() => { if (document.visibilityState === 'visible') refresh(); }, 30000);
    document.addEventListener('visibilitychange', () => { if (document.visibilityState === 'visible' && Date.now() - asked > 15000) refresh(); });

    const send = async (button, url, options, done) => {
        if (button.disabled) return;
        button.disabled = true;
        try {
            const answer = await fetch(url, { ...options, headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest', 'X-CSRF-TOKEN': csrf, ...options.headers } });
            if (answer.status === 419 || answer.redirected) return location.reload();
            const said = await answer.json().catch(() => ({}));
            if (!answer.ok) throw new Error(said.message || said.errors?.[0]?.message || text.failed);
            done(said);
            await refresh();
        } catch (error) {
            wdToast(error instanceof TypeError ? text.failed : error.message);
        }
        button.disabled = false;
    };

    const [reply, paper] = [$('wh-reply'), $('wh-paper')];
    home.addEventListener('click', (event) => {
        const button = event.target.closest('button');
        if (!button) return;
        const { dataset } = button;
        if ('all' in dataset) {
            home.classList.add('wh-all'); // stays so when the list is asked for again
            home.querySelector('.wh-needs li:nth-child(7) .wh-do')?.focus();
        } else if (dataset.switch) {
            send(button, config.switch, { method: 'PUT', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify({ ids: [Number(dataset.switch)], status: true }) }, () => wdToast(config.on));
        } else if (dataset.alert) {
            send(button, config.alert, { method: 'PUT', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify({ low_at: Number(dataset.alert) }) }, () => wdToast(config.raised.replace(':alert', dataset.alert)));
        } else if (dataset.skip) {
            send(button, config.skip, { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify({ tip: dataset.skip }) }, ({ message }) => wdToast(message));
        } else if (dataset.review) {
            const review = JSON.parse(dataset.review);
            const form = reply.querySelector('form');
            if (form.dataset.id !== String(review.id)) form.reset();
            form.dataset.id = review.id;
            reply.querySelector('b').textContent = review.customer;
            reply.querySelector('span').textContent = '★'.repeat(review.stars) + '☆'.repeat(5 - review.stars);
            reply.querySelector('p').textContent = [review.item, review.comment].filter(Boolean).join(': ');
            const words = $('wh-words');
            reply.querySelector('[data-ready]').replaceChildren(...(review.replies ?? []).map((ready) => {
                const choice = Object.assign(document.createElement('button'), { type: 'button', textContent: ready, dir: 'auto' });
                choice.addEventListener('click', () => { words.value = ready; words.focus(); });
                return choice;
            }));
            reply.showModal();
            $('wh-words').focus();
        } else if (dataset.paper) {
            const form = paper.querySelector('form');
            form.reset();
            form.elements.type.value = dataset.paper;
            $('wh-paper-title').textContent = dataset.name;
            named();
            paper.showModal();
        }
    });
    const named = () => {
        const words = paper.querySelector('.wh-file span');
        words.textContent = paper.querySelector('[type=file]').files[0]?.name ?? words.dataset.empty;
    };
    paper.querySelector('[type=file]').addEventListener('change', named);
    for (const dialog of [reply, paper]) {
        dialog.addEventListener('click', (event) => { if (event.target === dialog || event.target.closest('[data-close]')) dialog.close(); });
        dialog.addEventListener('submit', (event) => {
            event.preventDefault();
            const form = event.target;
            const url = dialog === reply ? config.reply.replace('ID', form.dataset.id) : form.action;
            send(form.querySelector('.wh-go'), url, { method: 'POST', body: new FormData(form) }, ({ message }) => {
                form.reset();
                dialog.close();
                wdToast(message);
            });
        });
    }
})();
