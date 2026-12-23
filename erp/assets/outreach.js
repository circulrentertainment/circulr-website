// Outreach: reads brands and contacts from an Excel, CSV, PDF or photo and shows them before they are added.
// The file stays in the browser; the server checks every row again.
(function () {
  'use strict';
  var R = window.CirculrRead || {}, box = document.querySelector('[data-orsheet]');
  if (!box) return;
  var all = document.querySelector('[data-orall]');
  if (all) {
    var ticks = Array.prototype.filter.call(all.form.elements, function (x) { return x.name === 'ids[]'; });
    all.addEventListener('change', function () { ticks.forEach(function (x) { x.checked = all.checked; }); });
    ticks.forEach(function (x) { x.addEventListener('change', function () { all.checked = ticks.every(function (y) { return y.checked; }); }); });
  }
  var input = box.querySelector('[data-file]'), drop = box.querySelector('[data-drop]'), msg = box.querySelector('[data-msg]'), text = box.querySelector('[name=sheet]'), pre = box.querySelector('[data-preview]'), paste = box.querySelector('details'), btn = box.querySelector('button[type=submit]');
  function say(t, c) { msg.textContent = t; msg.className = 'hint ' + (c || ''); }
  function txt(v) { return v === null || v === undefined ? '' : String(v).replace(/[\s\u00a0]+/g, ' ').trim(); }
  function isBrand(t) { return /^brand( name)?$/i.test(t); }
  function isCat(t) { return /^category$/i.test(t); }
  function isMail(t) { return /^((business|work) )?email( address)?$/i.test(t); }
  function isHead(r) { return r.some(isBrand) && (r.some(isCat) || r.some(isMail)); }

  /** The table from its heading row down, or null. */
  function fromHead(rows) {
    for (var i = 0; i < Math.min(rows.length, 30); i++) {
      var r = rows[i].map(txt);
      if (isHead(r)) return rows.slice(i).map(function (x) { return x.map(txt); }).filter(function (x) { return x.join(''); });
    }
    return null;
  }
  function library() {
    return window.XLSX ? Promise.resolve(window.XLSX) : new Promise(function (ok, no) {
      var s = document.createElement('script'); s.src = '/erp/assets/xls/xlsx.min.js'; s.onload = function () { ok(window.XLSX); }; s.onerror = no; document.head.appendChild(s);
    });
  }
  function readSheet(file) {
    return Promise.all([library(), file.arrayBuffer()]).then(function (a) {
      var X = a[0], b = new Uint8Array(a[1]), bin = (b[0] === 0x50 && b[1] === 0x4b) || (b[0] === 0xd0 && b[1] === 0xcf), best = null;
      var wb = bin ? X.read(b, { type: 'array', raw: true }) : X.read(new TextDecoder(b[0] === 0xff && b[1] === 0xfe ? 'utf-16le' : 'utf-8').decode(b), { type: 'string', raw: true });
      wb.SheetNames.forEach(function (n) { // the longest tab that has both headings
        var t = fromHead(X.utils.sheet_to_json(wb.Sheets[n], { header: 1, raw: false, defval: '' }));
        if (t && (!best || t.length > best.length)) best = t;
      });
      return best;
    });
  }
  /** Lines of a PDF or photo: each piece goes under the heading it starts closest to. */
  function fromPage(rows) {
    var head = null, out = [];
    rows.forEach(function (r) {
      var t = r.cells.map(function (c) { return txt(c.t); });
      if (isHead(t)) { if (!head) { head = r.cells; out.push(t); } return; } // repeated on each page
      if (!head) return;
      var line = head.map(function () { return ''; });
      r.cells.forEach(function (c) {
        var k = 0;
        head.forEach(function (h, i) { if (Math.abs(h.x - c.x) < Math.abs(head[k].x - c.x)) k = i; });
        line[k] = txt(line[k] + ' ' + c.t).replace(/(\w)& /g, '$1 & ');
      });
      out.push(line);
    });
    return out.length > 1 ? out : null;
  }
  function el(tag, t, cls) { var e = document.createElement(tag); if (t) e.textContent = t; if (cls) e.className = cls; return e; }
  function show(file, t, photo) {
    var H = t[0], B = H.findIndex(isBrand), C = H.findIndex(isCat), E = H.findIndex(isMail), mails = 0, names = {}, cats = {}, n = 0, gaps = 0;
    var rows = t.slice(1).filter(function (r) { return r[B]; });
    rows.forEach(function (r) { var k = r[B].toLowerCase(); if (!names[k]) { names[k] = 1; n++; } if (E >= 0 && /@/.test(r[E])) mails++; if (C < 0) return; if (r[C]) cats[r[C]] = (cats[r[C]] || 0) + 1; else gaps++; });
    if (!rows.length) { say('The headings are there, but no brands under them.', 'bad'); return; }
    text.value = t.map(function (r) { return r.map(function (c) { return /["\t\n]/.test(c) ? '"' + c.replace(/"/g, '""') + '"' : c; }).join('\t'); }).join('\n');
    pre.textContent = '';
    pre.appendChild(el('p', n + (n === 1 ? ' brand' : ' brands') + (C < 0 ? '.' : ' in ' + Object.keys(cats).length + ' categories: ' + Object.keys(cats).join(', ') + '.')));
    if (mails) pre.appendChild(el('p', mails + (mails === 1 ? ' row has' : ' rows have') + ' an email address. The people are saved with their brand, and no emails are written.'));
    if (gaps) pre.appendChild(el('p', gaps + ' without a category.', 'hint bad'));
    if (photo) {
      pre.appendChild(el('p', 'Read from a PDF or photo, so check every row below. The Excel version is safer.', 'hint'));
      var w = el('div', '', 'tw bank-pre'), tb = el('table', '', 't'), body = tb.createTBody();
      rows.forEach(function (r) { var tr = body.insertRow(); r.forEach(function (c) { tr.insertCell().textContent = c; }); });
      w.appendChild(tb); pre.appendChild(w);
    }
    pre.hidden = false; btn.parentNode.hidden = false;
    say(file.name + ' is read. Click “Add these” to finish.', 'good');
    btn.focus();
  }
  function take(file) {
    if (!file) return;
    text.value = ''; pre.hidden = true; btn.parentNode.hidden = !paste.open;
    var name = file.name.toLowerCase(), pic = /\.(pdf|jpe?g|png)$/.test(name) || /^(application\/pdf|image\/(jpeg|png))$/.test(file.type);
    if (!pic && !/\.(csv|txt|tsv|xlsx?)$/.test(name)) { say('Choose an Excel, CSV, PDF, JPG or PNG file.', 'bad'); return; }
    say('Reading ' + file.name + '…');
    (pic ? R.readPages(file, function (p) { say('Reading ' + file.name + '… ' + p + '%'); }).then(function (d) { return fromPage(d.rows); }) : readSheet(file)).then(function (t) {
      if (t) show(file, t, pic); else say('No headings called Brand and Category (or Email) were found in ' + file.name + '. They need to be in one row above the list.', 'bad');
    }).catch(function () { say('Couldn’t read ' + file.name + '. Try the Excel or CSV version, without a password.', 'bad'); });
  }
  btn.parentNode.hidden = !paste.open;
  paste.addEventListener('toggle', function () { btn.parentNode.hidden = !paste.open && pre.hidden; });
  input.addEventListener('change', function () { take(input.files[0]); input.value = ''; });
  ['dragover', 'dragleave', 'drop'].forEach(function (n) { drop.addEventListener(n, function (e) { e.preventDefault(); drop.classList.toggle('over', n === 'dragover'); if (n === 'drop') take(e.dataTransfer.files[0]); }); });
})();
