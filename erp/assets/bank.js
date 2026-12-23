// Bank statements: finds the transactions in an Excel, CSV, PDF or photo, checks them against the
// running balance, and shows them before they are sent. The file stays in the browser.
(function () {
  'use strict';
  var R = window.CirculrRead || {}, MON = 'jan feb mar apr may jun jul aug sep oct nov dec'.split(' ');
  function r2(n) { return Math.round((n + (n < 0 ? -1e-9 : 1e-9)) * 100) / 100; }
  function same(a, b) { return Math.abs(a - b) < 0.011; }
  function txt(v) { return v === null || v === undefined ? '' : String(v).replace(/[\s\u00a0]+/g, ' ').trim(); }

  /** "1,234.50", "1234.5 Dr", "(500)" or a number → number with its sign, or null. */
  function amount(v) {
    if (typeof v === 'number') return isFinite(v) ? r2(v) : null;
    var t = txt(v).replace(/₹|inr|rs\.?/gi, '').trim(), m = t.match(/^([-−+(]?)\s*(\d[\d,]*(?:\.\d+)?|\.\d+)\s*([-−)]?)\s*\(?(cr|dr)?\.?\)?$/i);
    if (!m) return null;
    var n = parseFloat(m[2].replace(/,/g, ''));
    return r2(/[-−(]/.test(m[1]) || /[-−]/.test(m[3]) || /dr/i.test(m[4] || '') ? -n : n);
  }
  function iso(y, m, d) {
    y = +y; if (y < 100) y += 2000;
    var t = new Date(Date.UTC(y, m - 1, +d));
    return y > 1999 && y < 2101 && t.getUTCMonth() === m - 1 && t.getUTCDate() === +d ? t.toISOString().slice(0, 10) : '';
  }
  /** A date at the start of a cell: [iso, length]. us: month comes first. */
  function dateAt(v, us) {
    if (typeof v === 'number') return v > 36526 && v < 55000 ? [new Date(Math.round((Math.floor(v) - 25569) * 864e5)).toISOString().slice(0, 10), 0] : null;
    var t = txt(v), m, d = '';
    if ((m = t.match(/^(\d{4})[-/.](\d{1,2})[-/.](\d{1,2})(?!\d)/))) d = iso(m[1], +m[2], m[3]);
    else if ((m = t.match(/^(\d{1,2})[-/. ](\d{1,2})[-/. ](\d{4}|\d{2})(?!\d)/))) d = us ? iso(m[3], +m[1], m[2]) : iso(m[3], +m[2], m[1]);
    else if ((m = t.match(/^(\d{1,2})[-/. ]*([a-z]{3})[a-z]*[-/., ]*(\d{4}|\d{2})(?!\d)/i))) d = iso(m[3], MON.indexOf(m[2].toLowerCase()) + 1, m[1]);
    return d ? [d, m[0].length] : null;
  }

  function parseCsv(s) {
    s = s.replace(/^\ufeff/, '');
    var head = s.slice(0, 4000), sep = [',', '\t', ';', '|'].sort(function (a, b) { return head.split(b).length - head.split(a).length; })[0];
    var rows = [], row = [], c = '', q = false;
    for (var i = 0; i < s.length; i++) {
      var ch = s[i];
      if (q) { if (ch === '"') { if (s[i + 1] === '"') { c += '"'; i++; } else q = false; } else c += ch; }
      else if (ch === '"' && !c.trim()) { q = true; c = ''; }
      else if (ch === sep) { row.push(c); c = ''; }
      else if (ch === '\n') { row.push(c); rows.push(row); row = []; c = ''; }
      else if (ch !== '\r') c += ch;
    }
    row.push(c); rows.push(row);
    return rows;
  }

  var HEAD = [['date', /^(?:txn|transaction|trans?|tran|post(?:ed|ing)?|book(?:ing)?)?\.?\s*(?:date|dt)\b/i], ['vdate', /^value\s*(?:date|dt)/i], ['type', /(?:dr|debit)\s*\/\s*(?:cr|credit)|(?:cr|credit)\s*\/\s*(?:dr|debit)|^(?:txn |transaction )?type$/i],
    ['balance', /\bbal(?:ance)?\b/i], ['out', /withdraw|debit|^dr\b|paid out|money out/i], ['in', /deposit|credit|^cr\b|paid in|money in/i],
    ['ref', /\b(?:ref|chq|cheque|utr|instrument|instr)\w*|chq\.?\s*no|chqno/i], ['narr', /narration|description|particular|remark|detail/i], ['amount', /\bamount\b|\bamt\b/i]];
  function columns(cells) {
    var c = {};
    cells.forEach(function (v, i) {
      var t = txt(v);
      if (!t || t.length > 45) return;
      HEAD.some(function (h) { if (h[1].test(t)) { if (c[h[0]] === undefined) c[h[0]] = i; return true; } return false; });
    });
    if (c.date === undefined && c.vdate !== undefined) c.date = c.vdate;
    return c.date !== undefined && ((c.out !== undefined && c['in'] !== undefined) || c.amount !== undefined) ? c : null;
  }

  /** Rows of an Excel or CSV sheet → lines. */
  function fromGrid(grid) {
    var c = null, at = -1;
    for (var i = 0; i < grid.length && i < 200; i++) if ((c = columns(grid[i] || []))) { at = i; break; }
    if (!c) return { lines: [], error: 'Couldn’t find the heading row (Date, Description, Withdrawal, Deposit, Balance).' };
    // Day first, unless some date can only be month first
    var us = false, dmy = false;
    for (i = at + 1; i < grid.length; i++) { var dm = txt((grid[i] || [])[c.date]).match(/^(\d{1,2})[-/.](\d{1,2})[-/.]\d{2,4}/); if (dm) { if (+dm[1] > 12) dmy = true; if (+dm[2] > 12) us = true; } }
    us = us && !dmy;
    var out = [], last = null, open = null, over = false;
    for (i = at + 1; i < grid.length; i++) {
      var g = grid[i] || [], d = dateAt(g[c.date], us), all = g.map(txt).join(' ').trim();
      if (!all) continue;
      // After the summary nothing counts, unless the headings are printed again
      var again = columns(g);
      if (again) { c = again; over = false; last = null; continue; }
      if (over) continue;
      var bal = c.balance !== undefined ? amount(g[c.balance]) : null;
      if (bal !== null && c.balance !== undefined && /^\s*dr\.?\s*$/i.test(txt(g[c.balance + 1]))) bal = -Math.abs(bal);
      var narr = c.narr !== undefined ? txt(g[c.narr]) : '';
      if (/\b(opening balance|brought forward|b\/f)\b/i.test(all) && !out.length) { if (bal !== null) open = bal; else { var nums = g.map(amount).filter(function (x) { return x !== null; }); if (nums.length) open = nums[nums.length - 1]; } continue; }
      if (!d) {
        if (/summary|closing balance|generated|end of statement|^\W*total\b|computer generated|legend/i.test(all)) { over = true; last = null; }
        // A description that runs over onto its own row
        if (last && !over && narr && g.map(txt).filter(Boolean).length === 1 && !/^\*+$/.test(narr)) last.n = (last.n + ' ' + narr).trim();
        continue;
      }
      var a = null;
      if (c.amount !== undefined && !(c.out !== undefined && c['in'] !== undefined)) {
        a = amount(g[c.amount]);
        var ty = c.type !== undefined ? txt(g[c.type]) : txt(g[c.amount + 1]);
        if (a !== null) { if (/^(dr|debit|d|w|withdrawal)\b/i.test(ty)) a = -Math.abs(a); else if (/^(cr|credit|c|deposit)\b/i.test(ty)) a = Math.abs(a); }
      } else {
        var o = amount(g[c.out]), n = amount(g[c['in']]);
        a = r2(Math.abs(n || 0) - Math.abs(o || 0));
      }
      if (!a) continue;
      last = { d: d[0], n: narr, r: c.ref !== undefined ? txt(g[c.ref]).replace(/^0+(?=\d)|^[-']+$/g, '') : '', a: a, b: bal };
      out.push(last);
    }
    return settle(out, open, true);
  }

  /** Rows of a PDF or photo, each cell with its place → lines. The balance decides money in or out. */
  function fromRows(rows) {
    var out = [], head = null, last = null, open = null, cOut = null, cIn = null, TAIL = /^((?:.*?\s)??)((?:[-−(]?(?:\d[\d,]*)?\.\d{2}\)?(?:\s*\(?(?:cr|dr)\b\.?\)?)?\s*){1,3})$/i;
    rows.forEach(function (row) {
      var h = columns(row.cells.map(function (c) { return c.t; }));
      if (!h && !head && /date/i.test(row.t) && /balance/i.test(row.t) && /(withdraw|debit|deposit|credit|amount)/i.test(row.t)) h = {};
      if (h) {
        head = row; last = null;
        if (h.out !== undefined) cOut = row.cells[h.out]; if (h['in'] !== undefined) cIn = row.cells[h['in']];
        return;
      }
      var t = row.t.replace(/\s+/g, ' ').trim(), d = dateAt(t.replace(/^\d{1,4}\s+(?=\d{1,2}[-/. ]\s?(?:\d{1,2}|[a-z]{3}))/i, ''), false);
      var lead = d && !dateAt(t, false) ? t.match(/^\d{1,4}\s+/)[0].length : 0; // a serial number before the date
      if (/\b(opening balance|brought forward|b\/f)\b/i.test(t) && !out.length) { var mo = t.match(/[\d,]*\.\d{2}(?:\s*(?:cr|dr))?(?=\s|$)/gi); if (mo) open = amount(mo[mo.length - 1]); if (!d) { last = null; return; } }
      var m = d ? t.match(TAIL) : null;
      if (!d || !m) {
        if (/summary|closing balance|generated|page no|end of statement|^\W*total\b|statement of account/i.test(t)) { last = null; return; }
        // The rest of a description printed on the next line
        if (last && row.page === last.page && row.y - last.y < Math.max(row.h, last.h) * 3.2 && row.cells.length <= 2 && row.cells[0].x > last.x + 0.03 && row.cells[0].x < last.x2 && !/^[\d,.]+$/.test(t)) { last.n += ' ' + row.cells[0].t; last.y = row.y; }
        return;
      }
      var toks = m[2].match(/[-−(]?(?:\d[\d,]*)?\.\d{2}\)?(?:\s*\(?(?:cr|dr)\b\.?\)?)?/gi).map(amount), body = t.slice(lead + d[1], m[1].length).trim();
      if (/\b(opening balance|brought forward|b\/f)\b/i.test(t)) return;
      var bal = null, a = null, sign = 0, moneyCells = row.cells.filter(function (c) { return amount(c.t) !== null && /\.\d{2}/.test(c.t); });
      if (toks.length >= 2) bal = toks[toks.length - 1];
      if (toks.length === 3) { var o = Math.abs(toks[0] || 0), n = Math.abs(toks[1] || 0); a = o && n ? null : o || n; sign = o ? -1 : 1; }
      else a = toks[0] === null ? null : Math.abs(toks[0]);
      if (!a) return;
      var raw = m[2].match(/(cr|dr)/gi);
      if (toks.length < 3 && raw && raw.length === toks.length && toks.length === 1) sign = /dr/i.test(raw[0]) ? -1 : 1;
      var ac = moneyCells[moneyCells.length - toks.length];
      // The value date and the reference are printed among the description
      var ref = '';
      body = body.replace(/\s\d{1,2}[-/]\d{1,2}[-/]\d{2,4}(?=\s|$)/g, ' ').replace(/\s+(\w*\d{6,}\w*)$/, function (_, x) { ref = x.replace(/^0+(?=\d)/, ''); return ''; }).trim();
      var nc = row.cells.filter(function (c) { return !dateAt(c.t, false) && /[a-z]/i.test(c.t); })[0];
      last = { d: d[0], n: body, r: ref, a: a, b: bal, sign: sign, mid: ac ? ac.x2 : null, page: row.page, y: row.y, h: row.h, x: row.cells[0].x, x2: nc ? nc.x2 : 0.6 };
      out.push(last);
    });
    if (!out.length) return { lines: [], error: 'Couldn’t find any transactions in this file. Try the Excel or CSV version from your net banking.' };
    // Oldest first or newest first? Whichever the balances agree with
    var fwd = 0, rev = 0, i;
    for (i = 1; i < out.length; i++) if (out[i].b !== null && out[i - 1].b !== null) {
      if (same(Math.abs(out[i].b - out[i - 1].b), out[i].a)) fwd++;
      if (same(Math.abs(out[i].b - out[i - 1].b), out[i - 1].a)) rev++;
    }
    if (rev > fwd) out.reverse();
    var prev = open, xo = [], xi = [];
    out.forEach(function (l) {
      if (!l.sign && l.b !== null && prev !== null) { if (same(prev + l.a, l.b)) l.sign = 1; else if (same(prev - l.a, l.b)) l.sign = -1; }
      if (l.sign && l.mid !== null) (l.sign > 0 ? xi : xo).push(l.mid);
      if (l.b !== null) prev = l.b;
    });
    var avg = function (xs, c) { return xs.length ? xs.reduce(function (s, x) { return s + x; }, 0) / xs.length : c ? c.x2 : null; }, ox = avg(xo, cOut), ix = avg(xi, cIn), unsure = 0;
    out.forEach(function (l) {
      if (!l.sign && l.mid !== null && ox !== null && ix !== null) l.sign = Math.abs(l.mid - ix) < Math.abs(l.mid - ox) ? 1 : -1;
      if (!l.sign) { unsure++; l.sign = /\b(cr|credit|deposit|received|interest)\b/i.test(l.n) ? 1 : -1; }
      l.a = r2(l.sign * l.a);
    });
    var res = settle(out, open, false);
    res.unsure = unsure;
    return res;
  }

  /** Puts lines oldest first and checks every one against the running balance. */
  function settle(ls, open, order) {
    var fwd = 0, rev = 0, i;
    for (i = 1; i < ls.length; i++) if (ls[i].b !== null && ls[i - 1].b !== null) {
      if (same(ls[i - 1].b + ls[i].a, ls[i].b)) fwd++;
      if (same(ls[i].b + ls[i - 1].a, ls[i - 1].b)) rev++;
    }
    if (order && (rev > fwd || (rev === fwd && ls.length > 1 && ls[0].d > ls[ls.length - 1].d))) ls.reverse();
    var bad = [], prev = open;
    ls.forEach(function (l, k) { if (l.b !== null) { if (prev !== null && !same(prev + l.a, l.b)) bad.push(k); prev = l.b; } });
    return { lines: ls.map(function (l) { return { d: l.d, n: l.n.slice(0, 500), r: l.r.slice(0, 80), a: l.a, b: l.b }; }), bad: bad, checked: ls.some(function (l) { return l.b !== null; }), error: ls.length ? '' : 'The heading row is there, but no transactions under it.' };
  }
  window.CirculrBank = { fromGrid: fromGrid, fromRows: fromRows, parseCsv: parseCsv };

  function sheets() {
    return window.XLSX ? Promise.resolve(window.XLSX) : new Promise(function (ok, no) {
      var s = document.createElement('script'); s.src = '/erp/assets/xls/xlsx.min.js'; s.onload = function () { ok(window.XLSX); }; s.onerror = no; document.head.appendChild(s);
    });
  }
  function readSheet(file) {
    return file.arrayBuffer().then(function (buf) {
      var b = new Uint8Array(buf), zip = b[0] === 0x50 && b[1] === 0x4b, ole = b[0] === 0xd0 && b[1] === 0xcf, s = '';
      if (!zip && !ole) {
        var enc = b[0] === 0xff && b[1] === 0xfe ? 'utf-16le' : 'utf-8';
        s = new TextDecoder(enc).decode(b);
        if (!/^\s*</.test(s)) return fromGrid(parseCsv(s));
      }
      return sheets().then(function (X) {
        var wb = s ? X.read(s, { type: 'string', raw: true }) : X.read(b, { type: 'array', raw: true, cellDates: false }), best = null;
        wb.SheetNames.forEach(function (n) {
          var r = fromGrid(X.utils.sheet_to_json(wb.Sheets[n], { header: 1, raw: true, defval: '' }));
          if (!best || r.lines.length > best.lines.length) best = r;
        });
        return best || { lines: [], error: 'The file is empty.' };
      });
    });
  }

  // ---------- upload ----------
  var box = document.querySelector('[data-bank]');
  if (box) (function () {
    var input = box.querySelector('[data-file]'), drop = box.querySelector('[data-drop]'), msg = box.querySelector('[data-msg]'), pre = box.querySelector('[data-preview]'), form = box.querySelector('[data-send]'), got = null, inr = R.inr;
    function say(t, c) { msg.textContent = t; msg.className = 'hint ' + (c || ''); }
    function el(tag, text, cls) { var e = document.createElement(tag); if (text) e.textContent = text; if (cls) e.className = cls; return e; }
    function day(d) { var p = d.split('-'); return +p[2] + ' ' + MON[p[1] - 1].charAt(0).toUpperCase() + MON[p[1] - 1].slice(1) + ' ' + p[0]; }
    function show(file, r) {
      got = r.lines; pre.textContent = '';
      var tin = 0, tout = 0;
      got.forEach(function (l) { if (l.a > 0) tin += l.a; else tout -= l.a; });
      var end = got[got.length - 1];
      pre.appendChild(el('p', got.length + ' transactions, ' + day(got[0].d) + ' to ' + day(end.d) + '. In ' + inr(tin) + ', out ' + inr(tout) + (end.b !== null ? '. Closing balance ' + inr(end.b) : '') + '.', 'imp-total'));
      if (!r.checked) pre.appendChild(el('p', 'This statement has no balance column, so the lines couldn’t be checked against it.', 'hint'));
      else if (!r.bad.length && !r.unsure) pre.appendChild(el('p', 'Every line agrees with the running balance.', 'hint good'));
      else pre.appendChild(el('p', (r.bad.length + (r.unsure || 0)) + ' line' + (r.bad.length + (r.unsure || 0) === 1 ? ' doesn’t' : 's don’t') + ' agree with the running balance, marked below. Something may be missing or misread: the Excel or CSV version is safer.', 'hint bad'));
      var w = el('div', '', 'tw bank-pre'), t = el('table', '', 't'), h = t.createTHead().insertRow(), b = t.createTBody();
      ['Date', 'Description', 'In', 'Out', 'Balance'].forEach(function (x, i) { var th = el('th', x, i > 1 ? 'r' : ''); th.scope = 'col'; h.appendChild(th); });
      var pick = got.length > 40 ? r.bad.slice(0, 20).concat(got.map(function (_, i) { return i; }).slice(0, 10)).filter(function (x, i, a) { return a.indexOf(x) === i; }).sort(function (x, y) { return x - y; }) : got.map(function (_, i) { return i; });
      pick.forEach(function (i) {
        var l = got[i], tr = b.insertRow();
        if (r.bad.indexOf(i) >= 0) tr.className = 'badrow';
        [day(l.d), l.n, l.a > 0 ? inr(l.a) : '', l.a < 0 ? inr(-l.a) : '', l.b === null ? '' : inr(l.b)].forEach(function (x, k) { var td = tr.insertCell(); td.textContent = x; td.className = k > 1 ? 'r' : k ? 'narr' : 'nowrap'; });
      });
      w.appendChild(t); pre.appendChild(w);
      if (pick.length < got.length) pre.appendChild(el('p', 'Showing ' + pick.length + ' of ' + got.length + '.', 'hint'));
      pre.hidden = form.hidden = false;
      say(file.name + ' is read. Check the totals against the statement, then add the lines.', 'good');
    }
    function take(file) {
      if (!file) return;
      pre.hidden = form.hidden = true; got = null;
      var name = file.name.toLowerCase(), pic = /\.(pdf|jpe?g|png)$/.test(name) || /^(application\/pdf|image\/(jpeg|png))$/.test(file.type), sheet = /\.(csv|txt|xlsx?|tsv)$/.test(name);
      if (!pic && !sheet) { say('Choose an Excel, CSV, PDF, JPG or PNG file.', 'bad'); return; }
      say('Reading ' + file.name + '…');
      (pic ? R.readPages(file, function (p) { say('Reading ' + file.name + '… ' + p + '%'); }).then(function (d) { return fromRows(d.rows); }) : readSheet(file)).then(function (r) {
        if (!r.lines.length) { say(r.error, 'bad'); return; }
        show(file, r);
      }).catch(function (e) {
        say(/password|encrypt/i.test((e && (e.name + ' ' + e.message)) || '') ? 'This file has a password. Open it, save a copy without the password, and upload that.' : 'Couldn’t read ' + file.name + '. Try the Excel or CSV version from your net banking.', 'bad');
      });
    }
    input.addEventListener('change', function () { take(input.files[0]); input.value = ''; });
    ['dragover', 'dragleave', 'drop'].forEach(function (n) { drop.addEventListener(n, function (e) { e.preventDefault(); drop.classList.toggle('over', n === 'dragover'); if (n === 'drop') take(e.dataTransfer.files[0]); }); });
    form.addEventListener('submit', function (e) {
      e.preventDefault();
      if (!got) return;
      var fd = new FormData(form), b = form.querySelector('button');
      fd.append('act', 'upload'); fd.append('account', box.querySelector('[data-account]').value); fd.append('lines', JSON.stringify(got));
      b.disabled = true;
      fetch(location.pathname + '?p=bank', { method: 'POST', body: fd, credentials: 'same-origin' }).then(function (r) { return r.json(); }).then(function (j) {
        if (j.ok) location.href = j.url; else { say(j.error, 'bad'); b.disabled = false; }
      }).catch(function () { say('It couldn’t be sent. Check your connection and that you are still signed in, then try again.', 'bad'); b.disabled = false; });
    });
  })();

  // ---------- checking the lines ----------
  var lines = document.querySelector('form[data-lines]');
  if (lines) (function () {
    var refs = JSON.parse(lines.getAttribute('data-refs')), cats = JSON.parse(lines.getAttribute('data-cats'));
    var FIELDS = { inv: ['ref'], have: ['ref'], tickets: ['ref'], comm: ['ref'], voucher: ['ref', 'who', 'qty', 'rate'], expense: ['cat', 'who', 'note'], income: ['cat', 'who', 'note'], own: ['cat', 'note'], tax: ['cat', 'note'], cash: [], skip: ['note'] };
    var NEW = ['new', '+ Add a new event…'];
    function part(l, n) { return l.querySelector('[data-c="' + n + '"]'); }
    function fill(sel, list, val, empty, k) {
      sel.textContent = '';
      sel.appendChild(new Option(list.length ? 'Choose…' : empty, ''));
      list.forEach(function (o) { sel.appendChild(typeof o === 'string' ? new Option(o, o) : new Option(o[1], o[0])); });
      if (k === 'voucher') sel.appendChild(new Option(NEW[1], NEW[0]));
      sel.value = val; if (sel.selectedIndex < 0) sel.value = '';
    }
    function set(l, ref, cat) {
      var k = l.querySelector('[data-k]').value, want = FIELDS[k] || [], dir = l.getAttribute('data-line');
      ['ref', 'cat', 'who', 'qty', 'rate', 'note'].forEach(function (n) { part(l, n).hidden = want.indexOf(n) < 0; });
      if (want.indexOf('ref') >= 0) {
        fill(part(l, 'ref').querySelector('select'), k === 'have' ? JSON.parse(l.getAttribute('data-have')) : refs[dir][k] || [], ref, k === 'have' ? 'Nothing recorded with this amount' : k === 'voucher' || k === 'tickets' ? (k === 'voucher' ? 'No events yet' : 'No event has UPI or bank vouchers yet') : 'None open', k);
        l.querySelector('[data-reflabel]').textContent = { inv: dir === 'in' ? 'Which invoice?' : 'Which bill?', have: 'Which entry?', comm: 'Which bill?' }[k] || 'Which event?';
      } else part(l, 'ref').querySelector('select').textContent = '';
      if (want.indexOf('cat') >= 0) fill(part(l, 'cat').querySelector('select'), cats[k], cat, '');
      else part(l, 'cat').querySelector('select').textContent = '';
      l.querySelector('[data-wholabel]').textContent = k === 'voucher' ? 'Issued to' : dir === 'in' ? 'Received from' : 'Paid to';
    }
    /** The boxes for a new event show while "Add a new event" is chosen. */
    function evBox(l) {
      var box = part(l, 'ev');
      if (box) box.hidden = l.querySelector('[data-k]').value !== 'voucher' || part(l, 'ref').querySelector('select').value !== 'new';
      return !!box && !box.hidden;
    }
    function evSay(l, t, c) { var m = l.querySelector('[data-evmsg]'); m.textContent = t; m.className = 'hint b-evmsg ' + (c || ''); m.hidden = !t; }
    /** Saves the event typed on a line, adds it to every line's list and picks it on this one. */
    function saveEvent(l) {
      var get = function (n) { return l.querySelector('[data-ev="' + n + '"]'); }, b = l.querySelector('[data-ev-save]');
      if (!get('name').value.trim()) { evSay(l, 'Type the event’s name.', 'bad'); get('name').focus(); return Promise.resolve(false); }
      if (b.disabled) return Promise.resolve(false);
      var fd = new FormData(document.querySelector('[data-send]'));
      fd.append('act', 'event');
      ['name', 'date', 'venue'].forEach(function (n) { fd.append('ev_' + n, get(n).value); });
      b.disabled = true;
      return fetch(location.pathname + '?p=bank', { method: 'POST', body: fd, credentials: 'same-origin' }).then(function (r) { return r.json(); }).then(function (j) {
        b.disabled = false;
        if (!j.ok) { evSay(l, j.error, 'bad'); return false; }
        var list = refs['in'].voucher;
        if (!list.some(function (o) { return o[0] === j.ref; })) {
          list.unshift([j.ref, j.label]);
          all.forEach(function (x) { if (x.querySelector('[data-k]').value === 'voucher') { var s = part(x, 'ref').querySelector('select'); s.options[0].text = 'Choose…'; s.add(new Option(j.label, j.ref), 1); } });
        }
        part(l, 'ref').querySelector('select').value = j.ref;
        get('name').value = get('venue').value = '';
        evBox(l);
        evSay(l, j.old ? 'That event was already saved, so it is used here.' : 'Event saved. You can pick it on other lines too, and add more details under Event vouchers.', 'good');
        return true;
      }).catch(function () { b.disabled = false; evSay(l, 'The event couldn’t be saved. Check your connection and that you are still signed in, then try again.', 'bad'); return false; });
    }
    var all = Array.prototype.slice.call(lines.querySelectorAll('.bline'));
    function tick(l) { return l.querySelector('[name="ids[]"]'); }
    /** Moves a line to Ignored straight away, leaving a slim row with an undo. Other choices on the page stay. */
    function moveLine(l, act) {
      var fd = new FormData(document.querySelector('[data-send]'));
      fd.append('act', act); fd.append('id', tick(l).value);
      return fetch(location.pathname + '?p=bank', { method: 'POST', body: fd, credentials: 'same-origin' }).then(function (r) { return r.json(); }).then(function (j) {
        if (!j.ok) { window.alert(j.error); return false; }
        ['todo', 'skip'].forEach(function (n) { var e = document.querySelector('[data-n="' + n + '"]'); if (e) e.textContent = +e.textContent + ((n === 'skip') === (act === 'ignore') ? 1 : -1); });
        return true;
      }).catch(function () { window.alert('It couldn’t be moved. Check your connection and that you are still signed in, then try again.'); return false; });
    }
    function ignore(l) {
      var k = l.querySelector('[data-k]');
      k.disabled = true;
      moveLine(l, 'ignore').then(function (ok) {
        k.disabled = false; k.value = ''; set(l, '', ''); tick(l).checked = false;
        if (!ok) return;
        var bar = document.createElement('div'), t = document.createElement('span'), b = document.createElement('button');
        bar.className = 'bline b-gone'; bar.setAttribute('role', 'status');
        t.textContent = 'Moved to Ignored: ' + l.querySelector('.b-what b').textContent + ', ' + l.querySelector('.b-amt').textContent;
        b.type = 'button'; b.className = 'linkbtn small'; b.textContent = 'Undo';
        bar.appendChild(t); bar.appendChild(b);
        l.hidden = true; tick(l).disabled = true; l.parentNode.insertBefore(bar, l); b.focus({ preventScroll: true });
        b.addEventListener('click', function () {
          b.disabled = true;
          moveLine(l, 'unignore').then(function (back) { if (!back) { b.disabled = false; return; } bar.parentNode.removeChild(bar); l.hidden = false; tick(l).disabled = false; tick(l).checked = false; k.focus(); });
        });
      });
    }
    all.forEach(function (l) {
      set(l, l.getAttribute('data-ref'), l.getAttribute('data-cat'));
      l.querySelector('[data-k]').addEventListener('change', function () { set(l, '', ''); if (part(l, 'ev')) { evBox(l); evSay(l, ''); } if (this.value === 'skip') { ignore(l); return; } tick(l).checked = !!this.value; });
      if (part(l, 'ev')) {
        part(l, 'ref').querySelector('select').addEventListener('change', function () { evSay(l, ''); if (evBox(l)) l.querySelector('[data-ev=name]').focus(); });
        l.querySelector('[data-ev-save]').addEventListener('click', function () { saveEvent(l).then(function (ok) { if (ok) part(l, 'ref').querySelector('select').focus(); }); });
      }
      l.querySelector('.b-form').addEventListener('change', function (e) { if (!/\[(kind|split)\]$/.test(e.target.name)) tick(l).checked = true; });
    });
    lines.querySelector('[data-copy]').addEventListener('click', function () {
      var on = all.filter(function (l) { return tick(l).checked && !tick(l).disabled; }), a = on[0];
      if (on.length < 2) { window.alert('Tick two or more lines. The first one’s choice is copied to the others.'); return; }
      var k = a.querySelector('[data-k]').value, v = function (n) { return part(a, n).querySelector('select,input').value; };
      if (!k) { window.alert('Choose what the first ticked line is, then copy it.'); return; }
      if (v('ref') === 'new') { window.alert('Save the new event first, then copy it.'); return; }
      var skipped = 0;
      on.slice(1).forEach(function (l) {
        if (l.getAttribute('data-line') !== a.getAttribute('data-line')) { skipped++; tick(l).checked = false; return; }
        l.querySelector('[data-k]').value = k; set(l, v('ref'), v('cat')); if (part(l, 'ev')) { evBox(l); evSay(l, ''); }
        part(l, 'rate').querySelector('select').value = v('rate');
        if (k !== 'voucher') part(l, 'note').querySelector('input').value = v('note');
      });
      if (skipped) window.alert(skipped + ' line' + (skipped === 1 ? ' goes' : 's go') + ' the other way (in or out), so ' + (skipped === 1 ? 'it was' : 'they were') + ' unticked.');
    });
    // Saving lines while a new event is still typed in: the event is saved first
    lines.addEventListener('submit', function (e) {
      var by = e.submitter;
      if (!by || by.value !== 'book') return;
      var wait = all.filter(function (l) { return tick(l).checked && evBox(l); });
      if (!wait.length) return;
      e.preventDefault();
      wait.reduce(function (p, l) { return p.then(function (ok) { return ok && saveEvent(l); }); }, Promise.resolve(true)).then(function (ok) {
        if (ok) lines.requestSubmit(by); else wait[0].scrollIntoView({ block: 'center' });
      });
    });
    // Enter in a box must not press the first button, which could be Remove
    lines.addEventListener('keydown', function (e) { if (e.key !== 'Enter' || e.target.tagName !== 'INPUT') return; e.preventDefault(); if (e.target.hasAttribute('data-ev')) saveEvent(e.target.closest('.bline')); });
  })();
})();
