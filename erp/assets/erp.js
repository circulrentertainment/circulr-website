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

  // Invoice / bill form
  var form = document.querySelector('.inv-form');
  if (!form) return;
  var home = form.getAttribute('data-home'), body = form.querySelector('[data-lines] tbody');
  var party = form.querySelector('[data-party]'), pos = form.querySelector('[data-pos]'), tds = form.querySelector('[data-tds]');
  var out = {}; $$('[data-o]', form).forEach(function (o) { out[o.getAttribute('data-o')] = o; });

  function placeOfSupply() {
    if (pos.value) return pos.value;
    var o = party.options[party.selectedIndex];
    return (o && o.getAttribute('data-state')) || home;
  }
  function recalc() {
    var intra = placeOfSupply() === home, taxable = 0, c = 0, s = 0, ig = 0;
    $$('tr', body).forEach(function (tr) {
      var amt = Math.round(num(tr.querySelector('[data-qty]').value || 1) * num(tr.querySelector('[data-rate]').value) * 100) / 100;
      var tax = Math.round(amt * num(tr.querySelector('[data-gstsel]').value)) / 100;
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
  function wire(tr) {
    var prod = tr.querySelector('[data-prod]');
    prod.addEventListener('change', function () {
      var o = prod.options[prod.selectedIndex], d = tr.querySelector('input[name="l[description][]"]');
      if (!o || !o.value) return;
      if (!d.value.trim()) d.value = o.getAttribute('data-name') + ' - ';
      if (o.getAttribute('data-sac')) tr.querySelector('input[name="l[sac][]"]').value = o.getAttribute('data-sac');
      tr.querySelector('[data-gstsel]').value = o.getAttribute('data-gst') || '18';
      d.focus(); recalc();
    });
    tr.querySelector('[data-remove]').addEventListener('click', function () {
      if ($$('tr', body).length > 1) tr.parentNode.removeChild(tr);
      else $$('input', tr).forEach(function (i) { i.value = i.hasAttribute('data-qty') ? '1' : ''; });
      recalc();
    });
  }
  $$('tr', body).forEach(wire);
  form.querySelector('[data-add]').addEventListener('click', function () {
    var src = body.querySelector('tr'), tr = src.cloneNode(true);
    $$('input', tr).forEach(function (i) { i.value = i.hasAttribute('data-qty') ? '1' : (i.name === 'l[sac][]' ? src.querySelector('input[name="l[sac][]"]').value : ''); });
    tr.querySelector('[data-prod]').value = '';
    tr.querySelector('[data-gstsel]').value = '18';
    body.appendChild(tr); wire(tr); tr.querySelector('[data-prod]').focus(); recalc();
  });
  form.addEventListener('input', recalc);
  form.addEventListener('change', recalc);
  recalc();
})();
