// Shows the dashboard's notifications and opens what is pressed. alerts.js decides when; this has no life of its own.
self.addEventListener('install', () => self.skipWaiting());
self.addEventListener('notificationclick', (event) => {
    const { notification } = event;
    const { url, home, id } = notification.data;
    notification.close();
    event.waitUntil((async () => {
        const pages = (await self.clients.matchAll({ type: 'window', includeUncontrolled: true })).filter((page) => page.url.startsWith(home));
        const page = pages.find((one) => one.visibilityState === 'visible') ?? pages[0];
        if (!page) return self.clients.openWindow(url);
        page.postMessage({ wdOpen: url, id });
        await page.focus();
    })());
});
