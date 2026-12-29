// The new store dashboard's menu and top bar (RD-0): status, search. Sound and news are in alerts.js.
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
        // Among the pages when something is typed (after them all in the admin); first when the window has just opened.
        $('wd-results').querySelector(typed ? '[data-wd-query], :scope > p' : ':scope > *')?.before(...live);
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
                const answer = await fetch(`${config.find}?q=${encodeURIComponent(typed)}`, { headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' }, signal: question.signal });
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

    const toTab = () => document.querySelectorAll('.wd-tabs [aria-current], .wd-chips [aria-current]').forEach((tab) => tab.scrollIntoView({ block: 'nearest', inline: 'center' }));
    toTab();
    document.fonts?.ready.then(toTab); // the names are wider in Waddy's own letters

    // The old theme's script scrolls to the first active tab, which hides the page title.
    document.addEventListener('DOMContentLoaded', () => {
        if (!location.hash && performance.getEntriesByType('navigation')[0]?.type !== 'back_forward') scrollTo({ top: 0, behavior: 'instant' });
    });
})();
