// Zones (AD-8): the map of all of them, drawing a border, and the window that raises the fee.
(() => {
    'use strict';
    const areas = JSON.parse(document.getElementById('as-config')?.textContent ?? '{}').areas ?? [];
    const open = (box) => {
        const map = L.map(box, { scrollWheelZoom: false }).setView([30.0444, 31.2357], 11);
        L.tileLayer('https://server.arcgisonline.com/ArcGIS/rest/services/World_Street_Map/MapServer/tile/{z}/{y}/{x}', { maxZoom: 19, attribution: 'Esri' }).addTo(map);
        new ResizeObserver(() => map.invalidateSize()).observe(box);
        return map;
    };
    const look = (area) => ({ color: area.on ? '#134E4A' : '#6B7F7B', weight: 2, dashArray: area.on ? null : '6 6', fillColor: area.on ? '#1EF2A0' : '#6B7F7B', fillOpacity: .16 });

    const all = document.getElementById('zn-all');
    if (all && window.L && areas.length) {
        const map = open(all);
        const shapes = L.featureGroup(areas.map((area) => L.polygon(area.at, look(area))
            .bindTooltip(Object.assign(document.createElement('bdi'), { textContent: area.name }), { permanent: true, direction: 'center', className: area.on ? 'zn-name' : 'zn-name zn-shut' })
            .on('click', () => document.getElementById(`zone-${area.id}`)?.scrollIntoView({ block: 'center', behavior: 'smooth' })))).addTo(map);
        map.fitBounds(shapes.getBounds(), { padding: [16, 16] });
    } else if (all) all.hidden = true;

    // ---------------------------------------------------------------- the border
    const place = document.getElementById('area');
    if (place) {
        const kept = place.querySelector('[name=area]');
        const numbers = place.querySelector('[data-numbers]');
        const count = place.querySelector('[data-corners]');
        const [undo, clear] = ['undo', 'clear'].map((what) => place.querySelector(`[data-${what}]`));
        const box = document.getElementById('zn-draw');
        const before = [];
        let corners = JSON.parse(kept.value);
        let map;
        let shape;
        let handles;

        const say = () => {
            kept.value = JSON.stringify(corners);
            count.textContent = count.dataset.one.replace(':count', corners.length);
            undo.disabled = !before.length;
            clear.disabled = !corners.length;
        };
        const draw = () => {
            say();
            if (!map) return;
            shape.setLatLngs(corners);
            handles.clearLayers();
            const handle = (at, kind, size) => L.marker(at, { draggable: true, icon: L.divIcon({ className: kind, iconSize: [size, size] }), keyboard: false }).addTo(handles);
            corners.forEach((corner, index) => {
                const mark = handle(corner, 'zn-corner', 30);
                mark.on('drag', ({ latlng }) => shape.setLatLngs(corners.map((one, i) => (i === index ? latlng : one))));
                mark.on('dragend', () => change(corners.map((one, i) => (i === index ? at(mark.getLatLng()) : one))));
                mark.on('click', () => change(corners.filter((_, i) => i !== index)));
                if (corners.length < 3 || corners.length > 80) return;
                const next = corners[(index + 1) % corners.length];
                const middle = handle([(corner[0] + next[0]) / 2, (corner[1] + next[1]) / 2], 'zn-middle', 26);
                const more = (point) => [...corners.slice(0, index + 1), point, ...corners.slice(index + 1)];
                middle.on('drag', ({ latlng }) => shape.setLatLngs(more(latlng)));
                middle.on('dragend', () => change(more(at(middle.getLatLng()))));
                middle.on('click', () => change(more(at(middle.getLatLng()))));
            });
        };
        const at = ({ lat, lng }) => [lat, lng].map((number) => Number(number.toFixed(7)));
        const write = () => { numbers.value = corners.map((corner) => corner.join(', ')).join('\n'); };
        const change = (next, typed = false) => {
            before.push(corners);
            corners = next;
            draw();
            if (!typed) write();
            kept.dispatchEvent(new Event('input', { bubbles: true }));
        };
        // A new corner goes into the line that is closest to it.
        const nearest = (point) => {
            if (corners.length < 3) return corners.length;
            const spots = corners.map((corner) => map.latLngToLayerPoint(corner));
            const far = spots.map((spot, i) => L.LineUtil.pointToSegmentDistance(map.latLngToLayerPoint(point), spot, spots[(i + 1) % spots.length]));
            return far.indexOf(Math.min(...far)) + 1;
        };

        if (window.L) {
            map = open(box);
            for (const area of areas) L.polygon(area.at, { ...look({}), weight: 1, interactive: false }).addTo(map);
            shape = L.polygon(corners, { color: '#134E4A', weight: 3, fillColor: '#1EF2A0', fillOpacity: .25, interactive: false }).addTo(map);
            handles = L.layerGroup().addTo(map);
            map.on('click', ({ latlng }) => { const spot = nearest(latlng); change([...corners.slice(0, spot), at(latlng), ...corners.slice(spot)]); });
            const seen = corners.length ? [corners] : areas.map((area) => area.at);
            if (seen.length) map.fitBounds(L.latLngBounds(seen.flat()), { padding: [20, 20] });
        } else {
            box.hidden = true; // no map: the numbers still work
            place.querySelector('details').open = true;
        }
        numbers.addEventListener('input', (event) => {
            event.stopPropagation();
            const digits = numbers.value.replace(/[٠-٩]/g, (digit) => '٠١٢٣٤٥٦٧٨٩'.indexOf(digit)).replace(/٫/g, '.');
            change(digits.split('\n').map((line) => line.match(/-?\d+(?:\.\d+)?/g)?.map(Number)).filter((corner) => corner?.length === 2), true);
        });
        undo.addEventListener('click', () => {
            corners = before.pop();
            draw();
            write();
            kept.dispatchEvent(new Event('input', { bubbles: true }));
        });
        clear.addEventListener('click', () => change([]));
        draw();
    }

    // ------------------------------------------------------- what is wrong, shown
    document.querySelector('.zn-form')?.addEventListener('wm-wrong', ({ detail }) => {
        const field = detail && document.querySelector('.zn-form').elements[detail];
        const spot = detail === 'area' ? place : field?.closest?.('.ws-row, .wm-field') ?? document.getElementById(detail);
        field?.focus?.({ preventScroll: true });
        spot?.scrollIntoView({ block: 'center' });
    });

    // --------------------------------------------------------------- raise the fee
    const rise = document.getElementById('zn-rise');
    if (!rise) return;
    const form = rise.querySelector('form');
    const sync = () => {
        const when = form.elements.when.value;
        for (const part of form.querySelectorAll('[data-for]')) {
            part.hidden = !part.dataset.for.split(' ').includes(when);
            if (part.matches('fieldset')) part.disabled = part.hidden;
        }
    };
    form.addEventListener('change', sync);
    document.addEventListener('click', ({ target }) => {
        const button = target.closest?.('[data-rise]');
        if (!button) return;
        const { url, zone, has, old, fill } = JSON.parse(button.dataset.rise);
        form.reset();
        form.action = url;
        form.querySelector('[role=alert]').hidden = true;
        form.querySelector('[data-zone]').textContent = zone;
        const title = document.getElementById('zn-rise-title');
        title.textContent = title.dataset[old ? 'old' : 'new'];
        form.querySelector('[data-choice=now]').hidden = !!old; // one that exists already has its times
        for (const name of ['title_en', 'title_ar', 'note_en', 'note_ar', 'type', 'price', 'when', 'from', 'until', 'start', 'end']) if (fill[name] != null) form.elements[name].value = fill[name];
        for (const tick of form.querySelectorAll('[name="kinds[]"]')) {
            const id = Number(tick.value);
            tick.closest('label').hidden = tick.disabled = !has.includes(id);
            tick.checked = fill.kinds ? fill.kinds.includes(id) : true;
        }
        for (const tick of form.querySelectorAll('[name="days[]"]')) tick.checked = fill.days?.includes(tick.value) ?? false;
        sync();
        rise.showModal();
        form.elements.price.focus();
    });
})();
