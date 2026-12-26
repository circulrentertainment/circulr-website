/* Circulr ERP: small helpers. The server re-checks and recalculates everything. */
(function () {
  'use strict';
  // The website's visitor counts leave out browsers used for the ERP (see site.js)
  if (document.querySelector('.shell')) { try { localStorage.setItem('c_team', '1'); } catch (e) {} }
  function $$(s, r) { return Array.prototype.slice.call((r || document).querySelectorAll(s)); }
  function num(v) { v = String(v || '').replace(/[,₹\s]/g, ''); var n = parseFloat(v); return isFinite(n) ? n : 0; }
  function inr(n) {
    var neg = n < 0; n = Math.abs(Math.round(n * 100) / 100);
    var p = n.toFixed(2).split('.'), i = p[0], last = i.slice(-3), rest = i.slice(0, -3);
    if (rest) last = rest.replace(/\B(?=(\d{2})+(?!\d))/g, ',') + ',' + last;
    return (neg ? '−' : '') + '₹' + last + '.' + p[1];
  }

  // An agreement with the invoice: its wording follows the form until you change it yourself.
  $$('[data-agree]').forEach(function (box) {
    var on = box.querySelector('[data-agree-on]');
    if (!on) return;
    var form = box.closest('form'), inner = box.querySelector('[data-agree-box]'), f = function (n) { return box.querySelector('[name="' + n + '"]'); };
    var body = f('agree_body'), title = f('agree_title'), own = f('agree_own'), type = f('agree_type'), autoType = f('agree_auto_type'), note = box.querySelector('[data-agree-note]'), again = box.querySelector('[data-agree-fill]'), timer, run = 0, byUs = false;
    function say(gaps) {
      again.hidden = own.value !== '1';
      note.textContent = own.value === '1' ? 'You changed the wording, so it no longer follows the invoice. Check the names and the fee.' : 'This follows the invoice as you type.' + (gaps && gaps.length ? ' Still to fill in: ' + gaps.join('  ') : '');
    }
    function fill() {
      if (!on.checked || own.value === '1') return;
      var d = new FormData(form), mine = ++run;
      $$('input[type=file]', form).forEach(function (x) { if (x.name) d.delete(x.name); });
      d.delete('act');
      fetch('/erp/?p=agreement_text', { method: 'POST', body: d, credentials: 'same-origin' }).then(function (r) { if (!r.ok) throw 0; return r.json(); }).then(function (j) {
        if (mine !== run || own.value === '1') return;
        body.value = j.body; title.value = j.title;
        if (type.value !== j.type) { byUs = true; type.value = j.type; type.dispatchEvent(new Event('change', { bubbles: true })); byUs = false; }
        say(j.gaps);
      }).catch(function () { note.textContent = 'It will be filled in from the invoice when you save.'; });
    }
    function soon() { clearTimeout(timer); timer = setTimeout(fill, 500); }
    on.addEventListener('change', function () { inner.hidden = !on.checked; fill(); });
    [body, title].forEach(function (x) { x.addEventListener('input', function (e) { e.stopPropagation(); own.value = '1'; say(); }); });
    type.addEventListener('change', function () { if (byUs) return; autoType.value = '0'; soon(); });
    again.addEventListener('click', function () { if (!window.confirm('Replace your wording with a fresh copy filled in from this invoice?')) return; own.value = '0'; fill(); });
    form.addEventListener('input', function (e) { if (!box.contains(e.target)) soon(); });
    form.addEventListener('change', function (e) { if (!box.contains(e.target)) soon(); });
    if (on.checked) { say(); fill(); }
  });

  // Menu sections stay the way you left them. On a phone only the one you are in starts open.
  $$('details[data-nav]').forEach(function (d) {
    var key = 'c_nav_' + d.getAttribute('data-nav'), was = null, wide = window.matchMedia('(min-width:821px)').matches;
    try { was = localStorage.getItem(key); } catch (e) {}
    if (wide && was !== null && !d.hasAttribute('data-here')) d.open = was === '1';
    d.querySelector('summary').addEventListener('click', function () { if (wide) try { localStorage.setItem(key, d.open ? '0' : '1'); } catch (e) {} });
  });

  // QR code on the set-up page
  $$('.qr[data-qr]').forEach(function (el) {
    if (!window.qrcode) return;
    var q = window.qrcode(0, 'M'); q.addData(el.getAttribute('data-qr')); q.make();
    el.innerHTML = q.createSvgTag({ cellSize: 5, margin: 2, scalable: true });
  });

  $$('[data-print]').forEach(function (b) { b.addEventListener('click', function () { window.print(); }); });
  if (/iP(hone|ad|od)/.test(navigator.userAgent) || (/Mac/.test(navigator.platform) && navigator.maxTouchPoints > 1)) {
    $$('.bar-top span').forEach(function (s) { s.textContent = s.textContent.replace('In the print window choose “Save as PDF”, paper A4, margins Default.', 'In the print preview, tap the share icon to save the PDF or send it.'); });
  }

  // Invoices, vouchers and contracts are A4 wide: on a phone they are shown smaller, to fit. The printed size doesn't change.
  if (document.body.classList.contains('inv-print')) {
    var fit = function () { document.documentElement.style.setProperty('--fit', Math.min(1, (document.documentElement.clientWidth - 16) / 794)); };
    fit(); window.addEventListener('resize', fit);
    if (window.matchMedia('(max-width:820px)').matches) $$('.bar-top span').forEach(function (s) { s.textContent = s.textContent.replace('click any orange label to change that part, or edit everything at once.', 'tap “Edit this draft” to change it.'); });
  }

  // On a phone the date boxes stay folded away until asked for
  $$('.period').forEach(function (p) {
    var row = $$('.filters', p), used = p.querySelector('select.on') || !p.querySelector('.pill.on'), b = document.createElement('button'), more = row[1];
    b.type = 'button'; b.className = 'pill p-more'; b.textContent = 'Other dates';
    function set(on) { more.classList.toggle('p-shut', !on); b.setAttribute('aria-expanded', on); }
    b.addEventListener('click', function () { set(more.classList.contains('p-shut')); });
    row[0].appendChild(b); set(!!used);
    var on = p.querySelector('.pill.on'); if (on && row[0].scrollWidth > row[0].clientWidth) row[0].scrollLeft = on.offsetLeft - row[0].offsetLeft - 60;
  });

  $$('.per .filters').forEach(function (r) { var on = r.querySelector('.pill.on'); if (on && r.scrollWidth > r.clientWidth) r.scrollLeft = on.offsetLeft - r.offsetLeft - 60; });

  // On a phone each row of a wide table is shown as a card, so nothing has to be scrolled sideways (phone.css)
  $$('.tw>.t:not(.acc)').forEach(function (t) {
    var hr = $$('thead tr', t), heads = [];
    if (!hr.length && $$('tr', t).some(function (r) { return r.children.length > 2; })) { t.classList.add('cards', 'c-plain'); return; }
    if (hr.length !== 1 || hr[0].children.length < 3) return;
    $$('th,td', hr[0]).forEach(function (h) {
      var all = h.querySelector('[data-checkall]');
      if (all) { h.className += ' c-all'; h.setAttribute('data-l', 'Select all'); }
      for (var i = 0; i < h.colSpan; i++) heads.push(all || h.querySelector('.sr') ? '' : h.textContent.trim());
    });
    function card(tr) {
      if (tr.parentNode.nodeName === 'THEAD' || tr.hasAttribute('data-card')) return;
      var at = 0; tr.setAttribute('data-card', '');
      Array.prototype.forEach.call(tr.children, function (c, i) {
        var l = heads[at] || '', span = c.colSpan, ctl = c.querySelector('a,button,input,select,textarea,img,svg'); at += span;
        if (/^[—–-]?$/.test(c.textContent.trim()) && !ctl) c.classList.add('c-none');
        else if (!l && c.children.length === 1 && /^(INPUT|LABEL)$/.test(c.firstElementChild.nodeName) && c.querySelector('input[type=checkbox]')) { c.classList.add('c-tick'); tr.classList.add('c-has'); }
        else if (c.nodeName === 'TH' || span > 2 || (i === 0 && !tr.querySelector('th'))) c.classList.add('c-title');
        else if (l) c.setAttribute('data-l', l);
      });
    }
    $$('tr', t).forEach(card);
    t.classList.add('cards');
    new MutationObserver(function () { $$('tbody tr', t).forEach(card); }).observe(t, { childList: true, subtree: true });
  });
  $$('form[data-confirm]').forEach(function (f) {
    f.addEventListener('submit', function (e) { if (!window.confirm(f.getAttribute('data-confirm'))) e.preventDefault(); });
  });
  $$('button[data-confirm]').forEach(function (b) {
    b.addEventListener('click', function (e) { if (!window.confirm(b.getAttribute('data-confirm'))) e.preventDefault(); });
  });
  // Menus that open from a button: one at a time, and a click elsewhere or Esc closes them.
  var shut = function (keep) { $$('details[data-pop][open]').forEach(function (d) { if (d !== keep) d.open = false; }); };
  document.addEventListener('click', function (e) { shut(e.target.closest ? e.target.closest('details[data-pop]') : null); });
  document.addEventListener('keydown', function (e) { var d = e.key === 'Escape' && document.querySelector('details[data-pop][open]'); if (d) { shut(); d.querySelector('summary').focus(); } });
  $$('select[data-autosubmit]').forEach(function (s) { s.addEventListener('change', function () { s.form.submit(); }); });

  // Outreach: the category and brand dropdowns follow each other
  $$('form[data-orpick]').forEach(function (f) {
    var c = f.elements.category, b = f.elements.brand, all = b ? $$('option', b) : [];
    function cats(o) { return (o.getAttribute('data-c') || '').split('|'); }
    function box(sel) {
      var l = f.querySelector('[data-new="' + sel.name + '"]'), on = sel.value === '+';
      l.hidden = !on; l.querySelector('input').required = on;
      if (on && sel.pickTyped) l.querySelector('input').value = sel.pickTyped; // typed in the dropdown's search
    }
    function list() { // only the brands in the chosen category
      if (!b) return;
      var keep = b.value, any = !c.value || c.value === '+';
      b.replaceChildren.apply(b, all.filter(function (o, i) { return i < 2 || any || cats(o).indexOf(c.value) >= 0; }));
      b.value = keep; if (b.selectedIndex < 0) b.value = '';
    }
    function both() { list(); box(c); if (b) box(b); }
    c.addEventListener('change', both);
    if (b) b.addEventListener('change', function () {
      var o = b.options[b.selectedIndex];
      if (!c.value && o && o.getAttribute('data-c')) c.value = cats(o)[0];
      both();
    });
    both();
  });

  // Recording a full or part payment
  $$('form[data-pay]').forEach(function (f) {
    var bal = num(f.getAttribute('data-balance')), amt = f.querySelector('[name=amount]'), left = f.querySelector('[data-left]');
    function show() {
      var a = Math.round(num(amt.value) * 100) / 100, low = Math.min(1, bal), bad = a > bal ? 'More than the ' + inr(bal) + ' still due' : (a < low ? 'Type at least ' + inr(low) : '');
      left.textContent = bad || (a === bal ? 'Pays it in full' : 'Leaves ' + inr(bal - a) + ' due');
      left.className = 'hint' + (bad ? ' bad' : '');
      amt.setCustomValidity(bad);
    }
    $$('[data-share]', f).forEach(function (b) { b.addEventListener('click', function () { amt.value = Math.max(Math.min(1, bal), bal * num(b.getAttribute('data-share')) / 100).toFixed(2); show(); }); });
    amt.addEventListener('input', show); show();
  });

  // TDS a client deducted: the amount box only for "Another amount"
  $$('form[data-tds]').forEach(function (f) {
    var s = f.querySelector('[name=rate]'), l = f.querySelector('[data-tds-amt]');
    function show() { l.hidden = s.value !== 'other'; l.querySelector('input').required = s.value === 'other'; }
    s.addEventListener('change', show); show();
  });

  // Commission on a purchase bill
  function wireCommission(box) {
    var pick = box.querySelector('[name=comm]'), mode = box.querySelector('[name=comm_mode]'), base = box.getAttribute('data-base'), say = box.querySelector('[data-comm-say]');
    function part(k) { return box.querySelector('[data-c="' + k + '"]'); }
    function show() {
      var v = pick.value;
      part('pct').hidden = v !== 'pct'; part('amt').hidden = v !== 'amt'; part('any').hidden = !v; part('sep').hidden = !v || mode.value !== 'separate';
      if (!v) { say.textContent = ''; return; }
      if (base === null) { say.textContent = v === 'amt' ? '' : 'Worked out on the amount before GST.'; return; }
      var c = v === 'amt' ? num(part('amt').querySelector('input').value) : num(base) * (v === 'pct' ? num(part('pct').querySelector('input').value) : num(v)) / 100;
      say.textContent = 'Commission: ' + inr(c) + ', on ' + inr(num(base)) + ' before GST.';
    }
    box.addEventListener('input', show); box.addEventListener('change', show); show();
  }
  $$('[data-comm]').forEach(wireCommission);

  $$('[data-checkall]').forEach(function (c) {
    c.addEventListener('change', function () { $$('input[name="ids[]"]', c.form).forEach(function (x) { x.checked = c.checked; }); });
  });

  // Users: what each person can do. Anything beyond viewing needs viewing too.
  $$('[data-perms]').forEach(function (box) {
    function ops(tr) { return $$('[data-op]', tr); }
    function sync(tr) { var a = tr.querySelector('[data-rowall]'), o = ops(tr); if (a) a.checked = o.every(function (x) { return x.checked; }); }
    var rows = $$('tbody tr', box);
    box.addEventListener('change', function (e) {
      var tr = e.target.closest('tr'), v = tr && tr.querySelector('[data-op="view"]');
      if (!v) return;
      if (e.target.hasAttribute('data-rowall')) ops(tr).forEach(function (x) { x.checked = e.target.checked; });
      else if (e.target === v) { if (!v.checked) ops(tr).forEach(function (x) { x.checked = false; }); }
      else if (e.target.checked) v.checked = true;
      sync(tr);
    });
    $$('[data-preset]', box).forEach(function (b) {
      b.addEventListener('click', function () {
        var p = b.getAttribute('data-preset');
        rows.forEach(function (tr) { ops(tr).forEach(function (x) { x.checked = p === 'all' || x.getAttribute('data-op') === p; }); sync(tr); });
      });
    });
    rows.forEach(sync);
  });
  $$('[data-makepass]').forEach(function (b) {
    b.addEventListener('click', function () {
      var set = 'abcdefghjkmnpqrstuvwxyz23456789', out = '', r = new Uint8Array(64);
      while (out.length < 16) { window.crypto.getRandomValues(r); for (var i = 0; i < 64 && out.length < 16; i++) if (r[i] < 248) out += set[r[i] % 31]; }
      b.form.querySelector('[data-newpass]').value = out.match(/.{4}/g).join('-');
    });
  });

  // Event vouchers: shows the total, GST and numbers before they are made
  $$('form[data-voucher]').forEach(function (f) {
    function el(n) { return f.querySelector('[name="' + n + '"]'); }
    var isNew = f.hasAttribute('data-new'), ev = el('event_id'), box = f.querySelector('[data-newevent]'), rate = el('gst_rate'), mode = el('pay_mode');
    var other = f.querySelector('[data-other]'), split = f.querySelector('[data-split]'), sum = f.querySelector('[data-sum]'), ser = f.querySelector('[data-series]'), touched = {};
    function r2(n) { return Math.round(n * 100) / 100; }
    function show() {
      var fresh = ev.value === 'new';
      box.hidden = !fresh; el('ev_name').required = fresh;
      other.hidden = rate.value !== 'other'; split.hidden = mode.value.indexOf('cash_') !== 0;
      var p = num(el('price').value), g = num(rate.value === 'other' ? el('gst_other').value : rate.value), incl = el('gst_kind').value === 'incl', q = isNew ? Math.max(1, Math.floor(num(el('qty').value))) : 1;
      var half = r2((incl ? p * g / (100 + g) : p * g / 100) / 2), tax = r2(half * 2), total = incl ? p : r2(p + tax);
      var cash = num(el('cash_part').value), bad = !split.hidden && total > 0 && (cash <= 0 || cash >= total);
      el('cash_part').setCustomValidity(bad ? 'Type more than ₹0 and less than ' + inr(total) : '');
      sum.textContent = !p ? '' : (q > 1 ? q + ' vouchers of ' + inr(total) + ' = ' + inr(total * q) : 'Voucher total ' + inr(total)) + (g ? '. Each: ' + inr(r2(total - tax)) + ' + ' + inr(tax) + ' GST' : '. No GST')
        + (split.hidden || bad ? '' : '. Each paid ' + inr(cash) + ' cash + ' + inr(r2(total - cash)) + (mode.value === 'cash_upi' ? ' UPI' : ' bank')) + '.';
      var m = el('number').value.match(/^(.*?)(\d{1,9})(\D*)$/);
      ser.textContent = !isNew || q < 2 ? '' : !m ? 'The first number needs digits in it, like RV/202627/0001.' : 'Numbered one by one: ' + el('number').value + ' to ' + m[1] + ('000000000' + (parseInt(m[2], 10) + q - 1)).slice(-Math.max(m[2].length, String(parseInt(m[2], 10) + q - 1).length)) + m[3];
    }
    f.addEventListener('input', function (e) { touched[e.target.name] = 1; show(); });
    f.addEventListener('change', show);
    // A known event brings its last price, GST and ticket with it
    ev.addEventListener('change', function () {
      var o = ev.options[ev.selectedIndex];
      if (!isNew || !o.hasAttribute('data-price')) return;
      if (!touched.price) el('price').value = o.getAttribute('data-price');
      if (!touched.ticket) el('ticket').value = o.getAttribute('data-ticket');
      if (!touched.sac) el('sac').value = o.getAttribute('data-sac');
      if (!touched.gst_kind) el('gst_kind').value = o.getAttribute('data-incl') === '1' ? 'incl' : 'excl';
      if (!touched.gst_rate) { var r = o.getAttribute('data-rate'); rate.value = r; if (rate.value !== r) { rate.value = 'other'; el('gst_other').value = r; } }
      show();
    });
    if (isNew && ev.value && !el('price').value) ev.dispatchEvent(new Event('change'));
    show();
  });

  // Client / vendor form: a GSTIN tells us the state
  $$('[data-gstin]').forEach(function (g) {
    g.addEventListener('input', function () {
      g.value = g.value.toUpperCase().replace(/\s/g, '');
      var st = g.form.querySelector('[data-state]'), code = g.value.slice(0, 2);
      if (st && /^\d{2}$/.test(code) && st.querySelector('option[value="' + code + '"]')) st.value = code;
    });
  });

  // ---------- GST certificate reader (runs in the browser; the PDF is read here, not sent anywhere else) ----------
  var CS = '0123456789ABCDEFGHIJKLMNOPQRSTUVWXYZ';
  function gstinOk(g) {
    if (!/^\d{2}[A-Z]{5}\d{4}[A-Z][0-9A-Z]Z[0-9A-Z]$/.test(g)) return false;
    var sum = 0;
    for (var i = 0; i < 14; i++) { var v = CS.indexOf(g[i]) * (i % 2 ? 2 : 1); sum += Math.floor(v / 36) + v % 36; }
    return CS[(36 - sum % 36) % 36] === g[14];
  }
  var KEEP = /^(MG|GT|SG|HSR|BTM|LBS|SV|DLF|IFC|GIFT|LLP|OPC|HUF|LLC|PLC|MIDC|BKC|NH|GIDC|SEZ|IT|II|III|IV|VI|VII|VIII|IX|XI|XII|CHS|CO-OP|GF|FF|SF|TF|UB|AC)$/;
  function smartCase(t) {
    t = (t || '').replace(/\s+/g, ' ').trim();
    var letters = t.replace(/[^A-Za-z]/g, '');
    if (!letters || letters.replace(/[^A-Z]/g, '').length / letters.length < 0.7) return t;
    return t.split(' ').map(function (w) {
      var bare = w.replace(/[^A-Za-z-]/g, '');
      if (/^\d+(ST|ND|RD|TH)[,.]?$/.test(w)) return w.toLowerCase();
      if (KEEP.test(bare) || /\d/.test(w) && w.length < 9) return w;
      return w.toLowerCase().replace(/(^|[\s(\-\/.&])([a-z])/g, function (m, a, b) { return a + b.toUpperCase(); });
    }).join(' ');
  }
  var ADDR_KEYS = ['Floor No', 'Building No./Flat No', 'Building No/Flat No', 'Name Of Premises/Building', 'Road/Street', 'Nearby Landmark', 'Locality/Sub Locality', 'City/Town/Village', 'District', 'State', 'PIN Code'];
  var PIN = /\b([1-9]\d{2})\s?(\d{3})\b/;
  var ADDR_END = /(?:\b\d{1,2}\s*\.?\s*)?(?:Date of Liability|Date of Validity|Period of Validity|Type of Registration|Particulars of Approving|Constitution of Business)/i;
  /** The address text from a certificate, even when a photo has jumbled the label column into it. */
  function findAddress(flat) {
    var start = flat.search(/Address of\s*(?:the\s*)?Principal/i), rest;
    if (start >= 0) {
      rest = flat.slice(start).replace(/^Address of\s*(?:the\s*)?Principal\s*/i, '');
      // The label wraps ("Address of Principal / Place of Business"), so on a photo its end can land inside the address.
      var lead = rest.match(/^(Place\s*of\s*)?(Business)?\s*[:.|]?\s*/i);
      rest = rest.slice(lead[0].length);
      if (!lead[1] && !lead[2]) {
        if (/\bPlace\s+of\s+Business\b/i.test(rest)) rest = rest.replace(/\bPlace\s+of\s+Business\b\s*/i, '');
        else rest = rest.replace(/\bPlace\s+of\b\s*/i, '').replace(/\bBusiness\b\s*/i, '');
      } else if (lead[1] && !lead[2]) rest = rest.replace(/\bBusiness\b\s*/i, '');
      var end = rest.search(ADDR_END);
      if (end > 0) rest = rest.slice(0, end);
      var pins = rest.match(new RegExp(PIN.source, 'g'));
      if (pins) rest = rest.slice(0, rest.lastIndexOf(pins[pins.length - 1]) + pins[pins.length - 1].length);
      else if (end <= 0) rest = rest.slice(0, 250);
      return rest.replace(/\s+/g, ' ').replace(/^[\s,:.|-]+|[\s,:|-]+$/g, '');
    }
    // No label found: take the stretch that ends with a state name and PIN code.
    var names = stateNames().join('|');
    if (!names) return '';
    var m = flat.match(new RegExp('([^:]{10,200}?\\b(?:' + names + ')\\b[\\s,.-]*[1-9]\\d{2}\\s?\\d{3})\\b', 'i'));
    return m ? m[1].replace(/^.*\b(?:Business|Name)\b\s*[:.|]?\s*/i, '').trim() : '';
  }
  function stateNames() {
    return Array.prototype.slice.call(document.querySelectorAll('[data-f="state"] option')).map(function (o) {
      return o.textContent.replace(/\s*\(\d+\)$/, '').trim();
    }).filter(function (t) { return t && !/choose/i.test(t); }).map(function (t) { return t.replace(/[.*+?^${}()|[\]\\]/g, '\\$&').replace(/\s+/g, '\\s*'); });
  }
  function stateCodeFor(name) {
    var o = Array.prototype.slice.call(document.querySelectorAll('[data-f="state"] option')).filter(function (o) {
      return o.textContent.replace(/\s*\(\d+\)$/, '').trim().toLowerCase() === name.trim().toLowerCase();
    })[0];
    return o ? o.value : '';
  }
  function addressLines(a) {
    a = a.replace(/\s+/g, ' ').trim();
    var lines = [], city = '', pin = '';
    var re = /(Floor No\.?|Building No\.?\s*\/\s*Flat No\.?|Name Of Premises\s*\/\s*Building|Road\s*\/\s*Street|Nearby Landmark|Locality\s*\/\s*Sub Locality|City\s*\/\s*Town\s*\/\s*Village|District|State|PIN Code)\s*:\s*/gi;
    var m, marks = [];
    while ((m = re.exec(a))) marks.push({ key: m[1].toLowerCase().replace(/[^a-z]/g, ''), start: m.index, end: re.lastIndex });
    if (marks.length >= 3) {
      var f = {};
      marks.forEach(function (k, i) { f[k.key] = a.slice(k.end, i + 1 < marks.length ? marks[i + 1].start : a.length).replace(/[,\s]+$/, '').trim(); });
      var floor = f.floorno || '';
      if (floor && !/floor/i.test(floor)) floor = floor + ' Floor';
      var l1 = [f.buildingnoflatno, floor, f.nameofpremisesbuilding].filter(Boolean).map(smartCase).join(', ');
      var l2 = [f.roadstreet, f.nearbylandmark, f.localitysublocality].filter(Boolean).map(smartCase).join(', ');
      city = smartCase(f.citytownvillage || f.district || '');
      pin = (f.pincode || '').replace(/\D/g, '').slice(0, 6);
      if (l1) lines.push(l1);
      if (l2) lines.push(l2);
      lines.push(city + (pin ? ' - ' + pin : ''));
      return { lines: lines.filter(Boolean), city: city, state: f.state ? stateCodeFor(f.state) : '' };
    }
    var pm = a.match(/[,\s-]*([1-9]\d{2})\s?(\d{3})\s*$/);
    if (pm) { pin = pm[1] + pm[2]; a = a.slice(0, pm.index); }
    a = a.replace(/[,\s-]+$/, '');
    var parts = a.split(',').map(function (x) { return x.trim(); }).filter(Boolean);
    var states = Array.prototype.slice.call(document.querySelectorAll('[data-f="state"] option')).map(function (o) { return o.textContent.replace(/\s*\(\d+\)$/, '').toLowerCase(); });
    var stateCode = '';
    if (parts.length && states.indexOf(parts[parts.length - 1].toLowerCase()) >= 0) stateCode = stateCodeFor(parts.pop());
    // Older certificates end "..., City, District, State": keep the city, drop the district.
    if (parts.length >= 3) {
      var dist = parts[parts.length - 1], prev = parts[parts.length - 2];
      if (/\b(city|urban|rural|suburban|district|metropolitan|metro)\b/i.test(dist) || dist.toLowerCase().indexOf(prev.toLowerCase()) === 0) parts.pop();
    }
    city = parts.length ? smartCase(parts.pop()) : '';
    var cur = '';
    parts.map(smartCase).forEach(function (pt) {
      if (cur && (cur + ', ' + pt).length > 38) { lines.push(cur + ','); cur = pt; } else cur = cur ? cur + ', ' + pt : pt;
    });
    if (cur) lines.push(cur);
    lines.push(city + (pin ? ' - ' + pin : ''));
    return { lines: lines.filter(Boolean), city: city, state: stateCode };
  }
  // A GSTIN read from a photo can have O for 0, I for 1 and so on. Try the likely fixes and keep one whose check digit works.
  var TO_DIGIT = { O: '0', D: '0', Q: '0', U: '0', I: '1', L: '1', '|': '1', T: '1', Z: '2', S: '5', B: '8', G: '6' };
  var TO_LETTER = { '0': 'O', '1': 'I', '2': 'Z', '5': 'S', '8': 'B', '6': 'G', '4': 'A' };
  function fixGstin(w) {
    var out = '';
    for (var i = 0; i < 15; i++) {
      var c = w[i];
      if ([0, 1, 7, 8, 9, 10].indexOf(i) >= 0) c = TO_DIGIT[c] || c;
      else if ([2, 3, 4, 5, 6, 11].indexOf(i) >= 0) c = TO_LETTER[c] || c;
      else if (i === 13 && (c === '2' || c === '7')) c = 'Z';
      out += c;
    }
    return gstinOk(out) ? out : '';
  }
  function findGstin(text) {
    var up = text.toUpperCase();
    var reg = up.match(/REGISTRATION\s*NUMBER\s*[:.]?\s*([0-9A-Z]{15})/);
    if (reg && gstinOk(reg[1])) return reg[1];
    var exact = up.match(/\b\d{2}[A-Z]{5}\d{4}[A-Z][0-9A-Z]Z[0-9A-Z]\b/g) || [];
    for (var i = 0; i < exact.length; i++) if (gstinOk(exact[i])) return exact[i];
    var compact = up.replace(/[^0-9A-Z|]/g, '');
    var at = compact.indexOf('REGISTRATIONNUMBER');
    var order = at >= 0 ? [compact.slice(at + 18, at + 60), compact] : [compact];
    for (var k = 0; k < order.length; k++) {
      for (var j = 0; j + 15 <= order[k].length; j++) { var g = fixGstin(order[k].substr(j, 15)); if (g) return g; }
    }
    return '';
  }

  // ---------- reading photos and scans (Tesseract OCR, served from this site) ----------
  var tessLoading = null;
  function loadTesseract() {
    if (window.Tesseract) return Promise.resolve(window.Tesseract);
    if (!tessLoading) tessLoading = new Promise(function (ok, bad) {
      var sc = document.createElement('script');
      sc.src = '/erp/assets/ocr/tesseract.min.js';
      sc.onload = function () { ok(window.Tesseract); };
      sc.onerror = function () { tessLoading = null; bad(new Error('OCR did not load')); };
      document.head.appendChild(sc);
    });
    return tessLoading;
  }
  function ocr(canvas, progress) { return ocrData(canvas, progress).then(function (d) { return d.text || ''; }); }
  function ocrData(canvas, progress, block) { // block: the page is one table, so read it line by line
    return loadTesseract().then(function (T) {
      return T.createWorker('eng', 1, {
        workerPath: '/erp/assets/ocr/worker.min.js', corePath: '/erp/assets/ocr', langPath: '/erp/assets/ocr',
        workerBlobURL: false, gzip: false,
        logger: function (m) { if (m.status === 'recognizing text' && progress) progress(Math.round(m.progress * 100)); }
      });
    }).then(function (w) {
      return (block ? w.setParameters({ tessedit_pageseg_mode: '6' }) : Promise.resolve()).then(function () { return w.recognize(canvas); }).then(function (res) { w.terminate(); return res.data; }, function (e) { w.terminate(); throw e; });
    });
  }
  function imageToCanvas(file, maxSide) {
    return new Promise(function (ok, bad) {
      var url = URL.createObjectURL(file), img = new Image();
      img.onload = function () {
        var k = Math.min(1, maxSide / Math.max(img.naturalWidth, img.naturalHeight));
        var c = document.createElement('canvas');
        c.width = Math.round(img.naturalWidth * k); c.height = Math.round(img.naturalHeight * k);
        var g = c.getContext('2d'); g.fillStyle = '#fff'; g.fillRect(0, 0, c.width, c.height); g.drawImage(img, 0, 0, c.width, c.height);
        URL.revokeObjectURL(url); ok(c);
      };
      img.onerror = function () { URL.revokeObjectURL(url); bad(new Error('not an image')); };
      img.src = url;
    });
  }
  function pdfPageCanvas(file) {
    return import('/erp/assets/pdfjs/pdf.min.js').then(function (pdfjs) {
      pdfjs.GlobalWorkerOptions.workerSrc = '/erp/assets/pdfjs/pdf.worker.min.js';
      return file.arrayBuffer().then(function (buf) {
        return pdfjs.getDocument({ data: new Uint8Array(buf), isEvalSupported: false, disableFontFace: true, enableXfa: false }).promise;
      }).then(function (doc) { return doc.getPage(1); }).then(function (pg) {
        var v1 = pg.getViewport({ scale: 1 }), vp = pg.getViewport({ scale: 2400 / Math.max(v1.width, v1.height) });
        var c = document.createElement('canvas'); c.width = Math.round(vp.width); c.height = Math.round(vp.height);
        var g = c.getContext('2d'); g.fillStyle = '#fff'; g.fillRect(0, 0, c.width, c.height);
        return pg.render({ canvasContext: g, viewport: vp }).promise.then(function () { return c; });
      });
    });
  }
  /** Swaps a large photo for a smaller JPEG copy, so it fits the server's upload limit. */
  function shrinkUpload(input, canvas, file) {
    return new Promise(function (ok) {
      if (file.size < 1500000 || !window.DataTransfer || !canvas.toBlob) return ok();
      var k = Math.min(1, 2000 / Math.max(canvas.width, canvas.height)), c = canvas;
      if (k < 1) { c = document.createElement('canvas'); c.width = Math.round(canvas.width * k); c.height = Math.round(canvas.height * k); c.getContext('2d').drawImage(canvas, 0, 0, c.width, c.height); }
      c.toBlob(function (blob) {
        try {
          if (blob) { var dt = new DataTransfer(); dt.items.add(new File([blob], file.name.replace(/\.[^.]+$/, '') + '.jpg', { type: 'image/jpeg' })); input.files = dt.files; }
        } catch (e) { /* keep the original file */ }
        ok();
      }, 'image/jpeg', 0.85);
    });
  }
  function parseCertificate(text) {
    var flat = text.replace(/\u00a0/g, ' ').replace(/\s+/g, ' ');
    function grab(re) { var m = flat.match(re); return m ? m[1].replace(/\s+/g, ' ').trim() : ''; }
    var r = { gstin: findGstin(flat) };
    flat = flat.replace(/(^|\s)[|\[\]]+(?=\s|$)/g, ' ').replace(/\s+/g, ' '); // table lines a photo reads as | or [ ]
    r.legal = smartCase(grab(/Legal Name\s*(?:of Business)?\s*:?\s*(.+?)\s*(?:\d+\s*\.\s*)?(?:Trade Name|Additional trade|Constitution of Business|Address of Principal)/i));
    r.trade = smartCase(grab(/Trade Name,?\s*(?:if any)?\s*:?\s*(.*?)\s*(?:\d+\s*\.\s*)?(?:Additional trade|Constitution of Business)/i));
    // Photos can leave specks like "[4 |" at the end of a line.
    var tidy = function (n) { return (n || '').replace(/(\s+[^A-Za-z\s]{1,3})+$/, '').replace(/^[^A-Za-z0-9(]+/, '').trim(); };
    r.legal = tidy(r.legal); r.trade = tidy(r.trade);
    r.address = ''; r.city = ''; r.state = r.gstin ? r.gstin.slice(0, 2) : '';
    var addr = findAddress(flat);
    if (addr) {
      var a = addressLines(addr);
      r.address = a.lines.join('\n'); r.city = a.city;
      if (!r.state && a.state) r.state = a.state;
    }
    return r;
  }
  function readPdfText(file) {
    return import('/erp/assets/pdfjs/pdf.min.js').then(function (pdfjs) {
      pdfjs.GlobalWorkerOptions.workerSrc = '/erp/assets/pdfjs/pdf.worker.min.js';
      return file.arrayBuffer().then(function (buf) {
        return pdfjs.getDocument({ data: new Uint8Array(buf), isEvalSupported: false, disableFontFace: true, useSystemFonts: false, enableXfa: false }).promise;
      }).then(function (doc) {
        var n = Math.min(doc.numPages, 3), out = [], chain = Promise.resolve();
        for (var i = 1; i <= n; i++) (function (i) {
          chain = chain.then(function () { return doc.getPage(i); }).then(function (pg) { return pg.getTextContent(); })
            .then(function (tc) { out.push(tc.items.map(function (it) { return (it.str || '') + (it.hasEOL ? '\n' : ' '); }).join('')); });
        })(i);
        return chain.then(function () { return out.join('\n'); });
      });
    });
  }
  $$('[data-cert-file]').forEach(function (input) {
    var scope = input.closest('[data-party-form]') || input.form, box = input.closest('[data-cert]'), msg = box.querySelector('[data-cert-msg]');
    function say(t, cls) { msg.textContent = t; msg.className = 'hint ' + (cls || ''); }
    function set(f, v) {
      if (!v) return;
      $$('[data-f="' + f + '"]', scope).forEach(function (el) { el.value = v; el.dispatchEvent(new Event('change', { bubbles: true })); });
    }
    var busy = false;
    input.addEventListener('change', function () {
      var file = input.files && input.files[0];
      if (!file || busy) return;
      var isPdf = /\.pdf$/i.test(file.name) || file.type === 'application/pdf';
      var isImg = /\.(jpe?g|png)$/i.test(file.name) || /^image\/(jpeg|png)$/.test(file.type);
      if (!isPdf && !isImg) { say('Choose the certificate as a PDF, JPG or PNG.', 'bad'); input.value = ''; return; }
      busy = true;
      var progress = function (pc) { say('Reading the ' + (isImg ? 'photo' : 'scan') + '… ' + pc + '%'); };
      var job;
      if (isImg) {
        say('Reading the photo… this can take up to a minute the first time.');
        job = imageToCanvas(file, 2400).then(function (c) {
          return ocr(c, progress).then(function (t) { return shrinkUpload(input, c, file).then(function () { return t; }); });
        });
      } else {
        say('Reading ' + file.name + '…');
        job = readPdfText(file).then(function (t) {
          if (findGstin(t)) return t;
          say('This PDF looks like a scan. Reading it… this can take up to a minute the first time.');
          return pdfPageCanvas(file).then(function (c) { return ocr(c, progress); });
        });
      }
      job.then(function (text) {
        busy = false;
        var r = parseCertificate(text);
        if (!r.gstin) { say('Couldn’t find a GSTIN in this file. Try a clearer, straight-on photo, or type the details in; the certificate is still saved with the client.', 'bad'); openNew(); return; }
        var sel = scope.querySelector('[data-party]');
        var missing = [r.address ? '' : 'address', r.city ? '' : 'city'].filter(Boolean);
        var gap = missing.length ? ' Couldn’t read the ' + missing.join(' or ') + ', so type ' + (missing.length > 1 ? 'them' : 'it') + ' in.' : '';
        if (sel) {
          var match = $$('option[data-gstin]', sel).filter(function (o) { return o.getAttribute('data-gstin') === r.gstin; })[0];
          if (match) {
            sel.value = match.value; sel.dispatchEvent(new Event('change', { bubbles: true }));
            var bill = scope.querySelector('[data-billbox]');
            if (bill) {
              var b = function (k, v) { var el = bill.querySelector('[data-b="' + k + '"]'); if (el && v) el.value = v; };
              b('name', r.legal || r.trade); b('address', r.address); b('gstin', r.gstin); b('pan', r.gstin.slice(2, 12));
              say('Already saved as ' + match.textContent.split(' · ')[0] + ', so that client is selected and “Bill to” is filled from the certificate. Leave “Save these changes to the client” ticked to update their saved details.' + gap, 'good');
            } else say('Already saved as ' + match.textContent.split(' · ')[0] + ', so that client is selected.', 'good');
            return;
          }
          sel.value = 'new'; sel.dispatchEvent(new Event('change', { bubbles: true }));
        }
        set('name', r.legal || r.trade); set('trade', r.trade || r.legal);
        set('gstin', r.gstin); set('pan', r.gstin.slice(2, 12)); set('state', r.state);
        set('address', r.address); set('city', r.city);
        say('Read: ' + (r.legal || r.trade || 'name not found') + ' · GSTIN ' + r.gstin + ' · PAN ' + r.gstin.slice(2, 12) + (r.trade && r.legal && r.trade !== r.legal ? ' · Trade name: ' + r.trade : '') + '. ' + (isImg ? 'Read from a photo, so check every detail before saving.' : 'Check the details before saving.') + gap, 'good');
      }).catch(function (e) {
        busy = false;
        say('Couldn’t read this file. Type the details in instead; the certificate is still saved with the client.', 'bad');
        openNew();
        if (window.console) console.warn(e);
      });
    });
    function openNew() { var sel = scope.querySelector('[data-party]'); if (sel) { sel.value = 'new'; sel.dispatchEvent(new Event('change', { bubbles: true })); } }
  });

  // ---------- Signature upload: crop to the ink and drop the white background ----------
  $$('input[type=file][name=signature]').forEach(function (input) {
    input.addEventListener('change', function () {
      var file = input.files && input.files[0];
      if (!file || !window.DataTransfer) return;
      if (/\.pdf$/i.test(file.name) || file.type === 'application/pdf') {
        // A PDF signature: turn the page into a picture, then crop it like any other.
        pdfPageCanvas(file).then(function (c) {
          c.toBlob(function (blob) { if (blob) crop(new File([blob], 'signature.png', { type: 'image/png' })); }, 'image/png');
        }).catch(function () { input.value = ''; alert('That PDF couldn’t be opened. Try the signature as a JPG or PNG.'); });
        return;
      }
      if (/^image\/(png|jpeg)$/.test(file.type)) crop(file);
    });
    function crop(file) {
      var url = URL.createObjectURL(file), img = new Image();
      img.onload = function () {
        URL.revokeObjectURL(url);
        var k = Math.min(1, 1600 / img.naturalWidth), w = Math.round(img.naturalWidth * k), h = Math.round(img.naturalHeight * k);
        var c = document.createElement('canvas'); c.width = w; c.height = h;
        var g = c.getContext('2d'); g.fillStyle = '#fff'; g.fillRect(0, 0, w, h); g.drawImage(img, 0, 0, w, h);
        var d = g.getImageData(0, 0, w, h), px = d.data, x0 = w, x1 = -1, y0 = h, y1 = -1, colInk = new Array(w).fill(0), rowInk = new Array(h).fill(0);
        for (var y = 0; y < h; y++) for (var x = 0; x < w; x++) {
          var i = (y * w + x) * 4, v = (px[i] + px[i + 1] + px[i + 2]) / 3;
          if (v < 110) { colInk[x]++; rowInk[y]++; }
          // white paper becomes transparent, ink stays
          px[i + 3] = v > 200 ? 0 : (v < 90 ? 255 : Math.round((200 - v) * 255 / 110));
          if (px[i + 3]) { px[i] = px[i + 1] = px[i + 2] = Math.min(v, 40); }
        }
        for (x = 0; x < w; x++) if (colInk[x] > 2) { if (x < x0) x0 = x; x1 = x; }
        for (y = 0; y < h; y++) if (rowInk[y] > 2) { if (y < y0) y0 = y; y1 = y; }
        if (x1 < 0 || y1 < 0) return;
        var pad = Math.round(Math.max(x1 - x0, y1 - y0) * 0.01) + 2;
        x0 = Math.max(0, x0 - pad); y0 = Math.max(0, y0 - pad); x1 = Math.min(w - 1, x1 + pad); y1 = Math.min(h - 1, y1 + pad);
        g.putImageData(d, 0, 0);
        var o = document.createElement('canvas'); o.width = x1 - x0 + 1; o.height = y1 - y0 + 1;
        o.getContext('2d').drawImage(c, x0, y0, o.width, o.height, 0, 0, o.width, o.height);
        o.toBlob(function (blob) {
          if (!blob) return;
          try { var dt = new DataTransfer(); dt.items.add(new File([blob], 'signature.png', { type: 'image/png' })); input.files = dt.files; } catch (e) { return; }
          var prev = input.parentNode.querySelector('.sig-new') || document.createElement('img');
          prev.className = 'sig-prev sig-new'; prev.alt = 'New signature, as it will print'; prev.src = o.toDataURL('image/png');
          input.parentNode.appendChild(prev);
        }, 'image/png');
      };
      img.src = url;
    }
  });

  // Shared with import.js, which reads whole invoices and bills.
  window.CirculrRead = { pdfPageCanvas: pdfPageCanvas, wireCommission: wireCommission, $$: $$, num: num, inr: inr, gstinOk: gstinOk, fixGstin: fixGstin, smartCase: smartCase, addressLines: addressLines,
    stateCodeFor: stateCodeFor, ocrData: ocrData, imageToCanvas: imageToCanvas };

  // ---------- Invoice / bill form ----------
  var form = document.querySelector('.inv-form');
  if (!form) return;
  var home = form.getAttribute('data-home'), table = form.querySelector('[data-lines]');
  var party = form.querySelector('[data-party]'), pos = form.querySelector('[data-pos]'), tds = form.querySelector('[data-tds]');
  var newBox = form.querySelector('[data-newparty]'), npState = newBox && newBox.querySelector('[data-f="state"]');
  var out = {}; $$('[data-o]', form).forEach(function (o) { out[o.getAttribute('data-o')] = o; });

  var billBox = form.querySelector('[data-billbox]'), lastParty = party.value;
  function partyChanged() {
    var isNew = party.value === 'new';
    if (billBox) {
      billBox.hidden = !billBox.hasAttribute('data-always') && (isNew || !party.value);
      var o = party.options[party.selectedIndex];
      if (o && o.hasAttribute('data-pname') && party.value !== lastParty) {
        var b = function (k) { return billBox.querySelector('[data-b="' + k + '"]'); };
        b('name').value = o.getAttribute('data-pname'); b('address').value = o.getAttribute('data-address') || '';
        b('gstin').value = o.getAttribute('data-gstin') || ''; b('pan').value = o.getAttribute('data-pan') || '';
      }
    }
    lastParty = party.value;
    if (newBox) {
      newBox.hidden = !isNew;
      var nm = newBox.querySelector('[data-f="name"]'), st = newBox.querySelector('[data-f="state"]');
      if (nm) nm.required = isNew;
      if (st) st.required = isNew;
    }
  }
  var taxType = form.querySelector('[data-taxtype]'), roundIn = form.querySelector('[data-round]');
  function placeOfSupply() {
    if (pos.value) return pos.value;
    if (party.value === 'new') return (npState && npState.value) || home;
    var o = party.options[party.selectedIndex];
    return (o && o.getAttribute('data-state')) || home;
  }
  function printsAs(tb) {
    var sel = tb.querySelector('[data-prod]'), o = sel.options[sel.selectedIndex];
    var artist = !o || !o.value ? '' : (o.value === 'new' ? tb.querySelector('[data-newart]').value.trim() : o.getAttribute('data-name'));
    var bits = [artist, tb.querySelector('[data-work]').value.trim(), tb.querySelector('[data-city]').value.trim()].filter(Boolean);
    tb.querySelector('[data-prints]').textContent = bits.length ? bits.join(' - ') : '—';
  }
  function recalc() {
    var intra = taxType && taxType.value ? taxType.value === 'intra' : placeOfSupply() === home, taxable = 0, c = 0, s = 0, ig = 0;
    $$('.line', table).forEach(function (tb) {
      printsAs(tb);
      var amt = Math.round(num(tb.querySelector('[data-qty]').value || 1) * num(tb.querySelector('[data-rate]').value) * 100) / 100;
      var tax = Math.round(amt * num(tb.querySelector('[data-gstsel]').value)) / 100;
      taxable += amt;
      if (intra) { var half = Math.round(tax * 50) / 100; c += half; s += tax - half; } else ig += tax;
    });
    var rnd = roundIn ? Math.round(num(roundIn.value) * 100) / 100 : 0;
    if (Math.abs(rnd) >= 100) rnd = 0;
    if (out.round) out.round.textContent = inr(rnd);
    var total = taxable + c + s + ig + rnd, t = tds ? Math.round(taxable * num(tds.value)) / 100 : 0;
    out.taxable.textContent = inr(taxable); out.cgst.textContent = inr(c); out.sgst.textContent = inr(s); out.igst.textContent = inr(ig); out.total.textContent = inr(total);
    if (out.tds) { out.tds.textContent = '−' + inr(t); out.net.textContent = inr(total - t); }
    $$('[data-intra]', form).forEach(function (r) { r.hidden = !intra; });
    $$('[data-inter]', form).forEach(function (r) { r.hidden = intra; });
    var why = form.querySelector('[data-why]');
    if (why) why.textContent = taxType && taxType.value ? 'GST split chosen by you.' : party.value || pos.value ? (intra ? 'Same state as you, so GST is split into CGST and SGST.' : 'Different state from you, so the whole GST is IGST.') : 'Choose who this is for to work out the GST.';
  }
  function wireWork(tb) {
    var sel = tb.querySelector('[data-worksel]'), inp = tb.querySelector('[data-work]');
    sel.hidden = false;
    inp.removeAttribute('list');
    var known = $$('option', sel).map(function (o) { return o.value; }).filter(function (v) { return v && v !== '__other'; });
    var v = inp.value.trim();
    if (!v) { sel.value = ''; inp.hidden = true; }
    else if (known.indexOf(v) >= 0) { sel.value = v; inp.hidden = true; }
    else { sel.value = '__other'; inp.hidden = false; }
    sel.addEventListener('change', function () {
      if (sel.value === '__other') { inp.hidden = false; inp.value = ''; inp.focus(); }
      else { inp.hidden = true; inp.value = sel.value; }
      recalc();
    });
  }
  function wire(tb) {
    var prod = tb.querySelector('[data-prod]'), newArt = tb.querySelector('[data-newart]');
    wireWork(tb);
    prod.addEventListener('change', function () {
      var o = prod.options[prod.selectedIndex];
      newArt.hidden = prod.value !== 'new';
      newArt.required = prod.value === 'new';
      if (prod.value === 'new') { newArt.focus(); recalc(); return; }
      if (!o || !o.value) return;
      if (o.getAttribute('data-sac')) tb.querySelector('input[name="l[sac][]"]').value = o.getAttribute('data-sac');
      tb.querySelector('[data-gstsel]').value = o.getAttribute('data-gst') || '18';
      // The usual fee fills in, unless a rate was typed
      var rate = tb.querySelector('[data-rate]');
      if (!rate.value.trim() || rate.value === rate.getAttribute('data-filled')) { rate.value = o.getAttribute('data-fee') || ''; rate.setAttribute('data-filled', rate.value); }
      var w = tb.querySelector('[data-work]');
      if (!w.value.trim()) w.focus();
      recalc();
    });
    tb.querySelector('[data-remove]').addEventListener('click', function () {
      if ($$('.line', table).length > 1) tb.parentNode.removeChild(tb);
      else { $$('input', tb).forEach(function (i) { if (i.name !== 'l[sac][]') i.value = i.hasAttribute('data-qty') ? '1' : ''; }); prod.value = ''; newArt.hidden = true; tb.querySelector('[data-worksel]').value = ''; tb.querySelector('[data-work]').hidden = true; }
      recalc();
    });
  }
  $$('.line', table).forEach(wire);
  form.querySelector('[data-add]').addEventListener('click', function () {
    var src = table.querySelector('.line'), tb = src.cloneNode(true);
    $$('input', tb).forEach(function (i) { i.removeAttribute('data-filled'); i.value = i.hasAttribute('data-qty') ? '1' : (i.name === 'l[sac][]' ? src.querySelector('input[name="l[sac][]"]').value : ''); });
    tb.querySelector('[data-prod]').value = '';
    tb.querySelector('[data-newart]').hidden = true;
    tb.querySelector('[data-newart]').required = false;
    tb.querySelector('[data-work]').hidden = true;
    tb.querySelector('[data-gstsel]').value = '18';
    table.appendChild(tb); wire(tb); tb.querySelector('[data-prod]').focus(); recalc();
  });
  party.addEventListener('change', partyChanged);
  partyChanged();
  form.addEventListener('input', recalc);
  form.addEventListener('change', recalc);
  recalc();
})();
