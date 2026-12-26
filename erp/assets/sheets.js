/* Quote sheets: the branded PDF, the editor, and turning an uploaded file into a sheet. Everything runs in the browser. */
(function () {
  'use strict';
  var V = (document.currentScript.src.split('?')[1] || '');
  function $(s, r) { return (r || document).querySelector(s); }
  function $$(s, r) { return Array.prototype.slice.call((r || document).querySelectorAll(s)); }
  function txt(v) { return v === null || v === undefined ? '' : String(v).replace(/[\s\u00a0]+/g, ' ').trim(); }

  // ---------- the PDF ----------
  var tools = null;
  function script(src) { return new Promise(function (ok, no) { var s = document.createElement('script'); s.src = src + '?' + V; s.onload = ok; s.onerror = no; document.head.appendChild(s); }); }
  function bytes(u) { return fetch(u).then(function (r) { if (!r.ok) throw new Error(u); return r.arrayBuffer(); }); }
  function load() {
    if (!tools) {
      var A = '/erp/assets/pf/';
      tools = Promise.all([script(A + 'pdf-lib.min.js'), script(A + 'fontkit.umd.min.js'), bytes(A + 'montserrat-500.ttf?' + V), bytes(A + 'montserrat-700.ttf?' + V), bytes('/img/circulr-wordmark.png')]);
      tools.catch(function () { tools = null; });
    }
    return tools;
  }
  function makePdf(s) {
    return load().then(function (t) {
      var L = window.PDFLib;
      return L.PDFDocument.create().then(function (doc) {
        doc.registerFontkit(window.fontkit);
        doc.setTitle(s.title); doc.setAuthor('Circulr Entertainment'); doc.setCreator('Circulr Entertainment'); doc.setProducer('Circulr Entertainment');
        var o = { subset: true, features: { liga: false, clig: false } };
        return Promise.all([doc.embedFont(t[2], o), doc.embedFont(t[3], o), doc.embedPng(t[4])]).then(function (e) {
          draw(doc, L, s, e[0], e[1], e[2]);
          return doc.save();
        });
      });
    }).then(function (b) { return new Blob([b], { type: 'application/pdf' }); });
  }
  function plainUrl(u) { try { return new URL(u).href; } catch (e) { return u; } }
  function draw(doc, L, s, reg, bold, logo) {
    var wide = s.cols.length > 8, W = wide ? 841.89 : 595.28, H = wide ? 595.28 : 841.89, M = 43, IN = W - 2 * M, PAD = 6;
    function hex(c) { return L.rgb(parseInt(c.slice(0, 2), 16) / 255, parseInt(c.slice(2, 4), 16) / 255, parseInt(c.slice(4), 16) / 255); }
    var O = hex('ec5100'), INK = hex('141414'), GREY = hex('6b655e'), LINE = hex('d9d2c9'), TINT = hex('faf5f1'), BLUE = hex('1155cc'), WHITE = hex('ffffff');
    var has = { r: new Set(reg.getCharacterSet()), b: new Set(bold.getCharacterSet()) };
    function ok(t, f) { var S = f === bold ? has.b : has.r; return Array.from(t).map(function (c) { return S.has(c.codePointAt(0)) ? c : ''; }).join('').replace(/ {2,}/g, ' ').trim(); }
    function wrap(t, f, z, w) {
      var out = [], cur = '';
      ok(t, f).split(' ').forEach(function (x) {
        while (f.widthOfTextAtSize(x, z) > w && x.length > 1) { // one very long word, such as a web address
          var n = x.length; while (n > 1 && f.widthOfTextAtSize(x.slice(0, n), z) > w) n--;
          if (cur) { out.push(cur); cur = ''; }
          out.push(x.slice(0, n)); x = x.slice(n);
        }
        if (cur && f.widthOfTextAtSize(cur + ' ' + x, z) > w) { out.push(cur); cur = x; } else cur = cur ? cur + ' ' + x : x;
      });
      if (cur) out.push(cur);
      return out.length ? out : [''];
    }
    // Columns as wide as their text needs, then stretched or squeezed to the page
    var z = 8.2, hz = 7.2, need;
    function measure() {
      return s.cols.map(function (c, i) {
        var f = c[0] === 'name' || c[0] === 'money' ? bold : reg, w = 24;
        s.rows.forEach(function (r) { w = Math.max(w, reg.widthOfTextAtSize(ok(r.c[i], f), z) * (f === bold ? 1.09 : 1)); });
        ok(c[1].toUpperCase(), bold).split(' ').forEach(function (x) { w = Math.max(w, bold.widthOfTextAtSize(x, hz) + x.length * 0.4); });
        return w + 2 * PAD;
      });
    }
    function sum(a) { return a.reduce(function (x, y) { return x + y; }, 0); }
    need = measure();
    while (sum(need) > IN && z > 6.4) { z -= 0.3; hz -= 0.2; need = measure(); }
    var total = sum(need), k = IN / total;
    if (total > IN) { var cap = IN / s.cols.length; var big = sum(need.map(function (w) { return Math.max(0, w - cap); })), over = total - IN; need = need.map(function (w) { return w - Math.max(0, w - cap) / big * over; }); }
    else need = need.map(function (w) { return w * k; });
    var X = [M]; need.forEach(function (w, i) { X.push(X[i] + w); });

    var pages = [], page, y, links;
    function put(t, x, yy, size, f, col, gap) {
      t = ok(t, f); if (!t) return 0;
      if (gap) page.pushOperators(L.pushGraphicsState(), L.setCharacterSpacing(gap));
      page.drawText(t, { x: x, y: yy, size: size, font: f, color: col });
      if (gap) page.pushOperators(L.popGraphicsState());
      return f.widthOfTextAtSize(t, size) + (gap || 0) * t.length;
    }
    function mid(t, yy, size, f, col, gap) { t = ok(t, f); put(t, (W - f.widthOfTextAtSize(t, size) - (gap || 0) * (t.length - 1)) / 2, yy, size, f, col, gap); }
    function link(u, x, yy, w, h) { links.push(doc.context.register(doc.context.obj({ Type: 'Annot', Subtype: 'Link', Rect: [x, yy, x + w, yy + h], Border: [0, 0, 0], A: { Type: 'Action', S: 'URI', URI: L.PDFString.of(plainUrl(u)) } }))); }
    function start() {
      page = doc.addPage([W, H]); links = []; pages.push([page, links]);
      var lw = 126, lh = lw * logo.height / logo.width;
      page.drawImage(logo, { x: (W - lw) / 2, y: H - 30 - lh, width: lw, height: lh });
      y = H - 62;
      page.drawLine({ start: { x: M, y: y }, end: { x: W - M, y: y }, thickness: 0.8, color: hex('8a837b') });
      y -= pages.length === 1 ? 22 : 12;
      if (pages.length > 1) return;
      wrap(s.title.toUpperCase(), bold, 14, IN * 0.8).forEach(function (l) { mid(l, y, 14, bold, O, 1.3); y -= 18; });
      if (s.sub) { y += 2; wrap(s.sub, reg, 8, IN).forEach(function (l) { mid(l, y, 8, reg, GREY); y -= 11; }); }
      y -= 4;
    }
    var heads = s.cols.map(function (c, i) { return wrap(c[1].toUpperCase(), bold, hz, need[i] - 2 * PAD - 4); }), hh = 13 + Math.max.apply(null, heads.map(function (l) { return l.length; })) * (hz + 1.8);
    function header() {
      page.drawRectangle({ x: M, y: y - hh, width: IN, height: hh, color: O });
      heads.forEach(function (l, i) { l.forEach(function (t, j) { put(t, X[i] + PAD, y - hh / 2 + (l.length / 2 - j) * (hz + 1.8) - hz * 0.9, hz, bold, WHITE, 0.4); }); });
      y -= hh;
    }
    start(); header();
    s.rows.forEach(function (r, n) {
      var cells = s.cols.map(function (c, i) { return wrap(r.c[i], c[0] === 'name' || c[0] === 'money' ? bold : reg, z, need[i] - 2 * PAD); });
      var h = 9.6 + Math.max.apply(null, cells.map(function (l) { return l.length; })) * (z + 2.4);
      if (y - h < 48) { start(); header(); }
      if (n % 2) page.drawRectangle({ x: M, y: y - h, width: IN, height: h, color: TINT });
      cells.forEach(function (l, i) {
        var t = s.cols[i][0], f = t === 'name' || t === 'money' ? bold : reg, u = r.u && r.u[i], col = u ? BLUE : (t === 'money' ? O : INK);
        l.forEach(function (x, j) {
          var yy = y - h / 2 + (l.length / 2 - j) * (z + 2.4) - z * 0.95, w = put(x, X[i] + PAD, yy, z, f, col);
          if (u && w) { page.drawLine({ start: { x: X[i] + PAD, y: yy - 1.4 }, end: { x: X[i] + PAD + w, y: yy - 1.4 }, thickness: 0.5, color: BLUE }); link(u, X[i] + PAD, yy - 3, w, z + 4); }
        });
      });
      y -= h;
      page.drawLine({ start: { x: M, y: y }, end: { x: W - M, y: y }, thickness: 0.4, color: LINE });
    });
    if (s.terms.length) {
      var T = s.terms.map(function (t) { return wrap(t, reg, 9, IN - 16); }), th = 46 + sum(T.map(function (l) { return l.length * 13 + 4; }));
      if (y - th < 48) { start(); y -= 14; } else y -= 32;
      put('Please note', M, y, 12, bold, O); y -= 20;
      T.forEach(function (l) {
        if (y - l.length * 13 < 48) { start(); y -= 14; }
        page.drawCircle({ x: M + 4, y: y + 3, size: 1.6, color: O });
        l.forEach(function (x) { put(x, M + 14, y, 9, reg, INK); y -= 13; });
        y -= 4;
      });
    }
    pages.forEach(function (p, i) {
      page = p[0]; links = p[1];
      var a = 'Circulr Entertainment', b = '  |  Page ' + (i + 1) + ' of ' + pages.length, wa = reg.widthOfTextAtSize(a, 7.5), wb = reg.widthOfTextAtSize(b, 7.5), x = (W - wa - wb) / 2;
      page.drawText(a, { x: x, y: 26, size: 7.5, font: reg, color: BLUE }); page.drawText(b, { x: x + wa, y: 26, size: 7.5, font: reg, color: GREY });
      link('https://circulrentertainment.com/', x, 23, wa, 11);
      page.node.set(L.PDFName.of('Annots'), doc.context.obj(links));
    });
  }
  // ---------- downloading, sending and choosing ----------
  var IOS = /iP(hone|ad|od)/.test(navigator.userAgent) || (/Mac/.test(navigator.platform) && navigator.maxTouchPoints > 1), HOME = IOS && navigator.standalone === true;
  var shown = $('[data-qs]'), S = shown && JSON.parse(shown.dataset.qs);
  var canSend = (function () { try { return !!navigator.canShare && navigator.canShare({ files: [new File(['x'], 'x.pdf', { type: 'application/pdf' })] }); } catch (e) { return false; } })();
  /** Makes the PDF, then saves it or opens the phone's share sheet. An app on an iPhone's Home Screen can't save a file itself, so there both open the share sheet, which has Save to Files. */
  function give(b, get, send, make) {
    var ready = null, forWhat = '', name = b.textContent;
    b.addEventListener('click', function () {
      var s = get(), k = JSON.stringify(s), file = 'Circulr ' + s.title.replace(/[\\/:*?"<>|]+/g, '-') + '.pdf';
      function out(blob) {
        if ((send || HOME) && canSend) return navigator.share({ files: [new File([blob], file, { type: 'application/pdf' })] }).then(function () { b.textContent = name; }, function (e) {
          if (e && e.name === 'NotAllowedError') { ready = blob; forWhat = k; b.textContent = 'PDF ready, tap again'; } // making it took too long for the phone to still count the tap
          else b.textContent = name;
        });
        var a = document.createElement('a'), u = URL.createObjectURL(blob);
        a.href = u; a.download = file; document.body.appendChild(a); a.click(); a.remove(); setTimeout(function () { URL.revokeObjectURL(u); }, 60000); b.textContent = name;
      }
      if (ready && forWhat === k) { var had = ready; ready = null; out(had); return; }
      b.disabled = true; b.textContent = 'Making the PDF…';
      (make || makePdf)(s).then(out).catch(function (e) { if (window.console) console.warn(e); b.textContent = name; window.alert('The PDF couldn’t be made. Refresh the page and try again.'); }).then(function () { b.disabled = false; });
    });
  }
  window.CirculrPdf = { load: load, give: give, plainUrl: plainUrl, canSend: canSend && window.matchMedia('(pointer: coarse)').matches }; // the show-day sheet uses the same tools
  if (S) {
    var down = $('[data-qs-pdf]'), send = $('[data-qs-send]'), touchy = window.matchMedia('(pointer: coarse)').matches;
    if (down) give(down, function () { return S; });
    if (send && canSend && touchy) { send.hidden = false; give(send, function () { return S; }, true); }
    if (touchy && canSend) load().catch(function () {}); // ready before the button is tapped
    chooser();
  }
  function chooser() {
    var on = $('[data-pick-on]');
    if (!on) return;
    var box = $('[data-pick-box]'), bar = $('[data-pick-bar]'), n = $('[data-pick-n]'), find = $('[data-pick-find]'), only = $('[data-pick-only]'), title = $('[data-pick-title]'), rows = $$('tbody tr', shown), ticks = [], at = 0;
    S.cols.forEach(function (c, i) { if (c[0] === 'name') at = i; });
    function plain(t) { return t.toLowerCase().normalize('NFD').replace(/[^a-z0-9]/g, ''); }
    function chosen() { return ticks.reduce(function (o, t, i) { if (t.checked) o.push(i); return o; }, []); }
    function paint() {
      var k = plain(find.value), c = 0;
      rows.forEach(function (tr, i) {
        var y = ticks[i].checked; if (y) c++;
        tr.classList.toggle('picked', y);
        tr.hidden = (!!k && plain(S.rows[i].c[at]).indexOf(k) < 0) || (only.checked && !y);
      });
      n.textContent = c + (c === 1 ? ' artist chosen' : ' artists chosen');
      $$('button', bar).forEach(function (b) { b.disabled = !c; });
    }
    function setup() {
      var th = document.createElement('th'); th.className = 'pk'; th.scope = 'col'; th.innerHTML = '<span class="sr">Chosen</span>'; $('thead tr', shown).prepend(th);
      rows.forEach(function (tr, i) {
        var td = document.createElement('td'), c = document.createElement('input');
        td.className = 'pk'; c.type = 'checkbox'; c.setAttribute('aria-label', S.rows[i].c[at] || 'Row ' + (i + 1)); td.appendChild(c); tr.prepend(td); ticks.push(c);
        c.addEventListener('change', paint);
        tr.addEventListener('click', function (e) { if (!shown.classList.contains('picking') || e.target === c || e.target.closest('a')) return; c.checked = !c.checked; paint(); });
      });
    }
    on.addEventListener('click', function () {
      var go = box.hidden;
      if (go && !ticks.length) setup();
      box.hidden = bar.hidden = !go; shown.classList.toggle('picking', go); on.setAttribute('aria-expanded', go);
      on.textContent = go ? 'Stop choosing' : 'Choose artists'; down.hidden = go; if (send) send.hidden = go || !(canSend && touchy);
      if (go) { paint(); load().catch(function () {}); } else rows.forEach(function (tr) { tr.hidden = false; tr.classList.remove('picked'); });
    });
    find.addEventListener('input', paint); only.addEventListener('change', paint);
    $('[data-pick-all]').addEventListener('click', function () { rows.forEach(function (tr, i) { if (!tr.hidden) ticks[i].checked = true; }); paint(); });
    $('[data-pick-none]').addEventListener('click', function () { ticks.forEach(function (t) { t.checked = false; }); only.checked = false; paint(); });
    function part() { return { title: txt(title.value) || S.title, sub: S.sub, cols: S.cols, rows: chosen().map(function (i) { return S.rows[i]; }), terms: S.terms }; }
    give($('[data-pick-pdf]'), part);
    if (canSend && touchy) { $('[data-pick-send]').hidden = false; give($('[data-pick-send]'), part, true); }
    bar.addEventListener('submit', function () { bar.elements.rows.value = JSON.stringify(chosen()); bar.elements.title.value = title.value; });
  }
  var copy = $('[data-qs-copy]'), pass = $('[data-qs-sharelink]');
  if (copy) copy.addEventListener('click', function () {
    var i = $('[data-qs-link]');
    (navigator.clipboard ? navigator.clipboard.writeText(i.value) : Promise.reject()).catch(function () { i.select(); document.execCommand('copy'); }).then(function () { copy.textContent = 'Copied'; setTimeout(function () { copy.textContent = 'Copy link'; }, 2000); });
  });
  if (pass && navigator.share && touchy) {
    pass.hidden = false;
    pass.addEventListener('click', function () { navigator.share({ title: S.title, url: $('[data-qs-link]').value }).catch(function () {}); });
  }

  // ---------- the editor ----------
  var form = $('[data-qs-form]');
  if (!form) return;
  var info = JSON.parse($('#qs-data').textContent), table = $('[data-qs-table]'), D = JSON.parse(form.elements.data.value), dirty = false, saving = false, open = new Set();
  var note = $('[data-qs-dirty]'), who = {};
  function key(s) { return (s || '').toLowerCase().normalize('NFD').replace(/[^a-z0-9]/g, ''); }
  info.artists.forEach(function (a) { who[key(a[0])] = a; var o = document.createElement('option'); o.value = a[0]; $('#qs-names').appendChild(o); });
  function touch() { dirty = true; note.hidden = false; }
  function el(tag, attrs, kids) {
    var e = document.createElement(tag);
    Object.keys(attrs || {}).forEach(function (k) { if (k === 'text') e.textContent = attrs[k]; else if (k === 'value') e.value = attrs[k]; else e.setAttribute(k, attrs[k]); });
    (kids || []).forEach(function (c) { e.appendChild(c); });
    return e;
  }
  function small(label, sign, fn) { var b = el('button', { type: 'button', 'class': 'qs-x', 'aria-label': label, title: label, text: sign }); b.addEventListener('click', fn); return b; }
  function nameCol() { for (var i = 0; i < D.cols.length; i++) if (D.cols[i][0] === 'name') return i; return 0; }
  function widths(t) { return { name: 220, ig: 165, yt: 165, money: 130, link: 200, text: 130 }[t]; }
  function row(r) {
    var tr = el('tr'), sum = el('button', { type: 'button', 'aria-expanded': open.has(r) }); // on a phone each artist is one line that opens
    function brief() {
      sum.textContent = '';
      sum.appendChild(el('b', { text: r.c[nameCol()] || 'New artist' }));
      sum.appendChild(el('span', { text: D.cols.map(function (c, i) { return c[0] === 'money' ? r.c[i] : ''; }).filter(Boolean).slice(0, 3).join(' · ') }));
    }
    brief(); tr.classList.toggle('open', open.has(r));
    sum.addEventListener('click', function () { var on = !open.has(r); if (on) open.add(r); else open.delete(r); tr.classList.toggle('open', on); sum.setAttribute('aria-expanded', on); });
    tr.addEventListener('input', brief);
    tr.appendChild(el('td', { 'class': 'qs-sum' }, [sum]));
    D.cols.forEach(function (c, i) {
      var t = c[0], inp = el('input', { value: r.c[i] || '', maxlength: 200, 'aria-label': c[1] || 'Column ' + (i + 1), 'class': t === 'money' ? 'm' : '' }), kids = [inp];
      if (t === 'name') {
        inp.setAttribute('list', 'qs-names');
        var l = el('input', { value: r.l || '', maxlength: 250, 'class': 'l', 'aria-label': 'Link on the name', placeholder: 'https://www.instagram.com/…', inputmode: 'url' });
        l.addEventListener('input', function () { r.l = l.value.trim(); });
        kids.push(l);
        inp.addEventListener('change', function () { fill(r); redraw(tr, r); });
      }
      inp.addEventListener('input', function () { r.c[i] = inp.value; });
      tr.appendChild(el('td', { 'data-h': c[1] || 'Column ' + (i + 1) }, kids));
    });
    var name = function () { return r.c[nameCol()] || 'this row'; };
    tr.appendChild(el('td', { 'class': 'qs-tools' }, [
      small('Move ' + name() + ' up', '↑', function () { move(r, -1); }), small('Move ' + name() + ' down', '↓', function () { move(r, 1); }),
      small('Remove ' + name(), '×', function () { D.rows.splice(D.rows.indexOf(r), 1); tr.remove(); touch(); })]));
    return tr;
  }
  function redraw(tr, r) { var n = row(r); tr.replaceWith(n); }
  function move(r, by) {
    var i = D.rows.indexOf(r), j = i + by;
    if (j < 0 || j >= D.rows.length) return;
    D.rows.splice(i, 1); D.rows.splice(j, 0, r);
    var b = $('tbody', table), tr = b.children[i];
    b.insertBefore(tr, by < 0 ? b.children[j] : b.children[j].nextSibling);
    $$('.qs-tools button', tr)[by < 0 ? 0 : 1].focus(); touch();
  }
  /** What the ERP knows about the artist, only where the row is empty. */
  function fill(r) {
    var a = who[key(r.c[nameCol()])];
    if (!a) return;
    if (!r.l) r.l = a[1];
    D.cols.forEach(function (c, i) {
      if (r.c[i]) return;
      if (c[0] === 'ig') r.c[i] = a[2]; else if (c[0] === 'yt') r.c[i] = a[3]; else if (c[0] === 'text' && /city|location|based/i.test(c[1])) r.c[i] = a[4];
    });
  }
  function draws() {
    table.textContent = '';
    var tr = el('tr');
    D.cols.forEach(function (c, i) {
      var lab = el('input', { value: c[1], maxlength: 60, 'aria-label': 'Heading of column ' + (i + 1), placeholder: 'Heading' }), sel = el('select', { 'aria-label': 'What column ' + (i + 1) + ' holds' });
      Object.keys(info.types).forEach(function (t) { if ((t === 'name') === (c[0] === 'name') || t === c[0]) sel.appendChild(el('option', { value: t, text: info.types[t] })); });
      sel.value = c[0]; sel.disabled = c[0] === 'name';
      lab.addEventListener('input', function () { c[1] = lab.value; sorts(); });
      sel.addEventListener('change', function () { c[0] = sel.value; if (c[0] === 'ig' || c[0] === 'yt') D.rows.forEach(fill); draws(); touch(); });
      var th = el('th', { scope: 'col' }, [lab, sel]);
      th.style.minWidth = widths(c[0]) + 'px';
      if (c[0] !== 'name') th.appendChild(small('Remove the column ' + c[1], '×', function () {
        if (D.rows.some(function (r) { return r.c[i]; }) && !window.confirm('Remove the column “' + c[1] + '” and everything in it?')) return;
        D.cols.splice(i, 1); D.rows.forEach(function (r) { r.c.splice(i, 1); }); draws(); touch();
      }));
      tr.appendChild(th);
    });
    tr.appendChild(el('th', { scope: 'col' }, [el('span', { 'class': 'sr', text: 'Move or remove' })]));
    table.appendChild(el('thead', {}, [tr]));
    table.appendChild(el('tbody', {}, D.rows.map(row)));
    sorts(); finds();
  }
  // ₹2,50,000++ / 2.5L / 80K / 2.8M as one number, to sort by
  function amount(t) {
    var m = String(t).replace(/[₹,]/g, '').match(/(\d+(?:\.\d+)?)\s*(k|l|lakhs?|cr|crores?|m|b)?\b/i);
    return m ? m[1] * ({ k: 1e3, l: 1e5, c: 1e7, m: 1e6, b: 1e9 }[(m[2] || '')[0] ? m[2][0].toLowerCase() : ''] || 1) : null;
  }
  var find = $('[data-qs-find]'), heads = $('[data-qs-heads]');
  function finds() { var k = key(find.value); $$('tbody tr', table).forEach(function (tr, i) { tr.hidden = !!k && key(D.rows[i].c[nameCol()]).indexOf(k) < 0; }); }
  find.addEventListener('input', function (e) { e.stopPropagation(); finds(); });
  find.addEventListener('keydown', function (e) { if (e.key === 'Enter') e.preventDefault(); });
  heads.addEventListener('click', function () { heads.setAttribute('aria-expanded', table.classList.toggle('heads')); });
  var sort = $('[data-qs-sort]');
  function sorts() {
    while (sort.options.length > 1) sort.remove(1);
    D.cols.forEach(function (c, i) { sort.appendChild(el('option', { value: i, text: c[1] || 'Column ' + (i + 1) })); });
  }
  sort.addEventListener('change', function () {
    if (sort.value === '') return;
    var i = +sort.value, t = D.cols[i][0], num = t === 'money' || t === 'ig' || t === 'yt' || D.rows.every(function (r) { return !r.c[i] || /^[\d.]+%?$/.test(r.c[i]); });
    D.rows.map(function (r, n) { return [r, n]; }).sort(function (a, b) {
      if (!num) return a[0].c[i].localeCompare(b[0].c[i]) || a[1] - b[1];
      var x = amount(a[0].c[i]), y = amount(b[0].c[i]);
      return (y === null ? -1 : y) - (x === null ? -1 : x) || a[1] - b[1];
    }).forEach(function (p, n) { D.rows[n] = p[0]; });
    draws(); sort.value = ''; touch();
  });
  $('[data-qs-row]').addEventListener('click', function () {
    var r = { l: '', c: D.cols.map(function () { return ''; }) };
    find.value = ''; finds(); open.add(r); D.rows.push(r); var tr = row(r); $('tbody', table).appendChild(tr); $$('input', tr)[nameCol()].focus(); touch();
  });
  $('[data-qs-col]').addEventListener('click', function () {
    if (D.cols.length >= 14) return;
    table.classList.add('heads'); heads.setAttribute('aria-expanded', 'true');
    D.cols.push(['text', '']); D.rows.forEach(function (r) { r.c.push(''); }); draws(); touch();
    var th = $$('thead th', table)[D.cols.length - 1]; th.scrollIntoView({ inline: 'center', block: 'nearest' }); $('input', th).focus();
  });
  form.addEventListener('input', touch);
  form.addEventListener('submit', function () {
    D.terms = $('[data-qs-terms]').value.split(/\n/);
    form.elements.data.value = JSON.stringify(D); saving = true;
  });
  window.addEventListener('beforeunload', function (e) { if (dirty && !saving) e.preventDefault(); });
  if (IOS) document.addEventListener('click', function (e) { // iPhones don't ask before a page is left
    if (dirty && !saving && e.target.closest('a[href]:not([target])') && !window.confirm('Leave without saving your changes?')) e.preventDefault();
  });
  draws();

  // ---------- turning a file into a sheet ----------
  var up = $('[data-qs-up]');
  if (!up) return;
  var file = $('[data-qs-file]'), msg = $('[data-qs-say]'), drop = $('[data-drop]', up), R = window.CirculrRead || {};
  var HEAD = [['name', /^(artists?|comedians?|comics?|talents?|performers?|names?)( ?names?)?$|artist ?name/i], ['yt', /subscri|you ?tube/i], ['ig', /follow/i], ['link', /profile|links?$|url|video|clip/i], ['money', /quote|price|rate|fee|cost|budget|charge|stor(y|ies)|post|reel|collab|\(₹\)|\brs\b|\binr\b/i], ['text', /location|city|based|language|genre|^er\b|engagement|note|category|gender|duration|type/i]];
  function kind(h) { h = txt(h); for (var i = 0; i < HEAD.length; i++) if (HEAD[i][1].test(h)) return HEAD[i][0]; return ''; }
  // Headings with spaced-out letters ("AR T I S T NAME") come out of a PDF in pieces
  var WORDS = ['ARTIST', 'COMEDIAN', 'NAME', 'INSTAGRAM', 'FOLLOWING', 'FOLLOWERS', 'YOUTUBE', 'SUBSCRIBERS', 'IG', 'STORY', 'STATIC', 'POST', 'REEL', 'VIDEO', 'QUOTE', 'PRICE', 'RATE', 'FEE', 'LOCATION', 'CITY', 'PROFILE', 'LINK', 'LANGUAGE', 'ENGAGEMENT', 'ER', '(₹)', '₹'];
  function heading(t) {
    var s = t.replace(/\s+/g, '').toUpperCase(), out = [];
    if (t.split(/\s+/).filter(function (x) { return x.length < 3; }).length < 2 && kind(t)) return t;
    while (s) { var w = WORDS.filter(function (x) { return s.indexOf(x) === 0; }).sort(function (a, b) { return b.length - a.length; })[0]; if (!w) return t; out.push(w); s = s.slice(w.length); }
    return out.join(' ');
  }
  function nice(h) { h = heading(txt(h)); return h === h.toUpperCase() && /[A-Z]{3}/.test(h) ? (h.charAt(0) + h.slice(1).toLowerCase()).replace(/\big\b/gi, 'IG').replace(/^er$/i, 'ER') : h; }
  var PRICE = /^(₹|rs\.?|inr)?\s*\d[\d,.]*\s*(k|l|lakhs?|cr|crores?)?\s*(\+{1,2}|\/-)?$/i, URLISH = /^(https?:\/\/|www\.)?[a-z0-9-]+(\.[a-z0-9-]+)+\/\S*$/i, STOP = /^\W*(please\s*note|terms|notes?\b|t\s*&\s*c)/i, FOOT = /page\s*\d+\s*(of|\/)\s*\d+|^circulr( entertainment)?$|^circulr entertainment\b.{0,22}$/i;

  /** grid: rows of {c: [text], u: [links]}. heads: heading text or null. */
  function build(o) {
    var n = Math.max.apply(null, o.grid.map(function (r) { return r.c.length; }).concat([o.heads ? o.heads.length : 0, 1])), i, cols = [];
    o.grid.forEach(function (r) { while (r.c.length < n) r.c.push(''); r.c = r.c.map(txt); r.u = r.u || []; });
    for (i = 0; i < n; i++) {
      var h = o.heads ? nice(o.heads[i] || '') : '', v = o.grid.map(function (r) { return r.c[i]; }).filter(Boolean), share = function (re) { return v.length && v.filter(function (x) { return re.test(x); }).length / v.length > 0.6; };
      var t = kind(h) || (share(URLISH) ? 'link' : share(PRICE) && !/%/.test(v[0]) ? 'money' : 'text');
      if (t === 'link' && !share(URLISH) && !o.grid.some(function (r) { return r.u[i]; })) t = 'text';
      if ((t === 'ig' || t === 'yt') && !share(/^\d[\d.,]*\s*(k|m|l|lakhs?|cr|b)?\+?$/i) && v.length) t = 'text';
      cols.push([t, h]);
    }
    var name = cols.findIndex(function (c) { return c[0] === 'name'; });
    if (name < 0) { name = cols.findIndex(function (c, k) { return c[0] === 'text' && o.grid.filter(function (r) { return /[a-z]{2} ?[a-z]*/i.test(r.c[k]) && !/^\d+$/.test(r.c[k]); }).length > o.grid.length / 2; }); if (name < 0) name = 0; cols[name] = ['name', cols[name][1] || 'Artist name']; }
    cols.forEach(function (c, k) { if (c[0] === 'name' && k !== name) c[0] = 'text'; if (!c[1]) c[1] = { money: 'Quote (₹)', link: 'Profile', ig: 'Instagram followers', yt: 'YouTube subscribers' }[c[0]] || ''; });
    var keep = cols.map(function (c, k) { return k; }).filter(function (k) { return k === name || o.grid.some(function (r) { return r.c[k] || r.u[k]; }); })
      .filter(function (k) { return !/^(s\.?\s*no\.?|sr\.?( no\.?)?|#|no\.?)$/i.test(cols[k][1]); }); // no empty columns, and no row numbers
    var rows = o.grid.map(function (r) {
      var l = /^https:/.test(r.u[name] || '') ? r.u[name] : '';
      if (/instagram\.com/.test(l)) l = l.replace(/\?.*$/, '');
      return { l: l, c: keep.map(function (k) { var t = r.c[k]; if (cols[k][0] === 'link' && r.u[k] && !URLISH.test(t)) t = r.u[k].replace(/^https?:\/\//, ''); return cols[k][0] === 'money' ? t.replace(/\s+(?=[\d,+kl])/gi, '').replace(/\s+/g, ' ') : t; }) };
    }).filter(function (r) { return r.c.join(''); });
    return { title: o.title, sub: o.sub, cols: keep.map(function (k) { return cols[k]; }), rows: rows, terms: o.terms };
  }
  function bullets(lines) {
    var out = [];
    lines.forEach(function (t) {
      var b = t.match(/^\s*([•●▪◦·*–-]|\d+[.)]|[eo¢«]\s(?=[A-Z]))\s*(.+)/);
      if (FOOT.test(t) || !/[a-z]{2}/i.test(t)) return;
      if (b) out.push(b[2]); else if (out.length && !/[.!]$/.test(out[out.length - 1])) out[out.length - 1] += ' ' + t; else out.push(t);
    });
    return out;
  }
  function top(lines) { // the title and the line under it
    lines = lines.filter(function (t) { return t && !FOOT.test(t) && /[a-z]{3}/i.test(t) && !/^circul/i.test(t); });
    var at = Math.max(0, lines.findIndex(function (t) { return /quote ?sheet|rate ?card|price ?list|quotation/i.test(t); }));
    lines = lines.slice(at); if (at || /\|/.test(lines[0] || '')) lines[0] = lines[0].replace(/^.*\|\s*/, '');
    lines = lines.filter(function (t, i) { return !i || t !== t.toUpperCase(); });
    var t = lines[0] || ''; if (t.split(/\s+/).filter(function (x) { return x.length < 3; }).length > 3) t = t.replace(/\s+/g, '');
    if (t === t.toUpperCase()) t = t.toLowerCase().replace(/(^|[\s(])[a-z]/g, function (c) { return c.toUpperCase(); }).replace(/\bP2c\b/, 'P2C');
    return [t, txt(lines.slice(1).join(' ')).replace(/^\*\s*/, '').slice(0, 250)];
  }
  /** Lines of a page, each with its cells and their places, into a table. */
  function fromPage(lines) {
    var all = lines.filter(function (r) { return !FOOT.test(r.t.replace(/\s+/g, ' ')); }), stop = all.findIndex(function (r) { return STOP.test(r.t); });
    var terms = stop > 0 ? all.slice(stop + 1).map(function (r) { return txt(r.t); }) : [], body = stop > 0 ? all.slice(0, stop) : all;
    var isHead = function (r) { return r.cells.filter(function (c) { return kind(heading(c.t)); }).length >= 2 && !r.cells.some(function (c) { return /\d/.test(c.t.replace(/p2c/i, '')); }); };
    var h = body.findIndex(isHead), first = body.findIndex(function (r, i) { return i > h && r.cells.length > 1 && !isHead(r) && r.cells.some(function (c) { return h >= 0 ? /\d/.test(c.t) : PRICE.test(txt(c.t)) || /\d{2,3}\s*\+\+|\d,\d{3}\b/.test(c.t); }); });
    var list = fromList(body, terms);
    if (first < 0 || (list && list.rows.length > body.filter(function (r) { return r.cells.length > 2; }).length)) return list;
    var flat = function (r) { return r.t.replace(/[^A-Za-z₹]/g, '').toUpperCase(); }, again = body.slice(0, first).map(flat).filter(function (t) { return t.length > 5; }); // headings are often repeated on each page
    var data = body.slice(first).filter(function (r) { return !isHead(r) && again.indexOf(flat(r)) < 0; }), count = {}, K = 0;
    data.forEach(function (r) { if (r.cells.length > 1) count[r.cells.length] = (count[r.cells.length] || 0) + 1; });
    Object.keys(count).forEach(function (n) { if (!K || count[n] > count[K] || (count[n] === count[K] && +n > K)) K = +n; });
    // Where each column sits, from the rows that have every one of them
    var cols = [];
    data.filter(function (r) { return r.cells.length === K; }).forEach(function (r) { r.cells.forEach(function (c, i) { var o = cols[i] = cols[i] || { a: [], b: [] }; o.a.push(c.x); o.b.push(c.x2); }); });
    cols = cols.map(function (o) { o.a.sort(function (a, b) { return a - b; }); o.b.sort(function (a, b) { return a - b; }); return [o.a[Math.floor(o.a.length * 0.1)], o.b[Math.floor(o.b.length * 0.9)]]; });
    function at(c) { var best = 0, d = 9; cols.forEach(function (o, i) { var g = Math.max(o[0] - c.x2, c.x - o[1], 0) + Math.abs(o[0] - c.x) * 0.05; if (g < d) { d = g; best = i; } }); return best; }
    var heads = null, tops = [], hs = h >= 0 ? body.slice(h, first) : [];
    if (h >= 0) { // a heading can be on two lines, and the line above the found one can belong to it
      var hy = body[h].y, near = body.slice(0, first).filter(function (r) { return r.page === body[h].page && Math.abs(r.y - hy) < body[h].h * 2.2; });
      heads = cols.map(function () { return ''; });
      near.forEach(function (r) { r.cells.forEach(function (c) { var i = at(c); heads[i] = txt(heads[i] + ' ' + heading(c.t)); }); });
      tops = body.slice(0, first).filter(function (r) { return near.indexOf(r) < 0; });
    } else tops = body.slice(0, first);
    // The usual gap between rows, so the second line of a tall cell joins its row
    var gaps = []; data.forEach(function (r, i) { var p = data[i - 1]; if (p && p.page === r.page) gaps.push(r.y - p.y); });
    gaps.sort(function (a, b) { return a - b; }); var pitch = gaps[gaps.length >> 1] || 0, grid = [], last = null;
    data.forEach(function (r) {
      var c = cols.map(function () { return ''; }), u = [];
      r.cells.forEach(function (x) { var i = at(x); c[i] = txt(c[i] + ' ' + x.t); if (x.u) u[i] = x.u; });
      if (last && last.page === r.page && r.y - last.y < pitch * 0.72 && r.cells.length < K) { c.forEach(function (t, i) { if (t) last.c[i] = txt(last.c[i] + ' ' + t); if (u[i]) last.u[i] = u[i]; }); return; }
      last = { c: c, u: u, page: r.page, y: r.y }; grid.push(last);
    });
    var t = top(tops.map(function (r) { return txt(r.t); }));
    return build({ title: t[0], sub: t[1], heads: heads, grid: grid, terms: bullets(terms) });
  }
  /** The other layout in use: "Name (5L++) City link", one after another. */
  function fromList(body, terms) {
    var s = '', links = [], cut = -1;
    body.forEach(function (r) { r.cells.forEach(function (c) { if (c.u) links.push([s.length, c.u]); s += c.t + ' '; }); });
    var re = /([A-Z][A-Za-z.'’]*(?: [A-Z][A-Za-z.'’]*){0,4}) ?\( ?(₹? ?\d[\d.,]* ?(?:L|K|Cr)? ?\+{0,2}) ?\)/g, m, at = [];
    while ((m = re.exec(s))) { if (cut < 0) cut = m.index; at.push([m.index, re.lastIndex, m[1], m[2]]); }
    if (at.length < 3) return null;
    var grid = at.map(function (a, i) {
      var end = i + 1 < at.length ? at[i + 1][0] : s.length, rest = s.slice(a[1], end), par = (rest.match(/\(([^)]*)\)/) || [])[1], parts = par ? par.split(',').map(txt) : [];
      var url = links.filter(function (l) { return l[0] >= a[0] && l[0] < end; }).map(function (l) { return l[1]; })[0] || (rest.match(/https?:\/\/\S+/) || [''])[0];
      var LANG = /hindi|english|hinglish|tamil|telugu|kannada|malayalam|marathi|bengali|gujarati|punjabi/i, city = parts.filter(function (p) { return !LANG.test(p); })[0] || txt(rest.replace(/\([^)]*\)/g, '').split(/https?:|\w+\.\w+\//)[0]);
      return { c: [a[2], a[3], parts.filter(function (p) { return LANG.test(p); }).join(', '), city, url.replace(/^https?:\/\//, '')], u: ['', '', '', '', url] };
    });
    var t = top([txt(s.slice(0, cut)).split(/\*/)[0], txt(s.slice(0, cut)).split(/\*/)[1] || '']);
    return build({ title: t[0], sub: t[1], heads: ['Artist name', 'Quote (₹)', 'Language', 'Location', 'Profile'], grid: grid, terms: bullets(terms) });
  }
  function fromExcel(f) {
    return Promise.all([window.XLSX ? null : script('/erp/assets/xls/xlsx.min.js'), f.arrayBuffer()]).then(function (a) {
      var X = window.XLSX, b = new Uint8Array(a[1]), bin = (b[0] === 0x50 && b[1] === 0x4b) || (b[0] === 0xd0 && b[1] === 0xcf), best = null;
      var wb = bin ? X.read(b, { type: 'array' }) : X.read(new TextDecoder(b[0] === 0xff && b[1] === 0xfe ? 'utf-16le' : 'utf-8').decode(b), { type: 'string', raw: true });
      wb.SheetNames.forEach(function (n) {
        var ws = wb.Sheets[n], all = X.utils.sheet_to_json(ws, { header: 1, raw: false, defval: '', blankrows: true }), r0 = ws['!ref'] ? X.utils.decode_range(ws['!ref']).s : { r: 0, c: 0 };
        all = all.map(function (r, y) { return { c: r.map(txt), u: r.map(function (v, x) { var c = ws[X.utils.encode_cell({ r: y + r0.r, c: x + r0.c })]; return c && c.l && c.l.Target || ''; }) }; });
        var h = all.findIndex(function (r) { return r.c.filter(kind).length >= 2; }), rest = all.slice(h + 1), stop = rest.findIndex(function (r) { return STOP.test(r.c.join(' ').trim()); });
        var grid = (stop < 0 ? rest : rest.slice(0, stop)).filter(function (r) { return r.c.filter(Boolean).length > 1; });
        if (!grid.length || (best && best.rows.length >= grid.length)) return;
        var t = top((h > 0 ? all.slice(0, h) : []).map(function (r) { return txt(r.c.join(' ')); }));
        best = build({ title: t[0] || (/^sheet ?\d*$/i.test(n) ? '' : n), sub: t[1], heads: h >= 0 ? all[h].c : null, grid: grid, terms: stop < 0 ? [] : bullets(rest.slice(stop + 1).map(function (r) { return txt(r.c.join(' ')); }).filter(Boolean)) });
      });
      return best;
    });
  }
  /** Makes a picture easy to read: large, black on white, whatever the colours, with coloured headings turned the right way round. */
  R.prep = function (src) {
    var k = Math.min(3, Math.max(1, 2700 / src.width)), c = document.createElement('canvas'), g = c.getContext('2d'), x, y, i, n;
    c.width = Math.round(src.width * k); c.height = Math.round(src.height * k);
    g.imageSmoothingQuality = 'high'; g.drawImage(src, 0, 0, c.width, c.height);
    var im = g.getImageData(0, 0, c.width, c.height), p = im.data, w = c.width, gray = new Uint8Array(w * c.height);
    for (i = 0; i < gray.length; i++) gray[i] = Math.min(p[i * 4], p[i * 4 + 1], p[i * 4 + 2]); // orange or blue words turn dark, like black ones
    for (y = 0; y < c.height; y++) {
      for (x = 0, n = 0; x < w; x += 3) if (gray[y * w + x] < 110) n++;
      var flip = n * 3 > w * 0.45;
      for (x = 0; x < w; x++) { i = y * w + x; var v = flip ? 255 - gray[i] : gray[i]; v = Math.max(0, Math.min(255, (v - 40) * 1.35)); p[i * 4] = p[i * 4 + 1] = p[i * 4 + 2] = v; }
    }
    g.putImageData(im, 0, 0);
    return c;
  };
  function apart(a, b) { // how many letters differ
    var d = [], i, j; for (j = 0; j <= b.length; j++) d[j] = j;
    for (i = 1; i <= a.length; i++) { var q = d[0]; d[0] = i; for (j = 1; j <= b.length; j++) { var t = d[j]; d[j] = Math.min(d[j] + 1, d[j - 1] + 1, q + (a[i - 1] === b[j - 1] ? 0 : 1)); q = t; } }
    return d[b.length];
  }
  /** A name misread by a letter or two becomes the ERP's artist, when only one is that close. */
  function spell(t) {
    var k = key(t), hit = Object.keys(who).map(function (w) { return [apart(k, w), w]; }).sort(function (a, b) { return a[0] - b[0]; });
    return k.length > 6 && hit[0] && hit[0][0] <= Math.floor(k.length / 6) && (!hit[1] || hit[1][0] > hit[0][0] + 1) ? who[hit[0][1]][0] : t;
  }
  function say(t, bad) { msg.textContent = t; msg.classList.toggle('bad', !!bad); }
  function take(f) {
    if (!f) return;
    if (dirty && !window.confirm('Replace what’s below with this file?')) { file.value = ''; return; }
    var orig = $('[data-qs-orig]'), pic = /\.(jpe?g|png)$/i.test(f.name) || /^image\//.test(f.type), pdf = /\.pdf$/i.test(f.name), scan = pic;
    orig.textContent = ''; say('Reading the file…');
    if (/\.json$/i.test(f.name)) {
      f.text().then(function (t) { var o = JSON.parse(t), p = $('[data-qs-pack]'); if (o.type !== 'circulr-quote-sheets') throw 0; p.elements.data.value = t; saving = true; p.submit(); }).catch(function () { say('That isn’t a Circulr quote sheets file.', true); });
      return;
    }
    if (pic || pdf) {
      var u = URL.createObjectURL(f);
      orig.appendChild(pic ? el('img', { src: u, alt: 'The file you chose' }) : el('a', { href: u, target: '_blank', text: 'Open the original to compare' }));
    }
    (pic || pdf ? R.readPages(f, function (p) { say('Reading the file… ' + p + '%'); }).then(function (o) { scan = scan || o.scanned; return fromPage(o.rows); }) : fromExcel(f)).then(function (o) {
      if (!o || !o.rows.length) throw new Error('no table');
      var known = 0; D = { cols: o.cols, rows: o.rows, terms: o.terms };
      var nc = nameCol(), odd = 0;
      if (scan) {
        D.rows = D.rows.filter(function (r) { return /[a-z]{3}/i.test(r.c[nc]); });
        D.cols.forEach(function (c, i) { // the marks a ₹ or a 1 is most often mistaken for
          if (c[0] === 'text' && D.rows.filter(function (r) { return /^\W?\w?[\d,]{3,}\s*\+\+$/.test(r.c[i]); }).length > D.rows.length / 2) c[0] = 'money';
          if (c[0] === 'money') D.rows.forEach(function (r) { r.c[i] = r.c[i].replace(/^[^\d₹](?=\d)/, '₹').replace(/^[il|]L$/i, '1L'); });
          else if (c[0] !== 'name') D.rows.forEach(function (r) { r.c[i] = r.c[i].replace(/^™$/, '1M').replace(/^tinvurl/, 'tinyurl'); });
        });
      }
      D.rows.forEach(function (r) { if (scan) r.c[nc] = spell(r.c[nc]); if (who[key(r.c[nc])]) known++; fill(r); });
      form.elements.title.value = o.title || f.name.replace(/\.[^.]+$/, '').replace(/[_-]+/g, ' ');
      form.elements.sub.value = o.sub; $('[data-qs-terms]').value = o.terms.join('\n');
      form.hidden = false; draws(); touch();
      // Where most prices start with ₹, one without it may have it read as a digit
      var rupee = D.cols.map(function (c, i) { return c[0] === 'money' && D.rows.filter(function (r) { return r.c[i].charAt(0) === '₹'; }).length > D.rows.length * 0.15; });
      if (scan) $$('tbody tr', table).forEach(function (tr) { D.cols.forEach(function (c, i) { var inp = $('input', tr.children[i]); if ((c[0] === 'money' && (!PRICE.test(inp.value) || (rupee[i] && inp.value.charAt(0) !== '₹'))) || (c[0] === 'ig' && !/^\d[\d.]*[KM]?$/i.test(inp.value))) { inp.classList.add('odd'); odd++; } }); });
      say(o.rows.length + (o.rows.length === 1 ? ' artist' : ' artists') + ' read from the file. ' + (scan ? 'Pictures can be misread, so check every name, price and link against the original' + (odd ? '. ' + odd + (odd === 1 ? ' box that looks' : ' boxes that look') + ' wrong or empty ' + (odd === 1 ? 'is' : 'are') + ' marked in red.' : '.') + ' Look at the number of artists too' : 'Check them against the original, prices especially') + ', then click Save.' + (known < o.rows.length ? ' Not in the ERP by that exact spelling: ' + D.rows.filter(function (r) { return !who[key(r.c[nameCol()])]; }).map(function (r) { return r.c[nameCol()]; }).slice(0, 12).join(', ') + '. Their followers update only if there’s a link under their name.' : ''));
    }).catch(function (e) { if (window.console) console.warn(e); say('No list of artists and prices was found in that file. Try the Excel or PDF version, or a straight, sharp photo. You can also start a new sheet and type it in.', true); }).then(function () { file.value = ''; });
  }
  file.addEventListener('change', function () { take(file.files[0]); });
  ['dragover', 'dragleave', 'drop'].forEach(function (t) { drop.addEventListener(t, function (e) { e.preventDefault(); drop.classList.toggle('over', t === 'dragover'); if (t === 'drop') take(e.dataTransfer.files[0]); }); });
})();
