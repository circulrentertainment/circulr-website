/* Messages the person checks and sends themselves: the WhatsApp and email buttons follow what is typed in the box. */
(function () {
  'use strict';
  Array.prototype.forEach.call(document.querySelectorAll('[data-msg-box]'), function (box) {
    var text = box.querySelector('[data-text]'), sub = box.querySelector('[data-subject]');
    var links = Array.prototype.slice.call(box.querySelectorAll('a[data-to]'));
    function show() {
      var t = encodeURIComponent(text.value), s = encodeURIComponent(sub ? sub.value : '');
      links.forEach(function (a) {
        var who = a.getAttribute('data-who') || '', to = a.getAttribute('data-to');
        if (to === 'wa') a.href = 'https://wa.me/' + who + '?text=' + t;
        else if (to === 'gmail') a.href = 'https://mail.google.com/mail/?view=cm&fs=1&to=' + encodeURIComponent(who) + '&su=' + s + '&body=' + t;
        else a.href = 'mailto:' + encodeURIComponent(who).replace(/%40/g, '@') + '?subject=' + s + '&body=' + t.replace(/%0A/g, '%0D%0A');
      });
    }
    text.addEventListener('input', show);
    if (sub) sub.addEventListener('input', show);
    show();
  });
})();
