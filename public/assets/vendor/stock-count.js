// The stock count on the Products page. What is typed is kept by product, so it stays while searching or changing page,
// and in this browser until it is saved. Saved in groups; what fails stays typed.
'use strict';
window.wpCount = ({ $, put, say, text, config, number, readWhole, load, make }) => {
    const { urls, locale } = config;
    const [GROUP, MOST, MOST_LOW] = [200, 1e9, 1e6];
    const KEY = `waddy_stock_count_${config.store}`;
    const [save, status, lowField, restored] = [$('count_save'), $('count_status'), $('count_low'), $('count_kept')];
    const counts = new Map(); // product id => typed stock
    let savedLow = null;
    let low = null;
    let saving = false;
    let notes = [];

    let kept = null;
    try {
        kept = JSON.parse(localStorage.getItem(KEY));
        for (const [id, stock] of kept.counts) if (Number.isInteger(id) && readWhole(stock) !== null) counts.set(id, readWhole(stock));
        low = kept.low;
    } catch { kept = null; }

    const changes = () => counts.size + (low !== null && low !== savedLow ? 1 : 0);
    const keep = () => {
        try {
            if (changes()) localStorage.setItem(KEY, JSON.stringify({ at: Date.now(), counts: [...counts], low: low !== savedLow ? low : null }));
            else localStorage.removeItem(KEY);
        } catch { /* private window or full: the count still works, it is only not kept */ }
    };
    const changed = () => {
        keep();
        const n = changes();
        save.disabled = !n || saving;
        save.textContent = n ? say('count_save', { count: number(n) }) : text.count_nothing;
        if (!n) restored.hidden = true;
    };

    /** Called with the counts of the whole menu, before its rows are drawn. */
    const shown = (summary) => {
        savedLow = summary.low_at;
        low ??= savedLow;
        if (document.activeElement !== lowField) lowField.value = low;
        notes = [];
        if (kept && changes()) {
            const time = new Date(kept.at).toLocaleString(locale, { day: 'numeric', month: 'short', hour: 'numeric', minute: '2-digit', hour12: true });
            restored.hidden = false;
            restored.querySelector('span').textContent = say('count_kept', { time, count: number(changes()) });
        }
        kept = null;
        changed();
    };

    const row = (line, item) => {
        const box = line.querySelector('[data-count]');
        const input = box.querySelector('input');
        const said = line.querySelector('[data-count-note]');
        box.hidden = item.has_variations;
        line.querySelector('[data-choices]').hidden = !item.has_variations;
        if (item.has_variations) return;

        const now = () => counts.get(item.id) ?? item.stock;
        const note = () => {
            const different = counts.has(item.id);
            line.classList.toggle('wp-counted', different);
            [said.textContent, said.className] = different ? [say('count_was', { count: number(item.stock) }), 'wp-good']
                : now() <= 0 ? [text.item_none, 'wp-bad'] : now() <= low ? [text.item_low, 'wp-warm'] : [say('count_now', { count: number(item.stock) }), ''];
        };
        const set = (n) => {
            if (n === item.stock) counts.delete(item.id);
            else counts.set(item.id, n);
            note();
            changed();
        };
        input.value = now();
        input.setAttribute('aria-label', item.name);
        input.addEventListener('focus', () => input.select());
        input.addEventListener('input', () => {
            const n = input.value.trim() === '' ? item.stock : readWhole(input.value);
            input.classList.toggle('wp-wrong-field', n === null);
            if (n !== null) set(n);
        });
        input.addEventListener('blur', () => { input.value = now(); input.classList.remove('wp-wrong-field'); });
        input.addEventListener('keydown', (event) => {
            const step = { Enter: 1, ArrowDown: 1, ArrowUp: -1 }[event.key];
            if (!step || event.isComposing) return;
            event.preventDefault();
            const all = [...document.querySelectorAll('#wp-rows [data-count]:not([hidden]) input')];
            all[all.indexOf(input) + step]?.focus();
        });
        box.addEventListener('click', (event) => {
            const button = event.target.closest('[data-step]');
            if (!button) return;
            set(Math.min(MOST, Math.max(0, now() + Number(button.dataset.step))));
            input.value = now();
        });
        notes.push(note);
        note();
    };

    lowField.addEventListener('input', () => {
        const n = readWhole(lowField.value);
        const bad = n === null || n > MOST_LOW;
        lowField.classList.toggle('wp-wrong-field', bad);
        if (bad) return;
        low = n;
        notes.forEach((note) => note());
        changed();
    });
    lowField.addEventListener('blur', () => { lowField.value = low; lowField.classList.remove('wp-wrong-field'); });
    restored.querySelector('button').addEventListener('click', () => {
        counts.clear();
        low = savedLow;
        changed();
        load({ withSummary: false });
    });

    save.addEventListener('click', async () => {
        if (saving || !changes()) return;
        saving = true;
        const all = changes();
        let [saved, gone, refusal] = [0, 0, ''];
        const progress = () => {
            changed();
            status.textContent = say('count_saving', { done: number(saved + gone), total: number(all) });
        };
        progress();
        try {
            if (low !== savedLow) {
                savedLow = (await put(urls.low, { low_at: low })).low_at;
                saved++;
            }
            const list = [...counts];
            for (let i = 0; i < list.length; i += GROUP) {
                const answer = await put(urls.stock, { counts: list.slice(i, i + GROUP).map(([id, stock]) => ({ id, stock })) });
                // Typed again while it was being saved: that one is still to do.
                for (const item of answer.saved) if (counts.get(item.id) === item.stock) counts.delete(item.id);
                for (const item of answer.failed) counts.delete(item.id);
                saved += answer.saved.length;
                gone += answer.failed.length;
                progress();
            }
        } catch (error) {
            refusal = error.said?.errors?.[0]?.message || say('count_failed', { count: number(changes()) });
        }
        saving = false;
        status.textContent = text.count_zero;
        changed();
        wdToast([saved && say('count_saved', { count: number(saved) }), gone && say('count_gone', { count: number(gone) }), refusal].filter(Boolean).join('. '));
        load();
    });

    return { shown, row };
};
