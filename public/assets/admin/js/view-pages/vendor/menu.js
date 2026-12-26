"use strict";

/**
 * VD-3: the dashboard's product list. Works like the store app's Menu tab:
 * counts come from one summary, rows in pages of 50, and "all in this list"
 * is sent as the filters plus the number of products the store confirmed.
 */
$(function () {
    const { urls, text, locale, timezone, noImage } = window.vendorMenu;
    const PER_PAGE = 50;
    const $id = id => $('#menu_' + id);
    const number = n => Number(n).toLocaleString('en');
    const say = (key, values = {}) => Object.keys(values).reduce((s, k) => s.split(':' + k).join(values[k]), text[key]);

    // ---- what is shown; also kept in the address, so "back" and reload return here
    const asked = new URLSearchParams(location.search);
    const whole = key => /^\d+$/.test(asked.get(key) || '') ? Number(asked.get(key)) : null;
    const state = {
        category: whole('category_id'), sub: whole('sub_category_id'),
        filter: ['available', 'low', 'out'].includes(asked.get('filter')) ? asked.get('filter') : 'all',
        type: ['veg', 'non_veg'].includes(asked.get('type')) ? asked.get('type') : 'all',
        search: (asked.get('search') || '').trim(), page: Math.max(1, whole('page') || 1),
    };
    let summary = null, rows = [], total = 0;
    let summaryOf = null;  // the search and type the summary was counted for
    let round = 0;         // answers to an older question are dropped
    let busy = false;      // one change at a time
    let picked = new Map(); // id => row
    let everything = false; // "all in this list"; picked then holds the ones left out

    function rule() {
        const out = {};
        if (state.category !== null) out.category_id = state.category;
        if (state.sub !== null) out.sub_category_id = state.sub;
        if (state.filter !== 'all') out.filter = state.filter;
        if (state.type !== 'all') out.type = state.type;
        if (state.search) out.search = state.search;
        return out;
    }

    /** The counts of what is chosen on the left, whatever the filter button. */
    function counts() {
        const category = state.category === null ? summary : summary.categories.find(c => c.id === state.category);
        const chosen = state.sub === null || !category ? category : category.subs.find(s => s.id === state.sub);
        return chosen || { total: 0, available: 0, low: 0, out: 0 };
    }

    // ---------------------------------------------------------------- loading

    function load({ withSummary = true } = {}) {
        const mine = ++round;
        const params = rule();
        if (state.page > 1) params.page = state.page;
        history.replaceState(null, '', location.pathname + (Object.keys(params).length ? '?' + $.param(params) : ''));
        $('#menu_table').addClass('loading');
        if (!rows.length) message(text.menu_loading);

        const list = $.getJSON(urls.items, params);
        const wanted = state.search + '|' + state.type;
        const counted = withSummary || summaryOf !== wanted
            ? $.getJSON(urls.summary, { search: state.search || undefined, type: state.type === 'all' ? undefined : state.type }) : null;
        return $.when(list, counted).done((a, b) => {
            if (mine !== round) return;
            if (b) [summary, summaryOf] = [b[0], wanted];
            [rows, total] = [a[0].items, a[0].total];
            // The last product of the last page can go, e.g. after switching it on under "Out".
            if (!rows.length && total && state.page > 1) {
                state.page = Math.ceil(total / PER_PAGE);
                load({ withSummary: false });
                return;
            }
            show();
        }).fail(() => {
            if (mine !== round) return;
            rows = [];
            $('#menu_rows').empty();
            message(text.menu_load_failed, true);
        }).always(() => mine === round && $('#menu_table').removeClass('loading'));
    }

    function message(words, retry = false) {
        $id('message').toggleClass('d-none', !words).find('h5').text(words || '');
        $id('retry').toggleClass('d-none', !retry);
        $id('table').toggleClass('d-none', !!words);
        $id('footer').toggleClass('d-none', !!words);
        $id('actions').toggleClass('d-none', !!words);
    }

    // ---------------------------------------------------------------- showing

    function show() {
        $id('total').text(number(summary.total));
        showCategories();
        const now = counts();
        $id('filters').find('[data-filter]').each(function () {
            const filter = $(this).data('filter');
            $(this).toggleClass('active', filter === state.filter).attr('aria-pressed', filter === state.filter)
                .toggleClass('d-none', filter === 'low' && summary.low_at === null).toggleClass('attention', filter === 'low' && now.low > 0)
                .find('[data-count]').text(number(now[filter === 'all' ? 'total' : filter]));
        });
        message(rows.length ? '' : state.search ? text.menu_empty_search : text.menu_empty);
        if (count) count.shown(summary);
        $('#menu_rows').empty().append(rows.map(rowOf));
        showPages();
        showSelection();
    }

    const nameOf = category => category.name === null ? text.menu_other : category.name;

    function showCategories() {
        const all = [{ id: null, name: text.menu_all_categories, total: summary.total, out: summary.out }, ...summary.categories];
        $id('categories').empty().append(all.map(c => $('<button type="button" class="list-group-item">')
            .toggleClass('active', c.id === state.category).attr('aria-pressed', c.id === state.category)
            .append($('<span>').text(nameOf(c)),
                $('<small>').text(number(c.total) + (c.out ? ' · ' + say('menu_group_out', { count: number(c.out) }) : '')))
            .on('click', () => go({ category: c.id, sub: null }))));
        const option = (value, label, chosen) => $('<option>').val(value).text(label).prop('selected', chosen);
        $id('category').empty().append(all.map(c => option(c.id === null ? '' : c.id, `${nameOf(c)} (${number(c.total)})`, c.id === state.category)));

        const category = summary.categories.find(c => c.id === state.category);
        const subs = category ? category.subs : [];
        $id('sub').toggleClass('d-none', !subs.length && state.sub === null).empty()
            .append(option('', text.menu_all_subs, state.sub === null), subs.map(s => option(s.id, `${s.name} (${number(s.total)})`, s.id === state.sub)));
    }

    function rowOf(row) {
        const $row = $(document.getElementById('menu_row').content.firstElementChild.cloneNode(true));
        const link = kind => urls[kind].replace('-id-', row.id);
        const at = $part => $row.find(`[data-${$part}]`);
        $row.toggleClass('off', !row.status);
        at('check').attr('id', 'menu_check_' + row.id).prop('checked', isPicked(row)).on('change', () => pick(row));
        at('check-label').attr('for', 'menu_check_' + row.id);
        at('view').attr('href', link('view'));
        at('image').on('error', function () { $(this).off('error').attr('src', noImage); }).attr('src', row.thumb || row.image || noImage);
        at('name').text(row.name);
        at('category').text(row.category_name || text.menu_other);
        const note = noteOf(row);
        at('note').text(note ? note.words : '').addClass(note ? note.look : '');
        at('stock-text').text(number(row.stock));
        at('stock').on('click', () => openStock(row));
        at('price').text(row.price_text);
        at('tax').text(row.taxes.join(', '));
        at('recommended').prop('checked', !!row.recommended).on('change', function () { recommend(row, this); });
        at('on').prop('checked', !!row.status).on('change', function () {
            this.checked = !!row.status; // moves when it is saved
            row.status ? askOut([row], 1) : change({ ids: [row.id] }, true, row);
        });
        at('edit').attr('href', link('edit'));
        at('delete').on('click', () => remove(row, link('delete')));
        if (count) count.row($row, row);
        return $row;
    }

    function when(iso) {
        return new Date(iso).toLocaleString(locale, { timeZone: timezone, day: 'numeric', month: 'short', hour: 'numeric', minute: '2-digit', hour12: true });
    }

    function noteOf(row) {
        if (!row.status) {
            const words = row.available_again_at ? say('menu_back_on_date', { time: when(row.available_again_at) })
                : row.unavailable_since ? say('menu_out_since', { time: when(row.unavailable_since) }) : text.menu_hidden_until_on;
            return { words, look: 'text-danger' };
        }
        if (summary.low_at === null || row.stock > summary.low_at) return null;
        return { words: row.stock > 0 ? say('menu_only_left', { count: number(row.stock) }) : text.menu_no_stock, look: 'text-warning' };
    }

    function showPages() {
        const last = Math.max(1, Math.ceil(total / PER_PAGE)), from = (state.page - 1) * PER_PAGE + 1;
        $id('range').text(say('menu_range', { from: number(from), total: number(total), to: number(Math.min(total, from + PER_PAGE - 1)) }));
        const near = [...new Set([1, state.page - 1, state.page, state.page + 1, last])].filter(p => p >= 1 && p <= last).sort((a, b) => a - b);
        const items = [];
        near.forEach((page, i) => {
            if (i && page - near[i - 1] > 1) items.push($('<li class="page-item disabled"><span class="page-link">…</span></li>'));
            items.push($('<li class="page-item">').toggleClass('active', page === state.page)
                .append($('<button type="button" class="page-link">').text(number(page)).on('click', () => {
                    state.page = page;
                    load({ withSummary: false }).done(() => window.scrollTo({ top: 0 }));
                })));
        });
        $id('pages').empty().append(last > 1 ? items : []);
    }

    /** Another list: starts at its first page with nothing selected. */
    function go(change) {
        Object.assign(state, change, { page: 1 });
        clear();
        return load({ withSummary: false });
    }

    // -------------------------------------------------------------- selecting

    const isPicked = row => everything ? !picked.has(row.id) : picked.has(row.id);

    function clear() {
        picked = new Map();
        everything = false;
    }

    function pick(row) {
        picked.has(row.id) ? picked.delete(row.id) : picked.set(row.id, row);
        showSelection();
    }

    /** How many products a switch would change: only the ones not already so. */
    function wouldChange(on) {
        const differ = [...picked.values()].filter(row => !!row.status !== on).length;
        if (!everything) return differ;
        const now = counts();
        const matching = on ? (['all', 'out'].includes(state.filter) ? now.out : 0)
            : state.filter === 'out' ? 0 : state.filter === 'low' ? now.low : now.available;
        return matching - differ;
    }

    function showSelection() {
        const selected = everything ? total - picked.size : picked.size;
        const here = rows.filter(isPicked).length;
        $id('check_page').prop('checked', rows.length > 0 && here === rows.length).prop('indeterminate', here > 0 && here < rows.length);
        $id('selected').text(selected ? say('menu_selected', { count: number(selected) }) : text.menu_select_page);
        $id('select_all').toggleClass('d-none', !(selected && total > rows.length))
            .text(everything ? text.menu_clear : say('menu_select_all_of', { count: number(total) }));
        const [on, off] = [wouldChange(true), wouldChange(false)];
        $id('bulk').toggleClass('d-none', !selected);
        $id('bulk_on').toggleClass('d-none', !on).text(say('menu_turn_on_count', { count: number(on) }));
        $id('bulk_off').toggleClass('d-none', !off).text(say('menu_mark_out_count', { count: number(off) }));
        rows.forEach(row => $('#menu_check_' + row.id).prop('checked', isPicked(row)));
    }

    $id('check_page').on('change', function () {
        const on = this.checked;
        rows.forEach(row => isPicked(row) !== on && (picked.has(row.id) ? picked.delete(row.id) : picked.set(row.id, row)));
        showSelection();
    });
    $id('select_all').on('click', () => {
        const all = !everything;
        clear();
        everything = all;
        showSelection();
    });
    $id('bulk_on').on('click', () => {
        const count = wouldChange(true);
        ask(say('menu_turn_on_title', { count: number(count) }), listName(), say('menu_turn_on_count', { count: number(count) }), true, () => change(target(true, count), true));
    });
    $id('bulk_off').on('click', () => askOut(everything ? [] : [...picked.values()].filter(r => r.status), wouldChange(false)));

    /** What to send: the ids, or the list itself narrowed to the products that change. */
    function target(on, count) {
        const differ = [...picked.values()].filter(row => !!row.status !== on).map(row => row.id);
        if (!everything) return { ids: differ };
        return { all: { ...rule(), filter: on ? 'out' : state.filter === 'low' ? 'low' : 'available' }, except: differ, expected: count };
    }

    function listName() {
        if (!everything) {
            const names = [...picked.values()].map(r => r.name);
            return names.slice(0, 3).join(' · ') + (names.length > 3 ? ' · +' + number(names.length - 3) : '');
        }
        const category = summary.categories.find(c => c.id === state.category);
        const sub = category && category.subs.find(s => s.id === state.sub);
        return [category ? nameOf(category) : text.menu_all_categories, sub && sub.name, state.search && `"${state.search}"`].filter(Boolean).join(' · ');
    }

    // --------------------------------------------------------------- changing

    let confirmed = null;

    function ask(title, words, button, on, then) {
        $id('confirm_title').text(title);
        $id('confirm_text').text(words);
        $id('for').toggleClass('d-none', on);
        $('input[name="menu_for"][value="2h"]').prop('checked', true);
        $id('confirm_yes').text(button).toggleClass('btn--primary', on).toggleClass('btn-danger', !on);
        confirmed = then;
        $id('confirm').modal('show');
    }
    $id('confirm_yes').on('click', () => {
        $id('confirm').modal('hide');
        const then = confirmed;
        confirmed = null;
        if (then) then($('input[name="menu_for"]:checked').val());
    });

    function askOut(list, count) {
        const one = list.length === 1 ? list[0] : null;
        const what = one ? { ids: [one.id] } : target(false, count);
        ask(one ? say('menu_mark_out_one', { name: one.name }) : say('menu_mark_out_title', { count: number(count) }),
            (one ? '' : listName() + '. ') + text.menu_for_how_long, one ? text.menu_mark_out : say('menu_mark_out_count', { count: number(count) }),
            false, time => change(what, false, one, time));
    }

    const put = (url, data) => $.ajax({ url, method: 'PUT', contentType: 'application/json', data: JSON.stringify(data),
        headers: { 'X-CSRF-TOKEN': $('meta[name="csrf-token"]').attr('content'), Accept: 'application/json' } });

    function refused(xhr) {
        const answer = xhr.responseJSON || {};
        toastr.error(answer.matching !== undefined ? say('menu_list_changed', { count: number(answer.matching) })
            : answer.errors && answer.errors[0] ? answer.errors[0].message : text.menu_change_failed);
        load();
    }

    function change(what, on, one = null, time = 'manual', undo = false) {
        if (busy) return;
        busy = true;
        hideToast();
        $('#menu_table').addClass('loading');
        put(urls.status, { ...what, status: on, for: time }).done(answer => {
            const ids = answer.changed_ids;
            clear();
            load();
            if (undo) return toast(text.menu_undone);
            if (!ids.length) return;
            const words = one ? say(on ? 'menu_on_toast' : 'menu_hidden_toast', { name: one.name })
                : say(on ? 'menu_bulk_on_toast' : 'menu_bulk_off_toast', { count: number(ids.length) });
            toast(words, () => change({ ids }, !on, null, 'manual', true));
        }).fail(refused).always(() => { busy = false; });
    }

    function recommend(row, box) {
        const on = box.checked;
        box.disabled = true;
        put(urls.recommended, { id: row.id, recommended: on }).done(() => { row.recommended = on ? 1 : 0; })
            .fail(xhr => { box.checked = !on; refused(xhr); }).always(() => { box.disabled = false; });
    }

    let toastTimer = null;
    function toast(words, undo) {
        clearTimeout(toastTimer);
        $id('toast').removeClass('d-none').find('span').text(words);
        $id('toast').find('button').toggleClass('d-none', !undo).off('click').on('click', () => undo && undo());
        toastTimer = setTimeout(hideToast, undo ? 10000 : 3000);
    }
    function hideToast() {
        clearTimeout(toastTimer);
        $id('toast').addClass('d-none');
    }

    function remove(row, url) {
        Swal.fire({
            text: say('menu_delete_confirm', { name: row.name }), type: 'warning', showCancelButton: true, reverseButtons: true,
            confirmButtonColor: '#d33', confirmButtonText: text.yes, cancelButtonText: text.no,
        }).then(answer => answer.value && $id('delete').attr('action', url).trigger('submit'));
    }

    function openStock(row) {
        $.getJSON(urls.stock, { id: row.id }).done(data => {
            $('.rest-part').html(data.view);
            window.update_qty();
            $('#update-quantity').modal('show');
        }).fail(refused);
    }
    // Used by the stock window: with choices, the total is the sum of their stock.
    window.update_qty = function () {
        const $parts = $('#update-quantity input[name^="stock_"]');
        const $sum = $('#update-quantity input[name="current_stock"]').prop('readonly', $parts.length > 0);
        if ($parts.length) $sum.val($parts.get().reduce((n, part) => n + (parseInt(part.value) || 0), 0));
    };

    // ---------------------------------------------------------------- filters

    $id('filters').on('click', '[data-filter]', function () { go({ filter: $(this).data('filter') }); });
    $id('category').on('change', function () { go({ category: this.value === '' ? null : Number(this.value), sub: null }); });
    $id('sub').on('change', function () { go({ sub: this.value === '' ? null : Number(this.value) }); });
    $id('type').val(state.type).on('change', function () { go({ type: this.value }); });
    let typing = null;
    $id('search').val(state.search).on('input', function () {
        clearTimeout(typing);
        typing = setTimeout(() => {
            const search = this.value.trim();
            if (search !== state.search) go({ search });
        }, 350);
    });
    $id('retry').on('click', () => load());

    // The stock count page: this list, with a field to type in on every row.
    const count = window.vendorMenu.counting ? window.stockCount({ say, number, put, load }) : null;

    load();
});
