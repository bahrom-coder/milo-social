const CACHE_NAME = 'milo-shell-v59-p2p-groups-audio-dnd';
const SHELL_ASSETS = [
    './',
    './login.html',
    './index.html',
    './reels.html',
    './watch.html',
    './leaderboard.html',
    './market.html',
    './events.html',
    './jobs.html',
    './profile.html',
    './messages.html',
    './groups.html',
    './spaces.html',
    './clubs.html',
    './admin.html',
    './call.html',
    './live.html',
    './style.css',
    './i18n.js',
    './subtext_v7.js',
    './payments_v9.js',
    './admin.js',
    './app.js',
    './manifest.json',
    './icon.svg',
    './assets/gifts/rose.gif',
    './assets/gifts/coffee.gif',
    './assets/gifts/heart.gif',
    './assets/gifts/fire.gif',
    './assets/gifts/confetti.gif',
    './assets/gifts/rocket.gif',
    './assets/gifts/trophy.gif',
    './assets/gifts/crown.gif'
];

self.addEventListener('install', (event) => {
    event.waitUntil(
        caches.open(CACHE_NAME).then((cache) => cache.addAll(SHELL_ASSETS)).catch(() => {})
    );
    self.skipWaiting();
});

self.addEventListener('activate', (event) => {
    event.waitUntil(
        caches.keys().then((keys) =>
            Promise.all(keys.filter((k) => k !== CACHE_NAME).map((k) => caches.delete(k)))
        )
    );
    self.clients.claim();
});

self.addEventListener('fetch', (event) => {
    const req = event.request;
    if (req.method !== 'GET') return;

    const url = new URL(req.url);
    if (url.origin !== self.location.origin) return;

    if (url.pathname.includes('/api/') || url.pathname.includes('/uploads/')) {
        return;
    }

    event.respondWith(
        fetch(req, { cache: 'no-cache' })
            .then((res) => {
                if (res && res.ok) {
                    const clone = res.clone();
                    caches.open(CACHE_NAME).then((cache) => cache.put(req, clone));
                }
                return res;
            })
            .catch(() => caches.match(req).then((cached) => cached || caches.match('./index.html')))
    );
});

self.addEventListener('push', (event) => {
    let data = { title: 'Milo', body: 'Yangi bildirishnoma', url: 'index.html' };
    try {
        if (event.data) {
            const parsed = event.data.json();
            data = { ...data, ...parsed };
        }
    } catch {
        if (event.data) data.body = event.data.text();
    }

    event.waitUntil(
        self.registration.showNotification(data.title, {
            body: data.body,
            icon: 'icon.svg',
            data: { url: data.url || 'index.html' },
        })
    );
});

self.addEventListener('notificationclick', (event) => {
    event.notification.close();
    const targetUrl = (event.notification.data && event.notification.data.url) || 'index.html';
    event.waitUntil(
        clients.matchAll({ type: 'window', includeUncontrolled: true }).then((list) => {
            for (const client of list) {
                if ('focus' in client) {
                    client.navigate(targetUrl);
                    return client.focus();
                }
            }
            return clients.openWindow(targetUrl);
        })
    );
});
