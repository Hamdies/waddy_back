// The new store dashboard's menu and top bar (RD-0): status, search, and hearing about new orders.
(() => {
    'use strict';
    const $ = (id) => document.getElementById(id);
    const config = JSON.parse($('wd-config').textContent);
    const { text } = config;

    let toastTimer;
    const toast = (message) => {
        $('wd-toast').textContent = message;
        $('wd-toast').hidden = false;
        clearTimeout(toastTimer);
        toastTimer = setTimeout(() => { $('wd-toast').hidden = true; }, 5000);
    };

    // Small menus: one open at a time, closed by a click elsewhere or Esc.
    const openers = [...document.querySelectorAll('[data-wd-open]')];
    const show = (opener, open) => {
        $(opener.dataset.wdOpen).hidden = !open;
        opener.setAttribute('aria-expanded', open);
    };
    document.addEventListener('click', (event) => {
        for (const opener of openers) {
            const menu = $(opener.dataset.wdOpen);
            if (opener.contains(event.target)) show(opener, menu.hidden);
            else if (!menu.contains(event.target)) show(opener, false);
        }
    });

    // Store status
    let changing = false;
    const setStatus = async (status) => {
        if (changing) return;
        changing = true;
        openers.forEach((opener) => show(opener, false));
        search.open && search.close();
        try {
            const answer = await fetch(config.status, { method: 'POST', headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': config.csrf }, body: JSON.stringify({ status }) });
            if (!answer.ok || answer.redirected) throw new Error(answer.status);
            const now = await answer.json();
            $('wd-status').dataset.tone = now.tone;
            $('wd-status-label').textContent = now.label;
            toast(now.label);
        } catch {
            toast(text.failed);
        }
        changing = false;
    };
    document.addEventListener('click', (event) => {
        const button = event.target.closest('[data-wd-status]');
        if (button) setStatus(button.dataset.wdStatus);
    });

    // Search. Arabic letters that people write in more than one way count as the same.
    const search = $('wd-search');
    const results = [...$('wd-results').children].filter((row) => row.tagName !== 'P');
    const plain = (words) => words.toLowerCase().normalize('NFKD').replace(/[\u0300-\u036f\u064b-\u0655\u0640]/g, '').replace(/ى/g, 'ي').replace(/ة/g, 'ه')
        .replace(/[٠-٩]/g, (digit) => digit.charCodeAt(0) - 0x660).trim();
    for (const row of results) row.words = plain(row.dataset.words || '');
    const find = () => {
        const typed = $('wd-q').value.trim();
        const query = plain(typed);
        const order = query.replace(/^#/, '');
        let first = null;
        for (const row of results) {
            const address = row.dataset.wdOrder || row.dataset.wdQuery;
            if (address) {
                row.hidden = row.dataset.wdOrder ? !/^\d{1,18}$/.test(order) : query.length < 2;
                if (!row.hidden) {
                    row.href = address.replace('QUERY', () => encodeURIComponent(row.dataset.wdOrder ? order : typed));
                    const words = row.querySelector('span');
                    words.textContent = words.dataset.text.replace(':q', () => (row.dataset.wdOrder ? order : typed));
                }
            } else {
                row.hidden = !query.split(/\s+/).every((word) => row.words.includes(word));
            }
            row.classList.remove('wd-first');
            if (!row.hidden) first ??= row;
        }
        if (query && first) first.classList.add('wd-first');
        $('wd-results').querySelector('p').hidden = !!first;
        return first;
    };
    const openSearch = () => {
        if (search.open) return;
        $('wd-q').value = '';
        find();
        search.showModal();
        $('wd-q').focus();
        $('wd-results').scrollTop = 0;
    };
    $('wd-find').addEventListener('click', openSearch);
    $('wd-q').addEventListener('input', find);
    search.addEventListener('click', (event) => {
        if (event.target === search || event.target.closest('[data-wd-close]')) search.close();
    });
    search.addEventListener('keydown', (event) => {
        if (event.isComposing) return;
        if (event.key === 'Enter' && event.target === $('wd-q')) {
            event.preventDefault();
            if ($('wd-q').value.trim()) find()?.click();
        }
        if (event.key === 'ArrowDown' || event.key === 'ArrowUp') {
            const stops = [$('wd-q'), ...results.filter((row) => !row.hidden)];
            const next = stops[stops.indexOf(document.activeElement) + (event.key === 'ArrowDown' ? 1 : -1)];
            if (next) {
                event.preventDefault();
                next.focus();
            }
        }
    });
    // Before the old pages' own Ctrl+K.
    window.addEventListener('keydown', (event) => {
        if ((event.ctrlKey || event.metaKey) && event.code === 'KeyK') {
            event.preventDefault();
            event.stopImmediatePropagation();
            openSearch();
        } else if (event.key === 'Escape') {
            const open = openers.find((opener) => !$(opener.dataset.wdOpen).hidden);
            if (open) {
                show(open, false);
                open.focus();
            }
        }
    }, true);

    // The old file fields say "choose file" on their button and again beside it.
    document.addEventListener('DOMContentLoaded', () => {
        for (const label of document.querySelectorAll('.custom-file-input ~ .custom-file-label')) label.textContent = text.noFile;
    });

    // A line at the top while the next page or a save is on its way. A download leaves the page open, so it ends by itself.
    let line;
    const endLine = () => line?.remove();
    window.addEventListener('beforeunload', () => {
        endLine();
        line = document.createElement('div');
        line.id = 'wd-line';
        document.body.append(line);
        setTimeout(endLine, 8000);
    });
    window.addEventListener('pagehide', endLine);

    document.querySelector('.wd-tabs [aria-current]')?.scrollIntoView({ block: 'nearest', inline: 'center' });

    if (!config.orders) return;

    // New orders: asked for every 10 seconds, with a sound until the orders are opened.
    // Browsers keep a page silent until it is clicked once, so that is shown and any click ends it.
    const audio = new (window.AudioContext || window.webkitAudioContext)();
    let sound = null;
    let lost = 0;
    const alerts = () => {
        const silent = audio.state !== 'running';
        const message = lost > 1 ? text.offline : silent ? text.soundOff : '';
        $('wd-alert').hidden = !message;
        $('wd-alert').querySelector('span').textContent = message;
        $('wd-alert').querySelector('button').hidden = lost > 1;
        $('wd-sound').hidden = silent;
    };
    const play = async () => {
        if (audio.state !== 'running') return;
        try {
            sound ??= await audio.decodeAudioData(await (await fetch(config.sound)).arrayBuffer());
            const source = audio.createBufferSource();
            source.buffer = sound;
            source.connect(audio.destination);
            source.start();
        } catch { /* tried again with the next order check */ }
    };
    const wake = () => { if (audio.state !== 'running') audio.resume(); };
    ['pointerdown', 'keydown'].forEach((kind) => window.addEventListener(kind, wake, true));
    audio.addEventListener('statechange', alerts);
    $('wd-alert').querySelector('button').addEventListener('click', async () => { await audio.resume(); play(); });
    $('wd-sound').addEventListener('click', play);

    let asking = false;
    const check = async () => {
        if (asking) return;
        asking = true;
        try {
            const answer = await fetch(config.orders, { headers: { Accept: 'application/json' }, signal: AbortSignal.timeout(8000) });
            // Signed out: the server answers with the sign-in page.
            if (answer.redirected) return location.reload();
            if (!answer.ok) throw new Error(answer.status);
            const { data } = await answer.json();
            const waiting = data.new_pending_order + data.new_confirmed_order;
            lost = 0;
            $('wd-count').hidden = $('wd-new').hidden = !waiting;
            if (waiting) {
                $('wd-count').textContent = waiting;
                $('wd-new').querySelector('b').textContent = waiting === 1 ? text.one : text.many.replace(':count', waiting);
                $('wd-new').querySelector('a').href = config.orderList.replace('STATUS', data.new_pending_order ? 'pending' : 'confirmed');
                play();
            }
        } catch {
            lost++;
        } finally {
            asking = false;
        }
        alerts();
    };
    window.wdCheckOrders = check;  // a push message on the old pages asks at once
    setInterval(check, 10000);
    window.addEventListener('online', check);
    check();
    setTimeout(alerts, 300);

    // The old theme's script scrolls to the first active tab, which hides the page title.
    document.addEventListener('DOMContentLoaded', () => {
        if (!location.hash && performance.getEntriesByType('navigation')[0]?.type !== 'back_forward') scrollTo({ top: 0, behavior: 'instant' });
    });
})();
