// The admin's frame (AD-1): the counts in the menu, live orders, and news of orders and messages. Menus, search and messages are in vendor/shell.js.
(() => {
    'use strict';
    const $ = (id) => document.getElementById(id);
    const config = JSON.parse($('wd-config').textContent);
    const { text } = config;
    const key = `wd-admin-${config.who}`; // what was last counted, so that the numbers do not jump in on every page
    const kept = () => { try { return JSON.parse(sessionStorage.getItem(key)) || {}; } catch { return {}; } };

    const show = (now) => {
        for (const mark of document.querySelectorAll('[data-wd-count]')) {
            const sum = mark.dataset.wdCount.split(' ').reduce((all, name) => all + (now[name] || 0), 0);
            mark.hidden = !sum;
            mark.textContent = sum > 99 ? '99+' : sum;
            mark.setAttribute('aria-label', text.waiting.replace(':count', sum));
        }
        if ($('wd-live') && now.live !== undefined) {
            const phone = matchMedia('(max-width: 640px)').matches;
            const words = (now.live === 1 ? text.liveOne : text.live).replace(':count', now.live);
            $('wd-live-label').textContent = phone ? now.live : words;
            $('wd-live').setAttribute('aria-label', words);
        }
        if ($('wd-chat') && now.support) {
            $('wd-chat').classList.add('wd-unread');
            $('wd-chat').setAttribute('aria-label', $('wd-chat').dataset.unread);
        } else $('wd-chat')?.classList.remove('wd-unread');
    };

    // A new order or message: its sound once, and a note on every page until someone opens or closes it.
    const quiet = 'wd-admin-quiet'; // this browser only
    const mute = $('wd-mute');
    const muted = () => { try { return localStorage.getItem(quiet) === '1'; } catch { return false; } };
    const NEWS = [
        { note: $('wd-new'), latest: 'latest', seen: 'seen', may: config.orders, here: config.live, sound: config.sound },
        { note: $('wd-said'), latest: 'said', seen: 'heard', may: !!$('wd-chat'), here: config.inbox, sound: config.soundChat },
    ].filter(({ note }) => note);
    const news = (before, now) => {
        const sounds = [];
        for (const { note, latest, seen, may, here, sound } of NEWS) {
            if (!may) continue;
            const newest = now[latest] || 0; // of the messages: 0 or an older one when the last was answered
            now[latest] = Math.max(newest, before[latest] || 0);
            now[seen] = here ? now[latest] : before[seen] ?? now[latest];
            note.hidden = newest <= now[seen];
            if (before[latest] === undefined || newest <= before[latest]) continue;
            window.dispatchEvent(new Event('wd-news'));
            if (sound) sounds.push(sound);
        }
        if (sounds.length && !muted()) new Audio(sounds[0]).play().catch(() => { /* the browser wants a click first */ });
        return now;
    };
    const keep = (now) => { try { sessionStorage.setItem(key, JSON.stringify(now)); } catch { /* private window */ } };
    for (const { note, latest, seen } of NEWS) {
        note.addEventListener('click', (event) => {
            if (!event.target.closest('a, button')) return;
            const now = kept();
            keep({ ...now, [seen]: now[latest] });
            note.hidden = true;
        });
    }
    if (mute) {
        const say = () => mute.setAttribute('aria-checked', !muted());
        say();
        mute.addEventListener('click', () => {
            try { localStorage.setItem(quiet, muted() ? '0' : '1'); } catch { /* stays as it is */ }
            say();
            if (!muted()) new Audio(config.sound || config.soundChat).play().catch(() => {});
        });
    }

    const ask = async () => {
        if (document.hidden) return;
        try {
            const answer = await fetch(config.counts, { headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' } });
            if (!answer.ok || answer.redirected) return;
            const now = await answer.json();
            show(now);
            keep(news(kept(), now));
        } catch { /* the next round asks again */ }
    };
    show(kept());
    for (const { note, latest, seen, here } of NEWS) if (!here && kept()[latest] > kept()[seen]) note.hidden = false;
    ask();
    setInterval(ask, 10000);
    document.addEventListener('visibilitychange', ask);
    matchMedia('(max-width: 640px)').addEventListener('change', () => show(kept())); // the short live label when a tablet is turned
    window.addEventListener('wd-counts', ask); // a page has just changed something
})();
