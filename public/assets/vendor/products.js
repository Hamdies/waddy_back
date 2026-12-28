// The Products page (RD-3): counts come from one summary, rows in pages of 50. Prices, stock and names are changed in the list itself.
// "All in this list" is sent as the filters plus the number of products the store saw.
(() => {
    'use strict';
    const $ = (id) => document.getElementById(id);
    const { csrf, icons, text: shellText } = JSON.parse($('wd-config').textContent);
    const config = JSON.parse($('wp-config').textContent);
    const { urls, text } = config;
    const PER_PAGE = 50;
    const number = (n) => Number(n).toLocaleString('en');
    const money = (n) => Number(n).toLocaleString('en', { useGrouping: false, maximumFractionDigits: 2 });
    const say = (key, values = {}) => text[key].replace(/:([a-z]+)/g, (all, name) => (name in values ? values[name] : all));
    const own = (words) => `\u2068${words}\u2069`; // keeps its own direction inside the other language
    const make = (tag, words, about = {}) => Object.assign(document.createElement(tag), { textContent: words ?? '' }, about);
    // Arabic digits and separators too
    const digits = (typed) => String(typed).trim().replace(/[٠-٩]/g, (d) => d.charCodeAt(0) - 0x660).replace(/٫/g, '.').replace(/[,٬\s]/g, '');
    const readPrice = (typed) => { const plain = digits(typed); return /^\d{1,12}(\.\d{0,2})?$/.test(plain) && Number(plain) > 0 ? Number(plain) : null; };
    const readWhole = (typed) => { const plain = digits(typed); return /^\d{1,10}$/.test(plain) && Number(plain) <= 1e9 ? Number(plain) : null; };

    // ---- the server
    const ask = async (url, { method = 'GET', body } = {}) => {
        const isForm = body instanceof FormData;
        const answer = await fetch(url, { method, body: body && !isForm ? JSON.stringify(body) : body,
            headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest', 'X-CSRF-TOKEN': csrf, ...(body && !isForm ? { 'Content-Type': 'application/json' } : {}) } });
        if (answer.status === 419 || answer.redirected) { location.reload(); throw new Error(shellText.failed); }
        const said = await answer.json().catch(() => ({}));
        if (!answer.ok) throw Object.assign(new Error(said.errors?.[0]?.message || said.message || shellText.failed), { said, status: answer.status });
        return said;
    };
    const put = (url, body) => ask(url, { method: 'PUT', body });
    const query = (values) => new URLSearchParams(Object.entries(values).filter(([, value]) => value !== undefined && value !== null && value !== '')).toString();
    const failed = (error) => {
        if (error.said?.matching !== undefined) { wdToast(say('list_changed', { count: number(error.said.matching) })); return load(); }
        wdToast(error instanceof TypeError ? shellText.failed : error.message);
    };

    // ---- what is shown; also in the address, so "back" and reload return here
    const asked = new URLSearchParams(location.search);
    const whole = (key) => (/^\d+$/.test(asked.get(key) || '') ? Number(asked.get(key)) : null);
    const has = [...document.querySelectorAll('[data-filter]')].map((button) => button.dataset.filter);
    const state = {
        category: whole('category_id'), sub: whole('sub_category_id'), filter: has.includes(asked.get('filter')) ? asked.get('filter') : 'all',
        type: $('wp-type') && ['veg', 'non_veg'].includes(asked.get('type')) ? asked.get('type') : 'all', search: (asked.get('search') || '').trim(), page: Math.max(1, whole('page') || 1),
    };
    let summary = null;
    let summaryOf = null; // the search and type it was counted for
    let more = {}; // the counts that come later: unsold, no_photo, photos
    let rows = [];
    let total = 0;
    let round = 0; // answers to an older question are dropped
    let picked = new Map(); // id => row
    let everything = false; // all in this list; picked then holds the ones left out
    let percent = null;

    const rule = () => ({ category_id: state.category ?? undefined, sub_category_id: state.sub ?? undefined, filter: state.filter === 'all' ? undefined : state.filter,
        type: state.type === 'all' ? undefined : state.type, search: state.search || undefined });

    async function load({ withSummary = true } = {}) {
        const mine = ++round;
        const params = { ...rule(), page: state.page > 1 ? state.page : undefined };
        history.replaceState(null, '', location.pathname + (query(params) ? `?${query(params)}` : ''));
        $('wp-card').classList.add('wp-busy');
        const wanted = `${state.search}|${state.type}`;
        try {
            const [list, counted] = await Promise.all([
                ask(`${urls.items}?${query(params)}`),
                withSummary || summaryOf !== wanted ? ask(`${urls.summary}?${query({ search: rule().search, type: rule().type })}`) : null,
            ]);
            if (mine !== round) return;
            if (counted) [summary, summaryOf] = [counted, wanted];
            [rows, total] = [list.items, list.total];
            // The last product of the last page can go, e.g. after switching it on under "Hidden".
            if (!rows.length && total && state.page > 1) {
                state.page = Math.ceil(total / PER_PAGE);
                return load({ withSummary: false });
            }
            show();
        } catch (error) {
            if (mine !== round) return;
            rows = [];
            $('wp-rows').replaceChildren();
            empty(text.list_failed, text.list_retry, () => load());
        }
        $('wp-card').classList.remove('wp-busy');
    }

    /** Another list: starts at its first page with nothing selected. */
    function go(change) {
        Object.assign(state, change, { page: 1 });
        clear();
        return load({ withSummary: false });
    }

    // ---- showing
    function empty(words, button, then) {
        $('wp-empty').hidden = !words;
        document.querySelector('.wp-table').hidden = !!words;
        if (words) $('wp-pages').hidden = true;
        $('wp-empty').querySelector('p').textContent = words || '';
        const act = $('wp-empty').querySelector('button');
        act.hidden = !button;
        act.textContent = button || '';
        act.onclick = then || null;
    }

    function counts() {
        const category = state.category === null ? summary : summary.categories.find((c) => c.id === state.category);
        return (state.sub === null || !category ? category : category.subs.find((s) => s.id === state.sub)) || { total: 0, low: 0, ran_out: 0, hidden: 0 };
    }

    function chips() {
        if (!summary) return;
        const now = counts();
        for (const button of $('wp-filters').children) {
            const { filter } = button.dataset;
            const later = filter === 'unsold' || filter === 'no_photo';
            const count = filter === state.filter ? total : later ? more[filter] : now[filter === 'all' ? 'total' : filter];
            button.setAttribute('aria-pressed', filter === state.filter);
            if (later) button.hidden = !more[filter] && filter !== state.filter;
            button.querySelector('b').textContent = count === undefined ? '' : number(count);
        }
        const tip = state.filter === 'unsold' ? text.filter_unsold_about : state.filter !== 'no_photo' ? '' : more.photos ? say('filter_no_photo_about', { count: number(more.photos) }) : text.filter_no_photo_none;
        $('wp-tip').hidden = !tip || !total;
        $('wp-tip').querySelector('span').textContent = tip;
        const act = $('wp-tip').querySelector('button');
        act.hidden = !(state.filter === 'no_photo' && more.photos);
        act.textContent = text.photos_do;
    }

    function categories() {
        const option = (value, words, chosen) => Object.assign(make('option', words), { value, selected: chosen });
        const name = (c) => c.name ?? text.products_other;
        const options = [option('', `${text.products_all_categories} (${number(summary.total)})`, state.category === null)];
        for (const c of summary.categories) {
            options.push(option(c.id, `${name(c)} (${number(c.total)})`, c.id === state.category && state.sub === null));
            for (const s of c.subs) options.push(option(`${c.id}-${s.id}`, `${name(c)} › ${s.name} (${number(s.total)})`, c.id === state.category && s.id === state.sub));
        }
        $('wp-category').replaceChildren(...options);
    }

    function show() {
        categories();
        chips();
        $('wp-feed').hidden = !summary.live_feed;
        if (rows.length) empty('');
        else if (state.search) {
            const scanned = /^[\d\s-]{6,}$/.test(digits(state.search)) && config.add && !config.counting;
            empty(say('list_not_found', { search: own(state.search) }), scanned ? text.list_add_barcode : '', () => add({ barcode: digits(state.search) }));
        } else empty(text.list_empty, !summary.total && config.add ? text.list_none : '', () => add());
        if (count) count.shown(summary);
        $('wp-rows').replaceChildren(...rows.map(rowOf));
        pages();
        selection();
    }

    const when = (iso) => new Date(iso).toLocaleString(config.locale, { timeZone: config.timezone, weekday: 'short', hour: 'numeric', minute: '2-digit', hour12: true });

    function about(row, at) {
        const parts = [make('span', row.category_name || text.products_other)];
        const add = (words, tone) => parts.push(make('span', words, { className: tone }));
        if (row.recommended) add(text.item_recommended, 'wp-good');
        if (config.stock && row.stock <= 0) add(text.item_none, 'wp-bad');
        if (!row.status && row.available_again_at) add(say('item_back', { time: when(row.available_again_at) }), 'wp-warm');
        else if (!row.status && !(config.stock && row.stock <= 0)) add(text.item_hidden, 'wp-warm');
        if (row.ends) add(row.ends, 'wp-warm');
        else if (row.status && config.stock && row.stock > 0 && row.stock <= summary.low_at) add(text.item_low, 'wp-warm');
        for (const tax of row.taxes) add(tax);
        at.replaceChildren(...parts.flatMap((part, i) => (i ? [' · ', part] : [part])));
    }

    function photo(row, at) {
        const letter = () => at.replaceChildren((row.name || '?').trim().charAt(0).toUpperCase());
        at.dataset.tone = row.id % 4;
        if (!row.photo) return letter();
        const image = Object.assign(new Image(48, 48), { alt: '', loading: 'lazy', decoding: 'async', onerror: letter, src: row.photo });
        at.replaceChildren(image);
    }

    function rowOf(row) {
        const line = $('wp-row').content.firstElementChild.cloneNode(true);
        const at = (part) => line.querySelector(`[data-${part}]`);
        const named = { name: own(row.name) };
        line.dataset.id = row.id;
        line.classList.toggle('wp-off', !row.status);
        photo(row, at('photo'));
        at('name').textContent = row.name;
        about(row, at('about'));
        if (config.counting) {
            at('price').textContent = money(row.price);
            at('choices').textContent = `${number(row.stock)} · ${text.item_choices_do}`;
            at('choices').addEventListener('click', () => choices(row));
            count.row(line, row);
            return line;
        }
        at('name').title = say('item_rename_of', named);
        at('name').addEventListener('click', () => rename(row, at('name')));
        const check = at('check');
        check.setAttribute('aria-label', say('item_select', named));
        check.addEventListener('change', () => pick(row));
        const price = at('price');
        price.setAttribute('aria-label', say('item_price_of', named));
        price.value = money(row.price);
        const stock = at('stock');
        if (stock) {
            stock.setAttribute('aria-label', say('item_stock_of', named));
            stock.value = row.stock;
        }
        if (row.has_variations) {
            // Each size has its own: the field opens them.
            for (const field of [price, stock]) {
                if (!field) continue;
                field.readOnly = true;
                field.title = text.item_choices_do;
                field.addEventListener('click', () => choices(row));
                field.addEventListener('keydown', (event) => event.key === 'Enter' && choices(row));
            }
        } else {
            edit(price, () => money(row.price), readPrice, text.not_a_price, (value) => setPrice(row, value));
            if (stock) edit(stock, () => String(row.stock), readWhole, text.not_a_stock, (value) => setStock(row, value));
        }
        const on = at('on');
        on.setAttribute('aria-label', say('item_on_of', named));
        on.checked = !!row.status;
        on.addEventListener('change', () => {
            on.checked = !!row.status; // moves when it is saved
            if (row.status) hideMenu(on.parentElement, (time) => change({ ids: [row.id] }, false, row, time));
            else change({ ids: [row.id] }, true, row);
        });
        at('more').setAttribute('aria-label', say('item_more', named));
        at('more').addEventListener('click', () => moreMenu(row, at('more')));
        return line;
    }

    function redraw(row) {
        const line = $('wp-rows').querySelector(`[data-id="${row.id}"]`);
        if (!line) return;
        const field = line.contains(document.activeElement) && ['price', 'stock'].find((part) => document.activeElement.matches(`[data-${part}]`));
        const fresh = rowOf(row);
        line.replaceWith(fresh);
        selection();
        fresh.classList.add('wp-saved');
        if (field) fresh.querySelector(`[data-${field}]`).focus();
    }

    function pages() {
        const last = Math.max(1, Math.ceil(total / PER_PAGE));
        const from = (state.page - 1) * PER_PAGE + 1;
        $('wp-pages').hidden = !rows.length;
        const to = (page, words, label) => {
            const button = make('button', words, { type: 'button', disabled: page < 1 || page > last });
            if (label) button.setAttribute('aria-label', label);
            if (page === state.page) button.setAttribute('aria-current', 'page');
            button.addEventListener('click', () => { state.page = page; load({ withSummary: false }).then(() => scrollTo({ top: 0 })); });
            return button;
        };
        const parts = [make('span', say('list_range', { from: number(from), to: number(Math.min(total, from + PER_PAGE - 1)), total: number(total) }))];
        if (last > 1) {
            const near = [...new Set([1, state.page - 1, state.page, state.page + 1, last])].filter((p) => p >= 1 && p <= last).sort((a, b) => a - b);
            parts.push(to(state.page - 1, text.list_before));
            near.forEach((page, i) => {
                if (i && page - near[i - 1] > 1) parts.push(make('i', '…'));
                parts.push(to(page, number(page), say('list_page', { page })));
            });
            parts.push(to(state.page + 1, text.list_next));
        }
        $('wp-pages').replaceChildren(...parts);
    }

    // ---- changing one field: saved when it is left or with Enter, which also goes to the next product
    function edit(field, saved, read, wrong, save) {
        let was = null;
        const commit = async () => {
            if (was === null || field.value === was) return;
            const typed = field.value;
            if (typed.trim() === '') { field.value = was = saved(); return; }
            const value = read(typed);
            field.classList.toggle('wp-wrong-field', value === null);
            if (value === null) return wdToast(wrong);
            was = typed;
            if (value === read(saved())) { field.value = saved(); return; }
            field.classList.add('wp-saving');
            try {
                await save(value);
            } catch (error) {
                field.value = was = saved();
                failed(error);
            }
            field.classList.remove('wp-saving');
        };
        field.addEventListener('focus', () => { was = field.value; field.select(); });
        field.addEventListener('blur', () => { commit(); if (field.classList.contains('wp-wrong-field')) { field.classList.remove('wp-wrong-field'); field.value = saved(); } });
        field.addEventListener('keydown', (event) => {
            if (event.isComposing) return;
            if (event.key === 'Escape') { field.value = was = saved(); field.classList.remove('wp-wrong-field'); field.select(); }
            const step = { Enter: 1, ArrowDown: 1, ArrowUp: -1 }[event.key];
            if (!step) return;
            event.preventDefault();
            const part = field.matches('[data-price]') ? '[data-price]' : '[data-stock]';
            if (read(field.value) === null) return commit();
            const all = [...$('wp-rows').querySelectorAll(part)].filter((other) => !other.readOnly && other.offsetParent);
            const next = all[all.indexOf(field) + step];
            if (next) next.focus();
            else { commit(); was = field.value; field.select(); }
        });
    }

    async function setPrice(row, price, undoing = false) {
        const old = row.price;
        const done = await put(urls.price, { id: row.id, price });
        row.price = done.price;
        redraw(row);
        if (done.waiting) return wdToast(text.saved_waiting);
        if (undoing) return wdToast(text.undone);
        wdToast(say('price_done', { name: own(row.name), old: money(old), new: money(price) }), { label: text.undo, run: () => setPrice(row, old, true).catch(failed) });
    }

    async function setStock(row, stock, undoing = false) {
        const old = row.stock;
        const { saved } = await put(urls.stock, { counts: [{ id: row.id, stock }] });
        if (!saved.length) return load();
        Object.assign(row, { stock: saved[0].stock, status: saved[0].status, ends: null, available_again_at: null });
        redraw(row);
        recount();
        if (undoing) return wdToast(text.undone);
        wdToast(say('stock_done', { name: own(row.name), count: number(stock) }), { label: text.undo, run: () => setStock(row, old, true).catch(failed) });
    }

    // The counts again, without moving the list under someone's hands.
    let counting = 0;
    async function recount() {
        const mine = ++counting;
        try {
            const fresh = await ask(`${urls.summary}?${query({ search: rule().search, type: rule().type })}`);
            if (mine !== counting) return;
            summary = fresh;
            categories();
            chips();
        } catch { /* with the next change */ }
    }

    function rename(row, button) {
        if (row.linked) return wdToast(text.item_name_waddy);
        const field = Object.assign(make('input'), { type: 'text', maxLength: 191, value: row.name, className: 'wp-rename' });
        field.setAttribute('aria-label', button.title);
        let over = false;
        const end = async (save) => {
            if (over) return;
            over = true;
            const name = field.value.trim();
            field.replaceWith(button);
            if (!save || !name || name === row.name) return;
            button.textContent = name;
            try {
                const done = await put(urls.name, { id: row.id, name });
                row.name = done.name;
                redraw(row);
                wdToast(done.waiting ? text.saved_waiting : text.name_done);
            } catch (error) {
                button.textContent = row.name;
                failed(error);
            }
        };
        field.addEventListener('blur', () => end(true));
        field.addEventListener('keydown', (event) => {
            if (event.isComposing) return;
            if (event.key === 'Enter' || event.key === 'Escape') { event.preventDefault(); end(event.key === 'Enter'); button.focus(); }
        });
        button.replaceWith(field);
        field.focus();
        field.select();
    }

    // ---- a small menu beside what opened it
    let closeMenu = () => {};
    function menu(opener, title, items) {
        closeMenu();
        const box = $('wp-menu');
        box.replaceChildren(...(title ? [make('p', title)] : []), ...items.filter(Boolean).map((item) => {
            const entry = make(item.url ? 'a' : 'button', item.label, item.url ? { href: item.url } : { type: 'button' });
            entry.setAttribute('role', 'menuitem');
            entry.className = item.red ? 'wp-red' : '';
            if (!item.url) entry.addEventListener('click', () => { closeMenu(); item.run(); });
            return entry;
        }));
        box.hidden = false;
        const from = opener.getBoundingClientRect();
        const size = box.getBoundingClientRect();
        const rtl = document.documentElement.dir === 'rtl';
        const left = rtl ? from.left : from.right - size.width;
        const below = from.bottom + 6 + size.height < innerHeight - (innerWidth <= 640 ? 64 : 0);
        box.style.left = `${Math.max(8, Math.min(left, innerWidth - size.width - 8))}px`;
        box.style.top = `${below ? from.bottom + 6 : Math.max(8, from.top - 6 - size.height)}px`;
        const outside = (event) => { if (!box.contains(event.target)) closeMenu(); };
        const keys = (event) => {
            const all = [...box.querySelectorAll('[role=menuitem]')];
            const step = { ArrowDown: 1, ArrowUp: -1 }[event.key];
            if (event.key === 'Escape') { event.preventDefault(); event.stopPropagation(); closeMenu(); (opener.matches('button') ? opener : opener.querySelector('input'))?.focus(); }
            if (event.key === 'Tab') closeMenu();
            if (step) { event.preventDefault(); all[(all.indexOf(document.activeElement) + step + all.length) % all.length].focus(); }
        };
        closeMenu = () => {
            box.hidden = true;
            document.removeEventListener('pointerdown', outside, true);
            document.removeEventListener('keydown', keys, true);
            removeEventListener('scroll', closeMenu, true);
            closeMenu = () => {};
        };
        document.addEventListener('pointerdown', outside, true);
        document.addEventListener('keydown', keys, true);
        box.querySelector('[role=menuitem]').focus({ preventScroll: true });
        addEventListener('scroll', closeMenu, true);
    }

    const hideMenu = (opener, then) => menu(opener, text.hide_title, [['2h', text.hide_2h], ['today', text.hide_today], ['manual', text.hide_manual]].map(([time, label]) => ({ label, run: () => then(time) })));

    function moreMenu(row, opener) {
        const link = (kind) => urls[kind].replace('-id-', row.id);
        menu(opener, '', [
            { label: text.item_edit, url: link('edit') },
            config.add && { label: text.item_copy, run: () => add({ copy: row }) },
            !row.linked && { label: text.item_rename, run: () => rename(row, $('wp-rows').querySelector(`[data-id="${row.id}"] [data-name]`)) },
            { label: row.recommended ? text.item_recommend_off : text.item_recommend, run: () => recommend(row) },
            { label: text.item_view, url: link('view') },
            { label: text.item_delete, red: true, run: () => menu(opener.isConnected ? opener : $('wp-rows'), say('item_delete_ask', { name: own(row.name) }), [{ label: text.item_delete, red: true, run: () => remove(row, link('delete')) }]) },
        ]);
    }

    async function recommend(row) {
        try {
            row.recommended = (await put(urls.recommended, { id: row.id, recommended: !row.recommended })).recommended ? 1 : 0;
            redraw(row);
        } catch (error) { failed(error); }
    }

    async function remove(row, url) {
        try {
            await ask(url, { method: 'DELETE' });
            picked.delete(row.id);
            wdToast(say('item_deleted', { name: own(row.name) }));
            load();
        } catch (error) { failed(error); }
    }

    // ---- sizes and choices
    async function choices(row) {
        const dialog = $('wp-choices');
        try {
            const { choices: list } = await ask(`${urls.choices}?id=${row.id}`);
            $('wp-choices-title').textContent = say('item_choices', { name: own(row.name) });
            $('wp-choice-rows').replaceChildren(...list.map((choice) => {
                const line = make('div', '', { className: 'wp-choice' });
                line.append(make('b', choice.type));
                for (const part of ['price', ...(config.stock ? ['stock'] : [])]) {
                    const field = Object.assign(make('input'), { type: 'text', inputMode: part === 'price' ? 'decimal' : 'numeric', name: part, value: part === 'price' ? money(choice.price) : choice.stock, autocomplete: 'off' });
                    field.setAttribute('aria-label', say(part === 'price' ? 'item_price_of' : 'item_stock_of', { name: own(choice.type) }));
                    field.addEventListener('focus', () => field.select());
                    line.append(field);
                }
                line.choice = choice;
                return line;
            }));
        } catch (error) { return failed(error); }
        const wrong = dialog.querySelector('.wp-wrong');
        wrong.hidden = true;
        dialog.querySelector('form').onsubmit = async (event) => {
            event.preventDefault();
            wrong.hidden = true;
            const list = [];
            for (const line of $('wp-choice-rows').children) {
                const price = readPrice(line.querySelector('[name=price]').value);
                const stock = config.stock ? readWhole(line.querySelector('[name=stock]').value) : line.choice.stock;
                if (price === null || stock === null) {
                    wrong.textContent = price === null ? text.not_a_price : text.not_a_stock;
                    wrong.hidden = false;
                    return line.querySelector(price === null ? '[name=price]' : '[name=stock]').focus();
                }
                list.push({ type: line.choice.type, price, stock });
            }
            const button = dialog.querySelector('.wp-go');
            button.disabled = true;
            try {
                const { waiting } = await put(urls.choices, { id: row.id, choices: list });
                dialog.close();
                wdToast(waiting ? text.saved_waiting : say('stock_done', { name: own(row.name), count: number(list.reduce((sum, choice) => sum + choice.stock, 0)) }));
                load();
            } catch (error) {
                wrong.textContent = error.message;
                wrong.hidden = false;
            }
            button.disabled = false;
        };
        dialog.showModal();
        dialog.querySelector('.wp-choice input')?.focus();
    }
    for (const dialog of document.querySelectorAll('.wp-dialog')) {
        dialog.addEventListener('click', (event) => { if (event.target === dialog || event.target.closest('[data-close]')) dialog.close(); });
    }

    // ---- on and off, one or many
    let busy = false;
    async function change(what, on, one = null, time = 'manual', undoing = false) {
        if (busy) return;
        busy = true;
        $('wp-card').classList.add('wp-busy');
        try {
            const { changed_ids: ids } = await put(urls.status, { ...what, status: on, for: time });
            if (!one) clear();
            await load();
            if (undoing) wdToast(text.undone);
            else if (ids.length) wdToast(one ? say(on ? 'shown_one' : 'hidden_one', { name: own(one.name) }) : say(on ? 'shown_many' : 'hidden_many', { count: number(ids.length) }),
                { label: text.undo, run: () => change({ ids }, !on, null, 'manual', true) });
        } catch (error) {
            failed(error);
            $('wp-card').classList.remove('wp-busy');
        }
        busy = false;
    }

    // ---- selecting
    const isPicked = (row) => (everything ? !picked.has(row.id) : picked.has(row.id));

    function clear() {
        picked = new Map();
        everything = false;
        choose(null);
    }

    function pick(row) {
        if (picked.has(row.id)) picked.delete(row.id);
        else picked.set(row.id, row);
        selection();
    }

    const target = () => (everything ? { all: rule(), except: [...picked.keys()], expected: total - picked.size } : { ids: [...picked.keys()] });

    // The same steps as StorePriceService::moved(), so the list shows what will be saved.
    function moved(price) {
        const cents = Math.round(price * 100);
        if (cents <= 0) return price;
        const exact = (cents * (100 + percent)) / 100;
        const step = exact >= 2000 ? 100 : exact >= 500 ? 50 : 25;
        let changed = Math.floor(exact / step + 0.5) * step;
        if (changed <= 0 || changed === cents) changed = Math.max(1, Math.floor(exact + 0.5));
        return changed / 100;
    }

    function selection() {
        if (config.counting) return;
        const selected = everything ? total - picked.size : picked.size;
        const here = rows.filter(isPicked).length;
        $('wp-page').checked = rows.length > 0 && here === rows.length;
        $('wp-page').indeterminate = here > 0 && here < rows.length;
        $('wp-bulk').hidden = !selected;
        $('wp-selected').textContent = say('selected', { count: number(selected) });
        $('wp-everything').hidden = everything || total <= rows.length;
        $('wp-everything').textContent = say('select_all', { count: number(total) });
        const list = [...picked.values()];
        $('wp-show').hidden = everything ? !['all', 'hidden', 'ran_out', 'no_photo'].includes(state.filter) : !list.some((row) => !row.status);
        $('wp-hide').hidden = everything ? state.filter === 'hidden' : !list.some((row) => row.status);
        const apply = $('wp-percent').querySelector('.wp-go');
        apply.hidden = percent === null;
        apply.textContent = say('bulk_apply', { count: number(selected) });
        for (const row of rows) {
            const line = $('wp-rows').querySelector(`[data-id="${row.id}"]`);
            if (!line) continue;
            const on = isPicked(row);
            line.classList.toggle('wp-picked', on);
            line.querySelector('[data-check]').checked = on;
            const preview = line.querySelector('[data-new]');
            preview.hidden = !(on && percent !== null);
            line.querySelector('[data-price]').parentElement.hidden = !preview.hidden;
            if (!preview.hidden) preview.replaceChildren(make('s', money(row.price)), ' ', make('b', money(moved(row.price))));
        }
    }

    function choose(wanted, typed = false) {
        percent = wanted;
        if (config.counting) return;
        for (const button of $('wp-percent').querySelectorAll('[data-percent]')) button.setAttribute('aria-pressed', Number(button.dataset.percent) === percent);
        if (!typed) $('wp-percent').querySelector('input').value = '';
    }

    const last = (change) => {
        config.last = change;
        $('wp-last').hidden = !change;
        if (change) $('wp-last').querySelector('span').textContent = say('prices_last', { percent: `\u2066${change.percent > 0 ? '+' : '−'}${Math.abs(change.percent)}%\u2069`, count: number(change.count) });
    };

    async function prices() {
        if (busy || percent === null) return;
        busy = true;
        const apply = $('wp-percent').querySelector('.wp-go');
        apply.disabled = true;
        apply.textContent = text.bulk_working;
        try {
            const done = await put(urls.prices, { percent, ...target() });
            clear();
            last(done.last);
            wdToast([done.waiting ? say('prices_waiting', { count: number(done.waiting) }) : say('prices_done', { count: number(done.changed) }),
                done.left && say('prices_left', { count: number(done.left) })].filter(Boolean).join('. '));
            await load({ withSummary: false });
        } catch (error) { failed(error); }
        busy = false;
        apply.disabled = false;
        selection();
    }

    if (!config.counting) {
        last(config.last);
        $('wp-last').addEventListener('click', async (event) => {
            const button = event.target.closest('button');
            if (!button || busy) return;
            busy = button.disabled = true;
            try {
                const { back } = await put(urls.undo, 'keep' in button.dataset ? { keep: true } : {});
                last(null);
                if (!('keep' in button.dataset)) {
                    wdToast(say('prices_back', { count: number(back) }));
                    await load({ withSummary: false });
                }
            } catch (error) {
                if (error.status === 410) last(null);
                failed(error);
            }
            busy = button.disabled = false;
        });
        $('wp-page').addEventListener('change', () => {
            const on = $('wp-page').checked;
            for (const row of rows) if (isPicked(row) !== on) { if (picked.has(row.id)) picked.delete(row.id); else picked.set(row.id, row); }
            selection();
        });
        $('wp-everything').addEventListener('click', () => {
            const keep = percent;
            clear();
            everything = true;
            choose(keep);
            selection();
        });
        $('wp-clear').addEventListener('click', () => { clear(); selection(); });
        $('wp-show').addEventListener('click', () => change(target(), true));
        $('wp-hide').addEventListener('click', () => hideMenu($('wp-hide'), (time) => change(target(), false, null, time)));
        $('wp-percent').addEventListener('click', (event) => {
            const button = event.target.closest('[data-percent]');
            if (!button) return;
            choose(Number(button.dataset.percent) === percent ? null : Number(button.dataset.percent));
            selection();
        });
        $('wp-percent').querySelector('input').addEventListener('input', (event) => {
            const typed = digits(event.target.value).replace('−', '-').replace('+', '');
            const wanted = /^-?\d{1,3}$/.test(typed) ? Number(typed) : null;
            choose(wanted && wanted >= -90 && wanted <= 200 ? wanted : null, true);
            selection();
        });
        $('wp-percent').addEventListener('submit', (event) => { event.preventDefault(); prices(); });
        $('wp-add-open').addEventListener('click', () => (config.add ? add() : wdToast(config.whyNoAdd)));
        $('wp-tip').querySelector('button').addEventListener('click', photos);
    }

    // ---- photos from the catalogue
    async function photos() {
        const dialog = $('wp-photos');
        const save = dialog.querySelector('.wp-go');
        let list;
        try {
            ({ photos: list } = await ask(urls.photos));
        } catch (error) { return failed(error); }
        const ticked = () => [...dialog.querySelectorAll('input:checked')].map((box) => Number(box.value));
        const label = () => { save.textContent = say('photos_save', { count: number(ticked().length) }); save.disabled = !ticked().length; };
        $('wp-photo-rows').replaceChildren(...list.map((one) => {
            const line = make('label');
            const words = make('span');
            words.append(make('b', one.name));
            if (one.from !== one.name) words.append(make('small', say('photos_same', { name: own(one.from) })));
            line.append(Object.assign(make('input'), { type: 'checkbox', value: one.id, checked: true, onchange: label }), Object.assign(new Image(56, 56), { alt: '', loading: 'lazy', src: one.image }), words);
            return line;
        }));
        label();
        dialog.querySelector('form').onsubmit = async (event) => {
            event.preventDefault();
            save.disabled = true;
            try {
                const { done } = await put(urls.photos, { ids: ticked() });
                dialog.close();
                wdToast(say('photos_done', { count: number(done) }));
                later();
                load({ withSummary: false });
            } catch (error) { failed(error); }
            save.disabled = false;
        };
        dialog.showModal();
        save.focus();
    }

    const later = async () => {
        if (config.counting) return;
        try {
            more = await ask(urls.more);
            chips();
        } catch { /* the list works without them */ }
    };

    // ---- filters
    $('wp-filters').addEventListener('click', (event) => {
        const button = event.target.closest('[data-filter]');
        if (button) go({ filter: button.dataset.filter });
    });
    $('wp-category').addEventListener('change', (event) => {
        const [category, sub] = event.target.value.split('-');
        go({ category: category === '' ? null : Number(category), sub: sub === undefined ? null : Number(sub) });
    });
    if ($('wp-type')) {
        $('wp-type').value = state.type;
        $('wp-type').addEventListener('change', (event) => go({ type: event.target.value }));
    }
    let typing;
    const search = () => {
        clearTimeout(typing);
        const wanted = $('wp-search').value.trim();
        if (wanted !== state.search) go({ search: wanted });
    };
    $('wp-search').value = state.search;
    $('wp-search').addEventListener('input', () => { clearTimeout(typing); typing = setTimeout(search, 300); });
    $('wp-search').addEventListener('keydown', (event) => {
        if (event.key !== 'Enter') return;
        search();
        event.target.select(); // the next scan writes over this one
    });

    // ---- the other scripts of this page
    const api = { $, ask, put, say, own, text, config, number, money, make, digits, readPrice, readWhole, load, later, failed, go, query, icons,
        find: (name) => { $('wp-search').value = name; return go({ search: name, category: null, sub: null, filter: 'all' }); } };
    const count = config.counting ? window.wpCount(api) : null;
    const openAdd = config.add && window.wpAdd ? window.wpAdd(api) : null;
    const add = (from) => openAdd?.(from);

    const first = load();
    if (asked.has('add') && !config.counting) {
        if (config.add) add();
        else wdToast(config.whyNoAdd);
    }
    first.then(later);
})();
