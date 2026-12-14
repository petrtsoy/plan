/* Регистрация service worker со страницей "Нет соединения".
   Отдельным файлом, а не инлайн-скриптом: CSP script-src 'self' инлайн не пропустит.
   Подключать на каждой странице: <script src="/sw-register.js" defer></script>
   sw.js и scope берутся из папки этого файла: в корне сайта это "/", в подпапке –
   сама подпапка. */
(function() {
  'use strict';
  if (!('serviceWorker' in navigator) || !document.currentScript) { return; }
  var base = new URL('./', document.currentScript.src);
  window.addEventListener('load', function() {
    navigator.serviceWorker.register(new URL('sw.js', base).href, { scope: base.pathname })
      .catch(function() {});
  });
})();
