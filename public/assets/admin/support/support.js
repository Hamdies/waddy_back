// Support in the admin (AD-3): the list keeps itself up to date, and a chat is done, important or somebody's. Writing is in vendor/chat.js.
(() => {
    'use strict';
    const { csrf, text } = JSON.parse(document.getElementById('wd-config').textContent);
    const again = () => window.dispatchEvent(new Event('ao-again'));
    setInterval(() => { if (!document.hidden) again(); }, 15000);
    window.addEventListener('wd-news', () => { again(); window.dispatchEvent(new Event('wd-message')); });
    window.addEventListener('ch-sent', () => { again(); window.dispatchEvent(new Event('wd-counts')); });

    const about = document.getElementById('as-about');
    const more = document.querySelector('.as-more');
    more?.addEventListener('click', () => more.setAttribute('aria-expanded', about.classList.toggle('as-shown')));
    document.addEventListener('click', ({ target }) => {
        if (!about?.classList.contains('as-shown') || about.contains(target) || more.contains(target)) return;
        about.classList.remove('as-shown');
        more.setAttribute('aria-expanded', false);
    });

    const set = document.querySelector('.as-set');
    const post = async (url, body) => {
        const answer = await fetch(url, { method: 'POST', headers: { Accept: 'application/json', 'Content-Type': 'application/json', 'X-Requested-With': 'XMLHttpRequest', 'X-CSRF-TOKEN': csrf }, body: JSON.stringify(body) });
        if (answer.redirected || answer.status === 419) return location.reload();
        const said = await answer.json().catch(() => ({}));
        if (!answer.ok) throw new Error((answer.status < 500 && said.message) || text.failed);
        return said;
    };
    const change = async (body) => {
        try {
            const said = await post(set.dataset.set, body);
            // The buttons say the new state; what is half written stays.
            const page = new DOMParser().parseFromString(await (await fetch(location.href)).text(), 'text/html');
            const fresh = page.querySelector('.as-set');
            if (fresh) set.replaceChildren(...fresh.childNodes);
            wdToast(said.message, said.undo && { label: JSON.parse(document.getElementById('ao-config').textContent).text.undo, run: () => change(said.undo.body) });
            again();
            window.dispatchEvent(new Event('wd-counts'));
        } catch (wrong) {
            wdToast(wrong instanceof TypeError ? text.failed : wrong.message);
        }
    };
    set?.addEventListener('click', ({ target }) => { const button = target.closest('[data-set-to]'); if (button) change(JSON.parse(button.dataset.setTo)); });
    set?.addEventListener('change', ({ target }) => change({ assignee: target.value || null }));
})();
