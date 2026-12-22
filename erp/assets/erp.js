/* Circulr ERP: small helpers. The server re-checks and recalculates everything. */
(function () {
  'use strict';
  function $$(s, r) { return Array.prototype.slice.call((r || document).querySelectorAll(s)); }
  function num(v) { v = String(v || '').replace(/[,₹\s]/g, ''); var n = parseFloat(v); return isFinite(n) ? n : 0; }
  function inr(n) {
    var neg = n < 0; n = Math.abs(Math.round(n * 100) / 100);
    var p = n.toFixed(2).split('.'), i = p[0], last = i.slice(-3), rest = i.slice(0, -3);
    if (rest) last = rest.replace(/\B(?=(\d{2})+(?!\d))/g, ',') + ',' + last;
    return (neg ? '−' : '') + '₹' + last + '.' + p[1];
  }

  // QR code on the set-up page
  $$('.qr[data-qr]').forEach(function (el) {
    if (!window.qrcode) return;
    var q = window.qrcode(0, 'M'); q.addData(el.getAttribute('data-qr')); q.make();
    el.innerHTML = q.createSvgTag({ cellSize: 5, margin: 2, scalable: true });
  });

  $$('[data-print]').forEach(function (b) { b.addEventListener('click', function () { window.print(); }); });
  $$('form[data-confirm]').forEach(function (f) {
    f.addEventListener('submit', function (e) { if (!window.confirm(f.getAttribute('data-confirm'))) e.preventDefault(); });
  });
  $$('button[data-confirm]').forEach(function (b) {
    b.addEventListener('click', function (e) { if (!window.confirm(b.getAttribute('data-confirm'))) e.preventDefault(); });
  });
  $$('select[data-autosubmit]').forEach(function (s) { s.addEventListener('change', function () { s.form.submit(); }); });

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
      pin = (f.pincode || '').replace(/\D/g, '');
      if (l1) lines.push(l1);
      if (l2) lines.push(l2);
      lines.push(city + (pin ? ' - ' + pin : ''));
      return { lines: lines.filter(Boolean), city: city };
    }
    var pm = a.match(/(\d{6})\s*$/);
    if (pm) { pin = pm[1]; a = a.slice(0, pm.index); }
    var parts = a.split(',').map(function (x) { return x.trim(); }).filter(Boolean);
    var states = Array.prototype.slice.call(document.querySelectorAll('[data-f="state"] option')).map(function (o) { return o.textContent.replace(/\s*\(\d+\)$/, '').toLowerCase(); });
    if (parts.length && states.indexOf(parts[parts.length - 1].toLowerCase()) >= 0) parts.pop();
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
    return { lines: lines.filter(Boolean), city: city };
  }
  function parseCertificate(text) {
    var flat = text.replace(/\u00a0/g, ' ').replace(/\s+/g, ' ');
    function grab(re) { var m = flat.match(re); return m ? m[1].replace(/\s+/g, ' ').trim() : ''; }
    var r = { gstin: '' };
    var reg = flat.match(/Registration Number\s*:?\s*([0-9A-Z]{15})/i);
    if (reg && gstinOk(reg[1].toUpperCase())) r.gstin = reg[1].toUpperCase();
    if (!r.gstin) {
      var all = flat.toUpperCase().match(/\b\d{2}[A-Z]{5}\d{4}[A-Z][0-9A-Z]Z[0-9A-Z]\b/g) || [];
      r.gstin = all.filter(gstinOk)[0] || '';
    }
    r.legal = smartCase(grab(/Legal Name\s*(?:of Business)?\s*:?\s*(.+?)\s*(?:\d+\s*\.\s*)?Trade Name/i));
    r.trade = smartCase(grab(/Trade Name,?\s*(?:if any)?\s*:?\s*(.*?)\s*(?:\d+\s*\.\s*)?(?:Additional trade|Constitution of Business)/i));
    var addr = grab(/Address of Principal Place of\s*Business\s*:?\s*(.+?)\s*(?:\d+\s*\.\s*)?(?:Date of Liability|Date of Validity|Period of Validity|Type of Registration)/i);
    var a = addr ? addressLines(addr) : { lines: [], city: '' };
    r.address = a.lines.join('\n');
    r.city = a.city;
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
    input.addEventListener('change', function () {
      var file = input.files && input.files[0];
      if (!file) return;
      if (!/\.pdf$/i.test(file.name) && file.type !== 'application/pdf') { say('Choose the certificate as a PDF.', 'bad'); input.value = ''; return; }
      say('Reading ' + file.name + '…');
      readPdfText(file).then(function (text) {
        var r = parseCertificate(text);
        if (!r.gstin) { say('Couldn’t find a GSTIN in this PDF (it may be a scanned copy). Type the details in; the certificate is still saved with the client.', 'bad'); openNew(); return; }
        var sel = scope.querySelector('[data-party]');
        if (sel) {
          var match = $$('option[data-gstin]', sel).filter(function (o) { return o.getAttribute('data-gstin') === r.gstin; })[0];
          if (match) { sel.value = match.value; sel.dispatchEvent(new Event('change', { bubbles: true })); say('Already saved as ' + match.textContent.split(' · ')[0] + ', so that client is selected.', 'good'); return; }
          sel.value = 'new'; sel.dispatchEvent(new Event('change', { bubbles: true }));
        }
        set('name', r.legal || r.trade); set('trade', r.trade || r.legal);
        set('gstin', r.gstin); set('pan', r.gstin.slice(2, 12)); set('state', r.gstin.slice(0, 2));
        set('address', r.address); set('city', r.city);
        say('Read: ' + (r.legal || r.trade || 'name not found') + ' · GSTIN ' + r.gstin + ' · PAN ' + r.gstin.slice(2, 12) + (r.trade && r.legal && r.trade !== r.legal ? ' · Trade name: ' + r.trade : '') + '. Check the details before saving.', 'good');
      }).catch(function (e) {
        say('Couldn’t read this PDF. Type the details in instead.', 'bad');
        if (window.console) console.warn(e);
      });
    });
    function openNew() { var sel = scope.querySelector('[data-party]'); if (sel) { sel.value = 'new'; sel.dispatchEvent(new Event('change', { bubbles: true })); } }
  });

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
      billBox.hidden = isNew || !party.value;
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
    var intra = placeOfSupply() === home, taxable = 0, c = 0, s = 0, ig = 0;
    $$('.line', table).forEach(function (tb) {
      printsAs(tb);
      var amt = Math.round(num(tb.querySelector('[data-qty]').value || 1) * num(tb.querySelector('[data-rate]').value) * 100) / 100;
      var tax = Math.round(amt * num(tb.querySelector('[data-gstsel]').value)) / 100;
      taxable += amt;
      if (intra) { var half = Math.round(tax * 50) / 100; c += half; s += tax - half; } else ig += tax;
    });
    var total = taxable + c + s + ig, t = tds ? Math.round(taxable * num(tds.value)) / 100 : 0;
    out.taxable.textContent = inr(taxable); out.cgst.textContent = inr(c); out.sgst.textContent = inr(s); out.igst.textContent = inr(ig); out.total.textContent = inr(total);
    if (out.tds) { out.tds.textContent = '−' + inr(t); out.net.textContent = inr(total - t); }
    $$('[data-intra]', form).forEach(function (r) { r.hidden = !intra; });
    $$('[data-inter]', form).forEach(function (r) { r.hidden = intra; });
    var why = form.querySelector('[data-why]');
    if (why) why.textContent = party.value ? (intra ? 'Same state as you, so GST is split into CGST and SGST.' : 'Different state from you, so the whole GST is IGST.') : 'Choose who this is for to work out the GST.';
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
    $$('input', tb).forEach(function (i) { i.value = i.hasAttribute('data-qty') ? '1' : (i.name === 'l[sac][]' ? src.querySelector('input[name="l[sac][]"]').value : ''); });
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
