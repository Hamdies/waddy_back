// The live board (RD-1). shell.js asks for the orders and makes the sound; this shows them and sends what is pressed.
(() => {
    'use strict';
    const $ = (id) => document.getElementById(id);
    const { csrf, text: shellText } = JSON.parse($('wd-config').textContent);
    const config = JSON.parse($('wb-config').textContent);
    const { text } = config;
    const [board, side] = [$('wb-board'), $('wb-side')];
    const columns = [...board.children].map((column) => ({ name: column.dataset.column, cards: column.querySelector('.wb-cards'), many: column.querySelector('.wb-many'), none: column.querySelector('.wb-none') }));
    const cards = new Map(); // order number → { node, hash }
    const minutes = new Map(); // order number → the time chosen on this screen
    const calm = matchMedia('(prefers-reduced-motion: reduce)');
    const address = (name, id) => config[name].replace('ID', id);
    const numberOf = (node) => node.closest('[data-id]').dataset.id;
    const remember = { get: (key) => { try { return localStorage.getItem(key); } catch { return null; } }, set: (key, value) => { try { localStorage.setItem(key, value); } catch { /* private window */ } } };

    const post = async (url, body = {}) => {
        const answer = await fetch(url, { method: 'POST', headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': csrf }, body: JSON.stringify(body) });
        if (answer.redirected || answer.status === 419) return location.reload(), new Promise(() => {}); // signed out
        const said = await answer.json().catch(() => ({}));
        if (!answer.ok) throw new Error(said.message || said.errors?.[0]?.message || shellText.failed);
        return said;
    };

    // Clocks: up from when it came, down to when it must be ready.
    let ahead = 0; // the server's clock against this computer's
    const length = (min) => (min < 100 ? text.min.replace(':min', min) : text.hour.replace(':count', Math.round(min / 60)));
    const tick = () => {
        const now = Date.now() / 1000 + ahead;
        for (const clock of document.querySelectorAll('.wb-time:is([data-due], [data-since])')) {
            const { due, since } = clock.dataset;
            const min = due ? Math.ceil((due - now) / 60) : Math.max(0, Math.floor((now - since) / 60));
            const tone = due ? (min < 0 ? 'late' : min < 5 ? 'soon' : '') : 'hurry' in clock.dataset ? (min >= 10 ? 'late' : min >= 5 ? 'soon' : '') : '';
            const words = due ? (min < 0 ? text.late : text.left).replace(':time', length(Math.abs(min))) : min ? length(min) : text.now;
            if (clock.textContent !== words) clock.textContent = words;
            clock.dataset.tone = tone;
            clock.closest('.wb-card')?.classList.toggle('wb-late', tone === 'late');
        }
    };
    setInterval(tick, 5000);

    const choose = (root, id) => {
        const chosen = minutes.get(id);
        if (chosen && root.querySelector(`[data-minutes="${chosen}"]`)) for (const choice of root.querySelectorAll('[data-minutes]')) choice.setAttribute('aria-pressed', choice.dataset.minutes === chosen);
    };
    const chosenIn = (root) => Number(root.querySelector('[data-minutes][aria-pressed=true]')?.dataset.minutes) || null;

    const make = (html) => {
        const holder = document.createElement('template');
        holder.innerHTML = html.trim();
        return holder.content.firstElementChild;
    };

    const show = ({ now, cards: list, forgotten }) => {
        ahead = now - Date.now() / 1000;
        const focused = document.activeElement?.closest?.('.wb-card')?.dataset.id;
        const before = new Map([...cards].map(([id, { node }]) => [id, node.getBoundingClientRect()]));
        const here = new Set(list.map((card) => String(card.id)));
        for (const [id, { node }] of cards) {
            if (here.has(id)) continue;
            node.remove();
            cards.delete(id);
            minutes.delete(id);
        }
        for (const column of columns) {
            // The most urgent first: least time left, or longest waiting.
            const mine = list.filter((card) => card.column === column.name);
            if (column.name !== 'new') mine.sort((a, b) => (a.due ?? Infinity) - (b.due ?? Infinity));
            mine.forEach((card, place) => {
                const id = String(card.id);
                const old = cards.get(id);
                let node = old?.node;
                if (old?.hash !== card.hash) {
                    node = make(card.html);
                    choose(node, id);
                    old?.node.remove();
                    cards.set(id, { node, hash: card.hash });
                    if (old && side.open && side.dataset.id === id && !side.querySelector('form:focus-within, .wb-ask:not([hidden], #wb-done)')) open(id);
                }
                if (column.cards.children[place] !== node) column.cards.insertBefore(node, column.cards.children[place] ?? null);
            });
            column.many.textContent = mine.length;
            column.none.hidden = mine.length > 0;
        }
        tick();
        if (!calm.matches && board.ariaBusy === 'false') {
            for (const [id, { node }] of cards) {
                const [from, to] = [before.get(id), node.getBoundingClientRect()];
                const [x, y] = from ? [from.x - to.x, from.y - to.y] : [0, -14];
                if (Math.abs(x) + Math.abs(y) > 2) node.animate([{ transform: `translate(${x}px, ${y}px)`, opacity: from ? 1 : 0 }, { transform: 'none', opacity: 1 }], { duration: 280, easing: 'cubic-bezier(.2, .8, .2, 1)' });
            }
        }
        board.ariaBusy = 'false';
        if (focused && !side.open) cards.get(focused)?.node.focus({ preventScroll: true });
        $('wb-hush').hidden = !board.querySelector('[data-unseen]');
        $('wb-forgotten').hidden = !forgotten;
        $('wb-forgotten').textContent = text.forgotten.replace(':count', forgotten);
    };
    window.addEventListener('wd-orders', ({ detail }) => show(detail));
    window.addEventListener('wd-live', ({ detail }) => {
        $('wb-live').dataset.tone = detail ? 'on' : '';
        $('wb-live').lastElementChild.textContent = detail ? text.live : text.checking;
    });

    // Paper. The browser shows its print window, unless it was started to print without asking.
    const print = (id) => { $('wb-paper').src = `${address('receipt', id)}?print=1&t=${Date.now()}`; };
    const auto = $('wb-auto');
    auto.checked = remember.get('wd-auto-print') === '1';
    auto.addEventListener('change', () => remember.set('wd-auto-print', auto.checked ? '1' : '0'));

    const open = async (id, then) => {
        side.dataset.id = id;
        try {
            const answer = await fetch(address('show', id));
            if (answer.redirected) return location.reload();
            if (!answer.ok) throw new Error();
            const html = await answer.text();
            if (side.dataset.id !== id) return; // another one was opened meanwhile
            side.innerHTML = html;
            choose(side, id);
            if (!side.open) side.showModal();
            then?.();
            if (cards.get(id)?.node.hasAttribute('data-unseen')) wdCheckOrders();
        } catch {
            wdToast(shellText.failed);
        }
    };
    side.addEventListener('close', () => {
        const { id } = side.dataset;
        side.dataset.id = '';
        side.innerHTML = '';
        if (/^#\d+$/.test(location.hash)) history.replaceState(null, '', location.pathname);
        cards.get(id)?.node.focus({ preventScroll: true });
    });

    // One press, one request: the button waits for the answer, then the board is asked for again.
    const send = async (button, url, body, after) => {
        if (button.disabled) return;
        button.disabled = true;
        try {
            const { message } = await post(url, body);
            if (message) wdToast(message);
            after?.();
        } catch (error) {
            wdToast(error.message);
        }
        button.disabled = false;
        wdCheckOrders();
    };
    const step = (button, id, name, more = {}) => send(button, address('step', id), { step: name, minutes: name === 'accept' ? chosenIn(button.closest('.wb-card, .wb-panel')) : null, ...more }, () => {
        if (side.dataset.id === id) side.close();
        if (name === 'accept' && auto.checked) print(id);
    });

    document.addEventListener('click', (event) => {
        const on = (selector) => event.target.closest(selector);
        if (event.target === side || on('[data-close]')) return side.close();
        const button = on('button');
        if (!button || !button.closest('.wb-card, .wb-panel')) return;
        const id = numberOf(button);
        const { dataset } = button;
        if ('open' in dataset) open(id);
        else if (dataset.minutes) { minutes.set(id, dataset.minutes); for (const root of [side, cards.get(id)?.node]) if (root) choose(root, id); }
        else if ('print' in dataset) print(id);
        else if (dataset.show) { const form = $(dataset.show); form.hidden = !form.hidden; if (!form.hidden) form.querySelector('input, select, textarea').focus(); }
        // Asks the customer, which cannot be taken back: a second press is the yes.
        else if (dataset.item && !('asked' in dataset)) { dataset.asked = ''; button.textContent = dataset.sure; }
        else if (dataset.item) send(button, dataset.item, {}, () => open(id));
        // Money or a code is asked for in the panel.
        else if ('ask' in dataset) open(id, () => side.querySelector('#wb-otp')?.focus());
        else if (dataset.step) step(button, id, dataset.step);
    });
    side.addEventListener('submit', (event) => {
        event.preventDefault();
        const form = event.target;
        const id = numberOf(form);
        const values = Object.fromEntries(new FormData(form));
        const button = event.submitter ?? side.querySelector(`[form="${form.id}"]`) ?? form.querySelector('button');
        if (form.dataset.step) step(button, id, form.dataset.step, values);
        else if (form.dataset.send) send(button, form.dataset.send, values, () => { form.reset(); form.hidden = true; wdToast(text.sent); });
        else send(button, config.amount, { ...values, order_id: id }, () => open(id));
    });
    $('wb-hush').addEventListener('click', ({ currentTarget }) => send(currentTarget, config.seen, { ids: [...board.querySelectorAll('[data-unseen]')].map((card) => Number(card.dataset.id)) }));

    // Keys: arrows go from card to card, Enter is the card's button, P prints. By place on the keyboard, so an Arabic keyboard works too.
    document.addEventListener('keydown', (event) => {
        if (event.ctrlKey || event.metaKey || event.altKey || event.isComposing || event.target.matches('input, textarea, select')) return;
        const id = side.open ? side.dataset.id : document.activeElement?.closest?.('.wb-card')?.dataset.id;
        if (event.code === 'KeyP' && id) return event.preventDefault(), print(id);
        if (side.open || document.querySelector('dialog[open]')) return;
        const card = document.activeElement?.closest?.('.wb-card');
        if (event.key === 'Enter' && card && document.activeElement === card) return event.repeat || card.querySelector('.wb-go')?.click();
        if (event.key === ' ' && card && document.activeElement === card) return event.preventDefault(), open(id);
        if (!event.key.startsWith('Arrow') || document.activeElement?.closest('.wd-nav, .wd-top')) return;
        const grid = columns.map((column) => [...column.cards.children]).filter((list) => list.length && list[0].offsetParent);
        if (!grid.length) return;
        event.preventDefault();
        const x = grid.findIndex((list) => list.includes(card));
        if (x < 0) return grid[0][0].focus();
        const y = grid[x].indexOf(card);
        const forward = document.dir === 'rtl' ? 'ArrowLeft' : 'ArrowRight';
        const next = event.key === 'ArrowDown' ? grid[x][y + 1] : event.key === 'ArrowUp' ? grid[x][y - 1]
            : ((list) => list?.[Math.min(y, list.length - 1)])(grid[x + (event.key === forward ? 1 : -1)]);
        next?.focus();
        next?.scrollIntoView({ block: 'nearest' });
    });

    // Kitchen view. It is in the address, so the screen on the wall can keep it as its bookmark.
    let awake;
    const kitchen = async () => {
        const on = location.hash === '#kitchen';
        document.body.classList.toggle('wb-kitchen', on);
        const button = $('wb-kitchen');
        button.setAttribute('aria-pressed', on);
        button.lastElementChild.textContent = on ? button.dataset.on : button.dataset.off;
        try {
            if (on && document.visibilityState === 'visible') awake = await navigator.wakeLock?.request('screen');
            else if (!on) await awake?.release();
        } catch { /* the screen may sleep: not allowed here */ }
    };
    $('wb-kitchen').addEventListener('click', () => {
        history.replaceState(null, '', location.pathname + (location.hash === '#kitchen' ? '' : '#kitchen'));
        kitchen();
        scrollTo(0, 0);
    });
    window.addEventListener('hashchange', () => {
        kitchen();
        fromLink();
    });
    document.addEventListener('visibilitychange', () => { if (document.visibilityState === 'visible') kitchen(); });
    // An order opened from Home or from the search: its number is in the address.
    const fromLink = () => { if (/^#\d+$/.test(location.hash)) open(location.hash.slice(1)); };
    kitchen();
    wdCheckOrders();
    fromLink();
})();
