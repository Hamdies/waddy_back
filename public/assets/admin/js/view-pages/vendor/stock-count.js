"use strict";

/**
 * VD-4: stock count on the product list (menu.js). What is typed is kept by
 * product, so it stays while searching or changing page, and in this browser
 * until it is saved. Saves in groups; what fails stays typed.
 */
window.stockCount = function ({ say, number, put, load }) {
    const { urls, text, storeId, locale } = window.vendorMenu;
    const GROUP = 200, MOST = 1000000000, KEY = 'waddy_stock_count_' + storeId;
    const $save = $('#count_save'), $status = $('#count_status'), $low = $('#count_low'), $restored = $('#count_restored');
    const counts = new Map(); // product id => typed stock
    let savedLow = null, low = null, saving = false, notes = [];

    /** Arabic digits too; null when it is not a whole number. */
    function whole(typed) {
        const plain = String(typed).trim().replace(/[٠-٩]/g, d => '٠١٢٣٤٥٦٧٨٩'.indexOf(d)).replace(/[,٬]/g, '');
        return /^\d{1,10}$/.test(plain) && Number(plain) <= MOST ? Number(plain) : null;
    }

    // ---- kept in this browser
    function keep() {
        try {
            if (!changes()) return localStorage.removeItem(KEY);
            localStorage.setItem(KEY, JSON.stringify({ at: Date.now(), counts: [...counts], low: low !== savedLow ? low : null }));
        } catch (e) { /* private window or full: the count still works, it is only not kept */ }
    }
    let kept = null;
    try {
        kept = JSON.parse(localStorage.getItem(KEY));
        kept.counts.forEach(([id, stock]) => Number.isInteger(id) && whole(stock) !== null && counts.set(id, whole(stock)));
        low = kept.low;
    } catch (e) { kept = null; }

    const changes = () => counts.size + (low !== null && low !== savedLow ? 1 : 0);

    function changed() {
        keep();
        const n = changes();
        $save.prop('disabled', !n || saving).text(n ? say('menu_count_save', { count: number(n) }) : text.menu_count_no_changes);
        if (!n) $restored.addClass('d-none');
    }

    /** Called with the counts of the whole menu, before its rows are drawn. */
    function shown(summary) {
        savedLow = summary.low_at;
        if (low === null) low = savedLow;
        if (document.activeElement !== $low[0]) $low.val(low);
        $('#count_feed').toggleClass('d-none', !summary.live_feed);
        notes = [];
        if (kept && changes()) {
            const time = new Date(kept.at).toLocaleString(locale, { day: 'numeric', month: 'short', hour: 'numeric', minute: '2-digit', hour12: true });
            $restored.removeClass('d-none').find('span').text(say('menu_count_restored', { time, count: number(changes()) }));
        }
        kept = null;
        changed();
    }

    function row($row, item) {
        const $field = $row.find('[data-count-field]'), $input = $row.find('[data-count-input]'), $note = $row.find('[data-count-note]');
        $field.toggleClass('d-none', item.has_variations);
        $row.find('[data-stock]').toggleClass('d-none', !item.has_variations);
        if (item.has_variations) return;

        const now = () => counts.has(item.id) ? counts.get(item.id) : item.stock;
        const note = () => {
            const n = now(), different = counts.has(item.id);
            $field.toggleClass('changed', different);
            const [words, look] = different ? [say('menu_count_was', { count: number(item.stock) }), 'text-success']
                : n <= 0 ? [text.menu_count_out, 'text-danger'] : n <= low ? [text.menu_count_low, 'text-warning']
                : [say('menu_count_in_system', { count: number(item.stock) }), 'text-muted'];
            $note.text(words).attr('class', 'd-block ' + look);
        };
        const set = n => {
            n === item.stock ? counts.delete(item.id) : counts.set(item.id, n);
            note();
            changed();
        };
        $input.val(now()).attr('aria-label', item.name)
            .on('focus', function () { this.select(); })
            .on('input', function () {
                const n = this.value.trim() === '' ? item.stock : whole(this.value);
                $(this).toggleClass('is-invalid', n === null);
                if (n !== null) set(n);
            })
            .on('blur', function () { $(this).val(now()).removeClass('is-invalid'); })
            .on('keydown', function (e) {
                const step = { Enter: 1, ArrowDown: 1, ArrowUp: -1 }[e.key];
                if (!step) return;
                e.preventDefault();
                const all = $('[data-count-input]:visible').get();
                const next = all[all.indexOf(this) + step];
                if (next) next.focus();
            });
        $field.on('click', '[data-step]', function () {
            set(Math.min(MOST, Math.max(0, now() + Number($(this).data('step')))));
            $input.val(now());
        });
        notes.push(note);
        note();
    }

    $low.on('input', function () {
        const n = whole(this.value);
        $(this).toggleClass('is-invalid', n === null || n > 1000000);
        if (n === null || n > 1000000) return;
        low = n;
        notes.forEach(note => note());
        changed();
    }).on('blur', function () { $(this).val(low).removeClass('is-invalid'); });

    $restored.find('button').on('click', () => {
        counts.clear();
        low = savedLow;
        changed();
        load({ withSummary: false });
    });

    $save.on('click', async () => {
        if (saving || !changes()) return;
        saving = true;
        const all = changes();
        let saved = 0, gone = 0, refusal = '';
        $('#menu_table').addClass('loading');
        const progress = () => {
            changed();
            $status.text(say('menu_count_saving', { done: number(saved + gone), total: number(all) }));
        };
        progress();
        try {
            if (low !== savedLow) {
                savedLow = (await put(urls.lowAlert, { low_at: low })).low_at;
                saved++;
            }
            const list = [...counts];
            for (let i = 0; i < list.length; i += GROUP) {
                const answer = await put(urls.saveStock, { counts: list.slice(i, i + GROUP).map(([id, stock]) => ({ id, stock })) });
                // Typed again while it was being saved: that one is still to do.
                answer.saved.forEach(item => counts.get(item.id) === item.stock && counts.delete(item.id));
                answer.failed.forEach(item => counts.delete(item.id));
                saved += answer.saved.length;
                gone += answer.failed.length;
                progress();
            }
        } catch (xhr) {
            const errors = xhr && xhr.responseJSON && xhr.responseJSON.errors;
            refusal = Array.isArray(errors) && errors[0] ? errors[0].message : say('menu_count_failed', { count: number(changes()) });
        }
        saving = false;
        $status.text(text.menu_count_zero_note);
        changed();
        if (saved) toastr.success(say('menu_count_saved', { count: number(saved) }));
        if (gone) toastr.warning(say('menu_count_gone', { count: number(gone) }));
        if (refusal) toastr.error(refusal);
        load();
    });

    return { shown, row };
};
