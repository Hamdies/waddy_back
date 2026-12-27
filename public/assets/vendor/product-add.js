// The short add form at the side of the Products page (RD-3). A barcode or a name that Waddy knows fills in the name and photo.
'use strict';
window.wpAdd = ({ $, ask, say, own, text, config, money, make, digits, readPrice, readWhole, load, later, failed, find }) => {
    const { urls } = config;
    const side = $('wp-add');
    const form = $('wp-add-form');
    const field = (name) => form.elements[name];
    const at = (part) => form.querySelector(`[data-${part}]`);
    let known = null; // the catalogue product that was chosen
    let copy = null; // the product this one is a copy of
    let photo = null; // the picked photo, made smaller
    let saving = false;
    let added = 0;

    const wrong = (name, words) => {
        const line = form.querySelector(`[data-wrong="${name}"]`) || form.querySelector('[data-wrong=refused]');
        line.textContent = words || '';
        line.hidden = !words;
        const input = name === 'image' ? $('wp-file') : field(name);
        if (input?.setAttribute) {
            input.toggleAttribute('aria-invalid', !!words);
            if (words) input.setAttribute('aria-describedby', line.id);
            else input.removeAttribute('aria-describedby');
        }
        if (words) line.closest('details')?.setAttribute('open', '');
    };
    const right = () => { for (const line of form.querySelectorAll('[data-wrong]')) wrong(line.dataset.wrong, ''); };

    // ---- photo
    const showPhoto = (address) => {
        const image = at('file').querySelector('img');
        image.hidden = !address;
        if (address) image.src = address;
        at('file').querySelector('i').hidden = !!address;
        at('file').querySelector('span').textContent = address ? text.add_photo_change : text.add_photo_do;
    };
    // Phones take photos of many megabytes; customers see at most 1200 dots.
    const small = async (file) => {
        const picture = await createImageBitmap(file);
        const scale = Math.min(1, 1200 / Math.max(picture.width, picture.height));
        const paper = Object.assign(document.createElement('canvas'), { width: Math.max(1, Math.round(picture.width * scale)), height: Math.max(1, Math.round(picture.height * scale)) });
        const draw = paper.getContext('2d');
        draw.fillStyle = '#fff';
        draw.fillRect(0, 0, paper.width, paper.height);
        draw.drawImage(picture, 0, 0, paper.width, paper.height);
        return new Promise((done) => { paper.toBlob(done, 'image/jpeg', 0.86); });
    };
    const takePhoto = async (file) => {
        if (!file) return;
        wrong('image', '');
        try {
            photo = await small(file);
        } catch {
            photo = null;
            return wrong('image', text.add_photo_wrong);
        }
        showPhoto(URL.createObjectURL(photo));
    };
    $('wp-file').addEventListener('change', () => takePhoto($('wp-file').files[0]));
    at('file').addEventListener('dragover', (event) => event.preventDefault());
    at('file').addEventListener('drop', (event) => { event.preventDefault(); takePhoto(event.dataTransfer.files[0]); });
    form.addEventListener('paste', (event) => {
        const file = [...event.clipboardData.files].find((one) => one.type.startsWith('image/'));
        if (file && !known) { event.preventDefault(); takePhoto(file); }
    });

    // ---- the Waddy catalogue
    const choose = (product) => {
        known = product;
        form.classList.toggle('wp-is-known', !!product);
        at('known').hidden = !product;
        at('suggest').hidden = true;
        if (!product) return;
        const image = at('known').querySelector('img');
        image.hidden = !product.image;
        if (product.image) image.src = product.image;
        at('known').querySelector('b').textContent = product.name;
        right();
        field('price').focus();
    };
    let round = 0;
    const lookUp = async () => {
        const typed = digits(field('barcode').value);
        const mine = ++round;
        at('show-mine').hidden = true;
        wrong('barcode', '');
        const said = at('scan-said');
        said.textContent = text.add_barcode_about;
        if (!typed) return known?.scanned && choose(null);
        try {
            const answer = await ask(`${urls.known}?barcode=${encodeURIComponent(typed)}`);
            if (mine !== round) return;
            if (known?.scanned && !answer.product) choose(null);
            if (!answer.barcode) return wrong('barcode', text.add_barcode_wrong);
            if (answer.mine) {
                said.textContent = say('add_barcode_mine', { name: own(answer.mine.name) });
                at('show-mine').hidden = false;
                at('show-mine').onclick = () => { side.close(); find(typed); };
            } else if (answer.product) choose({ ...answer.product, scanned: true });
            else {
                said.textContent = text.add_barcode_new;
                if (document.activeElement === field('barcode')) field('name').focus();
            }
        } catch (error) { if (mine === round) failed(error); }
    };
    let wait;
    field('barcode').addEventListener('input', () => {
        clearTimeout(wait);
        if (digits(field('barcode').value).length >= 6 || !field('barcode').value) wait = setTimeout(lookUp, 350);
    });
    // A scanner types the number and then Enter.
    field('barcode').addEventListener('keydown', (event) => {
        if (event.key !== 'Enter' || event.isComposing) return;
        event.preventDefault();
        clearTimeout(wait);
        lookUp();
    });
    at('unknown').addEventListener('click', () => { choose(null); field('name').focus(); });

    let asked = 0;
    let naming;
    const suggest = async () => {
        const mine = ++asked;
        const typed = field('name').value.trim();
        if (typed.length < 3 || copy) { at('suggest').hidden = true; return; }
        try {
            const { products } = await ask(`${urls.known}?name=${encodeURIComponent(typed)}`);
            if (mine !== asked || known) return;
            at('suggest').hidden = !products.length;
            at('suggest').querySelector('div').replaceChildren(...products.map((product) => {
                const button = make('button', '', { type: 'button' });
                button.append(Object.assign(new Image(40, 40), { alt: '', src: product.image }), make('span', product.name));
                button.addEventListener('click', () => choose(product));
                return button;
            }));
        } catch { /* only a help */ }
    };
    field('name').addEventListener('input', () => { clearTimeout(naming); naming = setTimeout(suggest, 350); });

    // ---- saving
    const problems = () => {
        const found = [];
        const need = (name, bad, words) => bad && found.push([name, words]);
        const optional = (name, read, words) => field(name) && field(name).value.trim() !== '' && need(name, read(field(name).value) === null, words);
        if (!known) {
            need('image', config.photoNeeded && !photo && !copy?.image, text.add_photo_required);
            need('name', !field('name').value.trim(), text.add_required);
            need('category_id', !field('category_id').value, text.add_required);
        }
        need('price', !field('price').value.trim(), text.add_required);
        optional('price', readPrice, text.not_a_price);
        optional('stock', readWhole, text.not_a_stock);
        return found;
    };
    const save = async (again) => {
        if (saving) return;
        right();
        const found = problems();
        if (found.length) {
            for (const [name, words] of found) wrong(name, words);
            (found[0][0] === 'image' ? $('wp-file') : field(found[0][0])).focus();
            return;
        }
        const body = new FormData(form);
        for (const name of ['barcode', 'price', 'stock', 'discount', 'max']) if (body.has(name)) body.set(name, digits(body.get(name)));
        if (known) body.set('catalog_id', known.id);
        else if (copy) body.set('copy_of', copy.id);
        if (photo && !known) body.set('image', photo, 'photo.jpg');
        const buttons = [form.querySelector('footer .wp-go'), at('next')];
        saving = true;
        for (const button of buttons) button.disabled = true;
        try {
            const done = await ask(urls.save, { method: 'POST', body });
            const name = known?.name || field('name').value.trim();
            const category = field('category_id').value;
            added++;
            start();
            if (again) {
                field('category_id').value = category;
                field('barcode').focus();
            } else side.close();
            wdToast(say(done.waiting ? 'add_waiting' : 'add_done', { name: own(name) }));
        } catch (error) {
            const errors = error.said?.errors;
            if (!errors) failed(error);
            else {
                for (const { code, message } of errors) wrong(code, message);
                form.querySelector('[aria-invalid]')?.focus();
            }
        }
        saving = false;
        for (const button of buttons) button.disabled = false;
    };
    form.addEventListener('submit', (event) => { event.preventDefault(); save(false); });
    at('next').addEventListener('click', () => save(true));

    // Closing keeps what was typed. The list is read again only when something was added.
    side.addEventListener('close', () => { if (added) { added = 0; load(); later(); } });
    side.addEventListener('click', (event) => { if (event.target === side || event.target.closest('[data-close]')) side.close(); });

    /** An empty form. */
    const start = () => {
        form.reset();
        round++;
        asked++;
        [copy, photo] = [null, null];
        choose(null);
        right();
        showPhoto(null);
        at('show-mine').hidden = true;
        at('scan-said').textContent = text.add_barcode_about;
        at('choices-note').hidden = true;
        if (at('has-stock')) at('has-stock').hidden = false;
        at('more-details').open = false;
        $('wp-add-title').textContent = text.add_title;
    };

    /** from: { copy: row } or { barcode } */
    return async (from = {}) => {
        if (from.copy) {
            let source;
            try {
                source = await ask(`${urls.source}?id=${from.copy.id}`);
            } catch (error) { return failed(error); }
            start();
            copy = source;
            $('wp-add-title').textContent = say('add_copy_title', { name: own(source.name) });
            for (const name of ['name', 'category_id', 'unit_id', 'description', 'discount', 'max', 'from', 'to']) if (field(name) && source[name]) field(name).value = source[name];
            field('price').value = money(source.price);
            for (const [code, name] of Object.entries(source.names)) if (field(`names[${code}]`)) field(`names[${code}]`).value = name;
            for (const name of ['veg', 'prescription']) if (field(name)) field(name).checked = !!source[name];
            for (const box of form.querySelectorAll('[name="taxes[]"]')) box.checked = source.taxes.map(Number).includes(Number(box.value));
            showPhoto(source.image);
            at('choices-note').hidden = !from.copy.has_variations;
            if (at('has-stock')) at('has-stock').hidden = from.copy.has_variations;
            // The other language's name has to change with this one.
            at('more-details').open = Object.keys(source.names).length > 0;
        } else if (copy || from.barcode) start();
        side.showModal();
        side.scrollTop = 0;
        if (from.barcode) {
            field('barcode').value = from.barcode;
            lookUp();
        } else if (from.copy) {
            field('name').focus();
            field('name').select();
        } else field('barcode').focus();
    };
};
