// Reads invoices, bills and receipts in the browser and fills the forms on the upload and expense pages.
// The file goes only to this ERP. Everything read is shown for checking before it is saved.
(function () {
  'use strict';
  var R = window.CirculrRead;
  if (!R) return;
  var $$ = R.$$, num = R.num, inr = R.inr;
  var MONTHS = 'jan feb mar apr may jun jul aug sep oct nov dec'.split(' ');
  var SLABS = [0, 5, 12, 18, 28];
  var ownLayout = !!document.querySelector('[data-import][data-kind="sale"]');

  // ---------- words on the page → rows of cells, each with its place (x and y as a share of the page) ----------
  function toRows(words, page) {
    words = words.filter(function (w) { return w.t; }).sort(function (a, b) { return a.y - b.y; });
    var rows = [];
    words.forEach(function (w) {
      var r = rows[rows.length - 1], best = null;
      for (var i = rows.length - 1; i >= 0 && i > rows.length - 5; i--) {
        r = rows[i];
        if (Math.abs(r.y - w.y) < Math.min(r.h, w.h) * 0.5) { best = r; break; }
      }
      if (best) { best.words.push(w); best.y = (best.y * (best.words.length - 1) + w.y) / best.words.length; }
      else rows.push({ y: w.y, h: w.h, words: [w] });
    });
    rows.sort(function (a, b) { return a.y - b.y; });
    return rows.map(function (r) {
      r.words.sort(function (a, b) { return a.x - b.x; });
      var cells = [];
      r.words.forEach(function (w) {
        var c = cells[cells.length - 1], gap = c ? w.x - c.x2 : 0, h = Math.max(w.h, c ? c.h : 0);
        if (c && gap < h * 1.3) { c.t += (gap > h * 0.12 && !/\s$/.test(c.t) ? ' ' : '') + w.t; c.x2 = Math.max(c.x2, w.x + w.w); c.h = Math.max(c.h, w.h); }
        else cells.push({ t: w.t, x: w.x, x2: w.x + w.w, h: w.h });
      });
      cells.forEach(function (c) { c.t = c.t.replace(/\s+/g, ' ').trim(); });
      cells = cells.filter(function (c) { return c.t; });
      return { page: page, y: r.y, h: r.h, cells: cells, t: cells.map(function (c) { return c.t; }).join('  ') };
    }).filter(function (r) { return r.cells.length; });
  }
  function clean(s) { return (s || '').replace(/[\u200b-\u200f\u2060\ufeff\u00ad\u0000]/g, '').replace(/\u00a0/g, ' ').replace(/[‐‑]/g, '-'); }

  function readPdf(file, progress, most, plain) {
    return import('/erp/assets/pdfjs/pdf.min.js').then(function (pdfjs) {
      pdfjs.GlobalWorkerOptions.workerSrc = '/erp/assets/pdfjs/pdf.worker.min.js';
      return file.arrayBuffer().then(function (buf) {
        return pdfjs.getDocument({ data: new Uint8Array(buf), isEvalSupported: false, disableFontFace: true, useSystemFonts: false, enableXfa: false }).promise;
      });
    }).then(function (doc) {
      var rows = [], shown = [], scanned = false, chain = Promise.resolve(), n = Math.min(doc.numPages, most || 5);
      function draw(pg, side) {
        var v1 = pg.getViewport({ scale: 1 }), vp = pg.getViewport({ scale: side / Math.max(v1.width, v1.height) });
        var c = document.createElement('canvas'); c.width = Math.round(vp.width); c.height = Math.round(vp.height);
        var g = c.getContext('2d'); g.fillStyle = '#fff'; g.fillRect(0, 0, c.width, c.height);
        return pg.render({ canvasContext: g, viewport: vp }).promise.then(function () { return c; });
      }
      function onePage(i) {
        return doc.getPage(i).then(function (pg) {
          return pg.getTextContent().then(function (tc) {
            var vp = pg.getViewport({ scale: 1 }), W = vp.width, words = [], chars = 0;
            tc.items.forEach(function (it) {
              var t = clean(it.str);
              if (!t.trim() || Math.abs(it.transform[1]) > 0.1 * Math.abs(it.transform[0])) return; // blanks, and slanted stamps
              var p = vp.convertToViewportPoint(it.transform[4], it.transform[5]), h = Math.hypot(it.transform[2], it.transform[3]) || it.height || 10;
              chars += t.trim().length;
              // Trailing blanks (Google Docs pads with tabs) would make a cell look wider than its text.
              var lead = t.match(/^\s*/)[0].length, body = t.trim(), per = (it.width || 0) / t.length;
              words.push({ t: body, x: (p[0] + lead * per) / W, y: p[1] / W, w: body.length * per / W, h: h / W });
            });
            if (plain) progress(Math.round(i / n * 100));
            if (chars > 40) {
              var got = toRows(words, i);
              rows = rows.concat(got);
              return plain ? pg.getAnnotations().then(function (l) { // where each link goes, kept on the words it covers
                l.forEach(function (a) {
                  if (a.subtype !== 'Link' || !a.url) return;
                  var p = vp.convertToViewportPoint(a.rect[0], a.rect[1]).concat(vp.convertToViewportPoint(a.rect[2], a.rect[3])).map(function (n) { return n / W; });
                  var x1 = Math.min(p[0], p[2]), x2 = Math.max(p[0], p[2]), y1 = Math.min(p[1], p[3]), y2 = Math.max(p[1], p[3]);
                  got.forEach(function (r) { if (r.y - r.h / 3 > y1 && r.y - r.h / 3 < y2) r.cells.forEach(function (c) { if (c.x < x2 && c.x2 > x1) c.u = a.url; }); });
                });
              }) : null;
            }
            scanned = true;
            return draw(pg, 2400).then(function (c) { return ocrPage(c, progress); }).then(function (d) { rows = rows.concat(ocrRows(d, i)); });
          }).then(function () { return i <= 3 && !plain ? draw(pg, 1300).then(function (c) { shown.push(c); }) : null; });
        });
      }
      for (var i = 1; i <= n; i++) (function (i) { chain = chain.then(function () { return onePage(i); }); })(i);
      return chain.then(function () { return { rows: rows, shown: shown, scanned: scanned, upload: file }; });
    });
  }
  /** Rubs out table lines, which make the reader skip the words beside them. Works on a copy. */
  function withoutLines(src, dropOrange) {
    var c = document.createElement('canvas'), w = c.width = src.width, h = c.height = src.height, g = c.getContext('2d');
    g.drawImage(src, 0, 0);
    var im = g.getImageData(0, 0, w, h), px = im.data;
    // The white-on-orange table heading on your own invoices reads as nonsense, so it is painted out.
    if (dropOrange) for (var o = 0; o < px.length; o += 4) if (px[o] > 170 && px[o + 1] < 175 && px[o + 2] < 135 && px[o] - px[o + 2] > 90) px[o] = px[o + 1] = px[o + 2] = 255;
    var dark = new Uint8Array(w * h), kill = new Uint8Array(w * h), x, y, s, i;
    for (i = 0; i < w * h; i++) dark[i] = (px[i * 4] + px[i * 4 + 1] + px[i * 4 + 2]) / 3 < 150 ? 1 : 0;
    var longH = Math.round(w * 0.055), longV = Math.round(w * 0.035), thick = Math.max(4, Math.round(w / 260));
    for (y = 0; y < h; y++) for (x = 0, s = -1; x <= w; x++) {
      if (x < w && dark[y * w + x]) { if (s < 0) s = x; }
      else if (s >= 0) { if (x - s >= longH) for (i = s; i < x; i++) kill[y * w + i] |= 1; s = -1; }
    }
    for (x = 0; x < w; x++) for (y = 0, s = -1; y <= h; y++) {
      if (y < h && dark[y * w + x]) { if (s < 0) s = y; }
      else if (s >= 0) { if (y - s >= longV) for (i = s; i < y; i++) kill[i * w + x] |= 2; s = -1; }
    }
    // Only thin lines go: a solid block, such as a coloured heading, stays.
    for (x = 0; x < w; x++) for (y = 0, s = -1; y <= h; y++) {
      if (y < h && kill[y * w + x] & 1) { if (s < 0) s = y; }
      else if (s >= 0) { if (y - s > thick) for (i = s; i < y; i++) kill[i * w + x] &= 2; s = -1; }
    }
    for (y = 0; y < h; y++) for (x = 0, s = -1; x <= w; x++) {
      if (x < w && kill[y * w + x] & 2) { if (s < 0) s = x; }
      else if (s >= 0) { if (x - s > thick) for (i = s; i < x; i++) kill[y * w + i] &= 1; s = -1; }
    }
    for (y = 0; y < h; y++) for (x = 0; x < w; x++) if (kill[y * w + x]) {
      // paint the line and its soft edge white
      for (var dy = -1; dy <= 1; dy++) for (var dx = -1; dx <= 1; dx++) { var xx = x + dx, yy = y + dy; if (xx >= 0 && yy >= 0 && xx < w && yy < h) { i = (yy * w + xx) * 4; px[i] = px[i + 1] = px[i + 2] = 255; } }
    }
    g.putImageData(im, 0, 0);
    return c;
  }
  /** Reads a page twice: full size for small print, then smaller, which catches big headings the first pass skips. */
  function ocrPage(canvas, progress) {
    var full = withoutLines(R.prep ? R.prep(canvas) : canvas, ownLayout), k = 0.5, small = document.createElement('canvas');
    small.width = Math.round(full.width * k); small.height = Math.round(full.height * k);
    var g = small.getContext('2d'); g.imageSmoothingQuality = 'high'; g.drawImage(full, 0, 0, small.width, small.height);
    if (R.prep) return R.ocrData(full, progress, true);
    return R.ocrData(full, function (p) { progress(Math.round(p * 0.75)); }).then(function (a) {
      return R.ocrData(small, function (p) { progress(75 + Math.round(p / 4)); }).then(function (b) {
        var words = a.words || [];
        (b.words || []).forEach(function (w) {
          if (w.confidence < 70 || !/[A-Za-z0-9]{2}/.test(w.text)) return;
          var q = { x0: w.bbox.x0 / k, x1: w.bbox.x1 / k, y0: w.bbox.y0 / k, y1: w.bbox.y1 / k };
          var clash = a.words.some(function (o) { return o.confidence > 25 && o.bbox.x0 < q.x1 && o.bbox.x1 > q.x0 && o.bbox.y0 < q.y1 && o.bbox.y1 > q.y0; });
          if (!clash) words = words.concat([{ text: w.text, confidence: w.confidence, bbox: q, baseline: w.baseline && w.baseline.y0 ? { y0: w.baseline.y0 / k, y1: w.baseline.y1 / k } : null }]);
        });
        return { words: words, lines: a.lines };
      });
    });
  }
  function ocrRows(d, page) {
    // A photo taken at a slight angle: straighten it using the slope of the long lines of text.
    var slopes = (d.lines || []).filter(function (l) { return l.baseline && l.words.length > 2; }).map(function (l) { return (l.baseline.y1 - l.baseline.y0) / Math.max(1, l.baseline.x1 - l.baseline.x0); }).sort(function (a, b) { return a - b; });
    var slope = slopes.length ? slopes[slopes.length >> 1] : 0;
    if (Math.abs(slope) > 0.2) slope = 0;
    var words = (d.words || []).filter(function (w) {
      if (/^[-—–]$/.test(w.text)) { w.text = '-'; return w.confidence > 50 && w.bbox.x1 - w.bbox.x0 < 40; }
      return (w.confidence > 25 || (R.prep && /\d{2}/.test(w.text))) && !/^[|_\[\]{}~—=-]+$/.test(w.text);
    });
    var W = Math.max.apply(null, words.map(function (w) { return w.bbox.x1; }).concat([1]));
    var hs = words.map(function (w) { return w.bbox.y1 - w.bbox.y0; }).sort(function (a, b) { return a - b; }), mid = hs[hs.length >> 1] || 20;
    return toRows(words.map(function (w) {
      // The line's base is steadier than each word's own box ("on" is shorter than "By").
      var base = w.baseline && w.baseline.y0 ? (w.baseline.y0 + w.baseline.y1) / 2 : w.bbox.y1;
      return { t: clean(w.text).replace(/^[|\[]+|[|\]]+$/g, ''), x: w.bbox.x0 / W, y: (base - slope * (w.bbox.x0 + w.bbox.x1) / 2) / W, w: (w.bbox.x1 - w.bbox.x0) / W, h: Math.max(w.bbox.y1 - w.bbox.y0, mid * 0.9) / W };
    }), page);
  }
  function readImage(file, progress) {
    return R.imageToCanvas(file, 2600).then(function (c) {
      return ocrPage(c, progress).then(function (d) {
        var k = Math.min(1, 1300 / Math.max(c.width, c.height)), s = document.createElement('canvas');
        s.width = Math.round(c.width * k); s.height = Math.round(c.height * k);
        s.getContext('2d').drawImage(c, 0, 0, s.width, s.height);
        return smaller(c, file).then(function (up) { return { rows: ocrRows(d, 1), shown: [s], scanned: true, upload: up }; });
      });
    });
  }
  /** Large phone photos are saved as a lighter JPG so they fit the upload limit. */
  function smaller(canvas, file) {
    return new Promise(function (ok) {
      if (file.size < 1500000) return ok(file);
      var k = Math.min(1, 2200 / Math.max(canvas.width, canvas.height)), c = document.createElement('canvas');
      c.width = Math.round(canvas.width * k); c.height = Math.round(canvas.height * k);
      c.getContext('2d').drawImage(canvas, 0, 0, c.width, c.height);
      c.toBlob(function (b) { ok(b ? new File([b], file.name.replace(/\.[^.]+$/, '') + '.jpg', { type: 'image/jpeg' }) : file); }, 'image/jpeg', 0.85);
    });
  }
  function isPdf(f) { return /\.pdf$/i.test(f.name) || f.type === 'application/pdf'; }
  function isImg(f) { return /\.(jpe?g|png)$/i.test(f.name) || /^image\/(jpeg|png)$/.test(f.type); }
  // For bank statements: every page, and no previews
  R.readPages = function (file, progress) { return isPdf(file) ? readPdf(file, progress, 200, true) : readImage(file, progress); };
  R.findDate = findDate;
  function readFile(file, progress) { return isPdf(file) ? readPdf(file, progress) : readImage(file, progress); }

  // ---------- small readers ----------
  function iso(y, m, d) {
    y = +y; m = +m; d = +d;
    if (y < 100) y += 2000;
    var dt = new Date(Date.UTC(y, m - 1, d));
    if (y < 2000 || y > 2100 || dt.getUTCMonth() !== m - 1 || dt.getUTCDate() !== d) return '';
    return dt.toISOString().slice(0, 10);
  }
  /** The first date in the text. Numbers alone are read the Indian way, day first. */
  function findDate(t) {
    var M = '(jan|feb|mar|apr|may|jun|jul|aug|sep|oct|nov|dec)[a-z]*';
    var m = t.match(new RegExp('(\\d{1,2})\\s*(?:st|nd|rd|th)?[\\s,./-]*' + M + '[\\s,.\'’/-]*(\\d{4}|\\d{2})\\b', 'i')), r = '';
    if (m) r = iso(m[3], MONTHS.indexOf(m[2].toLowerCase()) + 1, m[1]);
    if (!r && (m = t.match(new RegExp('\\b' + M + '[\\s.]*(\\d{1,2})(?:st|nd|rd|th)?[\\s,]+(\\d{4})\\b', 'i')))) r = iso(m[3], MONTHS.indexOf(m[1].toLowerCase()) + 1, m[2]);
    if (!r && (m = t.match(/\b(20\d{2})[-/.](\d{1,2})[-/.](\d{1,2})\b/))) r = iso(m[1], m[2], m[3]);
    if (!r && (m = t.match(/\b(\d{1,2})\s?[-/.]\s?(\d{1,2})\s?[-/.]\s?(\d{4}|\d{2})\b/))) r = iso(m[3], m[2], m[1]);
    return r;
  }
  /** Amounts in a piece of text, leaving out percentages. */
  function amounts(t) {
    t = t.replace(/\(\s*[-−]\s*\)\s*/g, '-'); // Tally prints a minus as (-)
    var out = [], re = /(-|−|\()?\s*(?:₹|rs\.?|inr)?\s*(-|−)?\s*(\d[\d,]*(?:\.\d{1,2})?)(?!\d)(\s*%)?/gi, m;
    while ((m = re.exec(t))) {
      if (m[4]) continue;
      var before = t.charAt(m.index + m[0].indexOf(m[3]) - 1);
      if (/[A-Za-z@\/]/.test(before) && !/(rs|inr)$/i.test(t.slice(0, m.index + m[0].indexOf(m[3])))) continue;
      var v = num(m[3]);
      out.push(m[1] || m[2] ? -v : v);
    }
    return out;
  }
  function lastAmount(t) { var a = amounts(t); return a.length ? a[a.length - 1] : null; }
  /** "Ninety Four Thousand Four Hundred" → 94400, for when the figure itself can't be read. */
  function fromWords(t) {
    var m = t.match(/(?:in\s*words|rupees|inr)\b([\s\S]{5,200}?)\bonly\b/i);
    if (!m) return 0;
    var U = 'zero one two three four five six seven eight nine ten eleven twelve thirteen fourteen fifteen sixteen seventeen eighteen nineteen'.split(' '), T = 'twenty thirty forty fifty sixty seventy eighty ninety'.split(' ');
    var sum = 0, cur = 0;
    m[1].toLowerCase().split(/\bpaise\b/)[0].split(/[^a-z]+/).some(function (w) {
      if (U.indexOf(w) >= 0) cur += U.indexOf(w);
      else if (T.indexOf(w) >= 0) cur += (T.indexOf(w) + 2) * 10;
      else if (w === 'hundred') cur *= 100;
      else if (w === 'thousand') { sum += cur * 1000; cur = 0; }
      else if (/^la(kh|c)s?$/.test(w)) { sum += cur * 100000; cur = 0; }
      else if (/^crores?$/.test(w)) { sum = (sum + cur) * 10000000; cur = 0; }
    });
    return sum + cur;
  }
  function gstins(t) {
    var up = t.toUpperCase(), found = (up.match(/\b\d{2}[A-Z]{5}\d{4}[A-Z][0-9A-Z]Z[0-9A-Z]\b/g) || []).filter(R.gstinOk);
    // Photos can turn O into 0 and so on, so also try each 15-character run after the word GSTIN.
    (up.match(/GST[A-Z.\/ ]{0,14}(?:NO|NUMBER|IN)?[.:#\s-]*([0-9A-Z|]{2}[0-9A-Z| ]{13,17})/g) || []).forEach(function (s) {
      var c = s.replace(/^.*?(?:GSTIN|GST\s*(?:REG[A-Z. ]*)?(?:NO|NUMBER|IN)?)[A-Z/ ]{0,6}[.:#\s-]*/, '').replace(/ /g, '');
      for (var i = 0; i + 15 <= c.length && i < 4; i++) { var w = c.substr(i, 15), g = R.fixGstin(w) || R.fixGstin(w.slice(0, 12) + ({ I: '1', L: '1', '|': '1', T: '1', O: '0', Z: '2', S: '5', B: '8' }[w[12]] || w[12]) + w.slice(13)); if (g) { found.push(g); break; } }
    });
    return found.filter(function (g, i) { return found.indexOf(g) === i; });
  }
  function slab(p) { var b = SLABS.filter(function (s) { return Math.abs(s - p) < 0.35; }); return b.length ? b[0] : null; }
  function round2(n) { return Math.round((n + Number.EPSILON) * 100) / 100; }
  function nameKey(s) { return (s || '').toLowerCase().replace(/[^a-z0-9]/g, ''); }
  function cityOf(addr) {
    var ls = addr.split('\n').reverse();
    for (var i = 0; i < ls.length; i++) {
      var m = ls[i].match(/^(.*?)[\s,.–-]*(?:pin\s*(?:code)?\s*[:.-]?\s*)?[1-9]\d{2}\s?\d{3}\b/i);
      if (!m) continue;
      var bits = m[1].split(',').map(function (x) { return x.replace(/[^A-Za-z .]/g, '').trim(); }).filter(Boolean);
      if (!bits.length && ls[i + 1]) bits = ls[i + 1].split(',').map(function (x) { return x.trim(); }).filter(Boolean);
      if (bits.length > 1 && R.stateCodeFor(bits[bits.length - 1])) bits.pop();
      var c = bits.pop() || '';
      return c.length > 2 && c.length < 30 ? R.smartCase(c) : '';
    }
    return '';
  }
  /** What a label says: the rest of its cell, the next cell, or the cell under it. */
  function labelled(rows, re, ok) {
    for (var i = 0; i < rows.length; i++) for (var j = 0; j < rows[i].cells.length; j++) {
      var c = rows[i].cells[j], m = c.t.match(re);
      if (!m) continue;
      var tries = [c.t.slice(m.index + m[0].length).replace(/^[\s:.#=-]+/, '')];
      if (rows[i].cells[j + 1]) tries.push(rows[i].cells[j + 1].t.replace(/^[\s:.#=-]+/, ''));
      for (var k = i + 1; k < Math.min(rows.length, i + 3); k++) {
        if (rows[k].page !== rows[i].page) break;
        var u = rows[k].cells.filter(function (d) { return d.x < c.x2 && d.x2 > c.x; })[0];
        if (u) { tries.push(u.t); break; }
      }
      for (k = 0; k < tries.length; k++) { var v = ok(tries[k]); if (v) return v; }
    }
    return '';
  }

  // ---------- Circulr's own invoice layout ----------
  function parseSale(rows, own) {
    var r = { lines: [], rate: 0, warn: [] }, all = rows.map(function (x) { return x.t; }).join('\n');
    r.number = labelled(rows, /Invoice\s*(?:no|number|#)\b\.?/i, function (t) { var m = t.match(/^[A-Z0-9][A-Z0-9\/_.-]*(?:\s?\/\s?[A-Z0-9_.-]+)*/i); return m && /\d/.test(m[0]) ? m[0].replace(/\s/g, '') : ''; });
    // On a photo "TI" can be read as "T1" and 0 as O. Your own number format settles it.
    var fm = (own.format || '').split(/\{(?:FY|N)\}/), nm = r.number.toUpperCase();
    if (fm.length === 3) {
      var loose = function (x) { return x.toUpperCase().replace(/[.*+?^${}()|[\]\\]/g, '\\$&').replace(/[I1L]/g, '[I1L|]').replace(/[O0]/g, '[O0]').replace(/[S5]/g, '[S5]'); };
      var fmm = nm.match(new RegExp('^' + loose(fm[0]) + '([0-9OIL]{6})' + loose(fm[1]) + '([0-9OIL]{1,5})' + loose(fm[2]) + '$')), dg = function (x) { return x.replace(/O/g, '0').replace(/[IL]/g, '1'); };
      if (fmm) r.number = fm[0] + dg(fmm[1]) + fm[1] + dg(fmm[2]) + fm[2];
    }
    r.date = labelled(rows, /\bDate\b\s*:?/i, findDate) || findDate(all);

    // "From" is on the left and "Bill to" on the right, so split on where "Bill to" starts.
    var bi = -1, bx = 0.55;
    rows.some(function (row, i) { return row.cells.some(function (c) { if (/^\W*(?:Bill(?:ed)?|Invoice)\s*to\b/i.test(c.t)) { bi = i; bx = c.x; return true; } return false; }); });
    var ti = -1;
    rows.some(function (row, i) { if (i > bi && /Description/i.test(row.t) && (/Amount/i.test(row.t) || row.cells.length < 3)) { ti = i; return true; } return false; });
    if (ti < 0 && bi >= 0) {
      // White-on-orange headings can be lost on a photo. The table then starts after the PAN and GSTIN lines.
      for (var z = bi + 1; z < rows.length && z < bi + 18; z++) if (/\b(?:PAN|GSTIN|State\s*Name)\b/i.test(rows[z].t)) ti = z;
    }
    var right = [];
    if (bi >= 0) rows.slice(bi + 1, ti > bi ? ti + 1 : bi + 16).forEach(function (row) {
      var t = row.cells.filter(function (c) { return c.x > bx - 0.06; }).map(function (c) { return c.t; }).join(' ');
      if (t) right.push(t);
    });
    var addr = [];
    r.name = '';
    right.some(function (t) {
      if (/^(State\s*(?:Name|Code)?\s*:|PAN\b|GST|Amount\b)/i.test(t)) return true;
      if (!r.name) r.name = t.replace(/[,\s]+$/, ''); else addr.push(t);
      return false;
    });
    r.address = addr.join('\n');
    var side = right.join('\n'), m;
    r.gstin = gstins(side).filter(function (g) { return g !== own.gstin; })[0] || '';
    m = side.toUpperCase().match(/PAN\s*(?:NO\.?|NUMBER)?\s*[:.-]?\s*([A-Z]{5}\d{4}[A-Z])\b/);
    r.pan = r.gstin ? r.gstin.slice(2, 12) : (m && m[1] !== own.pan ? m[1] : '');
    m = side.match(/Code\s*[:.-]?\s*(\d{2})\b/i);
    r.state = r.gstin ? r.gstin.slice(0, 2) : (m ? m[1] : '');
    if (!r.state && (m = side.match(/State\s*(?:Name)?\s*:\s*([A-Za-z ]+)/i))) r.state = R.stateCodeFor(m[1]);
    r.city = cityOf(r.address);
    if (/GST\w*\W+\w{6,}/i.test(side) && !r.gstin) r.warn.push('The GSTIN on this invoice couldn’t be read exactly. Type it in.');

    // The table: description on the left, amount on the right, then HSN, GST and total rows.
    var tax = 0, sawTax = {}, sac = '', group = null, prev = null, split = 0.68;
    if (ti >= 0) { var ac = rows[ti].cells.filter(function (c) { return /Amount/i.test(c.t); })[0]; if (ac) split = ac.x - 0.08; }
    r.total = 0; r.round = 0;
    var body = [];
    rows.slice(ti < 0 ? rows.length : ti + 1).some(function (row) { if (/^\W*(?:In words|Amount in words|BANK DETAILS)/i.test(row.t)) return true; body.push(row); return false; });
    var groups = [];
    body.forEach(function (row) {
      var amtCells = row.cells.filter(function (c) { return c.x2 > split && /^\W*(?:₹|rs\.?|inr)?\s*-?[\d,]+(?:\.\d{1,2})?\W*$/i.test(c.t); });
      var leftT = row.cells.filter(function (c) { return amtCells.indexOf(c) < 0; }).map(function (c) { return c.t; }).join(' ').trim();
      var val = amtCells.length ? num(amtCells[amtCells.length - 1].t.replace(/[^\d.,-]/g, '')) : null, mm;
      if (/\b(?:HSN|SAC)\b/i.test(leftT)) { if ((mm = leftT.match(/\b(\d{4,8})\b/))) sac = mm[1]; prev = null; return; }
      if ((mm = leftT.match(/\b([CSI]|UT)\s?GST\b/i))) {
        var pc = leftT.match(/(\d{1,2}(?:\.\d+)?)\s*%/);
        sawTax[mm[1].toUpperCase()] = { rate: pc ? +pc[1] : null, amt: val || 0 }; tax += val || 0; prev = null; return;
      }
      if (/^\W*round/i.test(leftT)) { r.round = (/-|−|\(/.test(row.t.replace(/^\W*round(?:ed|ing)?[\s-]*off/i, '')) ? -1 : 1) * Math.abs(val || 0); prev = null; return; }
      if (/^\W*(?:sub\s*-?\s*total|taxable)/i.test(leftT)) { prev = null; return; }
      if (/^\W*(?:grand\s*)?total/i.test(leftT)) { r.total = val || 0; prev = null; return; }
      // Lines of one table cell sit closer together than two table rows do.
      if (prev && row.y - prev.y < 0.034 && !(val !== null && group.amt !== null)) group = groups[groups.length - 1];
      else { group = { text: [], amt: null }; groups.push(group); }
      if (leftT) group.text.push(leftT);
      if (val !== null) group.amt = val;
      prev = row;
    });
    r.sac = sac = sac || own.sac || '';
    if (groups.some(function (g) { return g.amt; })) groups = groups.filter(function (g) { return g.amt !== null; }); // specks
    Object.keys(sawTax).forEach(function (k) { if (sawTax[k].rate !== null) r.rate += sawTax[k].rate; });
    r.type = sawTax.I ? 'inter' : (sawTax.C || sawTax.S ? 'intra' : '');
    groups.forEach(function (g) {
      var d = g.text.join(' ').replace(/\s+/g, ' ').trim(), q = 1, rate = g.amt || 0, mm = d.match(/\s*\((\d+(?:\.\d+)?)\s*[×xX]\s*([\d,]+(?:\.\d+)?)\)\s*$/);
      if (!d && !g.amt) return;
      if (mm && Math.abs(num(mm[1]) * num(mm[2]) - g.amt) < 1) { q = num(mm[1]); rate = num(mm[2]); d = d.slice(0, mm.index); }
      r.lines.push({ d: d, sac: sac, q: q, r: rate });
    });
    var taxable = r.lines.reduce(function (s, l) { return s + l.q * l.r; }, 0);
    if (slab(r.rate) === null || (!r.rate && tax)) r.rate = taxable ? slab(tax / taxable * 100) || 0 : 0;
    r.rate = slab(r.rate) || 0;
    r.lines.forEach(function (l) { l.g = r.rate; });
    var said = fromWords(all);
    if (!r.total && said) r.total = said;
    r.printed = r.total;
    if (bi < 0 || ti < 0) r.warn.push('This doesn’t look like your usual invoice layout, so check every field.');
    return r;
  }

  // ---------- anyone else's bill, in any layout ----------
  function parseBill(rows, own) {
    var r = { lines: [], warn: [] }, all = rows.map(function (x) { return x.t; }).join('\n'), i, m;
    var ownKey = nameKey(own.name);
    var isOwn = function (t) { var k = nameKey(t); return !!k && ownKey.length > 5 && k.indexOf(ownKey) >= 0; };
    var others = gstins(all).filter(function (g) { return g !== own.gstin; });

    // Where the buyer's (your) details are, so they aren't taken for the seller's.
    var buyer = null;
    rows.some(function (row, i) { return row.cells.some(function (c) {
      if (/^\W*(?:bill(?:ed|ing)?\s*(?:to|address)|invoice(?:d)?\s*to|to\s*[,:]?$|buyer|customer|client|ship\s*to|sold\s*to|consignee|guest\s*name|details of receiver)/i.test(c.t)) { buyer = { i: i, x: c.x, y: row.y, page: row.page }; return true; } return false; }); });
    var inBuyer = function (i, c) {
      return buyer && rows[i].page === buyer.page && i >= buyer.i && rows[i].y - buyer.y < 0.17 && Math.abs(c.x - buyer.x) < 0.12;
    };
    var sellerGst = others[0] || '';
    if (others.length > 1) {
      // More than one: skip any printed in the buyer's block.
      var bad = [];
      rows.forEach(function (row, i) { row.cells.forEach(function (c) { if (inBuyer(i, c)) bad = bad.concat(gstins(c.t)); }); });
      sellerGst = others.filter(function (g) { return bad.indexOf(g) < 0; })[0] || others[0];
    }
    r.gstin = sellerGst;

    var NOT_NAME = /invoice|receipt|\bbill\b|original|duplicate|estimate|quotation|statement|\bdate\b|\bpage\b|gst|\bpan\b|total|amount|description|www\.|https?:|@|\bphone\b|\btel\b|\bmob|email|thank|signator|voucher|payment|\bcopy\b|recipient|particulars|^\W*(?:items?|qty|quantity|rate|hsn|sac|s\.?\s*no|sl\.?\s*no|particular|taxable|cgst|sgst|igst|state|address|check|room)\b|cash\s*memo|^\W*(?:to|from)\W*$|bank|ifsc/i;
    var good = function (t) {
      t = (t || '').replace(/^[^A-Za-z0-9]+|[\s,:;|]+$/g, '').replace(/^M\/s\.?\s*/i, '');
      return t.length >= 3 && t.length <= 90 && (t.match(/[A-Za-z]/g) || []).length >= 3 && !NOT_NAME.test(t) && !isOwn(t) ? t : '';
    };
    var name = labelled(rows, /^\W*(?:from|bill(?:ed)?\s*(?:from|by)|issued\s*by|sold\s*by|seller|supplier|vendor|merchant|service\s*provider|payee)\b(?:\s*(?:name|details))?\s*[:,]?/i, good);
    if (!name && (m = all.match(/(?:^|\n|\s{2})\s*for\s*[,:]?\s*(?:M\/s\.?\s*)?([A-Z][^\n]{2,70}?)(?=\s{2}|\n|$)/)) && /signator|proprietor/i.test(all)) name = good(m[1]);
    if (!name) {
      // The biggest writing near the top is nearly always who it's from.
      var best = null;
      rows.forEach(function (row, i) {
        if (row.page !== 1 || row.y > 0.5) return;
        row.cells.forEach(function (c) { var g = good(c.t); if (g && !inBuyer(i, c) && !/^\W*\d/.test(g)) { var sc = c.h * (1 - row.y * 0.5) * (/\b(pvt|ltd|llp|private|limited|enterprises?|traders?|services?|studio|hotel|events?|productions?|travels?|associates|co)\b/i.test(g) ? 1.3 : 1); if (!best || sc > best.s * 1.05) best = { s: sc, t: g }; } });
      });
      name = best ? best.t : '';
    }
    if (!name) name = labelled(rows, /(?:account|a\/c|beneficiary)\s*(?:holder)?(?:'?s)?\s*name\s*[:.-]?/i, good);
    r.name = R.smartCase(name);

    // The seller's address: the lines under their name in the same column.
    r.address = '';
    if (name) rows.some(function (row, i) { return row.cells.some(function (c) {
      if (nameKey(c.t).indexOf(nameKey(name)) < 0 || inBuyer(i, c)) return false;
      var lines = [], mid = (c.x + c.x2) / 2, lastY = row.y;
      for (var k = i + 1; k < rows.length && lines.length < 5; k++) {
        if (rows[k].page !== row.page || rows[k].y - lastY > 0.06) break;
        var u = rows[k].cells.filter(function (d) { return Math.abs(d.x - c.x) < 0.03 || Math.abs((d.x + d.x2) / 2 - mid) < 0.03; })[0];
        if (!u) continue;
        if (/gst|\bpan\b|state\s*(?:name|code)|phone|mob|\btel|email|e-mail|@|www\.|invoice|\bbill\b|date|description|particular|^\W*\+?[\d\s-]{10,}$|\bcin\b/i.test(u.t)) break;
        lines.push(u.t); lastY = rows[k].y;
      }
      if (lines.length && /\d{3}\s?\d{3}|road|street|nagar|floor|lane|house|building|near|marg|plot|block|sector|,/i.test(lines.join(' '))) { r.address = lines.join('\n'); return true; }
      return lines.length > 0;
    }); });
    r.city = cityOf(r.address);
    m = all.toUpperCase().match(/\b[A-Z]{3}[PCHFATBLJG][A-Z]\d{4}[A-Z]\b/g) || [];
    r.pan = r.gstin ? r.gstin.slice(2, 12) : (m.filter(function (p) { return p !== own.pan; })[0] || '');
    r.state = r.gstin ? r.gstin.slice(0, 2) : '';
    if (!r.state && r.address) $$('[data-f="state"] option').some(function (o) { var n = o.textContent.replace(/\s*\(\d+\)$/, ''); if (o.value && new RegExp('\\b' + n + '\\b', 'i').test(r.address)) { r.state = o.value; return true; } return false; });
    r.email = (all.match(/[a-z0-9][\w.+-]*@[a-z0-9][a-z0-9-]*(?:\.[a-z0-9-]+)*\.[a-z]{2,}(?![\w@])/gi) || []).filter(function (e) { return e.toLowerCase() !== (own.email || '').toLowerCase(); })[0] || '';
    var ownPh = (own.phone || '').replace(/\D/g, '').slice(-10);
    r.phone = ((all.match(/(?:(?:phone|mob(?:ile)?|tel|ph|contact|call)[a-z .]*[:.-]?\s*)(\+?\d[\d\s-]{8,14}\d)/gi) || []).map(function (s) { return s.replace(/^[^\d+]*/, '').trim(); })
      .filter(function (p) { return p.replace(/\D/g, '').slice(-10) !== ownPh; })[0]) || '';

    var idOk = function (t) { var mm = t.match(/^(?:no\.?|number|#)?[\s:.#-]*([A-Z0-9][A-Z0-9&\/_.-]*)/i); return mm && /\d/.test(mm[1]) && mm[1].length <= 30 && !findDate(mm[1]) && !R.gstinOk(mm[1].toUpperCase()) ? mm[1].replace(/[.\-\/]+$/, '') : ''; };
    r.number = labelled(rows, /\b(?:tax\s*)?(?:invoice|bill|inv|receipt|voucher|memo|folio|booking|order)\s*(?:serial\s*)?(?:no|number|num|id|#)(?![a-z])\.?/i, idOk)
      || labelled(rows, /\b(?:invoice|bill|receipt)\s*#/i, idOk) || labelled(rows, /^\W*(?:invoice|bill|receipt)\s*:/i, idOk) || labelled(rows, /^\W*(?:sr\.?\s*|sl\.?\s*)?no\.?\s*:/i, idOk);
    r.date = labelled(rows, /\b(?:invoice|bill|receipt|billing|issue)\s*(?:date|dt)\b/i, findDate) || labelled(rows, /\bdate\s*of\s*(?:issue|invoice)\b/i, findDate)
      || labelled(rows.map(function (x) { return { page: x.page, y: x.y, cells: x.cells.map(function (c) { return /\b(?:due|event|show|check|journey|travel|delivery|order)\b/i.test(c.t) && !/invoice/i.test(c.t) ? { t: '', x: c.x, x2: c.x2 } : c; }) }; }), /\b(?:date|dated|dt)\b/i, findDate) || findDate(all);
    r.due = labelled(rows, /\b(?:due\s*(?:date|on|by)|payment\s*due|pay(?:able)?\s*by)\b/i, findDate);

    // Money. The figure for a label is the last amount on its row.
    var moneyRow = function (re, no) {
      var hits = [];
      rows.forEach(function (row, i) {
        var k = row.t.search(re);
        if (k < 0 || (no && no.test(row.t))) return;
        var a = lastAmount(row.t.slice(k).replace(re, ' '));
        if (a === null && rows[i + 1] && row.cells.length <= 2) { // the figure can be printed under its label
          var c = row.cells.filter(function (c) { return re.test(c.t); })[0];
          var u = c && rows[i + 1].cells.filter(function (d) { return d.x < c.x2 + 0.03 && d.x2 > c.x && /^\W*(?:₹|rs\.?|inr)?\s*[\d,]+(?:\.\d{1,2})?\W*$/i.test(d.t); })[0];
          if (u) a = lastAmount(u.t);
        }
        if (a !== null) hits.push({ a: a, t: row.t });
      });
      return hits;
    };
    var maxOf = function (h) { return h.length ? Math.max.apply(null, h.map(function (x) { return x.a; })) : null; };
    var words = /in\s*words|\bonly\b/i;
    var total = maxOf(moneyRow(/grand\s*total|total\s*(?:amount)?\s*(?:payable|due)|(?:invoice|bill|net)\s*(?:total|value|amount|payable)|amount\s*(?:payable|due)|total\s*\(?\s*incl|balance\s*due|total\s*invoice\s*value/i, words));
    if (!total) total = maxOf(moneyRow(/\btotal\b/i, /sub\s*-?\s*total|total\s*(?:tax|gst|qty|quantity)|taxable|before\s*tax|in\s*words/i));
    var said = fromWords(all);
    if (!total && said) total = said;
    if (!total) total = maxOf(moneyRow(/\b(?:amount|paid|fare|received|net)\b/i, words));
    var taxOf = function (code) {
      var hits = moneyRow(new RegExp('\\b' + code + '\\b(?:\\s*(?:tax|amount|amt))?', 'i'), /gstin|gst\s*(?:no|reg)/i).filter(function (h) { return h.a >= 0; });
      if (!hits.length) return null;
      var rated = hits.filter(function (h) { return /%/.test(h.t); }), pc = rated.length ? rated[rated.length - 1].t.match(new RegExp(code + '[^%\\n]{0,14}?(\\d{1,2}(?:\\.\\d+)?)\\s*%|(\\d{1,2}(?:\\.\\d+)?)\\s*%\\s*' + code, 'i')) : null;
      // Repeated labels are the same tax shown in a summary, unless each has its own rate.
      var amts = {}; hits.forEach(function (h) { var p = h.t.match(/(\d{1,2}(?:\.\d+)?)\s*%/); amts[(p ? p[1] : '?')] = h.a; });
      var ks = Object.keys(amts).filter(function (k) { return k !== '?'; }), sum = ks.length ? ks.reduce(function (s, k) { return s + amts[k]; }, 0) : amts['?'];
      return { amt: sum, rate: pc ? +(pc[1] || pc[2]) : null, many: ks.length > 1 };
    };
    var c = taxOf('CGST'), s = taxOf('(?:SGST|UTGST)'), g = taxOf('IGST'), plain = null;
    if (g && !g.amt) g = null;
    if (c && !c.amt) c = null;
    if (s && !s.amt) s = null;
    if (!c && !s && !g) plain = taxOf('(?:GST|total\\s*tax|tax\\s*amount)');
    if (c && !s) s = c;
    var tax = round2((c ? c.amt : 0) + (s ? s.amt : 0) + (g ? g.amt : 0) + (plain ? plain.amt : 0));
    var round = 0, ro = moneyRow(/round(?:ed|ing)?[\s-]*off|rounding/i);
    if (ro.length && Math.abs(ro[0].a) < 10) round = /\bless\b/i.test(ro[0].t) ? -Math.abs(ro[0].a) : ro[0].a;
    var taxable = maxOf(moneyRow(/taxable\s*(?:value|amount|amt)?|sub\s*-?\s*total|(?:amount|total)\s*before\s*tax|base\s*(?:fare|amount)/i, words));
    total = total || 0;
    if (tax && total && tax >= total) { tax = 0; }
    // The sum decides: a figure that doesn't fit the total is dropped.
    if (total && (taxable === null || Math.abs(taxable + tax + round - total) > 2)) taxable = round2(total - tax - round);
    if (taxable === null || taxable < 0) taxable = total;
    if (!total) total = round2(taxable + tax);
    var pct = taxable ? tax / taxable * 100 : 0, rate = slab(pct);
    if (tax && rate === null) { r.warn.push('The GST here (' + inr(tax) + ' on ' + inr(taxable) + ') isn’t one standard rate. It may mix rates: split it into lines, one for each rate.'); rate = [5, 12, 18, 28].sort(function (a, b) { return Math.abs(a - pct) - Math.abs(b - pct); })[0]; }
    r.type = g ? 'inter' : (c || s ? 'intra' : '');
    if (tax && !r.gstin) r.warn.push('This bill charges GST but the seller’s GSTIN couldn’t be read. Type it in.');

    // What it was for: the first row or two of the table.
    var hi = -1, hc = null, what = [];
    rows.some(function (row, i) { return row.cells.some(function (c) { if (/^\W*(?:sr\.?\s*no\.?|s\.?\s*no\.?|sl\.?\s*(?:no\.?)?|#)?\s*(?:description|particulars?|items?|services?|details|product)\b/i.test(c.t) && (row.cells.length > 1 || /description|particulars/i.test(c.t)) && c.t.length < 45) { hi = i; hc = c; return true; } return false; }); });
    if (hi >= 0) rows.slice(hi + 1, hi + 9).some(function (row) {
      if (/total|taxable|\b(?:[csi]|ut)gst\b|\bgst\b\s*(?:[@(:₹\d]|amount|amt|tax|$)|amount in|round/i.test(row.t)) return true;
      var d = row.cells.filter(function (c) { return /[A-Za-z]{3}/.test(c.t) && c.x < hc.x2 + 0.05; })[0];
      if (d && what.length < 4) what.push(d.t.replace(/^\d{1,2}[.)]?\s+(?=[A-Za-z])/, ''));
      return false;
    });
    r.what = what.join(', ').slice(0, 250);
    m = all.match(/\b(?:HSN|SAC)[\s\S]{0,60}?\b(\d{4,8})\b/i);
    r.sac = m ? m[1] : '';
    r.lines = [{ d: r.what || (r.name ? 'Bill from ' + r.name : ''), sac: r.sac, q: 1, r: taxable, g: rate || 0 }];
    r.taxable = taxable; r.tax = tax; r.round = round; r.total = r.printed = total; r.text = all;
    return r;
  }

  var CATS = [
    ['Travel & transport', /\b(?:airlines?|indigo|air india|akasa|spicejet|flight|boarding|pnr|irctc|railway|train|taxi|cab|uber|ola|rapido|toll|fastag|fuel|petrol|diesel|travels?|car rental|parking)\b/i],
    ['Hotels & stay', /\b(?:hotel|resort|room\s*(?:no|charges|rent)|check[- ]?in|lodge|guest\s*house|homestay|oyo|airbnb)\b/i],
    ['Food & hospitality', /\b(?:restaurant|cafe|café|catering|caterers?|swiggy|zomato|food|beverages?|dine|kitchen|bakery|meals?)\b/i],
    ['Equipment & rentals', /\b(?:sound|speakers?|led\s*wall|truss|lighting|generator|genset|equipment|backline|microphones?)\b/i],
    ['Venue & production', /\b(?:venue|auditorium|stage|fabrication|production|banquet)\b/i],
    ['Marketing & advertising', /\b(?:facebook|meta\s*platforms|instagram|google\s*ads|advert|promotion|influencer|billboard|hoarding|marketing)\b/i],
    ['Printing & stationery', /\b(?:print(?:ing|ers)?|flex|banner|stationery|standee)\b/i],
    ['Software & subscriptions', /\b(?:hosting|domain|software|subscription|saas|canva|adobe|microsoft|google\s*workspace|zoom|github)\b/i],
    ['Phone & internet', /\b(?:airtel|jio|vodafone|bsnl|broadband|recharge|internet|mobile bill)\b/i],
    ['Office rent & utilities', /\b(?:rent|electricity|power distribution|water charges|maintenance charges)\b/i],
    ['Professional fees', /\b(?:chartered accountant|audit|legal|advocate|consultancy|professional fees?)\b/i],
    ['Insurance', /\binsurance\b/i], ['Bank charges', /\bbank charges\b/i]
  ];
  function guessCategory(r) {
    var top = (r.name + ' ' + r.what + ' ').repeat(3) + (r.text || '').slice(0, 1500), best = '', score = 0;
    CATS.forEach(function (c) { var n = (top.match(new RegExp(c[1].source, 'gi')) || []).length; if (n > score) { score = n; best = c[0]; } });
    return best;
  }

  // ---------- filling a form ----------
  function owner(el) { return { sac: el.getAttribute('data-sac') || '', format: el.getAttribute('data-format') || '', gstin: el.getAttribute('data-own-gstin') || '', pan: el.getAttribute('data-own-pan') || '', name: el.getAttribute('data-own-name') || '', email: el.getAttribute('data-own-email') || '', phone: el.getAttribute('data-own-phone') || '' }; }
  function field(form, n) { return form.querySelector('[name="' + n + '"]'); }
  function put(form, n, v) { var el = field(form, n); if (el && v !== undefined && v !== null && v !== '') el.value = v; return !!v; }
  function fix(n) { return n ? n.toFixed(2).replace(/\.00$/, '') : ''; }

  function fillExpense(form, r) {
    put(form, 'exp_date', r.date); put(form, 'payee', r.name); put(form, 'gstin', r.gstin); put(form, 'bill_no', r.number);
    put(form, 'description', r.what); put(form, 'amount', fix(round2(r.total - r.tax))); put(form, 'gst', fix(r.tax)); put(form, 'tax_type', r.type || 'intra');
    var cat = field(form, 'category');
    if (cat && !cat.value) cat.value = guessCategory(r);
    form.dispatchEvent(new Event('input'));
    var warn = [];
    if (!r.date) warn.push('Couldn’t read the date.');
    if (!r.total) warn.push('Couldn’t read the amount.');
    if (!r.name) warn.push('Couldn’t tell who was paid.');
    if (cat && !cat.value) warn.push('Choose a category.');
    if (r.tax && !r.gstin) warn.push('This bill charges GST but the seller’s GSTIN couldn’t be read.');
    return warn;
  }
  function wireExpense(form) {
    var cat = field(form, 'category'), box = form.querySelector('[data-newcat]'), tot = form.querySelector('[data-total]');
    function calc() {
      box.hidden = cat.value !== '__new';
      var a = num(field(form, 'amount').value), g = num(field(form, 'gst').value);
      tot.textContent = 'Total: ' + inr(a + g);
      form._total = a + g;
    }
    cat.addEventListener('change', function () { calc(); if (!box.hidden) box.querySelector('input').focus(); });
    form.addEventListener('input', calc); calc();
  }

  // ---------- one expense: read the bill chosen on its page ----------
  $$('form[data-expense]').forEach(function (form) {
    wireExpense(form);
    var input = form.querySelector('[data-one]'), msg = form.querySelector('[data-msg]');
    function say(t, c) { msg.textContent = t; msg.className = 'hint ' + (c || ''); }
    input.addEventListener('change', function () {
      var file = input.files && input.files[0];
      if (!file) return;
      if (!isPdf(file) && !isImg(file)) { say('Choose a PDF, JPG or PNG.', 'bad'); input.value = ''; return; }
      say('Reading ' + file.name + '…');
      readFile(file, function (p) { say('Reading ' + file.name + '… ' + p + '%'); }).then(function (doc) {
        if (doc.upload !== file && window.DataTransfer) { var dt = new DataTransfer(); dt.items.add(doc.upload); input.files = dt.files; }
        var warn = fillExpense(form, parseBill(doc.rows, owner(form)));
        say(file.name + ' is read and will be saved with this expense. ' + (warn.length ? warn.join(' ') : 'Check the details below.'), warn.length ? 'bad' : 'good');
      }).catch(function () { say('Couldn’t read ' + file.name + '. Type the details in; the file is still saved.', 'bad'); });
    });
  });

  // ---------- a credit or debit note ----------
  $$('form[data-note]').forEach(function (form) {
    var kind = field(form, 'nkind'), no = field(form, 'number'), amt = field(form, 'amount'), rate = field(form, 'gst_rate'), tot = form.querySelector('[data-total]');
    var value = num(form.getAttribute('data-value')), auto = no.value === '', input = form.querySelector('[data-one]'), msg = form.querySelector('[data-msg]');
    function calc() {
      var a = round2(num(amt.value)), t = round2(a * num(rate.value) / 100), o = kind.options[kind.selectedIndex], sign = o ? num(o.getAttribute('data-sign')) : 0;
      if (!a) { tot.textContent = ''; return; }
      var after = round2(value + sign * (a + t));
      tot.textContent = 'Note total ' + inr(a + t) + (t ? ' (' + inr(t) + ' GST, ' + (form.getAttribute('data-intra') === '1' ? 'CGST + SGST' : 'IGST') + ')' : '') + (sign ? (after < 0 ? '. More than the ' + inr(value) + ' it is against.' : '. Changes the total from ' + inr(value) + ' to ' + inr(after) + '.') : '');
    }
    no.addEventListener('input', function () { auto = no.value === ''; });
    kind.addEventListener('change', function () { var o = kind.options[kind.selectedIndex]; if (auto) no.value = o.getAttribute('data-next') || ''; });
    form.addEventListener('input', calc); form.addEventListener('change', calc); calc();
    function say(t, c) { msg.textContent = t; msg.className = 'hint ' + (c || ''); }
    input.addEventListener('change', function () {
      var file = input.files && input.files[0];
      if (!file) return;
      if (!isPdf(file) && !isImg(file)) { say('Choose a PDF, JPG or PNG.', 'bad'); input.value = ''; return; }
      say('Reading ' + file.name + '…');
      readFile(file, function (p) { say('Reading ' + file.name + '… ' + p + '%'); }).then(function (doc) {
        if (doc.upload !== file && window.DataTransfer) { var dt = new DataTransfer(); dt.items.add(doc.upload); input.files = dt.files; }
        var r = parseBill(doc.rows, owner(form)), id = labelled(doc.rows, /\b(?:(?:credit|debit)\s*)?note\s*(?:no|number|#)(?![a-z])\.?/i, function (t) { var m = t.match(/^[\s:.#-]*([A-Z0-9][A-Z0-9\/_.-]*)/i); return m && /\d/.test(m[1]) && !findDate(m[1]) ? m[1] : ''; });
        var date = labelled(doc.rows, /\bnote\s*date\b/i, findDate) || r.date;
        if (id) { no.value = id; auto = false; }
        put(form, 'note_date', date); put(form, 'reason', r.what); put(form, 'amount', fix(r.taxable)); rate.value = String(r.lines[0].g); calc();
        say(file.name + ' is read and will be saved with this note. ' + (r.total ? '' : 'Couldn’t read the amount. ') + 'Choose the kind of note and check the details below.', r.total ? 'good' : 'bad');
      }).catch(function () { say('Couldn’t read ' + file.name + '. Type the details in; the file is still saved.', 'bad'); });
    });
  });

  // ---------- the upload page ----------
  var root = document.querySelector('[data-import]');
  if (!root) return;
  var kind = root.getAttribute('data-kind'), home = root.getAttribute('data-home'), own = owner(root), sale = kind === 'sale', exp = kind === 'expense';
  var cards = document.querySelector('[data-cards]'), tpl = document.querySelector('template[data-card]'), bar = root.querySelector('[data-bar]');
  var status = root.querySelector('[data-status]'), allPaid = root.querySelector('[data-allpaid]'), saveAll = root.querySelector('[data-saveall]');
  var items = [], queue = [], reading = false, saving = Promise.resolve();
  var WHAT = sale ? 'invoice' : (exp ? 'expense' : 'bill');

  function counts() {
    var n = { read: 0, saved: 0, wait: 0, err: 0 };
    items.forEach(function (it) { n[it.state]++; });
    bar.hidden = !items.length;
    var open = n.read + n.err;
    status.textContent = [n.wait ? n.wait + ' still to read' : '', open ? open + ' to check and save' : '', n.saved ? n.saved + ' saved' : ''].filter(Boolean).join(' · ');
    saveAll.disabled = !open || n.wait > 0 || !!saveAll._busy;
    saveAll.textContent = open > 1 ? 'Save all ' + open : 'Save all';
  }
  function add(files) {
    Array.prototype.slice.call(files).forEach(function (file) {
      var el = tpl.content.firstElementChild.cloneNode(true), it = { file: file, el: el, state: 'wait' };
      el.querySelector('[data-title]').textContent = file.name;
      cards.appendChild(el); items.push(it);
      it.chip = el.querySelector('[data-chip]'); it.msg = el.querySelector('[data-msg]'); it.form = el.querySelector('form'); it.body = el.querySelector('.imp-body');
      if (!isPdf(file) && !isImg(file)) { it.state = 'saved'; items.pop(); it.chip.textContent = 'Not added'; it.msg.textContent = 'Only PDF, JPG and PNG files can be uploaded.'; it.msg.className = 'hint bad'; return; }
      wireCard(it); queue.push(it);
    });
    counts(); next();
  }
  function next() {
    if (reading || !queue.length) return;
    var it = queue.shift();
    reading = true; it.chip.textContent = 'Reading…';
    var slow = isImg(it.file);
    if (slow) it.msg.textContent = 'Reading a photo can take up to a minute.';
    readFile(it.file, function (p) { it.chip.textContent = 'Reading… ' + p + '%'; }).then(function (doc) {
      it.upload = doc.upload;
      doc.shown.forEach(function (c) { c.setAttribute('role', 'img'); c.setAttribute('aria-label', it.file.name); it.el.querySelector('[data-doc]').appendChild(c); });
      it.msg.textContent = '';
      fill(it, doc);
    }).catch(function (e) {
      if (window.console) console.warn(e);
      it.upload = it.file; it.form._warn = [];
      it.msg.textContent = 'Couldn’t read this file. Type the details in; the file is still saved with the ' + WHAT + '.'; it.msg.className = 'hint bad';
      it.el.querySelector('[data-doc]').hidden = true;
    }).then(function () {
      it.state = 'read'; it.chip.textContent = 'Check and save'; it.body.hidden = false; reading = false;
      check(it); counts(); next();
    });
  }
  function fill(it, doc) {
    var f = it.form;
    if (exp) { it.warn = fillExpense(f, parseBill(doc.rows, own)); it.scanned = doc.scanned; return; }
    var r = sale ? parseSale(doc.rows, own) : parseBill(doc.rows, own);
    it.read = r; it.printed = r.printed; it.scanned = doc.scanned;
    put(f, 'number', r.number); put(f, 'inv_date', r.date); put(f, 'due_date', r.due); put(f, 'name', r.name); put(f, 'gstin', r.gstin); put(f, 'pan', r.pan);
    put(f, 'address', r.address); put(f, 'city', r.city); put(f, 'state_code', r.state); put(f, 'email', r.email); put(f, 'phone', r.phone);
    if (r.type && r.state && (r.type === 'intra') !== (r.state === home)) put(f, 'tax_type', r.type);
    var box = f.querySelector('[data-lines]'), first = box.querySelector('[data-line]');
    (r.lines.length ? r.lines : [{ d: '', sac: r.sac || root.getAttribute('data-sac'), q: 1, r: 0, g: 18 }]).forEach(function (l, i) {
      var row = i ? box.appendChild(first.cloneNode(true)) : first;
      put(row, 'l[desc][]', l.d); put(row, 'l[sac][]', l.sac); put(row, 'l[qty][]', String(l.q)); field(row, 'l[rate][]').value = fix(l.r); field(row, 'l[gst_rate][]').value = String(l.g);
    });
    // A few paise between the sum and the printed total is rounding.
    var t = totals(f), diff = round2(it.printed - t.total);
    if (r.round) {
      // Each half of the GST is rounded on its own on some bills, which can move the total by a paisa or two.
      var off = round2(diff - r.round);
      put(f, 'round_off', (Math.abs(off) <= 0.05 ? diff : r.round).toFixed(2));
    }
    else if (it.printed && diff && Math.abs(diff) < 1) put(f, 'round_off', diff.toFixed(2));
    it.warn = r.warn.slice();
    if (!r.number) it.warn.push(sale ? 'Couldn’t read the invoice number.' : 'No bill number found. Leave it empty if there isn’t one.');
    if (!r.date) it.warn.push('Couldn’t read the date.');
    if (!r.name) it.warn.push('Couldn’t read the ' + (sale ? 'client' : 'vendor') + '’s name.');
    if (!r.state) it.warn.push('Couldn’t tell the state. Choose it.');
    if (!t.total) it.warn.push('Couldn’t read the amount.');
  }
  function totals(f) {
    var taxable = 0, tax = 0;
    $$('[data-line]', f).forEach(function (row) {
      var a = round2(num(field(row, 'l[qty][]').value || 1) * num(field(row, 'l[rate][]').value));
      taxable += a; tax += round2(a * num(field(row, 'l[gst_rate][]').value) / 100);
    });
    var ro = num(field(f, 'round_off').value);
    if (Math.abs(ro) >= 100) ro = 0;
    return { taxable: taxable, tax: tax, total: round2(taxable + tax + ro) };
  }
  function check(it) {
    var list = (it.warn || []).slice(), ul = it.el.querySelector('[data-warn]');
    if (it.scanned) list.push('Read from a scan or photo, so compare every detail with the picture.');
    if (!exp) {
      var t = totals(it.form), mode = field(it.form, 'tax_type').value, intra = mode ? mode === 'intra' : field(it.form, 'state_code').value === home;
      it.el.querySelector('[data-total]').textContent = 'Taxable ' + inr(t.taxable) + '  +  ' + (t.tax ? (intra ? 'CGST + SGST ' : 'IGST ') + inr(t.tax) : 'no GST') + '  =  ' + inr(t.total);
      if (it.printed && Math.abs(t.total - it.printed) > 0.01) list.unshift('The total here is ' + inr(t.total) + ' but the ' + WHAT + ' says ' + inr(it.printed) + '. Check the amounts and GST.');
    }
    ul.hidden = !list.length; ul.textContent = '';
    list.forEach(function (w) { var li = document.createElement('li'); li.textContent = w; ul.appendChild(li); });
  }
  function wireCard(it) {
    var f = it.form;
    if (exp) wireExpense(f);
    else {
      var paid = field(f, 'paid'), on = f.querySelector('[data-paidon]'), amt = f.querySelector('[data-paidamt]'), how = f.querySelector('[data-paidmode]');
      if (allPaid && allPaid.checked) paid.value = 'full';
      var showPaid = function () { on.hidden = how.hidden = !paid.value; amt.hidden = paid.value !== 'part'; if (paid.value && !field(f, 'paid_on').value) field(f, 'paid_on').value = field(f, 'inv_date').value; };
      $$('[data-comm]', f).forEach(R.wireCommission);
      it.showPaid = showPaid; paid.addEventListener('change', showPaid); showPaid();
      f.querySelector('[data-addline]').addEventListener('click', function () {
        var box = f.querySelector('[data-lines]'), row = box.querySelector('[data-line]').cloneNode(true);
        $$('input', row).forEach(function (i) { i.value = i.name === 'l[qty][]' ? '1' : ''; });
        field(row, 'l[gst_rate][]').value = field(box, 'l[gst_rate][]').value;
        box.appendChild(row); field(row, 'l[desc][]').focus(); check(it);
      });
      f.addEventListener('click', function (e) {
        var b = e.target.closest('[data-del]');
        if (!b) return;
        var all = $$('[data-line]', f), row = b.closest('[data-line]');
        if (all.length > 1) row.parentNode.removeChild(row); else $$('input', row).forEach(function (i) { i.value = i.name === 'l[qty][]' ? '1' : ''; });
        check(it);
      });
      field(f, 'gstin').addEventListener('change', function () {
        var g = this.value.toUpperCase().replace(/\s/g, ''); this.value = g;
        if (R.gstinOk(g)) { field(f, 'pan').value = g.slice(2, 12); field(f, 'state_code').value = g.slice(0, 2); check(it); }
      });
    }
    f.addEventListener('input', function () { check(it); });
    f.addEventListener('change', function () { check(it); });
    f.addEventListener('submit', function (e) { e.preventDefault(); save(it); });
    f.querySelector('[data-skip]').addEventListener('click', function () {
      items.splice(items.indexOf(it), 1); it.el.parentNode.removeChild(it.el); counts();
    });
  }
  function save(it) {
    if (it.state !== 'read' && it.state !== 'err' || it.busy) return saving;
    it.busy = true;
    var btn = it.form.querySelector('[type=submit]');
    btn.disabled = true; it.chip.textContent = 'Saving…';
    // One at a time, so two invoices from a new client don't create that client twice.
    saving = saving.then(function () {
      var fd = new FormData(it.form);
      fd.append('doc', it.upload || it.file, (it.upload || it.file).name);
      return fetch(location.href, { method: 'POST', body: fd, credentials: 'same-origin' }).then(function (r) { return r.text(); }).then(function (t) {
        var j; try { j = JSON.parse(t); } catch (e) { j = { ok: false, error: 'The server didn’t accept this. You may have been signed out: open the ERP in another tab, sign in, then come back and save again.' }; }
        return j;
      }, function () { return { ok: false, error: 'No connection. Check the internet and save again.' }; });
    }).then(function (j) {
      it.busy = false; btn.disabled = false;
      if (!j.ok) { it.state = 'err'; it.chip.textContent = 'Needs a fix'; it.chip.className = 'chip s-overdue'; it.msg.textContent = j.error; it.msg.className = 'hint bad'; it.msg.setAttribute('role', 'alert'); counts(); return; }
      it.state = 'saved'; it.chip.textContent = 'Saved'; it.chip.className = 'chip s-paid'; it.body.hidden = true;
      it.msg.className = 'hint good'; it.msg.textContent = '';
      it.msg.appendChild(document.createTextNode(inr(j.total) + ' · ' + j.party + (exp ? ' · ' + j.category : (j.party_new ? ' (new ' + (sale ? 'client' : 'vendor') + ' saved)' : ' (already saved)')) + '  '));
      if (!exp) link(it.msg, j.url, 'Open');
      link(it.msg, j.edit, 'Edit');
      counts();
    });
    return saving;
  }
  function link(p, href, t) { var a = document.createElement('a'); a.href = href; a.textContent = t; a.target = '_blank'; a.rel = 'noopener'; p.appendChild(a); p.appendChild(document.createTextNode('  ')); }

  var input = root.querySelector('[data-files]'), drop = root.querySelector('[data-drop]');
  input.addEventListener('change', function () { add(input.files); input.value = ''; });
  ['dragenter', 'dragover'].forEach(function (n) { drop.addEventListener(n, function (e) { e.preventDefault(); drop.classList.add('over'); }); });
  ['dragleave', 'drop'].forEach(function (n) { drop.addEventListener(n, function (e) { e.preventDefault(); drop.classList.remove('over'); }); });
  drop.addEventListener('drop', function (e) { if (e.dataTransfer) add(e.dataTransfer.files); });
  if (allPaid) allPaid.addEventListener('change', function () { items.forEach(function (it) { if (it.state !== 'saved') { field(it.form, 'paid').value = allPaid.checked ? 'full' : ''; it.showPaid(); } }); });
  saveAll.addEventListener('click', function () {
    var todo = items.filter(function (it) { return it.state === 'read' || it.state === 'err'; });
    saveAll._busy = true; counts();
    todo.forEach(save);
    saving.then(function () { saveAll._busy = false; counts(); });
  });
  window.addEventListener('beforeunload', function (e) { if (items.some(function (it) { return it.state !== 'saved'; })) { e.preventDefault(); e.returnValue = ''; } });
})();
