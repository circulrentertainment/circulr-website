(function () {
  'use strict';
  var $ = function (s, r) { return (r || document).querySelector(s); }, $$ = function (s, r) { return Array.prototype.slice.call((r || document).querySelectorAll(s)); };
  var on = function (el, e, f) { if (el) el.addEventListener(e, f); };
  var num = function (v) { return parseFloat(String(v).replace(/[,₹\s]/g, '')) || 0; };
  var inr = function (n) { return '₹' + (Math.round(n * 100) / 100).toLocaleString('en-IN'); };

  $$('.tabs .on').forEach(function (t) { t.parentNode.scrollLeft = t.offsetLeft - t.parentNode.offsetLeft - 60; });
  var menu = $('#menu'), mb = $('[data-menu]');
  on(mb, 'click', function () { var o = menu.classList.toggle('open'); mb.setAttribute('aria-expanded', o); if (o) $('a', menu).focus(); });
  on(document, 'keydown', function (e) { if (e.key === 'Escape' && menu && menu.classList.contains('open')) { menu.classList.remove('open'); mb.setAttribute('aria-expanded', 'false'); mb.focus(); } });
  on(document, 'change', function (e) { if (e.target.matches && e.target.matches('[data-auto]')) e.target.form.submit(); });
  on(document, 'submit', function (e) { var q = e.target.getAttribute('data-ask'); if (q && !window.confirm(q)) e.preventDefault(); });
  on(document, 'click', function (e) {
    var b = e.target.closest && e.target.closest('[data-copy],[data-print],[data-select],[data-more],[data-sent]'); if (!b) return;
    if (b.hasAttribute('data-copy')) {
      var t = b.getAttribute('data-copy'), was = b.textContent, ok = function () { b.textContent = 'Copied'; setTimeout(function () { b.textContent = was; }, 1500); };
      var old = function () { var x = document.createElement('textarea'); x.value = t; document.body.appendChild(x); x.select(); try { if (document.execCommand('copy')) ok(); } catch (err) {} x.remove(); };
      if (navigator.clipboard) navigator.clipboard.writeText(t).then(ok, old); else old();
    } else if (b.hasAttribute('data-print')) window.print();
    else if (b.hasAttribute('data-select')) b.select();
    else if (b.hasAttribute('data-more')) { $('.alerts').classList.add('all'); b.remove(); }
    else { var f = $('form.sr'); if (f) { f.contact.value = b.getAttribute('data-sent'); fetch(location.href, { method: 'POST', body: new FormData(f) }); var c = b.closest('tr').querySelector('.chip'); c.textContent = 'Sent today'; c.className = 'chip done'; } }
  });
  $$('.qr[data-qr]').forEach(function (el) { if (!window.qrcode) return; var q = window.qrcode(0, 'M'); q.addData(el.getAttribute('data-qr')); q.make(); el.innerHTML = q.createSvgTag({ cellSize: 5, margin: 2, scalable: true }); });
  on($('[data-filter]'), 'input', function () { var q = this.value.toLowerCase(); $$('.tbl tbody tr', this.closest('.card')).forEach(function (r) { r.hidden = r.textContent.toLowerCase().indexOf(q) < 0; }); });

  // Pipeline: drag a card to another column
  var kan = $('[data-kan]'), held = null;
  if (kan) {
    on(kan, 'dragstart', function (e) { held = e.target.closest('.deal'); e.dataTransfer.effectAllowed = 'move'; e.dataTransfer.setData('text/plain', held.dataset.id); });
    $$('.col', kan).forEach(function (c) {
      on(c, 'dragover', function (e) { e.preventDefault(); c.classList.add('over'); }); on(c, 'dragleave', function () { c.classList.remove('over'); });
      on(c, 'drop', function (e) { e.preventDefault(); c.classList.remove('over'); if (!held || held.parentNode === c) return; $('select', held).value = c.dataset.stage; $('form', held).submit(); });
    });
  }

  // Proposal lines
  var lines = $('[data-lines]');
  if (lines) {
    var form = lines.closest('form'), count = $$('tbody tr', lines).length;
    var sum = function () {
      var t = 0; $$('tbody tr', lines).forEach(function (r) {
        var g = function (k) { return $('[name^="l[' + k + ']"]', r); }, off = g('off').checked, v = Math.max(1, num(g('qty').value)) * Math.max(1, num(g('times').value)) * num(g('price').value), o = g('asset_id').selectedOptions[0];
        $('[data-sum]', r).textContent = inr(v); r.classList.toggle('off', off); if (!off) t += v; g('name').hidden = !!g('asset_id').value;
        var need = num(g('qty').value) * num(g('times').value); if (r.dataset.fresh) $('[data-warn]', r).textContent = o && o.dataset.free !== undefined && need > num(o.dataset.free) ? 'Only ' + Math.max(0, num(o.dataset.free)) + ' free' : '';
      }); $('[data-total]', form).textContent = inr(Math.max(0, t - num(form.discount.value)));
    };
    on(form, 'input', sum);
    on(form, 'change', function (e) { if (e.target.matches('[data-asset]')) { var r = e.target.closest('tr'), o = e.target.selectedOptions[0]; r.dataset.fresh = 1; if (o.dataset.price) { $('[name^="l[price]"]', r).value = o.dataset.price; $('[name^="l[times]"]', r).value = o.dataset.times; } } sum(); });
    on($('[data-add]', form), 'click', function () { var w = document.createElement('tbody'); w.innerHTML = $('[data-row]', form).innerHTML.replace(/__/g, String(100 + count++)); $('tbody', lines).appendChild(w.firstElementChild); });
  }

  // Signature
  var cv = $('[data-sign]');
  if (cv) {
    var g = cv.getContext('2d'), down = false, drawn = false; g.lineWidth = 2.6; g.lineCap = g.lineJoin = 'round'; g.strokeStyle = '#17130f';
    var at = function (e) { var b = cv.getBoundingClientRect(); return [(e.clientX - b.left) * cv.width / b.width, (e.clientY - b.top) * cv.height / b.height]; };
    on(cv, 'pointerdown', function (e) { down = true; cv.setPointerCapture(e.pointerId); g.beginPath(); g.moveTo.apply(g, at(e)); e.preventDefault(); });
    on(cv, 'pointermove', function (e) { if (down) { drawn = true; g.lineTo.apply(g, at(e)); g.stroke(); } }); on(cv, 'pointerup', function () { down = false; }); on(cv, 'pointercancel', function () { down = false; });
    on($('[data-clear]'), 'click', function () { g.clearRect(0, 0, cv.width, cv.height); drawn = false; }); on(cv.closest('form'), 'submit', function () { this.sign_img.value = drawn ? cv.toDataURL('image/png') : ''; });
  }

  // Cue
  var cue = $('#cue');
  if (cue) {
    var log = $('[data-log]', cue), f = $('form.say', cue);
    var add = function (t, me) { var d = document.createElement('div'); d.className = 'msg' + (me ? ' me' : ''); var p = document.createElement('p'); p.textContent = t; d.appendChild(p); log.appendChild(d); log.scrollTop = log.scrollHeight; return d; };
    var send = function (o) { var b = new FormData(f); b.delete('text'); Object.keys(o).forEach(function (k) { b.set(k, o[k]); }); return fetch(location.href, { method: 'POST', body: b, headers: { Accept: 'application/json' } }).then(function (r) { if (!r.ok) throw 0; return r.json(); }); };
    var show = function (a) {
      if (a.post) { var h = document.createElement('form'); h.method = 'post'; a.post._csrf = f._csrf.value; Object.keys(a.post).forEach(function (k) { var i = document.createElement('input'); i.type = 'hidden'; i.name = k; i.value = a.post[k]; h.appendChild(i); }); document.body.appendChild(h); h.submit(); return; }
      var d = add(a.text); if (a.list && a.list.length) { var u = document.createElement('ul'); a.list.forEach(function (x) { var l = document.createElement('li'); l.textContent = x; u.appendChild(l); }); d.appendChild(u); }
      var row = document.createElement('div'); row.className = 'acts';
      if (a.do) { var b = document.createElement('button'); b.className = 'btn sm pri'; b.type = 'button'; b.textContent = a.do.label; b.onclick = function () { b.disabled = true; send({ do: 'cue_do', job: a.do.job, args: JSON.stringify(a.do.args) }).then(show, bad); }; row.appendChild(b); }
      (a.links || []).forEach(function (l) { var x = document.createElement('a'); x.className = 'btn sm'; x.href = l[1]; x.textContent = l[0]; row.appendChild(x); }); if (row.children.length) d.appendChild(row); log.scrollTop = log.scrollHeight;
    };
    var bad = function () { add('I couldn’t reach the server. Reload the page and try again.'); };
    var ask = function (t) { add(t, true); send({ do: 'cue', text: t }).then(show, bad); };
    on(f, 'submit', function (e) { e.preventDefault(); var t = f.text.value.trim(); if (t) { f.text.value = ''; ask(t); } }); $$('[data-say]', cue).forEach(function (b) { on(b, 'click', function () { ask(b.textContent); }); });
  }
})();
