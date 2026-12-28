// The new store dashboard's menu and top bar (RD-0): status, search, and hearing about new orders.
(() => {
    'use strict';
    const $ = (id) => document.getElementById(id);
    const config = JSON.parse($('wd-config').textContent);
    const { text } = config;

    let toastTimer;
    // action: { label, run }, e.g. Undo
    const toast = (message, action) => {
        $('wd-toast').textContent = message;
        if (action) {
            const button = document.createElement('button');
            button.type = 'button';
            button.textContent = action.label;
            button.addEventListener('click', () => { $('wd-toast').hidden = true; action.run(); });
            $('wd-toast').append(button);
        }
        $('wd-toast').hidden = false;
        // Above an open window too.
        if ($('wd-toast').showPopover) {
            $('wd-toast').hidePopover();
            $('wd-toast').showPopover();
        }
        clearTimeout(toastTimer);
        toastTimer = setTimeout(() => { $('wd-toast').hidden = true; }, action ? 10000 : 5000);
    };

    window.wdToast = toast;
    if (config.said) toast(config.said); // from the page that sent us here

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
            window.dispatchEvent(new Event('wd-changed'));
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
    const fixed = [...$('wd-results').children].filter((row) => row.tagName !== 'P');
    let live = []; // orders and products the server found
    const all = () => [...$('wd-results').children].filter((row) => row.tagName !== 'P');
    const plain = (words) => words.toLowerCase().normalize('NFKD').replace(/[\u0300-\u036f\u064b-\u0655\u0640]/g, '').replace(/ى/g, 'ي').replace(/ة/g, 'ه')
        .replace(/[٠-٩]/g, (digit) => digit.charCodeAt(0) - 0x660).trim();
    for (const row of fixed) row.words = plain(row.dataset.words || '');
    const make = ({ icon, text: words, about, url }) => {
        const row = document.createElement('a');
        row.href = url;
        row.innerHTML = '<svg class="wd-i" aria-hidden="true"><use></use></svg><span></span><small></small>';
        row.querySelector('use').setAttribute('href', `${config.icons}#${icon}`);
        row.querySelector('span').textContent = words;
        row.querySelector('small').textContent = about;
        return row;
    };
    // What the server finds, a moment after the last letter. Pages and actions are there at once, without it.
    const known = new Map();
    let wait;
    let question = null;
    const put = (rows) => {
        live.forEach((row) => row.remove());
        live = (rows || []).map(make);
        const typed = $('wd-q').value.trim();
        // Among the pages when something is typed; first when the window has just opened.
        $('wd-results').querySelector(typed ? '[data-wd-query]' : ':scope > *')?.before(...live);
        if (rows) mark(plain(typed));
    };
    const ask = () => {
        const typed = $('wd-q').value.trim();
        clearTimeout(wait);
        question?.abort();
        if (known.has(typed)) return put(known.get(typed));
        put(null);
        wait = setTimeout(async () => {
            question = new AbortController();
            try {
                const answer = await fetch(`${config.find}?q=${encodeURIComponent(typed)}`, { headers: { Accept: 'application/json' }, signal: question.signal });
                if (!answer.ok || answer.redirected) return;
                const { rows } = await answer.json();
                known.set(typed, rows);
                if ($('wd-q').value.trim() === typed && search.open) put(rows);
            } catch { /* the full lists can still be opened */ }
        }, typed ? 180 : 0);
    };
    // The row that Enter opens: the first one that fits.
    const mark = (query) => {
        const first = all().find((row) => !row.hidden);
        for (const row of all()) row.classList.toggle('wd-first', !!query && row === first);
        $('wd-results').querySelector('p').hidden = !!first;
        return first;
    };
    const find = () => {
        const typed = $('wd-q').value.trim();
        const query = plain(typed);
        for (const row of fixed) {
            const address = row.dataset.wdQuery;
            if (address) {
                row.hidden = query.length < 2;
                if (!row.hidden) {
                    row.href = address.replace('QUERY', () => encodeURIComponent(typed));
                    const words = row.querySelector('span');
                    words.textContent = words.dataset.text.replace(':q', () => typed);
                }
            } else {
                row.hidden = !query.split(/\s+/).every((word) => row.words.includes(word));
            }
        }
        return mark(query);
    };
    const openSearch = () => {
        if (search.open) return;
        $('wd-q').value = '';
        known.clear(); // orders move on
        find();
        search.showModal();
        ask();
        $('wd-q').focus();
        $('wd-results').scrollTop = 0;
    };
    $('wd-find').addEventListener('click', openSearch);
    $('wd-q').addEventListener('input', () => {
        find();
        ask();
    });
    search.addEventListener('click', (event) => {
        // An order of the page that is open changes only the end of the address, so nothing else would close the window.
        if (event.target === search || event.target.closest('[data-wd-close], a')) search.close();
    });
    search.addEventListener('keydown', (event) => {
        if (event.isComposing) return;
        if (event.key === 'Enter' && event.target === $('wd-q')) {
            event.preventDefault();
            if ($('wd-q').value.trim()) all().find((row) => row.classList.contains('wd-first'))?.click();
        }
        if (event.key === 'ArrowDown' || event.key === 'ArrowUp') {
            const stops = [$('wd-q'), ...all().filter((row) => !row.hidden)];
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

    const toTab = () => document.querySelector('.wd-tabs [aria-current]')?.scrollIntoView({ block: 'nearest', inline: 'center' });
    toTab();
    document.fonts?.ready.then(toTab); // the names are wider in Waddy's own letters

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

    const title = document.title;
    let asking = false;
    let again = false;
    const check = async () => {
        if (asking) {
            again = true; // something changed while the answer was on its way
            return;
        }
        asking = true;
        try {
            const answer = await fetch(config.orders, { headers: { Accept: 'application/json' }, signal: AbortSignal.timeout(8000) });
            // Signed out: the server answers with the sign-in page.
            if (answer.redirected) return location.reload();
            if (!answer.ok) throw new Error(answer.status);
            const news = await answer.json();
            const waiting = news.data.new_pending_order + news.data.new_confirmed_order;
            lost = 0;
            $('wd-count').hidden = !waiting;
            $('wd-new').hidden = !waiting || config.board;
            $('wd-count').textContent = waiting;
            document.title = waiting ? `(${waiting}) ${title}` : title;
            $('wd-new').querySelector('b').textContent = waiting === 1 ? text.one : text.many.replace(':count', waiting);
            if (waiting) play();
            window.dispatchEvent(new CustomEvent('wd-orders', { detail: news }));
        } catch {
            lost++;
        } finally {
            asking = false;
        }
        alerts();
        if (again) {
            again = false;
            check();
        }
    };
    window.wdCheckOrders = check;  // a push message on the old pages asks at once
    // Browsers slow the clock of a page that is behind another one down to once a minute, but not a worker's.
    try {
        new Worker(URL.createObjectURL(new Blob(['setInterval(() => postMessage(0), 10000)']))).onmessage = check;
    } catch {
        setInterval(check, 10000);
    }

    // The live connection of this store, so a new order is here at once. While it is down, the 10 seconds above go on.
    let tries = 0;
    const listen = () => {
        const { url, auth, channel } = config.live;
        const socket = new WebSocket(url);
        const say = (event, data) => socket.send(JSON.stringify({ event, data }));
        let silence;
        socket.onmessage = async (message) => {
            clearTimeout(silence);
            silence = setTimeout(() => socket.close(), 150000);
            const { event, data } = JSON.parse(message.data);
            if (event === 'pusher:ping') say('pusher:pong', {});
            else if (event === 'order.changed') {
                check();
                window.dispatchEvent(new Event('wd-changed'));
            }
            else if (event === 'pusher_internal:subscription_succeeded') {
                tries = 0;
                window.dispatchEvent(new CustomEvent('wd-live', { detail: true }));
                check(); // what came while it was down
            } else if (event === 'pusher:connection_established') {
                try {
                    const answer = await fetch(auth, { method: 'POST', headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': config.csrf }, body: JSON.stringify({ socket_id: JSON.parse(data).socket_id, channel_name: channel }) });
                    if (!answer.ok || answer.redirected) throw new Error(answer.status);
                    say('pusher:subscribe', { channel, auth: (await answer.json()).auth });
                } catch {
                    socket.close();
                }
            }
        };
        socket.onclose = () => {
            clearTimeout(silence);
            window.dispatchEvent(new CustomEvent('wd-live', { detail: false }));
            setTimeout(listen, Math.min(60000, 1000 * 2 ** tries++));
        };
    };
    if (config.live) listen();

    window.addEventListener('online', check);
    check();
    setTimeout(alerts, 300);

    // The old theme's script scrolls to the first active tab, which hides the page title.
    document.addEventListener('DOMContentLoaded', () => {
        if (!location.hash && performance.getEntriesByType('navigation')[0]?.type !== 'back_forward') scrollTo({ top: 0, behavior: 'instant' });
    });
})();
