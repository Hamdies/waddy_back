// What an open dashboard hears and sees as it happens: new orders ring until they are opened,
// other news makes one soft sound and a card, and both can be notifications of the computer.
(() => {
    'use strict';
    const $ = (id) => document.getElementById(id);
    const config = JSON.parse($('wd-config').textContent);
    const { text } = config;
    const LOUD_MS = 3 * 60000; // then once a minute, quieter; like the store app
    const REMIND_MS = 60000;
    const CARD_SECONDS = { cancel: 60, other: 12 }; // while someone is looking at the page

    // Kept in this browser, shared by its tabs. A private window may refuse: then only this page knows.
    const memory = {};
    const read = (key, otherwise) => {
        try { return JSON.parse(localStorage.getItem(key)) ?? memory[key] ?? otherwise; } catch { return memory[key] ?? otherwise; }
    };
    const keep = (key, value) => {
        memory[key] = value;
        try { localStorage.setItem(key, JSON.stringify(value)); } catch { /* see above */ }
    };
    const mine = (key) => `wd-${key}:${config.store}`;
    // Of these numbers, the ones that were not in the list yet; now they are.
    const fresh = (key, ids) => {
        const known = read(mine(key), []);
        const found = ids.filter((id) => !known.includes(id));
        if (found.length) keep(mine(key), [...known, ...found].slice(-200));
        return found;
    };

    // Of all open tabs, one makes the sound and one shows the notifications.
    const only = (name) => {
        let asked = false;
        let done = null;
        return {
            get held() { return !navigator.locks || !!done; },
            ask() {
                if (asked || !navigator.locks) return;
                asked = true;
                navigator.locks.request(mine(name), () => new Promise((free) => { done = free; })).catch(() => { asked = false; });
            },
            leave() {
                if (!done) return;
                done();
                done = null;
                asked = false;
            },
        };
    };
    const voice = only('voice');
    const desk = only('desk');

    // Sound. Browsers keep a page silent until it is clicked once, so that is shown and any click ends it.
    const audio = new (window.AudioContext || window.webkitAudioContext)();
    const settings = () => {
        const { tone, volume } = read('wd-sound', {});
        return { tone: config.sounds[tone] ? tone : 'waddy', volume: Math.min(100, Math.max(10, Number(volume) || 100)) };
    };
    const loaded = new Map();
    let sounding = null; // { source, order }: what is heard now
    let nextRing = 0;
    const hush = () => {
        try { sounding?.source.stop(); } catch { /* it had just ended */ }
        sounding = null;
    };
    const play = async (order, level = 1) => {
        const { tone, volume } = settings();
        const now = { order };
        if (sounding && order) return;
        hush();
        sounding = now;
        try {
            if (!loaded.has(tone)) loaded.set(tone, fetch(config.sounds[tone]).then((answer) => answer.arrayBuffer()).then((bytes) => audio.decodeAudioData(bytes)));
            const buffer = await loaded.get(tone);
            if (sounding !== now) return;
            const loud = audio.createGain();
            loud.gain.value = volume / 100 * level;
            now.source = new AudioBufferSourceNode(audio, { buffer });
            now.source.connect(loud).connect(audio.destination);
            now.source.onended = () => { if (sounding === now) sounding = null; };
            now.source.start();
        } catch {
            loaded.delete(tone); // tried again with the next ring
            if (sounding === now) sounding = null;
        }
    };
    // News: two soft notes.
    const chirp = () => {
        if (sounding) return;
        [659, 880].forEach((note, place) => {
            const at = audio.currentTime + 0.02 + place * 0.16;
            const loud = new GainNode(audio, { gain: 0 });
            loud.gain.setValueAtTime(0, at);
            loud.gain.linearRampToValueAtTime(0.28 * settings().volume / 100, at + 0.02);
            loud.gain.exponentialRampToValueAtTime(0.0001, at + 0.5);
            const wave = new OscillatorNode(audio, { frequency: note });
            wave.connect(loud).connect(audio.destination);
            wave.start(at);
            wave.stop(at + 0.55);
        });
    };

    let waiting = []; // numbers of the new orders nobody has opened
    let lost = 0;
    const alerts = () => {
        const silent = audio.state !== 'running';
        const message = lost > 1 ? text.offline : silent && config.rings ? text.soundOff : '';
        $('wd-alert').hidden = !message;
        $('wd-alert').querySelector('span').textContent = message;
        $('wd-alert').querySelector('button').hidden = lost > 1;
    };
    const ring = () => {
        if (!waiting.length) {
            if (sounding?.order) hush();
            return;
        }
        if (!voice.held || audio.state !== 'running' || sounding) return;
        const now = Date.now();
        if (fresh('rung', waiting).length) {
            keep(mine('ring-from'), now);
            nextRing = 0;
        }
        const quiet = now - read(mine('ring-from'), now) > LOUD_MS;
        if (now < nextRing || (quiet && now - read(mine('ring-last'), 0) < REMIND_MS)) return;
        keep(mine('ring-last'), now);
        play(true, quiet ? 0.5 : 1).then(() => sounding?.source?.addEventListener('ended', () => { nextRing = Date.now() + 700; }));
    };
    const wake = () => { if (audio.state !== 'running') audio.resume(); };
    ['pointerdown', 'keydown'].forEach((kind) => window.addEventListener(kind, wake, true));
    audio.addEventListener('statechange', () => { alerts(); tick(); });
    $('wd-alert').querySelector('button').addEventListener('click', async () => {
        await audio.resume();
        if (!waiting.length) play(false);
    });

    // Whether someone looks at the dashboard, in any tab.
    const inFront = () => document.visibilityState === 'visible' && document.hasFocus();
    const away = () => Date.now() - read(mine('front'), 0) > 2500;

    // Notifications of the computer.
    const canNote = 'Notification' in window && 'serviceWorker' in navigator && window.isSecureContext;
    const wantsNotes = () => canNote && Notification.permission === 'granted' && read('wd-notes', false);
    let worker;
    const notes = () => {
        worker ??= navigator.serviceWorker.register(config.worker).then((registration) => new Promise((ready) => {
            const look = () => (registration.active ? ready(registration) : null);
            const coming = registration.installing ?? registration.waiting;
            coming?.addEventListener('statechange', look);
            look();
        }));
        worker.catch(() => { worker = null; });
        return worker;
    };
    const note = async (title, options) => {
        try {
            const quiet = navigator.locks ? (await navigator.locks.query()).held.some(({ name }) => name === mine('voice')) : audio.state === 'running';
            await (await notes()).showNotification(title, {
                icon: config.picture, badge: config.picture, lang: document.documentElement.lang, dir: document.dir || 'ltr', silent: quiet, ...options,
                data: { home: config.home, ...options.data },
            });
        } catch { /* the page itself still rings and shows it */ }
    };
    const clearNotes = async (fits) => {
        if (!wantsNotes()) return;
        try { for (const one of await (await notes()).getNotifications()) if (fits(one.tag)) one.close(); } catch { /* they can be closed by hand */ }
    };
    const orderAddress = () => config.orders + (waiting.length === 1 ? `#${waiting[0]}` : '');
    const orderWords = () => (waiting.length === 1 ? text.one : text.many.replace(':count', waiting.length));
    let noted = true; // a notification about orders may be on the screen
    const tell = () => {
        if (!desk.held || !wantsNotes()) return;
        if (!waiting.length) {
            if (noted) clearNotes((tag) => tag === mine('orders'));
            noted = false;
        }
        if (!away()) return;
        if (waiting.length && fresh('told', waiting).length) {
            noted = true;
            note(orderWords(), {
                body: `${waiting.slice(0, 5).map((id) => `#${id}`).join('  ')}\n${text.open}`, tag: mine('orders'), renotify: true, requireInteraction: true, data: { url: orderAddress() },
            });
        }
        const untold = fresh('told-news', open().map((row) => row.id));
        for (const row of news) if (untold.includes(row.id)) note(row.title, { body: row.text, tag: `${mine('news')}:${row.id}`, data: { url: row.url, id: row.id } });
    };

    // News, as cards. One stays until it was in front of someone for a while, is opened or closed; then it is done in every tab.
    let news = [];
    let first = true;
    const seen = new Map(); // number → seconds in front of someone
    const isDone = (id) => read(mine('done'), []).includes(id);
    const open = () => news.filter(({ id }) => !isDone(id));
    const finish = (id) => {
        fresh('done', [id]);
        clearNotes((tag) => tag === `${mine('news')}:${id}`);
        draw();
    };
    const card = (row) => {
        const box = document.createElement('div');
        box.className = 'wd-news';
        box.dataset.kind = row.kind;
        box.dataset.id = row.id;
        const icon = (name) => `<svg class="wd-i" aria-hidden="true"><use href="${config.icons}#${name}"></use></svg>`;
        box.innerHTML = `<a>${icon(row.icon)}<b></b><span></span></a><button type="button">${icon('close')}</button>`;
        const [link, title, words, close] = ['a', 'b', 'span', 'button'].map((name) => box.querySelector(name));
        link.href = row.url;
        title.append(Object.assign(document.createElement('bdi'), { textContent: row.title }), Object.assign(document.createElement('small'), { textContent: row.time }));
        words.append(Object.assign(document.createElement('bdi'), { textContent: row.text }));
        close.ariaLabel = text.close;
        link.addEventListener('click', () => finish(row.id));
        close.addEventListener('click', () => finish(row.id));
        return box;
    };
    // The newest three, on a phone one; the others follow when these are done.
    const small = matchMedia('(max-width: 640px)');
    const shown = () => open().filter(({ kind }) => !(config.chat && kind === 'message')).slice(small.matches ? -1 : -3);
    const draw = () => {
        const list = shown();
        for (const box of [...$('wd-news').children]) if (!list.some(({ id }) => String(id) === box.dataset.id)) box.remove();
        for (const row of list) if (!$('wd-news').querySelector(`[data-id="${row.id}"]`)) $('wd-news').append(card(row));
    };
    const take = (rows) => {
        const known = new Set(news.map(({ id }) => id));
        const came = rows.filter(({ id }) => !known.has(id) && !isDone(id));
        news = rows;
        if (came.some(({ kind }) => kind === 'message')) {
            if (config.chat) window.dispatchEvent(new Event('wd-message'));
            else $('wd-chat')?.classList.add('wd-unread');
        }
        // On the Messages page the message itself is the news.
        if (config.chat && inFront()) for (const row of open()) if (row.kind === 'message') fresh('done', [row.id]);
        if (came.length && !first) window.dispatchEvent(new Event('wd-changed'));
        first = false;
        draw();
        if (voice.held && audio.state === 'running' && fresh('heard', open().map(({ id }) => id)).length) chirp();
    };
    const lookedAt = () => {
        if ($('wd-news').matches(':hover, :focus-within')) return;
        for (const { id, kind } of shown()) {
            seen.set(id, (seen.get(id) ?? 0) + 1);
            if (seen.get(id) > (CARD_SECONDS[kind] ?? CARD_SECONDS.other)) finish(id);
        }
    };

    // Asked for every 10 seconds, and whenever the live connection says so.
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
            // Named so the server does not take it for the page someone was on ("back" would lead to it).
            const answer = await fetch(`${config.ask}?news=${read(mine('news-from'), '')}`, { headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' }, signal: AbortSignal.timeout(8000) });
            // Signed out: the server answers with the sign-in page.
            if (answer.redirected) return location.reload();
            if (!answer.ok) throw new Error(answer.status);
            const now = await answer.json();
            lost = 0;
            waiting = now.waiting;
            if (config.rings) {
                $('wd-count').hidden = !waiting.length;
                $('wd-count').textContent = waiting.length;
                $('wd-new').hidden = !waiting.length || config.board;
                $('wd-new').querySelector('b').textContent = orderWords();
                $('wd-new').querySelector('a').href = orderAddress();
                document.title = waiting.length ? `(${waiting.length}) ${title}` : title;
            }
            take(now.news);
            // Nothing open: the next question starts after all of these.
            if (!open().length) keep(mine('news-from'), now.at);
            ring();
            tell();
            window.dispatchEvent(new CustomEvent('wd-orders', { detail: now }));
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
    window.wdCheckOrders = check; // the board after each step, and a push message on the old pages

    let seconds = 0;
    const tick = () => {
        if (inFront()) keep(mine('front'), Date.now());
        audio.state === 'running' ? voice.ask() : voice.leave();
        ring();
    };
    const second = () => {
        tick();
        if (inFront()) lookedAt();
        if (++seconds % 10 === 0) check();
    };
    // Browsers slow the clock of a page that is behind another one down to once a minute, but not a worker's.
    try {
        new Worker(URL.createObjectURL(new Blob(['setInterval(() => postMessage(0), 1000)']))).onmessage = second;
    } catch {
        setInterval(second, 1000);
    }

    // The live connection of this store, so news is here at once. While it is down, the 10 seconds above go on.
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
            else if (event === 'store.news') check();
            else if (event === 'order.changed') {
                check();
                window.dispatchEvent(new Event('wd-changed'));
            } else if (event === 'pusher_internal:subscription_succeeded') {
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

    // The window "Sound and notifications".
    const sheet = $('wd-sounds');
    const showNotes = () => {
        const state = !canNote ? 'none' : Notification.permission === 'denied' ? 'blocked' : wantsNotes() ? 'on' : 'off';
        $('wd-notes-now').textContent = text.notes[state];
        $('wd-notes').hidden = !['on', 'off'].includes(state);
        $('wd-notes').textContent = text.notes[state === 'on' ? 'do_off' : 'do_on'];
    };
    const showSettings = () => {
        const { tone, volume } = settings();
        for (const choice of sheet.querySelectorAll('[name=wd-tone]')) choice.checked = choice.value === tone;
        $('wd-volume').value = volume;
        $('wd-loud').textContent = `${volume}%`;
        showNotes();
    };
    const hear = async () => {
        await audio.resume();
        config.rings ? play(false) : chirp();
    };
    for (const button of document.querySelectorAll('[data-wd-sounds]')) {
        button.addEventListener('click', () => {
            const menu = button.closest('.wd-pop');
            if (menu) document.querySelector(`[data-wd-open="${menu.id}"]`).click();
            showSettings();
            sheet.showModal();
        });
    }
    sheet.addEventListener('click', (event) => { if (event.target === sheet || event.target.closest('[data-wd-close]')) sheet.close(); });
    sheet.addEventListener('close', () => { if (!sounding?.order) hush(); });
    sheet.addEventListener('change', ({ target }) => {
        keep('wd-sound', { tone: sheet.querySelector('[name=wd-tone]:checked')?.value ?? settings().tone, volume: Number($('wd-volume').value) });
        if (target.matches('[name=wd-tone], #wd-volume')) hear();
    });
    $('wd-volume').addEventListener('input', ({ target }) => { $('wd-loud').textContent = `${target.value}%`; });
    $('wd-hear').addEventListener('click', hear);
    $('wd-notes').addEventListener('click', async () => {
        if (wantsNotes()) keep('wd-notes', false);
        else if (await Notification.requestPermission() === 'granted') {
            keep('wd-notes', true);
            note(text.notes.hello, { body: text.notes.hello_about, tag: mine('hello'), data: { url: config.home } });
        }
        showNotes();
    });

    // A notification was pressed: this page goes to what it was about.
    navigator.serviceWorker?.addEventListener('message', ({ data }) => {
        if (!data?.wdOpen) return;
        if (data.id) finish(data.id);
        location.assign(data.wdOpen);
    });

    window.addEventListener('focus', () => {
        tick();
        clearNotes((tag) => tag.startsWith('wd-'));
    });
    window.addEventListener('blur', () => keep(mine('front'), 0));
    window.addEventListener('storage', ({ key }) => { if (key === mine('done')) draw(); });
    window.addEventListener('online', check);
    desk.ask();
    tick();
    check();
    setTimeout(alerts, 300);
})();
