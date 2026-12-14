/* Service worker: страница "Нет соединения" вместо ошибки браузера.
   Шаблон из hc/templates/offline-sw, описание – в README.md рядом с ним.

   Намеренно минимальный: ответы сервера не кэширует никогда (медицинские данные
   не должны оседать в кэше устройства), перехватывает только GET-переходы между
   страницами своего домена. Остальное (XHR, API, вложения, POST форм) идет мимо.
   При изменении offline.html или offline.js – увеличить VERSION.

   Пути считаются от scope регистрации, а не от корня домена: тот же файл
   работает и в корне сайта, и в подпапке (локальная установка). */
'use strict';

var VERSION = 'plan-offline-v1';
var SCOPE = new URL(self.registration.scope).pathname;
var OFFLINE_URL = SCOPE + 'offline.html';
var OFFLINE_JS = SCOPE + 'offline.js';
var PRECACHE = [OFFLINE_URL, OFFLINE_JS];

self.addEventListener('install', function(event) {
  event.waitUntil(
    caches.open(VERSION)
      .then(function(cache) { return cache.addAll(PRECACHE); })
      .then(function() { return self.skipWaiting(); })
  );
});

self.addEventListener('activate', function(event) {
  event.waitUntil((async function() {
    var keys = await caches.keys();
    await Promise.all(keys.filter(function(k) { return k !== VERSION; })
      .map(function(k) { return caches.delete(k); }));
    if (self.registration.navigationPreload) {
      await self.registration.navigationPreload.enable();
    }
    await self.clients.claim();
  })());
});

self.addEventListener('fetch', function(event) {
  var req = event.request;
  if (req.method !== 'GET') { return; }
  var url = new URL(req.url);
  if (url.origin !== self.location.origin) { return; }

  /* offline.js нужен заглушке, когда сети нет: отдаем из кэша. Заглушка
     подключает его относительным путем, а показана она может быть по адресу
     вложенного маршрута (/users/15), поэтому ловим любое offline.js под scope */
  if (url.pathname.indexOf(SCOPE) === 0 && /\/offline\.js$/.test(url.pathname)) {
    event.respondWith(caches.match(OFFLINE_JS)
      .then(function(hit) { return hit || fetch(req); }));
    return;
  }

  if (req.mode !== 'navigate') { return; }
  event.respondWith((async function() {
    try {
      var preloaded = await event.preloadResponse;
      if (preloaded) { return preloaded; }
      return await fetch(req);
    } catch (e) {
      /* Только сетевая ошибка. Ответы 5xx отдаются как есть: свои страницы
         обслуживания (Laravel 503) не перекрываем */
      var cache = await caches.open(VERSION);
      return (await cache.match(OFFLINE_URL)) || Response.error();
    }
  })());
});
