/* The phone app: installing it, and the PIN box. */
(function () {
  'use strict';
  if ('serviceWorker' in navigator) navigator.serviceWorker.register('/quotes/sw.js', { scope: '/quotes/' }).catch(function () {});
  var pin = document.querySelector('[data-app-pin]');
  if (pin) {
    var i = pin.elements.pin, sent = false;
    i.addEventListener('input', function () { i.value = i.value.replace(/\D/g, ''); if (i.value.length === 4 && !sent) { sent = true; pin.submit(); } });
    window.addEventListener('pageshow', function () { sent = false; i.value = ''; });
  }
  var add = document.querySelector('[data-app-add]');
  if (!add || navigator.standalone || window.matchMedia('(display-mode: standalone)').matches) return;
  function show(k) { add.hidden = false; Array.prototype.forEach.call(add.querySelectorAll('[data-for]'), function (x) { x.hidden = x.getAttribute('data-for') !== k; }); }
  if (/iP(hone|ad|od)/.test(navigator.userAgent) || (/Mac/.test(navigator.platform) && navigator.maxTouchPoints > 1)) show('ios');
  else if (/Android/.test(navigator.userAgent)) show('android');
  window.addEventListener('beforeinstallprompt', function (e) {
    e.preventDefault(); show('button');
    add.querySelector('button').onclick = function () { e.prompt(); };
  });
  window.addEventListener('appinstalled', function () { add.hidden = true; });
})();
