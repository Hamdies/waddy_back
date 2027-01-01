// Signing in to the dashboard (RD-9): one step of the page at a time; each form is sent in place.
(() => {
    'use strict';
    const $ = (id) => document.getElementById(id);
    const { words, step: first } = JSON.parse($('si-config').textContent);
    const steps = [...document.querySelectorAll('[data-step]')];
    // Only who signed in here last and how, never a password.
    const memory = {
        get() { try { return JSON.parse(localStorage.getItem('wd-sign-in')) ?? {}; } catch { return {}; } },
        set(values) { try { localStorage.setItem('wd-sign-in', JSON.stringify({ ...this.get(), ...values })); } catch { /* private window */ } },
    };

    const say = (form, message = '') => {
        const wrong = form.querySelector('.si-wrong');
        wrong.textContent = message;
        wrong.hidden = !message;
        for (const field of form.querySelectorAll('input:not([type=hidden], [type=checkbox])')) message ? field.setAttribute('aria-invalid', 'true') : field.removeAttribute('aria-invalid');
    };
    const show = (name) => {
        for (const one of steps) one.hidden = one.dataset.step !== name;
        const now = steps.find((one) => one.dataset.step === name);
        for (const form of now.querySelectorAll('form')) say(form);
        const field = [...now.querySelectorAll('input:not([type=hidden], [type=checkbox])')].find((one) => !one.value) ?? now.querySelector('button.si-other, .si-go');
        field?.focus();
    };
    // The browser's own "back" goes one step back, not off the page.
    const go = (name) => {
        $('si-said').hidden = true;
        if (history.state?.step !== name) history.pushState({ step: name }, '');
        show(name);
    };
    window.addEventListener('popstate', ({ state }) => show(state?.step ?? steps[0].dataset.step));

    const token = () => document.querySelector('meta[name=csrf-token]');
    const post = async (url, data, again = true) => {
        const answer = await fetch(url, { method: 'POST', body: data, headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest', 'X-CSRF-TOKEN': token().content } });
        // The page was open for longer than its session: take a new key and send it once more.
        if (answer.status === 419 && again) {
            const page = new DOMParser().parseFromString(await (await fetch(location.href)).text(), 'text/html');
            token().content = page.querySelector('meta[name=csrf-token]')?.content ?? '';
            return post(url, data, false);
        }
        const said = await answer.json().catch(() => ({}));
        if (!answer.ok) throw Object.assign(new Error(said.message || words.failed), { known: !!said.message });
        return said;
    };

    // Resending a code: possible after a while, with the seconds counted down.
    const again = [...document.querySelectorAll('[data-again]')];
    let clock;
    const wait = (seconds) => {
        clearInterval(clock);
        const until = Date.now() + seconds * 1000;
        const tick = () => {
            const left = Math.ceil((until - Date.now()) / 1000);
            for (const button of again) button.disabled = left > 0;
            again[0].textContent = left > 0 ? words.againIn.replace(':sec', left) : words.again;
            if (left <= 0) clearInterval(clock);
        };
        clock = setInterval(tick, 500);
        tick();
    };
    const sent = ({ message, wait: seconds }, phone) => {
        $('si-sent').textContent = message;
        const form = $('si-code').form;
        form.elements.phone.value = phone;
        $('si-code').value = '';
        wait(seconds);
    };

    let busy = false;
    const send = async (form, data = new FormData(form)) => {
        if (busy) return;
        busy = true;
        const button = form.querySelector('.si-go');
        button.setAttribute('aria-busy', 'true');
        say(form);
        try {
            const said = await post(form.action, data);
            if (said.url) {
                const stay = form.elements.stay?.checked;
                if (form.elements.stay) memory.set({ keep: stay, who: stay && data.get('who') || '', phone: stay && data.get('phone') || '', by: data.get('phone') ? 'phone' : 'password' });
                location.assign(said.url);
                return; // stays busy until the next page is here
            }
            if (form.dataset.then === 'code') sent(said, data.get('phone'));
            if (form.dataset.then === 'sent') $('si-mailed').textContent = said.message;
            go(form.dataset.then);
        } catch (error) {
            say(form, error.known ? error.message : words.failed);
            const field = form.querySelector('[type=password], .si-code') ?? form.querySelector('input:not([type=hidden])');
            field.focus();
            field.select();
        }
        busy = false;
        button.removeAttribute('aria-busy');
    };
    for (const form of document.querySelectorAll('.si-card form')) {
        form.addEventListener('submit', (event) => {
            event.preventDefault();
            send(form);
        });
    }

    document.addEventListener('click', async ({ target }) => {
        const button = target.closest('button');
        if (!button) return;
        const { to, peek, again: channel } = button.dataset;
        if (to) {
            // What was typed as the name goes along to the next step.
            const typed = $('si-who').value.trim();
            if (to === 'forgot' && typed.includes('@')) $('si-email').value = typed;
            if (to === 'phone' && /^[+\d\s]{8,}$/.test(typed)) $('si-phone').value ||= typed;
            go(to);
        }
        if (peek) {
            const field = $(peek);
            const hidden = field.type === 'password';
            field.type = hidden ? 'text' : 'password';
            button.textContent = hidden ? words.hide : words.show;
            field.focus();
        }
        if (channel !== undefined && !busy) {
            const { form } = $('si-code');
            const phone = form.elements.phone.value;
            const data = new FormData();
            data.set('phone', phone);
            data.set('channel', channel);
            busy = true;
            for (const one of again) one.disabled = true;
            try {
                sent(await post($('si-phone').form.action, data), phone);
                say(form);
            } catch (error) {
                say(form, error.known ? error.message : words.failed);
                for (const one of again) one.disabled = false;
            }
            busy = false;
            $('si-code').focus();
        }
    });

    // Arabic digits count too; the sixth digit sends the code.
    const plain = (typed) => typed.replace(/[٠-٩]/g, (digit) => digit.charCodeAt(0) - 0x660).replace(/[۰-۹]/g, (digit) => digit.charCodeAt(0) - 0x6f0);
    document.addEventListener('input', ({ target }) => {
        if (target.id === 'si-code') {
            target.value = plain(target.value).replace(/\D/g, '').slice(0, 6);
            if (target.value.length === 6) send(target.form);
        }
        if (target.id === 'si-phone') target.value = plain(target.value);
        if (target.id === 'si-password') for (const rule of document.querySelectorAll('[data-test]')) rule.classList.toggle('si-ok', new RegExp(rule.dataset.test).test(target.value));
    });
    document.addEventListener('keyup', (event) => {
        if (event.target.id !== 'si-password' || !event.getModifierState) return;
        event.target.form.querySelector('.si-caps').hidden = !event.getModifierState('CapsLock');
    });
    // Back from the dashboard with the browser's button: the form works again.
    window.addEventListener('pageshow', ({ persisted }) => { if (persisted) location.reload(); });

    if (!$('si-who')) return;
    const { who, phone, keep, by } = memory.get();
    $('si-who').value ||= who || '';
    $('si-phone').value = phone || '';
    for (const box of document.querySelectorAll('[name=stay]')) box.checked = keep !== false;
    const start = first ?? (by === 'phone' && phone ? 'phone' : 'password');
    if (start !== 'password') history.pushState({ step: start }, '');
    show(start);
})();
