// The admin's Home (AD-3): asks for itself again while it is seen. What its buttons do is in orders.js.
(() => {
    'use strict';
    // Bookmarks from before every section had a page: admin/panel#/all/orders/12.
    const [, section, id] = location.hash.replace(/^#\//, '').split('/');
    if (/^[a-zA-Z]+$/.test(section ?? '') && section !== 'home') return location.replace(section === 'orders' && /^\d+$/.test(id ?? '') ? `${location.pathname.replace(/\/panel\/?$/, '')}/orders/${id}` : `${location.pathname.replace(/\/$/, '')}/${section}${location.hash}`);

    const list = document.getElementById('ao-list');
    list.classList.add('wh-first'); // cards and bars come up once
    setTimeout(() => list.classList.remove('wh-first'), 1200);

    let asked = Date.now();
    const again = () => { asked = Date.now(); window.dispatchEvent(new Event('ao-again')); };
    setInterval(() => { if (!document.hidden) again(); }, 15000);
    document.addEventListener('visibilitychange', () => { if (!document.hidden && Date.now() - asked > 8000) again(); });
    window.addEventListener('wd-news', again); // the frame heard of a new order or message
})();
