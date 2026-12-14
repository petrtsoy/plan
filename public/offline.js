/* Поведение страницы "Нет соединения". Отдельным файлом из-за CSP script-src 'self';
   страница работает и без него: кнопка – обычная ссылка на тот же адрес. */
(function() {
  'use strict';
  var server = document.getElementById('server-down');
  var network = document.getElementById('network-down');

  function show() {
    /* Сеть устройства есть, а запрос упал – значит, не отвечает сервер */
    var online = navigator.onLine;
    network.hidden = online;
    server.hidden = !online;
  }

  show();
  window.addEventListener('offline', show);
  /* Сеть вернулась – перезагрузить сами, чтобы не искать кнопку */
  window.addEventListener('online', function() { location.reload(); });
})();
