// Outreach, Brands & contacts: tick people by category and brand, and sort and filter the list from its headings.
(function () {
  'use strict';
  var ppl = document.querySelector('[data-orpeople]'); // a brand's own page: one more contact
  if (ppl) {
    var more = ppl.querySelector('[data-more]'), blank = ppl.querySelector('template'), made = 1;
    more.hidden = false;
    more.addEventListener('click', function () {
      while (ppl.querySelector('[name="p[n' + made + '][name]"]')) made++;
      var box = document.createElement('div'); box.innerHTML = blank.innerHTML.replace(/p\[nX\]/g, 'p[n' + made++ + ']');
      var one = box.firstElementChild; ppl.insertBefore(one, blank); one.querySelector('input').focus();
    });
  }
  var table = document.querySelector('[data-orlist]');
  if (!table) return;
  var KEY = 'orlist', body = table.tBodies[0];
  function $$(s, r) { return Array.prototype.slice.call((r || document).querySelectorAll(s)); }
  function el(tag, t, cls) { var e = document.createElement(tag); if (t) e.textContent = t; if (cls) e.className = cls; if (tag === 'button') e.type = 'button'; return e; }
  function fold(s) { return s.toLowerCase().normalize('NFD').replace(/[\u0300-\u036f]/g, ''); }
  function many(n, one, more) { return n + ' ' + (n === 1 ? one : more); }
  function az(a, b) { return a.localeCompare(b, 'en', { sensitivity: 'base', numeric: true }); }
  var rows = $$('tr', body).map(function (tr, i) {
    var d = tr.dataset, w = +d.w;
    return { tr: tr, i: i, brand: d.b, cats: d.c ? d.c.split('|') : ['No category'], day: +d.t, note: d.n === '1', people: +d.p, mails: w, ticks: $$('.or-w input', tr), on: true };
  });
  var size = {};
  rows.forEach(function (r) { r.cats.forEach(function (c) { size[c] = (size[c] || 0) + 1; }); });

  /* ---------- What is filtered and sorted. Kept for this tab, so saving a note doesn't lose it. ---------- */
  var KINDS = { ready: 'Contact saved, no email written', written: 'Email already written', none: 'No contact yet', note: 'Has a note' };
  var SORTS = {
    brand: { col: 'brand', dirs: { 1: 'A to Z', '-1': 'Z to A' }, say: 'brand', by: function (a, b) { return az(a.brand, b.brand); } },
    people: { col: 'brand', dirs: { 1: 'Most contacts' }, say: '', by: function (a, b) { return b.people - a.people; } },
    newest: { col: 'brand', dirs: { 1: 'Newest contacts' }, say: '', by: function (a, b) { return b.day - a.day; } },
    cat: { col: 'cat', dirs: { 1: 'A to Z', '-1': 'Z to A' }, say: 'category', by: function (a, b) { return az(first(a), first(b)); } },
    size: { col: 'cat', dirs: { 1: 'Biggest categories' }, say: '', by: function (a, b) { return size[first(b)] - size[first(a)] || az(first(a), first(b)); } }
  };
  var st = { brand: [], cat: [], kind: [], sort: [] };
  try { var old = JSON.parse(sessionStorage.getItem(KEY)); if (old) Object.keys(st).forEach(function (k) { if (Array.isArray(old[k])) st[k] = old[k]; }); } catch (e) { /* starts clean */ }
  st.kind = st.kind.filter(function (k) { return KINDS[k]; });
  st.sort = st.sort.filter(function (s) { return s && SORTS[s[0]] && SORTS[s[0]].dirs[s[1]]; });
  function first(r) { return st.cat.length ? r.cats.filter(function (c) { return st.cat.indexOf(c) >= 0; })[0] || r.cats[0] : r.cats[0]; } // a brand sorts under the category being looked at
  function is(r, k) { return k === 'ready' ? r.ticks.length > 0 && !r.mails : k === 'written' ? r.mails > 0 : k === 'none' ? !r.people && !r.mails : r.note; }
  function passes(r, but) {
    return (but === 'brand' || !st.brand.length || st.brand.indexOf(r.brand) >= 0) &&
      (but === 'cat' || !st.cat.length || r.cats.some(function (c) { return st.cat.indexOf(c) >= 0; })) &&
      (but === 'kind' || !st.kind.length || st.kind.some(function (k) { return is(r, k); }));
  }
  function apply() {
    // No two brands share a name, so sorting by name always comes last. Otherwise the other sorts could never show.
    var order = st.sort.slice().sort(function (a, b) { return (a[0] === 'brand') - (b[0] === 'brand'); });
    rows.forEach(function (r) { r.on = passes(r); r.tr.hidden = !r.on; });
    rows.slice().sort(function (a, b) {
      for (var i = 0; i < order.length; i++) { var x = SORTS[order[i][0]].by(a, b) * order[i][1]; if (x) return x; }
      return a.i - b.i;
    }).forEach(function (r) { body.appendChild(r.tr); });
    try { sessionStorage.setItem(KEY, JSON.stringify(st)); } catch (e) { /* only lost on reload */ }
    bar(order); heads(); choices(); count();
  }

  /* ---------- The line above the table: what is on, and how to take it off ---------- */
  var line = el('div', '', 'or-bar'), wrap = table.parentNode;
  wrap.parentNode.insertBefore(line, wrap);
  line.setAttribute('role', 'status');
  function bar(order) {
    line.textContent = '';
    var n = rows.filter(function (r) { return r.on; }).length;
    line.appendChild(el('b', n === rows.length ? many(n, 'brand', 'brands') : n + ' of ' + many(rows.length, 'brand', 'brands')));
    function tag(t, off) { var b = el('button', t + ' ×', 'pill sm'); b.setAttribute('aria-label', 'Remove: ' + t); b.addEventListener('click', function () { off(); apply(); }); line.appendChild(b); }
    function group(k, word, name) {
      if (st[k].length > 4) tag(st[k].length + ' ' + word, function () { st[k] = []; });
      else st[k].forEach(function (v) { tag(name ? name[v] : v, function () { st[k] = st[k].filter(function (x) { return x !== v; }); }); });
    }
    group('cat', 'categories'); group('brand', 'brands'); group('kind', 'kinds', KINDS);
    order.forEach(function (s, i) {
      var S = SORTS[s[0]], t = S.dirs[s[1]];
      tag((i ? 'then ' : 'Sorted by ') + (S.say ? S.say + ', ' + t : t.toLowerCase() + ' first'), function () { st.sort = st.sort.filter(function (x) { return x[0] !== s[0]; }); });
    });
    if (st.cat.length || st.brand.length || st.kind.length || st.sort.length) {
      var c = el('button', 'Clear all', 'linkish'); c.addEventListener('click', function () { st = { brand: [], cat: [], kind: [], sort: [] }; apply(); }); line.appendChild(c);
    }
    if (!n) line.appendChild(el('span', 'No brands match. Remove a filter to see more.', 'hint'));
  }

  /* ---------- Sort and filter from the Brand and Category headings ---------- */
  var btns = {}, panel = null, from = null;
  [['brand', 0], ['cat', 1]].forEach(function (x) {
    var th = table.tHead.rows[0].cells[x[1]], b = el('button', th.textContent, 'th-f');
    b.setAttribute('aria-expanded', 'false'); b.setAttribute('aria-haspopup', 'dialog'); b.title = 'Sort and filter';
    b.addEventListener('click', function () { if (from === b) shut(true); else open(x[0], b); });
    th.textContent = ''; th.appendChild(b); btns[x[0]] = b;
  });
  function heads() {
    Object.keys(btns).forEach(function (k) {
      btns[k].classList.toggle('on', st[k].length > 0 || (k === 'brand' && st.kind.length > 0) || st.sort.some(function (s) { return SORTS[s[0]].col === k; }));
    });
  }
  function place() {
    if (!panel) return;
    var r = from.getBoundingClientRect(), vw = document.documentElement.clientWidth, vh = window.innerHeight;
    var below = vh - r.bottom - 14, above = r.top - 14, up = below < 320 && above > below;
    panel.style.maxHeight = Math.max(200, up ? above : below) + 'px';
    panel.style.left = Math.max(8, Math.min(r.left, vw - 8 - panel.offsetWidth)) + 'px';
    panel.style.top = up ? 'auto' : Math.max(8, r.bottom + 6) + 'px';
    panel.style.bottom = up ? Math.max(8, vh - r.top + 6) + 'px' : 'auto';
  }
  function shut(back) {
    if (!panel) return;
    var b = from; b.setAttribute('aria-expanded', 'false');
    panel.remove(); panel = from = null;
    if (back) b.focus();
  }
  function check(t, on, change, extra) {
    var l = el('label', '', 'or-c'), i = el('input'); i.type = 'checkbox'; i.checked = on;
    i.addEventListener('change', function () { change(i.checked); });
    l.appendChild(i); l.appendChild(el('span', t)); if (extra) l.appendChild(el('small', extra));
    return l;
  }
  function flip(k, v, on) { st[k] = st[k].filter(function (x) { return x !== v; }); if (on) st[k].push(v); }
  function open(col, b) {
    shut();
    from = b; panel = el('div', '', 'or-panel'); b.setAttribute('aria-expanded', 'true');
    panel.setAttribute('role', 'dialog'); panel.setAttribute('aria-label', 'Sort and filter by ' + (col === 'brand' ? 'brand' : 'category'));
    // sorting
    panel.appendChild(el('h3', 'Sort'));
    var sorts = el('div', '', 'or-row'), pills = [];
    Object.keys(SORTS).forEach(function (k) {
      if (SORTS[k].col === col) Object.keys(SORTS[k].dirs).forEach(function (d) {
        var p = el('button', SORTS[k].dirs[d], 'pill sm');
        p.addEventListener('click', function () {
          var had = st.sort.some(function (s) { return s[0] === k && s[1] === +d; }), at = st.sort.findIndex(function (s) { return s[0] === k; });
          if (had) st.sort.splice(at, 1); else if (at >= 0) st.sort[at] = [k, +d]; else st.sort.push([k, +d]);
          apply(); light();
        });
        pills.push([p, k, +d]); sorts.appendChild(p);
      });
    });
    function light() { pills.forEach(function (x) { var on = st.sort.some(function (s) { return s[0] === x[1] && s[1] === x[2]; }); x[0].classList.toggle('on', on); x[0].setAttribute('aria-pressed', on); }); }
    light(); panel.appendChild(sorts); panel.appendChild(el('p', 'You can use more than one. The first you pick counts most, but brand names A to Z always come last.', 'hint'));
    // kinds of brand
    if (col === 'brand') {
      panel.appendChild(el('h3', 'Show only'));
      Object.keys(KINDS).forEach(function (k) {
        panel.appendChild(check(KINDS[k], st.kind.indexOf(k) >= 0, function (on) { flip('kind', k, on); apply(); names(); }, String(rows.filter(function (r) { return passes(r, 'kind') && is(r, k); }).length)));
      });
    }
    // the names
    panel.appendChild(el('h3', col === 'brand' ? 'Brands' : 'Categories'));
    var find = el('input'), tools = el('div', '', 'or-row'), all = el('button', 'Tick all shown', 'linkish'), none = el('button', 'Untick all', 'linkish'), list = el('div', '', 'or-names');
    find.type = 'search'; find.placeholder = 'Type to find'; find.setAttribute('aria-label', col === 'brand' ? 'Find a brand' : 'Find a category');
    find.addEventListener('input', names);
    all.addEventListener('click', function () { shown().forEach(function (v) { flip(col, v, true); }); apply(); names(); });
    none.addEventListener('click', function () { st[col] = []; apply(); names(); });
    tools.appendChild(all); tools.appendChild(none);
    [find, tools, list].forEach(function (x) { panel.appendChild(x); });
    var counts = {};
    function shown() {
      var q = fold(find.value).trim(); counts = {};
      rows.forEach(function (r) { if (passes(r, col)) (col === 'brand' ? [r.brand] : r.cats).forEach(function (v) { counts[v] = (counts[v] || 0) + 1; }); });
      st[col].forEach(function (v) { counts[v] = counts[v] || 0; }); // a ticked one stays in reach
      return Object.keys(counts).filter(function (v) { return fold(v).indexOf(q) >= 0; }).sort(az);
    }
    function names() {
      var y = list.scrollTop, v = shown();
      list.textContent = '';
      v.forEach(function (n) { list.appendChild(check(n, st[col].indexOf(n) >= 0, function (on) { flip(col, n, on); apply(); }, col === 'cat' ? String(counts[n]) : '')); });
      if (!v.length) list.appendChild(el('p', 'No match', 'hint'));
      list.scrollTop = y;
    }
    names();
    var ok = el('button', 'Done', 'btn pri sm'); ok.addEventListener('click', function () { shut(true); });
    var foot = el('div', '', 'or-foot'); foot.appendChild(ok); panel.appendChild(foot);
    document.body.appendChild(panel); place();
    find.focus({ preventScroll: true });
  }
  document.addEventListener('mousedown', function (e) { if (panel && !panel.contains(e.target) && !from.contains(e.target)) shut(); });
  document.addEventListener('keydown', function (e) { if (panel && e.key === 'Escape') { e.preventDefault(); shut(true); } });
  document.addEventListener('focusin', function (e) { if (panel && !panel.contains(e.target) && e.target !== from) shut(); });
  window.addEventListener('scroll', function (e) { if (panel && !(e.target.nodeType === 1 && panel.contains(e.target))) place(); }, true);
  window.addEventListener('resize', place);
  $$('[data-orreset]').forEach(function (a) { a.addEventListener('click', function () { try { sessionStorage.removeItem(KEY); } catch (e) { /* nothing kept */ } }); });

  /* ---------- Who to write to: everyone, or a category, then brand by brand ---------- */
  var all = document.querySelector('[data-orall]'), pick = null, scope = '', chips, told, hid, choices = function () {}, count = function () {};
  if (all) {
    var allText = all.parentNode.lastChild, tools = document.querySelector('[data-orby]');
    pick = document.querySelector('[data-orcat]'); chips = document.querySelector('[data-orbrands]'); told = document.querySelector('[data-orcount]'); hid = all.form.elements.pickcat;
    tools.hidden = false;
    var able = function (c) { return rows.filter(function (r) { return r.on && r.ticks.length && (!c || r.cats.indexOf(c) >= 0); }); };
    var set = function (list, on) { list.forEach(function (r) { r.ticks.forEach(function (t) { t.checked = on; }); }); };
    var full = function (r) { return r.ticks.every(function (t) { return t.checked; }); };
    var had = '';
    choices = function () { // only categories that have someone to write to in the list as it is now
      var n = {}, o = '';
      able('').forEach(function (r) { r.cats.forEach(function (c) { n[c] = (n[c] || 0) + 1; }); });
      o = JSON.stringify(n);
      if (o === had) return;
      had = o; pick.textContent = '';
      if (scope && !n[scope]) scope = '';
      pick.appendChild(new Option('Choose a category', ''));
      Object.keys(n).sort(az).forEach(function (c) { pick.appendChild(new Option(c + ' (' + many(n[c], 'brand', 'brands') + ')', c)); });
      pick.value = scope;
    };
    count = function () {
      var here = able(''), t = 0, out = 0, b = 0;
      rows.forEach(function (r) { var c = r.ticks.filter(function (x) { return x.checked; }).length; t += c; if (c) b++; if (!r.on) out += c; });
      allText.textContent = ' Select all ' + here.reduce(function (s, r) { return s + r.ticks.length; }, 0) + ' in this list';
      all.checked = here.length > 0 && here.every(full); all.disabled = !here.length;
      told.textContent = t ? many(t, 'person', 'people') + ' at ' + many(b, 'brand', 'brands') + ' ticked.' + (out ? ' ' + out + (out === 1 ? ' is' : ' are') + ' hidden by your filters but still ticked.' : '') : 'Nobody is ticked yet.';
      hid.value = scope;
      chips.hidden = !scope;
      if (!scope) return;
      var list = able(scope).sort(function (x, y) { return az(x.brand, y.brand); }), sig = scope + '|' + list.map(function (r) { return r.i; }).join();
      if (chips.dataset.sig !== sig) {
        chips.dataset.sig = sig; chips.textContent = '';
        var top = el('div', '', 'or-row'), box = el('div', '', 'or-chips');
        top.appendChild(el('b', scope));
        [['Tick all', true], ['Untick all', false]].forEach(function (x) { var a = el('button', x[0], 'linkish'); a.addEventListener('click', function () { set(able(scope), x[1]); count(); }); top.appendChild(a); });
        list.forEach(function (r) {
          var l = check(r.brand, false, function (on) { set([r], on); count(); }, r.ticks.length > 1 ? String(r.ticks.length) + ' people' : '');
          l.className = 'or-chip'; l.row = r; box.appendChild(l);
        });
        chips.appendChild(top); chips.appendChild(box);
      }
      $$('.or-chip', chips).forEach(function (l) {
        var i = l.querySelector('input'), some = l.row.ticks.some(function (t) { return t.checked; });
        i.checked = full(l.row); i.indeterminate = some && !i.checked; l.classList.toggle('on', some);
      });
    };
    all.addEventListener('change', function () { scope = ''; pick.value = ''; set(able(''), all.checked); count(); });
    pick.addEventListener('change', function () { scope = pick.value; set(rows, false); if (scope) set(able(scope), true); count(); });
    rows.forEach(function (r) { r.ticks.forEach(function (t) { t.addEventListener('change', count); }); });
    window.addEventListener('pageshow', function () { count(); });
  }
  apply();
})();
