// Stores in the admin (AD-5): filters that work at once, the map with the pin, a new store in steps. Forms are sent by the store dashboard's money.js.
(() => {
    'use strict';
    const $ = (selector, from = document) => from.querySelector(selector);
    const changed = (field) => field.dispatchEvent(new Event('input', { bubbles: true }));
    const latin = (words) => words.replace(/[٠-٩]/g, (digit) => '٠١٢٣٤٥٦٧٨٩'.indexOf(digit)).replace(/٫/g, '.');

    // ----------------------------------------------------------------- filters

    const filter = $('[data-filter]');
    filter?.addEventListener('change', (event) => { if (event.target.matches('select')) filter.requestSubmit(); });
    filter?.addEventListener('submit', () => { for (const field of filter.elements) if (!field.value) field.disabled = true; });
    addEventListener('pageshow', () => { for (const field of filter?.elements ?? []) field.disabled = false; });

    // On a phone the open tab may be out of sight.
    const [tabs, open] = [$('.as-tabs'), $('.as-tabs [aria-current]')];
    if (open) tabs.scrollLeft += open.getBoundingClientRect().left + open.offsetWidth / 2 - tabs.getBoundingClientRect().left - tabs.clientWidth / 2;

    // -------------------------------------------------------- questions, password

    document.addEventListener('click', ({ target }) => {
        const show = target.closest?.('[data-show]');
        const make = target.closest?.('[data-password]');
        if (show) {
            const box = document.getElementById(show.dataset.show);
            const open = box.hidden;
            for (const other of document.querySelectorAll('.wb-ask')) other.hidden = true;
            box.hidden = !open;
            if (open) {
                box.scrollIntoView({ block: 'nearest' });
                $('input:not([type=hidden]):not([hidden]), select, button', box).focus();
            }
        } else if (make) {
            const field = make.previousElementSibling;
            const sets = ['ABCDEFGHJKLMNPQRSTUVWXYZ', 'abcdefghijkmnpqrstuvwxyz', '23456789', '!@#%&*?'];
            const pick = (from) => from[crypto.getRandomValues(new Uint32Array(1))[0] % from.length];
            const letters = [...sets.map(pick), ...Array.from({ length: 8 }, () => pick(sets[0] + sets[1] + sets[2]))];
            // mixed, so that the kinds are not always in the same order
            field.value = letters.map((letter) => [crypto.getRandomValues(new Uint32Array(1))[0], letter]).sort((a, b) => a[0] - b[0]).map(([, letter]) => letter).join('');
            changed(field);
            field.select();
        }
    });
    $('[data-other]')?.addEventListener('change', ({ target }) => {
        const other = target.form.elements.other;
        other.hidden = other.disabled = target.value !== '';
        if (!other.hidden) other.focus();
    });

    // ----------------------------------------------------------------- the map

    const place = $('[data-place]');
    let map;
    if (place) {
        const config = JSON.parse(document.getElementById('as-config').textContent);
        const [numbers, latitude, longitude] = [$('[data-at]', place), $('[name=latitude]', place), $('[name=longitude]', place)];
        const said = $('.as-zone', place);
        let pin;
        let round = 0;

        const zone = async (at) => {
            if (!config.zone) return; // a place that nobody delivers to
            const mine = ++round;
            const answer = await fetch(`${config.zone}?latitude=${at[0]}&longitude=${at[1]}`, { headers: { Accept: 'application/json' } }).then((each) => (each.ok ? each.json() : null)).catch(() => null);
            if (mine !== round) return;
            said.hidden = !answer;
            if (!answer) return;
            said.toggleAttribute('data-out', !answer.zone);
            said.textContent = answer.zone ? place.dataset.in.replace(':zone', answer.zone) : place.dataset.out;
        };
        const put = (at, look, typed) => {
            [latitude.value, longitude.value] = at ? at.map((part) => part.toFixed(6)) : ['', ''];
            if (!typed && at) numbers.value = at.map((part) => part.toFixed(6)).join(', ');
            if (at) {
                if (map && !pin) {
                    pin = L.marker(at, { draggable: true, icon: L.divIcon({ className: 'as-pin', iconSize: [0, 0] }), autoPan: true }).addTo(map);
                    pin.on('dragend', () => { const { lat, lng } = pin.getLatLng(); put([lat, lng]); changed(numbers); });
                }
                pin?.setLatLng(at);
                if (look) map?.setView(at, Math.max(map.getZoom(), 14));
                zone(at);
            } else {
                said.hidden = true;
            }
        };
        const read = () => {
            const at = latin(numbers.value).match(/-?\d+(?:\.\d+)?/g)?.map(Number);
            return at?.length === 2 && Math.abs(at[0]) <= 90 && Math.abs(at[1]) <= 180 ? at : null;
        };
        numbers.addEventListener('input', (event) => { if (event.isTrusted) put(read(), true, true); });

        if (window.L) {
            const box = $('.as-map', place);
            map = L.map(box, { scrollWheelZoom: false, attributionControl: true }).setView([30.0444, 31.2357], 10);
            // the grey map has no streets close by, so the detailed one is used
            L.tileLayer('https://server.arcgisonline.com/ArcGIS/rest/services/World_Street_Map/MapServer/tile/{z}/{y}/{x}', { maxZoom: 19, attribution: 'Esri' }).addTo(map);
            const areas = L.featureGroup(config.areas.map((area) => L.polygon(area.at, { color: '#134E4A', weight: 1.5, opacity: .45, fillColor: '#1EF2A0', fillOpacity: .08, interactive: false }))).addTo(map);
            map.on('click', ({ latlng }) => { put([latlng.lat, latlng.lng]); changed(numbers); });
            const look = () => { const at = read(); if (at) map.setView(at, 15); else if (config.areas.length) map.fitBounds(areas.getBounds(), { padding: [10, 10] }); };
            new ResizeObserver(() => { if (box.offsetWidth) { const first = !box.dataset.seen; box.dataset.seen = 1; map.invalidateSize(); if (first) look(); } }).observe(box);
        } else {
            $('.as-map', place).hidden = true; // no map: the numbers still work
        }
        const at = read();
        if (at) put(at, false, true);
    }

    // ------------------------------------------------------ a new store in steps

    const form = document.getElementById('as-new');
    if (form) {
        const pages = [...form.querySelectorAll('[data-page]')];
        const steps = [...document.querySelectorAll('[data-step]')];
        const wrong = $('[role=alert]', form);
        let now = 0;
        const say = (words) => { wrong.textContent = words; wrong.hidden = !words; };
        const go = (step) => {
            now = step;
            pages.forEach((page, index) => { page.hidden = index !== step; });
            steps.forEach((button, index) => {
                if (index === step) button.setAttribute('aria-current', 'step');
                else button.removeAttribute('aria-current');
                button.toggleAttribute('data-done', index < step);
                if (index <= step) button.disabled = false;
            });
            $('[data-back]', form).hidden = step === 0;
            $('[data-next]', form).hidden = step === pages.length - 1;
            $('[data-last]', form).hidden = step !== pages.length - 1;
            scrollTo({ top: 0 });
        };
        /** The first thing this step still needs. */
        const missing = (page) => {
            const kind = $('[name=kind]', page);
            if (kind && !$('[name=kind]:checked', page)) return kind;
            const logo = $('[name=logo]', page);
            if (logo && !logo.files.length) return logo;
            const at = $('[data-at]', page);
            if (at && !form.elements.latitude.value) return at;
            const ones = [...page.querySelectorAll('[data-one]')];
            if (ones.length && ones.every((field) => !field.value.trim())) return ones[0];
            return [...page.querySelectorAll('[required]:not([type=radio])')].find((field) => !field.value.trim());
        };
        const ready = () => {
            const field = missing(pages[now]);
            const name = field && (field.dataset.need ?? $('b', field.closest('label')).textContent);
            say(field ? form.dataset.missing.replace(':name', name) : '');
            field?.focus();
            return !field;
        };
        $('[data-next]', form).addEventListener('click', () => { if (ready()) go(now + 1); });
        $('[data-back]', form).addEventListener('click', () => { say(''); go(now - 1); });
        for (const button of steps) button.addEventListener('click', () => { const step = Number(button.dataset.step); if (step < now || ready()) { say(''); go(step); } });
        // Enter goes on to the next step; only the last one sends.
        document.addEventListener('submit', (event) => {
            if (event.target !== form || (now === pages.length - 1 && ready())) return;
            event.preventDefault();
            event.stopImmediatePropagation();
            if (now < pages.length - 1 && ready()) go(now + 1);
        }, true);
        // The server did not accept something from an earlier step.
        form.addEventListener('wm-wrong', ({ detail }) => {
            const field = detail && form.elements[detail];
            const page = pages.indexOf((field?.[0] ?? field)?.closest('[data-page]'));
            if (page >= 0 && page !== now) go(page);
            if (field?.focus && field.type !== 'hidden') field.focus();
        });
        go(0);
    }
})();
