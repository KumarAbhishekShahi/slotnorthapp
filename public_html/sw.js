'use strict';

/* Only the "no connection" page is kept. Pages with people's details are never stored on the device. */
const KEEP = 'slotnorth-offline-2';
const PAGE = '/assets/offline.html';

self.addEventListener('install', function (event) {
  event.waitUntil(caches.open(KEEP).then(function (cache) { return cache.add(PAGE); }).then(function () { return self.skipWaiting(); }));
});

self.addEventListener('activate', function (event) {
  event.waitUntil(caches.keys().then(function (names) {
    return Promise.all(names.filter(function (name) { return name !== KEEP; }).map(function (name) { return caches.delete(name); }));
  }));
});

self.addEventListener('fetch', function (event) {
  if (event.request.mode === 'navigate' && event.request.method === 'GET') {
    event.respondWith(fetch(event.request).catch(function () { return caches.match(PAGE); }));
  }
});
