// Orders in the admin (AD-2): the live board with its map, one order at the side or on its page, and the lists. Home and Support use the side and the buttons. Words and prices come from the server.
(() => {
    'use strict';
    const $ = (id) => document.getElementById(id);
    const shell = JSON.parse($('wd-config').textContent);
    const config = JSON.parse($('ao-config').textContent);
    const { text } = config;
    const [board, side, list] = [$('ao-board'), $('ao-side'), $('ao-list')];
    const calm = matchMedia('(prefers-reduced-motion: reduce)');
    const KEPT = 'ao-said';
    const make = (html) => { const holder = document.createElement('template'); holder.innerHTML = html.trim(); return holder.content.firstElementChild; };

    const ask = async (url, options = {}) => {
        const answer = await fetch(url, { ...options, headers: { 'X-Requested-With': 'XMLHttpRequest', 'X-CSRF-TOKEN': shell.csrf, ...options.headers } });
        if (answer.redirected || answer.status === 419 || answer.status === 401) return location.reload(), new Promise(() => {}); // signed out
        return answer;
    };
    const post = async (url, body) => {
        const files = body instanceof FormData;
        const answer = await ask(url, { method: 'POST', headers: files ? { Accept: 'application/json' } : { Accept: 'application/json', 'Content-Type': 'application/json' }, body: files ? body : JSON.stringify(body) });
        const said = await answer.json().catch(() => ({}));
        if (!answer.ok) throw Object.assign(new Error((answer.status < 500 && (said.errors?.[0]?.message || said.message)) || shell.text.failed), { status: answer.status });
        return said;
    };

    // --------------------------------------------------------- after something was done
    const say = ({ message, undo }) => wdToast(message, undo && { label: text.undo, run: () => post(undo.url, undo.body).then(after, (wrong) => wdToast(wrong.message)) });
    const after = async (said) => {
        window.dispatchEvent(new Event('wd-counts'));
        if (!board && !list) { // the page of one order: everything on it may be different now
            sessionStorage.setItem(KEPT, JSON.stringify(said));
            return location.reload();
        }
        say(said);
        if (side?.open) open(side.dataset.id);
        if (board) load();
        if (list) again();
    };
    const kept = sessionStorage.getItem(KEPT);
    if (kept) { sessionStorage.removeItem(KEPT); addEventListener('load', () => say(JSON.parse(kept))); }

    let shown;
    let busy = false;
    const again = async () => {
        const answer = await ask(location.href);
        if (!answer.ok) return;
        const fresh = new DOMParser().parseFromString(await answer.text(), 'text/html').getElementById('ao-list');
        if (!fresh || fresh.innerHTML === shown) return; // nothing new: what is under the mouse stays
        shown = fresh.innerHTML;
        const key = list.contains(document.activeElement) ? document.activeElement.closest('[data-key]')?.dataset.key : null;
        list.replaceChildren(...fresh.childNodes);
        if (key) list.querySelector(`[data-key="${CSS.escape(key)}"] :is(a, button)`)?.focus({ preventScroll: true });
    };
    // Home and Support ask for it while they are seen.
    if (list) addEventListener('ao-again', () => { if (!busy) again().catch(() => { /* the next time */ }); });

    // ------------------------------------------------------------- one order at the side
    const writing = () => side.querySelector('.wb-ask:not([hidden])');
    const open = async (id, riders) => {
        id = String(id);
        const same = side.dataset.id === id && side.open;
        side.dataset.id = id;
        try {
            const answer = await ask(config.panel.replace('ID', id));
            if (!answer.ok) throw new Error();
            const html = await answer.text();
            if (side.dataset.id !== id) return; // another one was opened meanwhile
            const [top, near] = [side.scrollTop, same && !side.querySelector('#ao-riders')?.hidden];
            side.innerHTML = html;
            if (!side.open) side.showModal();
            side.scrollTop = same ? top : 0;
            const choice = side.querySelector('#ao-riders');
            if (choice && (riders || near)) choice.hidden = false;
            for (const form of side.querySelectorAll('.ao-refund')) sum(form);
        } catch {
            wdToast(shell.text.failed);
        }
    };
    const shut = () => { side.dataset.id = ''; side.close(); };
    side?.addEventListener('click', (event) => { if (event.target === side || event.target.closest('[data-close]')) shut(); });
    side?.addEventListener('cancel', () => { side.dataset.id = ''; });
    side?.addEventListener('close', () => { if (board && location.hash) history.replaceState(null, '', location.pathname + location.search); });

    // The amount on the refund button. The server counts it again and refuses any other.
    const sum = (form) => {
        const what = form.elements.what?.value ?? form.querySelector('[name=what]')?.value;
        const each = [...form.querySelectorAll('[data-line]')];
        const amount = what === 'items' ? each.reduce((all, field) => all + field.dataset.each * field.value, 0) : Number(form.dataset[what]);
        form.dataset.amount = Math.min(amount, Number(form.dataset.all) || amount).toFixed(2);
        form.querySelector('.ao-lines').hidden = what !== 'items';
        for (const words of form.querySelectorAll('[data-pays]')) words.hidden = words.dataset.pays !== (what === 'delivery' ? 'waddy' : 'store');
        const money = form.dataset.money.replace(/1(\.0+)?/, Number(form.dataset.amount).toLocaleString('en', { maximumFractionDigits: 2 }));
        form.querySelector('[data-sum]').textContent = form.dataset.say.replace(':amount', money);
        form.querySelector('[data-sum]').disabled = !(amount > 0);
    };
    for (const form of document.querySelectorAll('.ao-refund')) sum(form);
    document.addEventListener('change', (event) => {
        const form = event.target.closest('.ao-refund');
        if (form) sum(form);
        if (event.target.matches('select[data-other]')) {
            const other = event.target.form.elements.other;
            other.hidden = other.disabled = event.target.value !== '';
            if (!other.hidden) other.focus();
        }
    });

    const latin = (value) => value.replace(/[٠-٩]/g, (digit) => '٠١٢٣٤٥٦٧٨٩'.indexOf(digit));
    const read = (form) => {
        if (form.querySelector('[type=file]')) return new FormData(form);
        const body = Object.fromEntries(new FormData(form));
        for (const field of form.querySelectorAll('[type=tel]')) body[field.name] = latin(field.value);
        if ('other' in body) { body.reason = body.other; delete body.other; }
        if (form.matches('.ao-refund')) {
            body.amount = form.dataset.amount;
            if (body.what === 'items') body.items = [...form.querySelectorAll('[data-line]')].filter((field) => field.value > 0).map((field) => ({ id: field.dataset.line, quantity: Number(field.value) }));
        }
        return body;
    };
    const act = async (from, body, wrong) => {
        if (busy) return;
        const order = from.closest('[data-order]');
        if (order && !(body instanceof FormData)) body.seen = order.dataset.seen;
        busy = true;
        const buttons = (from.matches('form') ? [...from.querySelectorAll('button')] : [from]);
        for (const button of buttons) button.disabled = true;
        try {
            await after(await post(from.dataset.act, body));
        } catch (failed) {
            if (wrong) {
                wrong.textContent = failed.message;
                wrong.hidden = false;
                wrong.scrollIntoView({ block: 'nearest' });
            } else {
                wdToast(failed.message);
                if (side?.open) open(side.dataset.id);
                if (board) load();
            }
        } finally {
            busy = false;
            for (const button of buttons) button.disabled = false;
        }
    };
    document.addEventListener('submit', (event) => {
        const form = event.target.closest('form[data-act]');
        if (!form) return;
        event.preventDefault();
        const wrong = form.querySelector('[role=alert]');
        wrong.hidden = true;
        act(form, read(form), wrong);
    });

    document.addEventListener('click', (event) => {
        const on = (selector) => event.target.closest?.(selector);
        let button;
        if ((button = on('button[data-act]'))) {
            if (!button.dataset.ask || window.confirm(button.dataset.ask)) act(button, JSON.parse(button.dataset.body || '{}'));
        } else if ((button = on('[data-show]'))) {
            const part = $(button.dataset.show);
            const show = part.hidden;
            for (const other of (part.closest('[data-order]') ?? document).querySelectorAll('.wb-ask, .ao-riders')) other.hidden = true;
            part.hidden = !show;
            if (show) {
                part.scrollIntoView({ block: 'nearest', behavior: calm.matches ? 'auto' : 'smooth' });
                part.querySelector('input:not([type=hidden], [type=radio], [hidden]), select, button')?.focus({ preventScroll: true });
            }
        } else if ((button = on('[data-print]'))) {
            $('ao-paper').hidden = false;
            $('ao-paper').src = `${button.dataset.print}&t=${Date.now()}`;
        } else if ((button = on('a[data-open]'))) {
            if (event.metaKey || event.ctrlKey || event.shiftKey || event.button) return;
            event.preventDefault();
            open(button.dataset.open, 'riders' in button.dataset);
        } else if ((button = on('.wb-card [data-open]'))) open(button.closest('[data-id]').dataset.id, button.dataset.open === 'riders');
    });

    if (!board) return;

    // ---------------------------------------------------------------------------- the board
    const columns = [...board.children].map((node) => ({ name: node.dataset.column, cards: node.querySelector('.wb-cards'), many: node.querySelector('.wb-many'), none: node.querySelector('.wb-none'), chip: document.querySelector(`#ao-cols [data-to=${node.dataset.column}]`) }));
    const cards = new Map(); // order number → { node, hash }
    let last = { cards: [], map: { riders: [], stores: [] } };
    let [kind, help, asked] = ['all', false, 0];

    const show = () => {
        const ofKind = last.cards.filter((card) => kind === 'all' || card.kind === kind);
        const needy = ofKind.filter((card) => card.help).length;
        const shown = help ? ofKind.filter((card) => card.help) : ofKind;
        const focused = document.activeElement?.closest?.('.wb-card')?.dataset.id;
        const before = new Map([...cards].map(([id, { node }]) => [id, node.getBoundingClientRect()]));
        const here = new Set(shown.map((card) => String(card.id)));
        for (const [id, { node }] of cards) if (!here.has(id)) { node.remove(); cards.delete(id); }
        for (const column of columns) {
            const mine = shown.filter((card) => card.column === column.name).sort((a, b) => b.urgent - a.urgent);
            mine.forEach((card, place) => {
                const id = String(card.id);
                const old = cards.get(id);
                let node = old?.node;
                if (old?.hash !== card.hash) {
                    node = make(card.html);
                    old?.node.remove();
                    cards.set(id, { node, hash: card.hash });
                }
                if (column.cards.children[place] !== node) column.cards.insertBefore(node, column.cards.children[place] ?? null);
            });
            column.many.textContent = mine.length;
            column.chip.lastElementChild.textContent = mine.length;
            column.none.hidden = mine.length > 0;
            const words = column.none.lastElementChild;
            words.textContent = help ? words.dataset.help : words.dataset.none;
        }
        $('ao-help').lastElementChild.textContent = needy;
        $('ao-help').toggleAttribute('data-some', needy > 0);
        if (!calm.matches && board.ariaBusy === 'false') {
            for (const [id, { node }] of cards) {
                const [from, to] = [before.get(id), node.getBoundingClientRect()];
                if (!to.width || (from && !from.width)) continue;
                const [x, y] = from ? [from.x - to.x, from.y - to.y] : [0, -14];
                if (Math.abs(x) + Math.abs(y) > 2) node.animate([{ transform: `translate(${x}px, ${y}px)`, opacity: from ? 1 : 0 }, { transform: 'none', opacity: 1 }], { duration: 280, easing: 'cubic-bezier(.2, .8, .2, 1)' });
            }
        }
        board.ariaBusy = 'false';
        if (focused && !side.open) cards.get(focused)?.node.focus({ preventScroll: true });
        draw();
    };

    const load = async () => {
        const mine = ++asked;
        try {
            const answer = await ask(config.data, { headers: { Accept: 'application/json' } });
            if (!answer.ok) throw new Error();
            const now = await answer.json();
            if (mine !== asked) return; // an older answer
            const was = last.cards.find((card) => String(card.id) === side.dataset.id)?.hash;
            last = now;
            show();
            if (side.open && !writing() && was !== undefined && was !== now.cards.find((card) => String(card.id) === side.dataset.id)?.hash) open(side.dataset.id);
            if ($('ao-tips').dataset.html !== now.tips) { $('ao-tips').innerHTML = now.tips; $('ao-tips').dataset.html = now.tips; }
            $('ao-later').hidden = !now.later;
            $('ao-later').textContent = now.later ?? '';
            $('ao-live').hidden = true;
        } catch {
            $('ao-live').hidden = false; // what is shown may be old
        }
    };
    setInterval(() => { if (!document.hidden && !busy) load(); }, 8000);
    document.addEventListener('visibilitychange', () => { if (!document.hidden) load(); });

    $('ao-kinds')?.addEventListener('click', ({ target }) => {
        if (!target.dataset.kind) return;
        kind = target.dataset.kind;
        for (const each of $('ao-kinds').children) each.setAttribute('aria-pressed', each === target);
        show();
    });
    const onlyHelp = () => { help = !help; $('ao-help').setAttribute('aria-pressed', help); };
    $('ao-help').addEventListener('click', () => { onlyHelp(); show(); });
    if (location.hash === '#help') onlyHelp(); // Home leads here
    $('ao-cols').addEventListener('click', ({ target }) => {
        const button = target.closest('[data-to]');
        if (!button) return;
        board.dataset.shown = button.dataset.to;
        for (const each of $('ao-cols').children) each.setAttribute('aria-pressed', each === button);
        draw();
    });
    board.addEventListener('keydown', (event) => {
        const card = event.target.matches('.wb-card') && event.target;
        if (!card) return;
        if (event.key === 'Enter' || event.key === ' ') { event.preventDefault(); return open(card.dataset.id); }
        const step = { ArrowDown: 1, ArrowUp: -1 }[event.key];
        const next = step && card.parentNode.children[[...card.parentNode.children].indexOf(card) + step];
        if (next) { event.preventDefault(); next.focus(); }
    });

    // ------------------------------------------------------------------------------ the map
    let map;
    const pins = new Map();
    const pin = (icon, tone, old) => L.divIcon({ className: '', html: `<span class="ao-pin" data-tone="${tone}" ${old ? 'data-old' : ''}><svg class="wd-i" aria-hidden="true"><use href="${config.icons}#${icon}"/></svg></span>`, iconSize: [0, 0] });
    const draw = () => {
        if (!$('ao-map').offsetWidth) return; // on a phone it is seen under one of the chips only
        if (!window.L) { $('ao-map').hidden = true; $('ao-map-none').hidden = false; return; }
        if (!map) {
            map = L.map('ao-map', { scrollWheelZoom: false, zoomAnimation: !calm.matches });
            L.tileLayer('https://server.arcgisonline.com/ArcGIS/rest/services/Canvas/World_Light_Gray_Base/MapServer/tile/{z}/{y}/{x}', { maxZoom: 16, attribution: 'Esri' }).addTo(map);
            const zones = L.featureGroup(config.zones.map((zone) => L.polygon(zone.ring, { color: '#134E4A', weight: 1.5, opacity: .35, fillColor: '#1EF2A0', fillOpacity: .06, interactive: false })));
            zones.addTo(map);
            const points = [...last.map.riders, ...last.map.stores].map((each) => each.at);
            if (points.length > 1) map.fitBounds(points, { padding: [26, 26], maxZoom: 15 });
            else if (config.zones.length) map.fitBounds(zones.getBounds());
            else map.setView([29.96, 31.26], 13);
        }
        const mine = new Set([...cards.keys()].map(Number));
        const all = [...last.map.stores.map((store) => ({ key: `s${store.id}`, at: store.at, icon: 'store', tone: 'store', title: `${store.name} · ${store.many}` })),
            ...last.map.riders.filter((rider) => !rider.order || mine.has(rider.order) || kind === 'all').map((rider) => ({ key: `r${rider.id}`, at: rider.at, icon: 'rider', tone: rider.tone, old: rider.old, order: rider.order, title: rider.name + (rider.order ? ` · #${rider.order}` : '') + (rider.old ? ` · ${text.old}` : '') }))];
        const here = new Set(all.map((each) => each.key));
        for (const [key, { mark }] of pins) if (!here.has(key)) { mark.remove(); pins.delete(key); }
        for (const each of all) {
            const look = JSON.stringify([each.tone, each.old, each.title]);
            const old = pins.get(each.key);
            if (old?.look === look) { old.mark.setLatLng(each.at); old.order = each.order; continue; }
            old?.mark.remove();
            const kept = { look, order: each.order, mark: L.marker(each.at, { icon: pin(each.icon, each.tone, each.old), title: each.title, alt: each.title, zIndexOffset: each.icon === 'rider' ? 500 : 0 }).addTo(map) };
            kept.mark.on('click', () => kept.order && open(kept.order));
            pins.set(each.key, kept);
        }
    };
    addEventListener('resize', () => { map?.invalidateSize(); draw(); });

    addEventListener('load', async () => { await load(); if (/^#\d+$/.test(location.hash)) open(location.hash.slice(1)); });
})();
