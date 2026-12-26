/* The show-day sheet: its lists, the one-page PDF with a live picture of it, and the same thing as a WhatsApp message. */
(function () {
  'use strict';
  var form = document.querySelector('form[data-showday]'), K = window.CirculrPdf;
  if (!form || !K) return;
  var H = JSON.parse(form.getAttribute('data-showday')), dirty = false;
  function $$(s, r) { return Array.prototype.slice.call((r || form).querySelectorAll(s)); }
  function val(n) { return form.querySelector('[name="' + n + '"]').value.trim(); }

  // ---------- the lists ----------
  $$('[data-sd-list]').forEach(function (list) {
    var blank = list.firstElementChild.cloneNode(true), most = +list.getAttribute('data-most') || 12, add = form.querySelector('[data-sd-add="' + list.getAttribute('data-sd-list') + '"]');
    $$('input', blank).forEach(function (i) { i.value = ''; i.removeAttribute('value'); });
    function full() { add.hidden = list.children.length >= most; }
    add.addEventListener('click', function () { var r = blank.cloneNode(true); list.appendChild(r); full(); r.querySelector('input').focus(); });
    list.addEventListener('click', function (e) {
      if (!e.target.matches('[data-sd-drop]')) return;
      var r = e.target.closest('.sd-row');
      if (list.children.length > 1) r.remove(); else $$('input', r).forEach(function (i) { i.value = ''; });
      full(); soon(); dirty = true;
    });
    full();
  });
  function time(t) { var m = /^(\d\d):(\d\d)$/.exec(t); return m ? ((+m[1] % 12) || 12) + ':' + m[2] + (+m[1] < 12 ? ' am' : ' pm') : t; }
  function lines(t) { return t.split(/\n/).map(function (x) { return x.trim(); }).filter(Boolean); }
  /** What is on the form now. Lines with no time, and people with no name or phone, are left out. */
  function data() {
    var rows = function (k) { return $$('[data-sd-list="' + k + '"] .sd-row').map(function (r) { return $$('input', r).map(function (i) { return i.value.trim(); }); }); };
    var d = { title: 'Show-day sheet - ' + H.artist + (H.city ? ' - ' + H.city : ''), times: rows('times').filter(function (r) { return r[0] && r[1]; }).map(function (r) { return [time(r[0]), r[1]]; }), people: rows('people').filter(function (r) { return r[1] || r[2]; }) };
    Object.keys(H.heads).forEach(function (k) { d[k] = val(k); });
    if (!/^https?:\/\/[^\s"<>]+$/i.test(d.map)) d.map = '';
    return d;
  }
  function at(d, re) { var r = d.times.filter(function (x) { return re.test(x[1]); })[0]; return r ? r[0] : ''; }

  // ---------- the message ----------
  function message(d) {
    var o = ['*' + H.artist + '*'], add = function (h, l) { if (l.length) o.push('', '*' + h + '*', l.join('\n')); };
    if (H.event) o.push(H.event);
    o.push(H.date);
    add('Timings', d.times.map(function (r) { return r[0] + '  ' + r[1]; }).concat(d.length ? ['Performance: ' + d.length] : []));
    add('Venue', [[H.venue, H.city].filter(Boolean).join(', ')].concat(lines(d.address), d.map ? [d.map] : []).filter(Boolean));
    add('Who to call', d.people.map(function (r) { return [r[0], r[1], r[2]].filter(Boolean).join(' - '); }));
    ['travel', 'hotel', 'tech', 'food', 'dress', 'notes'].forEach(function (k) { add(H.heads[k], lines(d[k])); });
    return o.join('\n');
  }

  // ---------- the PDF ----------
  function makePdf(d) {
    return K.load().then(function (t) {
      var L = window.PDFLib;
      return L.PDFDocument.create().then(function (doc) {
        doc.registerFontkit(window.fontkit);
        doc.setTitle(d.title); doc.setAuthor('Circulr Entertainment'); doc.setCreator('Circulr Entertainment'); doc.setProducer('Circulr Entertainment');
        var o = { subset: true, features: { liga: false, clig: false } };
        return Promise.all([doc.embedFont(t[2], o), doc.embedFont(t[3], o), doc.embedPng(t[4])]).then(function (e) {
          // The biggest letters that still fit on one page
          for (var k = 1; k > 0.62 && draw(null, L, d, e[0], e[1], e[2], k) > 0; k -= 0.04);
          draw(doc, L, d, e[0], e[1], e[2], Math.max(k, 0.62));
          return doc.save();
        });
      });
    }).then(function (b) { return new Blob([b], { type: 'application/pdf' }); });
  }
  /** Draws it at size k. With no document it only measures, and returns how far it runs past the page. */
  function draw(doc, L, d, reg, bold, logo, k) {
    var W = 595.28, HH = 841.89, M = 43, IN = W - 2 * M, GAP = 16, END = 44, y, page, links = [], z = 10 * k, lh = 14 * k;
    function hex(c) { return L.rgb(parseInt(c.slice(0, 2), 16) / 255, parseInt(c.slice(2, 4), 16) / 255, parseInt(c.slice(4), 16) / 255); }
    var O = hex('ec5100'), INK = hex('141414'), GREY = hex('6b655e'), LINE = hex('d9d2c9'), WHITE = hex('ffffff'), BLUE = hex('1155cc'), DIM = hex('b8b2aa');
    var has = new Map([[reg, new Set(reg.getCharacterSet())], [bold, new Set(bold.getCharacterSet())]]);
    function ok(t, f) { var S = has.get(f); return Array.from(String(t)).map(function (c) { return S.has(c.codePointAt(0)) ? c : ''; }).join('').replace(/ {2,}/g, ' ').trim(); }
    function wide(t, f, s) { return f.widthOfTextAtSize(ok(t, f), s); }
    function wrap(t, f, s, w) {
      var out = [], cur = '';
      ok(t, f).split(' ').forEach(function (x) {
        while (f.widthOfTextAtSize(x, s) > w && x.length > 1) { var n = x.length; while (n > 1 && f.widthOfTextAtSize(x.slice(0, n), s) > w) n--; if (cur) { out.push(cur); cur = ''; } out.push(x.slice(0, n)); x = x.slice(n); }
        if (cur && f.widthOfTextAtSize(cur + ' ' + x, s) > w) { out.push(cur); cur = x; } else cur = cur ? cur + ' ' + x : x;
      });
      if (cur) out.push(cur);
      return out;
    }
    function add() { if (doc) { page = doc.addPage([W, HH]); page.links = []; links.push(page); } }
    function put(t, x, yy, s, f, c) { t = ok(t, f); if (doc && t) page.drawText(t, { x: x, y: yy, size: s, font: f, color: c }); }
    function rect(x, yy, w, h, c) { if (doc) page.drawRectangle({ x: x, y: yy, width: w, height: h, color: c }); }
    function rule(x, yy, w, c, t) { if (doc) page.drawLine({ start: { x: x, y: yy }, end: { x: x + w, y: yy }, thickness: t || 0.5, color: c }); }
    function link(u, x, yy, w, h) { if (doc) page.links.push(doc.context.register(doc.context.obj({ Type: 'Annot', Subtype: 'Link', Rect: [x, yy, x + w, yy + h], Border: [0, 0, 0], A: { Type: 'Action', S: 'URI', URI: L.PDFString.of(K.plainUrl(u)) } }))); }
    function head(t, x, yy, w) { put(t.toUpperCase(), x, yy - 9 * k, 9 * k, bold, O); rule(x, yy - 14 * k, w, O, 0.9); return yy - 27 * k; }
    // Blocks: each returns where it ends. Two may sit side by side.
    function text(h, l, bullets) {
      return function (x, yy, w) {
        yy = head(h, x, yy, w);
        l.forEach(function (t) {
          var u = t.href, f = t.strong ? bold : reg, ls = wrap(u ? t.words : (t.strong || t), f, z, w - (bullets ? 11 * k : 0));
          if (bullets && ls.length && doc) page.drawCircle({ x: x + 3 * k, y: yy + 3.4 * k, size: 1.5 * k, color: O });
          ls.forEach(function (s) { put(s, x + (bullets ? 11 * k : 0), yy, z, f, u ? BLUE : INK); if (u) { var q = wide(s, f, z); rule(x, yy - 1.6, q, BLUE); link(u, x, yy - 3, q, lh); } yy -= lh; });
        });
        return yy;
      };
    }
    function table(h, rows, cols) { // cols: [share of the width, bold?]
      return function (x, yy, w) {
        yy = head(h, x, yy, w);
        rows.forEach(function (r, n) {
          var X = x, cells = cols.map(function (c, i) { return wrap(r[i] || '', c[1] ? bold : reg, z, w * c[0] - 8 * k); }), tall = Math.max.apply(null, cells.map(function (l) { return l.length; }));
          cells.forEach(function (l, i) {
            var tel = i === 2 && (r[2] || '').replace(/[^\d+]/g, '');
            l.forEach(function (s, j) { put(s, X, yy - j * lh, z, cols[i][1] ? bold : reg, INK); if (tel && tel.length > 7) link('tel:' + tel, X, yy - j * lh - 3, wide(s, reg, z), lh); });
            X += w * cols[i][0];
          });
          yy -= tall * lh;
          if (n < rows.length - 1) { rule(x, yy + 7.5 * k, w, LINE); yy -= 5 * k; }
        });
        return yy;
      };
    }
    add();
    var lw = 118; if (doc) page.drawImage(logo, { x: M, y: HH - 34 - lw * logo.height / logo.width, width: lw, height: lw * logo.height / logo.width });
    put('SHOW-DAY SHEET', W - M - wide('SHOW-DAY SHEET', bold, 9), HH - 46, 9, bold, GREY);
    y = HH - 72;
    // The black band: who, what and when
    var big = 21 * k, N = wrap(H.artist, bold, big, IN - 36), E = H.event ? wrap(H.event, reg, 11 * k, IN - 36) : [];
    var facts = [['DATE', H.date], ['REACH BY', at(d, /reach|report|arriv/i)], ['SHOW STARTS', at(d, /show start|performance|on stage/i)]].filter(function (f) { return f[1]; });
    var bh = 18 * k + N.length * big * 1.16 + E.length * 15 * k + 44 * k + 8 * k;
    rect(M, y - bh, IN, bh, hex('0c0c0c')); rect(M, y - bh, 5, bh, O);
    var yy = y - 16 * k - big * 0.8;
    N.forEach(function (t) { put(t, M + 20, yy, big, bold, WHITE); yy -= big * 1.16; });
    yy += big * 0.3; E.forEach(function (t) { yy -= 5 * k; put(t, M + 20, yy, 11 * k, reg, DIM); yy -= 10 * k; });
    var X = M + 20, share = facts.length === 3 ? [0.5, 0.25, 0.25] : (facts.length === 2 ? [0.6, 0.4] : [1]);
    facts.forEach(function (f, i) { put(f[0], X, y - bh + 32 * k, 7 * k, bold, O); put(f[1], X, y - bh + 16 * k, 12 * k, bold, WHITE); X += (IN - 36) * share[i]; });
    y -= bh + 22 * k;

    var B = [], place = [H.venue ? { strong: H.venue } : '', d.address, H.city && (d.address + ' ' + H.venue).toLowerCase().indexOf(H.city.toLowerCase()) < 0 ? H.city : ''].filter(Boolean);
    if (d.map) place.push({ words: 'Open in Google Maps', href: d.map });
    var T = d.times.concat(d.length ? [[d.length, 'Performance']] : []);
    if (T.length) B.push([table('Timings', T, [[0.36, 1], [0.64, 0]]), 1]);
    if (place.length) B.push([text('Venue', place), 1]);
    if (d.people.length) B.push([table('Who to call', d.people, [[0.36, 0], [0.36, 1], [0.28, 0]]), 2]);
    ['travel', 'hotel'].forEach(function (n) { if (d[n]) B.push([text(H.heads[n], lines(d[n])), 1]); });
    if (d.tech) B.push([text(H.heads.tech, lines(d.tech), true), lines(d.tech).length > 7 ? 2 : 1]);
    ['food', 'dress', 'notes'].forEach(function (n) { if (d[n]) B.push([text(H.heads[n], lines(d[n])), n === 'notes' && d.notes.length > 160 ? 2 : 1]); });
    var half = (IN - GAP * 1.5) / 2, i = 0, real = doc;
    function tall(b, w) { var y0; doc = null; y0 = -b[0](0, 0, w); doc = real; return y0; }
    while (i < B.length) {
      var a = B[i], b = a[1] === 1 && B[i + 1] && B[i + 1][1] === 1 ? B[i + 1] : null, w = b ? half : IN, need = Math.max(tall(a, w), b ? tall(b, w) : 0);
      if (doc && y - need < END && y < HH - 120) { add(); y = HH - 50; } // only when even the smallest letters don't fit
      var e1 = a[0](M, y, w), e2 = b ? b[0](M + half + GAP * 1.5, y, w) : y;
      y = Math.min(e1, e2) - 12 * k; i += b ? 2 : 1;
    }
    links.forEach(function (p) {
      page = p;
      var f = 'Circulr Entertainment', q = reg.widthOfTextAtSize(f, 7.5);
      page.drawText(f, { x: (W - q) / 2, y: 24, size: 7.5, font: reg, color: BLUE }); link('https://circulrentertainment.com/', (W - q) / 2, 21, q, 11);
      page.node.set(L.PDFName.of('Annots'), doc.context.obj(page.links));
    });
    return END - (y + 12 * k);
  }

  // ---------- the picture of it, and sending ----------
  var view = form.querySelector('[data-sd-view]'), wa = form.querySelector('[data-sd-wa]'), timer = 0, turn = 0, J = '/erp/assets/pdfjs/';
  function look() {
    var me = ++turn, d = data();
    wa.href = 'https://wa.me/?text=' + encodeURIComponent(message(d));
    Promise.all([import(J + 'pdf.min.js'), makePdf(d).then(function (b) { return b.arrayBuffer(); })]).then(function (r) {
      r[0].GlobalWorkerOptions.workerSrc = J + 'pdf.worker.min.js';
      return r[0].getDocument({ data: new Uint8Array(r[1]), isEvalSupported: false, disableFontFace: true, enableXfa: false }).promise;
    }).then(function (doc) {
      return doc.getPage(1).then(function (p) {
        var v = p.getViewport({ scale: 1 }), c = document.createElement('canvas');
        v = p.getViewport({ scale: Math.max(300, view.clientWidth) * Math.min(2, window.devicePixelRatio || 1) / v.width }); c.width = v.width; c.height = v.height;
        return p.render({ canvasContext: c.getContext('2d'), viewport: v }).promise.then(function () {
          if (me !== turn) return;
          view.textContent = ''; view.appendChild(c); view.setAttribute('data-pages', doc.numPages);
          if (doc.numPages > 1) { var n = document.createElement('p'); n.textContent = 'This is a lot for one page, so it runs to ' + doc.numPages + '. Shorten a few parts to fit it on one.'; view.appendChild(n); }
        });
      });
    }).catch(function (e) { if (window.console) console.warn(e); if (me === turn) view.textContent = 'The picture can’t be shown here. The PDF still works.'; });
  }
  function soon() { clearTimeout(timer); timer = setTimeout(look, 500); }
  form.addEventListener('input', function () { dirty = true; soon(); });
  form.addEventListener('submit', function () { dirty = false; });
  window.addEventListener('beforeunload', function (e) { if (dirty) { e.preventDefault(); e.returnValue = ''; } });
  K.give(form.querySelector('[data-sd-pdf]'), data, false, makePdf);
  if (K.canSend) { var s = form.querySelector('[data-sd-send]'); s.hidden = false; K.give(s, data, true, makePdf); }
  look();
})();
