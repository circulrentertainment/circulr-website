/* The search box at the top of every page: results appear while typing. Arrows and Enter choose one, / or Ctrl+K opens it. */
(function () {
  'use strict';
  var box = document.querySelector('[data-gfind]');
  if (!box) return;
  var inp = box.querySelector('input[type=search]'), list = box.querySelector('[data-find-r]'), shut = box.querySelector('[data-find-x]'), opener = document.querySelector('[data-find-open]');
  var timer = 0, asked = 0, at = -1, last = null, stop = null;
  list.id = 'find-r'; list.setAttribute('role', 'listbox'); list.setAttribute('aria-label', 'Results');
  inp.setAttribute('role', 'combobox'); inp.setAttribute('aria-controls', 'find-r'); inp.setAttribute('aria-expanded', 'false'); inp.setAttribute('aria-autocomplete', 'list');
  function el(tag, cls, text) { var e = document.createElement(tag); if (cls) e.className = cls; if (text) e.textContent = text; return e; }
  function links() { return Array.prototype.slice.call(list.querySelectorAll('a')); }
  function show(on) { list.hidden = !on; inp.setAttribute('aria-expanded', on); if (!on) mark(-1); }
  function mark(i) {
    var l = links();
    if (l[at]) { l[at].classList.remove('at'); l[at].setAttribute('aria-selected', 'false'); }
    at = i;
    if (l[at]) { l[at].classList.add('at'); l[at].setAttribute('aria-selected', 'true'); inp.setAttribute('aria-activedescendant', l[at].id); l[at].scrollIntoView({ block: 'nearest' }); }
    else inp.removeAttribute('aria-activedescendant');
  }
  function say(t) { list.textContent = ''; list.appendChild(el('p', 'find-n', t)); at = -1; show(true); }
  function paint(d) {
    if (!d.groups.length) { say('Nothing found for “' + d.q + '”.'); return; }
    list.textContent = ''; at = -1;
    var n = 0;
    d.groups.forEach(function (g) {
      var s = el('div', 'find-s'); s.setAttribute('role', 'group'); s.setAttribute('aria-label', g[0]); s.appendChild(el('div', 'find-h', g[0]));
      g[1].forEach(function (x) {
        var a = el('a'); a.href = x[2]; a.id = 'find-' + (n++); a.setAttribute('role', 'option'); a.setAttribute('aria-selected', 'false'); a.tabIndex = -1;
        a.appendChild(el('b', '', x[0])); if (x[1]) a.appendChild(el('span', '', x[1]));
        s.appendChild(a);
      });
      list.appendChild(s);
    });
    var all = el('a', 'find-all', 'See all results'); all.href = '/erp/?p=search&q=' + encodeURIComponent(d.q); all.id = 'find-' + n; all.setAttribute('role', 'option'); all.setAttribute('aria-selected', 'false'); all.tabIndex = -1;
    list.appendChild(all);
    list.scrollTop = 0; show(true);
  }
  function look() {
    var t = inp.value.trim(), me = ++asked;
    if (stop) stop.abort();
    if (t.length < 2) { last = null; show(false); return; }
    if (last && last.q === t) { paint(last); return; }
    stop = window.AbortController ? new AbortController() : null;
    fetch('/erp/?p=search&j=1&q=' + encodeURIComponent(t), { credentials: 'same-origin', signal: stop ? stop.signal : undefined }).then(function (r) {
      if (!/json/.test(r.headers.get('Content-Type') || '')) { location.reload(); throw 0; } // signed out meanwhile
      return r.json();
    }).then(function (d) { if (me !== asked) return; last = d; if (document.activeElement === inp || box.classList.contains('full')) paint(d); }).catch(function (e) {
      if (me === asked && e && e.name === 'TypeError') say('No internet. Try again.');
    });
  }
  inp.addEventListener('input', function () { clearTimeout(timer); mark(-1); timer = setTimeout(look, 160); });
  inp.addEventListener('focus', function () { if (last && last.q === inp.value.trim()) paint(last); });
  inp.addEventListener('keydown', function (e) {
    var l = links();
    if ((e.key === 'ArrowDown' || e.key === 'ArrowUp') && !list.hidden && l.length) { e.preventDefault(); mark(e.key === 'ArrowDown' ? (at + 1) % l.length : (at <= 0 ? l.length : at) - 1); }
    else if (e.key === 'Enter' && !list.hidden && l[at]) { e.preventDefault(); location.href = l[at].href; }
    else if (e.key === 'Escape') { e.preventDefault(); if (!list.hidden && !box.classList.contains('full')) show(false); else close(); }
  });
  list.addEventListener('mousedown', function (e) { if (e.button === 0) e.preventDefault(); }); // the box keeps the focus, so the click lands
  document.addEventListener('click', function (e) { if (!box.contains(e.target) && !box.classList.contains('full')) show(false); });
  box.addEventListener('focusout', function (e) { if (e.relatedTarget && !box.contains(e.relatedTarget)) show(false); });
  function open() { box.classList.add('full'); shut.hidden = false; document.body.classList.add('find-on'); inp.focus(); inp.select(); }
  function close() { var was = box.classList.contains('full'); box.classList.remove('full'); shut.hidden = true; document.body.classList.remove('find-on'); show(false); inp.blur(); if (was && opener) opener.focus(); }
  if (opener) opener.addEventListener('click', open);
  shut.addEventListener('click', close);
  window.addEventListener('pageshow', function (e) { if (e.persisted) close(); });
  document.addEventListener('keydown', function (e) {
    var t = e.target, typing = t && (t.isContentEditable || /^(INPUT|TEXTAREA|SELECT)$/.test(t.tagName) || (t.shadowRoot && t.shadowRoot.activeElement));
    if (((e.key === 'k' || e.key === 'K') && (e.metaKey || e.ctrlKey)) || (e.key === '/' && !typing && !e.metaKey && !e.ctrlKey && !e.altKey)) {
      e.preventDefault();
      if (opener && opener.offsetParent) open(); else { inp.focus(); inp.select(); }
    }
  });
})();
