// Keeps nothing on the phone, since these pages are private. It only says so when there is no internet.
self.addEventListener('install', function () { self.skipWaiting(); });
self.addEventListener('activate', function (e) { e.waitUntil(self.clients.claim()); });
self.addEventListener('fetch', function (e) {
  if (e.request.mode !== 'navigate' || e.request.method !== 'GET') return;
  e.respondWith(fetch(e.request).catch(function () {
    return new Response('<!doctype html><html lang="en"><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>No internet</title><body style="margin:0;min-height:100vh;display:grid;place-items:center;background:#0c0c0c;color:#fff;font:17px/1.5 -apple-system,system-ui,sans-serif;text-align:center"><div style="padding:24px"><h1 style="font-size:22px">No internet</h1><p>This app needs a connection.</p><p><a href="' + self.registration.scope + '" style="display:inline-block;padding:14px 26px;border-radius:99px;background:#fff;color:#141414;text-decoration:none;font-weight:700">Try again</a></p></div>', { status: 503, headers: { 'Content-Type': 'text/html; charset=utf-8' } });
  }));
});
