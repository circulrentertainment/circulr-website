/* The phone apps (/erp/ and /quotes/): installing them, sign-in boxes, and files on an iPhone's Home Screen, where there is no browser to save or close them. */
(function () {
  'use strict';
  var BASE = location.pathname.indexOf('/quotes') === 0 ? '/quotes/' : '/erp/';
  if ('serviceWorker' in navigator) navigator.serviceWorker.register(BASE + 'sw.js', { scope: BASE }).catch(function () {});
  var IOS = /iP(hone|ad|od)/.test(navigator.userAgent) || (/Mac/.test(navigator.platform) && navigator.maxTouchPoints > 1);
  var HOME = navigator.standalone === true || window.matchMedia('(display-mode: standalone)').matches;
  function el(tag, cls, text) { var e = document.createElement(tag); if (cls) e.className = cls; if (text) e.textContent = text; return e; }

  // Light or dark: one choice for every page, kept in a cookie so the next page opens in it straight away
  var root = document.documentElement, looks = document.querySelectorAll('[data-look-switch]');
  var saved = function () { return /(?:^|; )circulr_look=dark/.test(document.cookie); };
  var look = function (dark) { if (dark) root.setAttribute('data-look', 'dark'); else root.removeAttribute('data-look'); looks.forEach(function (b) { b.setAttribute('aria-checked', dark); }); };
  looks.forEach(function (b) {
    b.addEventListener('click', function () {
      var dark = !root.hasAttribute('data-look');
      document.cookie = 'circulr_look=' + (dark ? 'dark' : 'light') + '; path=/; max-age=31536000; samesite=lax' + (location.protocol === 'https:' ? '; secure' : '');
      look(dark);
      try { localStorage.setItem('circulr_look', Date.now()); } catch (e) {} // tells the other open tabs
    });
  });
  window.addEventListener('pageshow', function () { if (navigator.cookieEnabled) look(saved()); });
  window.addEventListener('storage', function (e) { if (e.key === 'circulr_look') look(saved()); });

  // The ERP's code box: six digits sign you in, and a copied code goes in with one tap
  var otp = document.querySelector('[data-otp]');
  if (otp) {
    var pw = otp.form.elements.password, gone = false;
    var go = function () { if (!gone && /^\d{6}$/.test(otp.value.replace(/\s/g, '')) && pw.value) { gone = true; otp.form.requestSubmit ? otp.form.requestSubmit() : otp.form.submit(); } };
    // A code works once, so a tap on the button while it is already signing in must not send it again
    var sent = false;
    otp.form.addEventListener('submit', function (e) { if (sent) e.preventDefault(); sent = gone = true; });
    window.addEventListener('pageshow', function () { sent = false; });
    otp.addEventListener('input', go);
    window.addEventListener('pageshow', function () { gone = false; });
    if (navigator.clipboard && navigator.clipboard.readText && window.matchMedia('(pointer: coarse)').matches) {
      var paste = el('button', 'btn sm', 'Paste code'); paste.type = 'button';
      paste.addEventListener('click', function () { navigator.clipboard.readText().then(function (t) { var m = t.replace(/\s/g, '').match(/^\d{6}$/); if (m) { otp.value = m[0]; go(); if (!pw.value) pw.focus(); } else otp.focus(); }, function () { otp.focus(); }); });
      otp.closest('label').after(paste);
    }
  }

  // The menu, and a way back where the phone shows no browser buttons
  var menu = document.querySelectorAll('[data-menu]'), side = document.getElementById('menu');
  function nav(on) { document.body.classList.toggle('nav-open', on); menu.forEach(function (b) { b.setAttribute('aria-expanded', on); }); if (on) { var f = side.querySelector('[data-menu-close]'); if (f) f.focus(); } }
  menu.forEach(function (b) { b.addEventListener('click', function () { nav(!document.body.classList.contains('nav-open')); }); });
  document.querySelectorAll('[data-menu-close]').forEach(function (b) { b.addEventListener('click', function () { nav(false); menu[0].focus(); }); });
  document.addEventListener('keydown', function (e) { if (e.key === 'Escape' && document.body.classList.contains('nav-open')) nav(false); });
  window.addEventListener('pageshow', function () { document.body.classList.remove('nav-open'); });
  var seg = document.querySelector('.seg'), here = seg && seg.querySelector('.on');
  function segSeen() { if (here) seg.scrollLeft = here.offsetLeft - seg.offsetLeft - 40; } // the page you are on is in view
  segSeen(); if (document.fonts && document.fonts.ready) document.fonts.ready.then(segSeen); // the names change width when the font arrives
  var back = document.querySelector('[data-back]');
  if (back && HOME && history.length > 1) { back.hidden = false; back.addEventListener('click', function () { history.back(); }); }

  // On an iPhone's Home Screen a file opens over the page, with buttons to close it, save it or send it
  if (HOME && IOS) {
    var show = function (name, blob) {
      var o = el('div', 'fv'), top = el('div', 'fv-top'), x = el('button', '', 'Close'), s = el('button', 'go', 'Save or send'), b = el('div', 'fv-body'), was = document.activeElement;
      o.setAttribute('role', 'dialog'); o.setAttribute('aria-modal', 'true'); o.setAttribute('aria-label', name);
      x.type = s.type = 'button'; top.appendChild(x); top.appendChild(s); o.appendChild(top); o.appendChild(b); document.body.appendChild(o); document.body.classList.add('fv-on'); x.focus();
      x.onclick = function () { o.remove(); document.body.classList.remove('fv-on'); if (was && was.focus) was.focus(); };
      s.disabled = true;
      b.appendChild(el('p', '', 'Opening…'));
      function fill(f) {
        if (!o.isConnected) return;
        s.disabled = false;
        s.onclick = function () { navigator.share({ files: [new File([f], name, { type: f.type.split(';')[0] || 'application/octet-stream' })] }).catch(function (e) { if (e && e.name !== 'AbortError') window.alert('This iPhone can’t send that kind of file.'); }); };
        b.textContent = '';
        if (/^image\//.test(f.type)) { var i = el('img'); i.alt = name; i.src = URL.createObjectURL(f); b.appendChild(i); return; }
        if (!/pdf/.test(f.type)) { b.appendChild(el('p', '', name)); b.appendChild(el('p', '', 'Tap “Save or send”, then choose Save to Files, Mail or WhatsApp.')); return; }
        var J = '/erp/assets/pdfjs/';
        return Promise.all([import(J + 'pdf.min.js'), f.arrayBuffer()]).then(function (r) {
          r[0].GlobalWorkerOptions.workerSrc = J + 'pdf.worker.min.js';
          return r[0].getDocument({ data: new Uint8Array(r[1]), isEvalSupported: false, disableFontFace: true, enableXfa: false }).promise;
        }).then(function (doc) {
          var n = 1;
          return (function next() {
            if (n > Math.min(doc.numPages, 25) || !o.isConnected) { if (n <= doc.numPages && o.isConnected) b.appendChild(el('p', '', 'The first 25 pages are shown. Save it to see the rest.')); return; }
            return doc.getPage(n++).then(function (p) {
              var v = p.getViewport({ scale: 1 }), c = el('canvas'); v = p.getViewport({ scale: Math.min(3, b.clientWidth * Math.min(2, window.devicePixelRatio) / v.width) });
              c.width = v.width; c.height = v.height; b.appendChild(c);
              return p.render({ canvasContext: c.getContext('2d'), viewport: v }).promise.then(next);
            });
          })();
        }).catch(function () { b.textContent = ''; b.appendChild(el('p', '', 'This PDF can’t be shown here. Tap “Save or send” to open it in another app.')); });
      }
      Promise.resolve(blob).then(fill, function () { b.textContent = ''; b.appendChild(el('p', '', 'The file couldn’t be opened. Check your internet and try again.')); });
      return function (n) { name = n; };
    };
    window.circulrSave = function (blob, name) { show(name, blob); };
    document.addEventListener('click', function (e) {
      var a = e.target.closest && e.target.closest('a[href]');
      if (!a || a.origin !== location.origin || a.pathname !== BASE) return;
      var q = new URLSearchParams(a.search);
      if (!q.get('csv') && !(q.get('p') === 'backups' && q.get('get')) && ['invoicefile', 'docfile', 'gstcert'].indexOf(q.get('p')) < 0) return;
      e.preventDefault();
      var name;
      name = show('File', fetch(a.href, { credentials: 'same-origin' }).then(function (r) {
        if (!r.ok) throw 0;
        if (/text\/html/.test(r.headers.get('Content-Type') || '')) { location.href = a.href; throw 0; } // signed out
        var m = (r.headers.get('Content-Disposition') || '').match(/filename="([^"]+)"/); if (m) name(m[1]);
        return r.blob();
      }));
    });
  }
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
