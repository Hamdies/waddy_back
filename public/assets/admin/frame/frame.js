// The admin's frame (AD-1): the counts in the menu, live orders and new-order news. Menus, search and messages are in vendor/shell.js.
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

    // A new order: a sound once, and a note on every page until someone opens or closes it.
    const news = (before, now) => {
        if (!config.orders || !now.latest) return now;
        const seen = config.live ? now.latest : before.seen ?? now.latest;
        $('wd-new').hidden = now.latest <= seen;
        if (now.latest > seen && now.latest > before.latest && config.sound) new Audio(config.sound).play().catch(() => { /* the browser wants a click first */ });
        return { ...now, seen };
    };
    const keep = (now) => { try { sessionStorage.setItem(key, JSON.stringify(now)); } catch { /* private window */ } };
    $('wd-new').addEventListener('click', (event) => {
        if (!event.target.closest('a, button')) return;
        const now = kept();
        keep({ ...now, seen: now.latest });
        $('wd-new').hidden = true;
    });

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
    if (kept().latest > kept().seen) $('wd-new').hidden = false;
    ask();
    setInterval(ask, 20000);
    document.addEventListener('visibilitychange', ask);
    matchMedia('(max-width: 640px)').addEventListener('change', () => show(kept())); // the short live label when a tablet is turned
    window.addEventListener('wd-counts', ask); // a page has just changed something
})();
