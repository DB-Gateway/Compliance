self.addEventListener('push', (event) => {
    event.waitUntil(self.registration.showNotification('Gateway CMS', {
        body: 'You have new notifications. Open Gateway to review them.',
        icon: new URL('images/gateway-logo.png', self.registration.scope).href,
        tag: 'gateway-inbox',
    }));
});

self.addEventListener('notificationclick', (event) => {
    event.notification.close();
    const inboxUrl = new URL('notifications', self.registration.scope).href;
    event.waitUntil((async () => {
        const tabs = await self.clients.matchAll({ type: 'window', includeUncontrolled: true });
        const inbox = tabs.find((tab) => tab.url === inboxUrl);
        if (inbox) await inbox.focus();
        else await self.clients.openWindow(inboxUrl);
    })());
});
