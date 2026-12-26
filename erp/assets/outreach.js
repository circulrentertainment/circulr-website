// Outreach: choosing brands, ticking follow-ups, and finding things in long lists.
(function () {
  'use strict';
  function $$(s, r) { return Array.prototype.slice.call((r || document).querySelectorAll(s)); }
  function fold(s) { return s.toLowerCase().normalize('NFD').replace(/[\u0300-\u036f]/g, ''); }
  function finds(text, typed) { var t = fold(text); return fold(typed).trim().split(/\s+/).every(function (w) { return t.indexOf(w) >= 0; }); }
  function many(n, one, more) { return n + ' ' + (n === 1 ? one : more); }

  // ---------- Settings: a wording file fills the boxes, and Save keeps it ----------
  var wf = document.querySelector('[data-orwfile]');
  if (wf) wf.addEventListener('change', function () {
    var f = wf.files[0], form = wf.form, say = document.querySelector('[data-orwsay]');
    if (!f) return;
    f.text().then(function (t) {
      var w = JSON.parse(t).circulr_wording, n = 0;
      Object.keys(w).forEach(function (k) { var b = form.elements[k]; if (b && ['subject', 'intro', 'line_excl', 'line_other', 'line_pdf'].indexOf(k) >= 0 && typeof w[k] === 'string') { b.value = w[k]; n++; } });
      if (!n) throw 0;
      say.textContent = 'Loaded. Read it below, then click Save.';
    }).catch(function () { say.textContent = 'That isn’t a wording file.'; });
    wf.value = '';
  });

  // ---------- Start Outreach: the list of brands ----------
  var table = document.querySelector('[data-orstart]'), go = document.querySelector('[data-orgo]');
  if (table && go) {
    var rows = $$('tbody tr', table).map(function (tr) { return { tr: tr, box: tr.querySelector('input'), cats: tr.dataset.c.split('|'), mine: tr.hasAttribute('data-mine'), text: tr.dataset.s, to: tr.querySelector('[data-to]') }; });
    var cat = document.querySelector('[data-cat]'), find = document.querySelector('[data-find]'), only = document.querySelector('[data-only]'), all = document.querySelector('[data-all]');
    var shown = document.querySelector('[data-shown]'), none = document.querySelector('[data-nomatch]'), count = go.querySelector('[data-count]'), next = go.querySelector('button');
    var tally = function () {
      var on = rows.filter(function (r) { return r.box.checked; }), away = on.filter(function (r) { return r.tr.hidden; }).length;
      count.textContent = on.length ? many(on.length, 'brand', 'brands') + ' selected' + (away ? ' (' + away + ' not in the list you see now)' : '') : 'No brands selected';
      next.disabled = !on.length;
      go.elements.sel.value = on.map(function (r) { return r.box.value + ':' + (r.to.value || r.to.dataset.to); }).join(',');
      go.elements.cat.value = cat.value;
      rows.forEach(function (r) { r.tr.classList.toggle('or-on', r.box.checked); });
    };
    var show = function () {
      var c = cat.value, n = 0, free = 0;
      rows.forEach(function (r) {
        var ok = (!c || (c === '*' ? r.mine : r.cats.indexOf(c) >= 0)) && finds(r.text, find.value) && (!only.checked || r.box.checked);
        r.tr.hidden = !ok;
        if (ok) { n++; if (!r.box.disabled) free++; }
      });
      all.textContent = 'Select all ' + free; all.disabled = !free;
      shown.textContent = many(n, 'brand', 'brands') + ' in this list';
      none.hidden = n > 0;
      tally();
    };
    var set = function (on) { rows.forEach(function (r) { if (!r.tr.hidden && !r.box.disabled) r.box.checked = on; }); };
    cat.addEventListener('change', show); find.addEventListener('input', show); only.addEventListener('change', show);
    find.addEventListener('keydown', function (e) { if (e.key === 'Enter') e.preventDefault(); });
    all.addEventListener('click', function () { set(true); show(); });
    document.querySelector('[data-none]').addEventListener('click', function () { rows.forEach(function (r) { r.box.checked = false; }); only.checked = false; show(); });
    rows.forEach(function (r) { r.box.addEventListener('change', tally); r.to.addEventListener('change', function () { if (!r.box.disabled) r.box.checked = true; tally(); }); });
    window.addEventListener('pageshow', show); // coming back with the browser's Back button
    show();
  }

  function sure(n) { return window.confirm('Move ' + many(n, 'email and its history', 'emails and their history') + ' to the Bin? No more follow-ups go out, and those brands can be picked for the same artist again. You can restore them from the Bin for 30 days. An email already sent can’t be taken back.'); }

  // ---------- Deleting from the history ----------
  $$('[data-ordel]').forEach(function (f) {
    var boxes = $$('input[name="ids[]"]', f), say = f.querySelector('[data-n]'), del = f.querySelector('[data-del]');
    // By brand, an email to two brands is listed twice, so count it once and tick both
    function on() { var ids = {}; boxes.forEach(function (b) { if (b.checked) ids[b.value] = 1; }); return Object.keys(ids).length; }
    function sum() { var n = on(); say.textContent = n ? many(n, 'email', 'emails') + ' selected' : ''; del.disabled = !n; }
    boxes.forEach(function (b) { b.addEventListener('change', function () { boxes.forEach(function (x) { if (x.value === b.value) x.checked = b.checked; }); sum(); }); });
    $$('[data-tick]', f).forEach(function (b) { b.addEventListener('click', function () { boxes.forEach(function (x) { x.checked = b.dataset.tick === 'all'; }); sum(); }); });
    f.addEventListener('submit', function (e) { if (!sure(on())) e.preventDefault(); });
    window.addEventListener('pageshow', sum); sum();
  });

  // ---------- Scheduled emails ----------
  $$('[data-orpl]').forEach(function (f) {
    var boxes = $$('input[name="ids[]"]', f), say = f.querySelector('[data-n]'), go = $$('button[type="submit"]', f);
    function sum() { var n = boxes.filter(function (b) { return b.checked; }).length; say.textContent = n ? many(n, 'email', 'emails') + ' selected' : ''; go.forEach(function (b) { b.disabled = !n; }); }
    boxes.forEach(function (b) { b.addEventListener('change', sum); });
    $$('[data-tick]', f).forEach(function (b) { b.addEventListener('click', function () { boxes.forEach(function (x) { x.checked = b.dataset.tick === 'all'; }); sum(); }); });
    window.addEventListener('pageshow', sum); sum();
  });

  // ---------- Check and send: changing one email ----------
  var keep = document.querySelector('[data-oredits]');
  if (keep) {
    var ed = keep.value ? JSON.parse(keep.value) : {};
    $$('[data-oredit]').forEach(function (b) { b.addEventListener('click', function () {
      var d = b.closest('details'), box = d.querySelector('.or-ed'), k = d.dataset.m, first = ed[k], was = JSON.parse(b.dataset.oredit);
      var f = [['Subject', 'input'], ['Email', 'textarea']].map(function (x, i) {
        var l = document.createElement('label'), e = document.createElement(x[1]);
        l.textContent = x[0]; if (i) { e.rows = 14; e.maxLength = 5000; } else e.maxLength = 250;
        e.value = was[i]; l.appendChild(e); box.appendChild(l); return e;
      });
      function save() { if (f[0].value === was[0] && f[1].value === was[1]) { if (first) ed[k] = first; else delete ed[k]; } else ed[k] = [f[0].value, f[1].value]; keep.value = Object.keys(ed).length ? JSON.stringify(ed) : ''; }
      f.forEach(function (e) { e.addEventListener('input', save); });
      box.hidden = false; d.querySelector('.mailview').hidden = true; b.hidden = true; f[0].focus();
    }); });
    $$('[data-abflip]').forEach(function (b) { b.addEventListener('click', function () { var h = b.form.elements.ab; h.value = h.value === '0' ? '1' : '0'; }); });
  }

  // ---------- A new A/B test ----------
  var nt = document.querySelector('[data-abnew]');
  if (nt) {
    var kind = function () { var k = nt.elements.kind.value; $$('[data-ab]', nt).forEach(function (x) { x.hidden = x.dataset.ab !== k; }); };
    $$('[name=kind]', nt).forEach(function (r) { r.addEventListener('change', kind); });
    var sb = nt.elements.subject_b, reads = nt.querySelector('[data-abreads]'), per = nt.querySelector('[data-abper]');
    var read = function () { var v = sb.value.trim(); reads.hidden = !v; reads.querySelector('b').textContent = v.replace(/\{artist\}/g, 'Sample Artist').replace(/\{artistFirst\}/g, 'Sample').replace(/\{brand\}/g, 'Sample Brand').replace(/\{first\}/g, 'Asha'); };
    var shows = function () { // the same sum as ab_shows() in PHP
      var n = +per.value || 1, p = 11, q; for (; p < 100; p++) { q = p / 100; if (n >= 7.85 * (0.09 + q * (1 - q)) / Math.pow(q - 0.1, 2)) break; }
      nt.querySelector('[data-abshows]').textContent = n + ' each is enough to tell a 10% reply rate from a ' + p + '% one.';
    };
    sb.addEventListener('input', read); per.addEventListener('input', shows);
    kind(); read();
  }

  // ---------- Follow-ups ----------
  $$('[data-orfu]').forEach(function (f) {
    var boxes = $$('input[name="ids[]"]', f), say = f.querySelector('[data-n]'), send = f.querySelector('[data-sendfu]'), del = f.querySelector('[data-del]'), bin = false;
    function sum() { var n = boxes.filter(function (b) { return b.checked; }).length; say.textContent = n ? many(n, 'brand', 'brands') + ' selected' : 'No brands selected'; send.disabled = del.disabled = !n; }
    del.addEventListener('click', function () { bin = true; }); send.addEventListener('click', function () { bin = false; });
    boxes.forEach(function (b) { b.addEventListener('change', sum); });
    $$('[data-tick]', f).forEach(function (b) { b.addEventListener('click', function () {
      boxes.forEach(function (x) { x.checked = b.dataset.tick === 'all' || (b.dataset.tick === 'due' && x.closest('tr').hasAttribute('data-due')); }); sum();
    }); });
    f.addEventListener('submit', function (e) {
      var on = boxes.filter(function (b) { return b.checked; }), early = on.filter(function (b) { return !b.closest('tr').hasAttribute('data-due'); }).length;
      if (bin) { bin = false; if (!sure(on.length)) e.preventDefault(); return; }
      if (!window.confirm('Send follow-up ' + f.elements.n.value + ' to ' + many(on.length, 'brand', 'brands') + '?' + (early ? ' ' + early + (early === 1 ? ' isn’t' : ' aren’t') + ' due yet.' : ''))) e.preventDefault();
    });
    window.addEventListener('pageshow', sum); sum();
  });

  // ---------- Category tick boxes ----------
  $$('[data-chips]').forEach(function (b) {
    var chips = $$('.or-chip', b), find = b.querySelector('[data-chipfind]'), say = b.querySelector('[data-chipn]');
    function sum() { var n = 0; chips.forEach(function (c) { var on = c.querySelector('input').checked; c.classList.toggle('on', on); if (on) n++; }); say.textContent = n + ' selected'; }
    function set(on) { chips.forEach(function (c) { if (!c.hidden || !on) c.querySelector('input').checked = on; }); sum(); }
    find.addEventListener('input', function () { chips.forEach(function (c) { c.hidden = !finds(c.textContent, find.value); }); });
    find.addEventListener('keydown', function (e) { if (e.key === 'Enter') e.preventDefault(); });
    chips.forEach(function (c) { c.addEventListener('change', sum); });
    var all = b.querySelector('[data-chipall]'), none = b.querySelector('[data-chipnone]');
    if (all) { all.addEventListener('click', function () { set(true); }); none.addEventListener('click', function () { set(false); }); }
    sum();
  });

  // ---------- Search in a table that's all on the page ----------
  $$('[data-rowfind]').forEach(function (i) {
    var trs = $$('tbody tr', document.querySelector(i.dataset.rowfind));
    i.addEventListener('input', function () { trs.forEach(function (tr) { tr.hidden = !finds(tr.cells[0].textContent, i.value); }); });
  });
})();
