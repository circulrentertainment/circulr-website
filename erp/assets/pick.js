/* Every dropdown is also a search box: type to filter, arrows and Enter to choose.
   The real <select> stays underneath and holds the value, so forms and the other scripts work as before.
   The typing box lives in a shadow root, so scripts that go through a form's inputs never meet it. */
(function () {
  'use strict';
  if (!Element.prototype.attachShadow) return; // an old browser keeps plain dropdowns
  var CSS = ':host{position:absolute;inset:0;font:inherit;color:var(--ink,#141414)}' +
    'input{position:absolute;inset:0;width:100%;height:100%;box-sizing:border-box;border:0;outline:0;margin:0;background:none;font:inherit;font-size:14px;font-weight:400;color:inherit;padding:0 26px 0 13px;text-overflow:ellipsis;cursor:pointer}' +
    'input.typing{cursor:text}input::placeholder{color:inherit;opacity:1}input.typing::placeholder{opacity:.55}input:disabled{opacity:.6;cursor:default}' +
    'svg{position:absolute;right:10px;top:50%;margin-top:-3px;pointer-events:none}' +
    '[role=listbox]{position:fixed;inset:auto;margin:0;padding:6px;box-sizing:border-box;overflow:auto;overscroll-behavior:contain;background:var(--card,#fff);color:var(--ink,#141414);border:1px solid var(--l2,#d3ccc3);border-radius:12px;box-shadow:0 12px 32px rgba(0,0,0,.18);z-index:1000;text-transform:none;letter-spacing:0;font-size:14px;font-weight:400;line-height:1.35;text-align:left}' +
    '[role=listbox][hidden]{display:none}' +
    '[role=option]{padding:9px 12px;border-radius:8px;cursor:pointer;overflow-wrap:anywhere;min-height:1.35em}' +
    '[role=option].at{background:var(--t2,#fdeadf)}[role=option][aria-selected=true]{font-weight:700}[role=option][aria-disabled=true]{opacity:.45;cursor:default}' +
    '.g{padding:10px 12px 4px;font-size:12px;font-weight:700;color:var(--mut,#5f5951)}.none{padding:9px 12px;color:var(--mut,#5f5951)}';
  var sheet = null, done = new WeakSet(), count = 0;
  try { sheet = new CSSStyleSheet(); sheet.replaceSync(CSS); } catch (e) { sheet = null; }

  function fold(s) { return s.toLowerCase().normalize('NFD').replace(/[\u0300-\u036f]/g, ''); }
  function bare(s) { return s.replace(/[^\p{L}\p{N}]+/gu, ''); }
  function label(sel) {
    var l = sel.getAttribute('aria-label') || '';
    if (!l && sel.labels) Array.prototype.forEach.call(sel.labels, function (x) {
      Array.prototype.forEach.call(x.childNodes, function (n) { if (n !== sel.parentNode && !(n.querySelector && n.querySelector('select,input'))) l += ' ' + n.textContent; });
    });
    return l.replace(/\s+/g, ' ').trim() || 'Choose';
  }

  function enhance(sel) {
    if (done.has(sel) || sel.multiple || sel.size > 1) return;
    done.add(sel);
    var wrap = sel.parentNode, host = document.createElement('span'), id = 'pick' + (++count);
    if (wrap.classList.contains('cb')) $$('.cb-h', wrap).forEach(function (x) { wrap.removeChild(x); }); // a copied row
    else { wrap = document.createElement('span'); wrap.className = 'cb'; sel.parentNode.insertBefore(wrap, sel); wrap.appendChild(sel); }
    host.className = 'cb-h';
    wrap.appendChild(host);
    var root = host.attachShadow({ mode: 'open' });
    if (sheet && 'adoptedStyleSheets' in root) root.adoptedStyleSheets = [sheet];
    else { var st = document.createElement('style'); st.textContent = CSS; root.appendChild(st); }
    var box = document.createElement('input'), list = document.createElement('div'), arrow = document.createElement('span');
    arrow.innerHTML = '<svg width="10" height="6" viewBox="0 0 10 6" fill="none" stroke="currentColor" stroke-width="1.4" aria-hidden="true"><path d="M1 1l4 4 4-4"/></svg>';
    [['type', 'text'], ['role', 'combobox'], ['autocomplete', 'off'], ['autocorrect', 'off'], ['autocapitalize', 'off'], ['spellcheck', 'false'], ['aria-autocomplete', 'list'], ['aria-expanded', 'false'], ['aria-controls', id], ['aria-label', label(sel)]].forEach(function (a) { box.setAttribute(a[0], a[1]); });
    list.id = id; list.setAttribute('role', 'listbox'); list.hidden = true;
    if ('popover' in list) list.setAttribute('popover', 'manual'); // above everything, never cut off by a table
    root.appendChild(box); root.appendChild(arrow); root.appendChild(list);
    sel.tabIndex = -1;

    var open = false, typed = false, at = -1, shown = [], checking = false;
    function sync() { // show what the real dropdown holds
      if (open) return;
      var o = sel.options[sel.selectedIndex], t = o ? o.text : '';
      box.value = o && o.value !== '' ? t : '';
      box.placeholder = o && o.value === '' ? t : '';
      box.disabled = sel.matches(':disabled');
      wrap.hidden = sel.hidden;
    }
    function place() {
      if (!open) return;
      var r = wrap.getBoundingClientRect(), vh = window.innerHeight, vw = document.documentElement.clientWidth, below = vh - r.bottom - 12, above = r.top - 12, up = below < 220 && above > below;
      if (r.bottom < 0 || r.top > vh) { close(); return; }
      list.style.maxHeight = Math.min(360, Math.max(120, up ? above : below)) + 'px';
      list.style.minWidth = Math.min(r.width, vw - 16) + 'px';
      list.style.maxWidth = Math.min(Math.max(r.width, 420), vw - 16) + 'px';
      list.style.left = Math.max(8, Math.min(r.left, vw - 8 - list.offsetWidth)) + 'px';
      list.style.top = up ? 'auto' : r.bottom + 4 + 'px';
      list.style.bottom = up ? vh - r.top + 4 + 'px' : 'auto';
    }
    function mark(i, scroll) {
      if (shown[at]) shown[at].el.classList.remove('at');
      at = i;
      if (!shown[i]) { box.removeAttribute('aria-activedescendant'); return; }
      shown[i].el.classList.add('at');
      box.setAttribute('aria-activedescendant', shown[i].el.id);
      if (scroll) shown[i].el.scrollIntoView({ block: 'nearest' });
    }
    function fill() {
      var q = typed ? fold(box.value).trim() : '', words = q.split(/\s+/), all = Array.prototype.filter.call(sel.options, function (o) { return !o.hidden; });
      var grouped = !!sel.querySelector('optgroup'), hits = all;
      function add(o) { return /^\+ /.test(o.text); } // "+ New brand" stays in reach while typing
      if (q) {
        var rank = function (t) { return t.indexOf(q) === 0 ? 0 : (' ' + t).indexOf(' ' + q) >= 0 ? 1 : 2; };
        hits = all.filter(function (o) {
          if (add(o)) return false;
          var t = fold(o.text);
          return words.every(function (w) { return t.indexOf(w) >= 0; }) || (bare(q) && bare(t).indexOf(bare(q)) >= 0);
        });
        if (!grouped) hits = hits.map(function (o, i) { return [rank(fold(o.text)), i, o]; }).sort(function (a, b) { return a[0] - b[0] || a[1] - b[1]; }).map(function (x) { return x[2]; });
      }
      list.textContent = '';
      if (q && !hits.length) { var n = document.createElement('div'); n.className = 'none'; n.textContent = 'No match'; list.appendChild(n); }
      if (q) hits = hits.concat(all.filter(add));
      var g = null;
      shown = hits.map(function (o, i) {
        var p = o.parentNode.nodeName === 'OPTGROUP' ? o.parentNode.label : '';
        if (p && p !== g) { var h = document.createElement('div'); h.className = 'g'; h.textContent = p; list.appendChild(h); }
        g = p;
        var e = document.createElement('div');
        e.id = id + '-' + i; e.textContent = o.text;
        e.setAttribute('role', 'option'); e.setAttribute('aria-selected', o.selected ? 'true' : 'false');
        if (o.disabled) e.setAttribute('aria-disabled', 'true');
        list.appendChild(e);
        return { el: e, o: o };
      });
      at = -1;
      var first = q ? (shown.length ? 0 : -1) : shown.findIndex(function (x) { return x.o.selected; });
      mark(first, true);
      place();
    }
    function show() {
      if (open || box.disabled) return;
      open = true; typed = false;
      list.hidden = false;
      if (list.showPopover) try { list.showPopover(); } catch (e) { /* plain fixed box instead */ }
      box.setAttribute('aria-expanded', 'true');
      fill(); box.select();
      if (shown[at]) shown[at].el.scrollIntoView({ block: 'nearest' });
      window.addEventListener('scroll', moved, true); window.addEventListener('resize', place);
    }
    function moved(e) { if (e.target !== list && !(e.composedPath && e.composedPath()[0] === list)) place(); }
    function close() {
      if (!open) return;
      open = typed = false;
      if (list.hidePopover) try { list.hidePopover(); } catch (e) { /* wasn't a popover */ }
      list.hidden = true;
      box.classList.remove('typing'); box.setAttribute('aria-expanded', 'false'); box.removeAttribute('aria-activedescendant');
      window.removeEventListener('scroll', moved, true); window.removeEventListener('resize', place);
      sync();
    }
    function choose(o) {
      if (!o || o.disabled) return;
      var was = sel.selectedIndex;
      sel.pickTyped = typed ? box.value.trim() : '';
      sel.selectedIndex = o.index;
      close();
      if (o.index !== was) ['input', 'change'].forEach(function (n) { sel.dispatchEvent(new Event(n, { bubbles: true })); });
      sel.pickTyped = '';
    }
    ['input', 'change'].forEach(function (n) { box.addEventListener(n, function (e) { e.stopPropagation(); }); });
    box.addEventListener('input', function () {
      if (!open) { var v = box.value; show(); box.value = v; box.setSelectionRange(v.length, v.length); }
      typed = true; box.classList.add('typing');
      fill();
    });
    box.addEventListener('click', function (e) { e.preventDefault(); if (open && !typed) close(); else show(); });
    box.addEventListener('keydown', function (e) {
      var k = e.key, step = { ArrowDown: 1, ArrowUp: -1, PageDown: 8, PageUp: -8 }[k];
      if (e.isComposing) return;
      if (step) {
        e.preventDefault();
        if (!open) { show(); return; }
        if (shown.length) mark(Math.max(0, Math.min(shown.length - 1, at + step)), true);
      } else if (k === 'Enter') {
        e.preventDefault();
        if (!open) show(); else if (shown[at]) choose(shown[at].o);
      } else if (k === 'Escape' && open) { e.preventDefault(); e.stopPropagation(); close(); }
      else if (k === 'Tab' && open && typed && box.value.trim() && shown[at] && !/^\+ /.test(shown[at].o.text)) choose(shown[at].o);
    });
    box.addEventListener('blur', function () {
      if (!open) return;
      var q = typed ? fold(box.value).trim() : '', same = q ? shown.filter(function (x) { return fold(x.o.text).trim() === q; }) : [];
      if (same.length === 1) choose(same[0].o); else close(); // half-typed text goes back to what was chosen
    });
    list.addEventListener('mousedown', function (e) { e.preventDefault(); });
    list.addEventListener('click', function (e) {
      e.preventDefault(); e.stopPropagation();
      var i = shown.findIndex(function (x) { return x.el === e.target; });
      if (i >= 0) choose(shown[i].o);
    });
    list.addEventListener('mousemove', function (e) { var i = shown.findIndex(function (x) { return x.el === e.target; }); if (i >= 0 && i !== at) mark(i); });

    // The real dropdown: its label, scripts and "please choose" messages still point at it
    sel.addEventListener('invalid', function () { checking = true; setTimeout(function () { checking = false; }, 0); });
    sel.addEventListener('focus', function () { if (!checking) box.focus(); });
    sel.addEventListener('keydown', function (e) { if (e.key !== 'Tab' && e.key !== 'Shift') { e.preventDefault(); box.focus(); show(); } });
    sel.addEventListener('change', sync);
    ['value', 'selectedIndex'].forEach(function (p) {
      var d = Object.getOwnPropertyDescriptor(HTMLSelectElement.prototype, p);
      Object.defineProperty(sel, p, { configurable: true, get: function () { return d.get.call(sel); }, set: function (v) { d.set.call(sel, v); sync(); } });
    });
    new MutationObserver(sync).observe(sel, { childList: true, subtree: true, characterData: true, attributes: true, attributeFilter: ['hidden', 'disabled', 'label'] });
    if (sel.form) sel.form.addEventListener('reset', function () { setTimeout(sync, 0); });
    window.addEventListener('pageshow', sync);
    sync();
  }
  function $$(s, r) { return Array.prototype.slice.call(r.querySelectorAll(s)); }

  $$('select', document).forEach(enhance);
  new MutationObserver(function (ms) { // rows added later
    ms.forEach(function (m) { Array.prototype.forEach.call(m.addedNodes, function (n) {
      if (n.nodeType !== 1 || !n.isConnected) return;
      if (n.nodeName === 'SELECT') enhance(n); else $$('select', n).forEach(enhance);
    }); });
  }).observe(document.body, { childList: true, subtree: true });
})();
