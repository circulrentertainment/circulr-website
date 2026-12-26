/* Prices from the quote sheets: choose the artist and the work, and the rate fills in. A rate somebody typed is never replaced, unless they tap a price. */
(function () {
  'use strict';
  var box = document.querySelector('[data-prices]');
  if (!box) return;
  var D = JSON.parse(box.getAttribute('data-prices')), P = D.p, SAME = { 'College Fest': 'College Show' };
  function inr(n) { return '₹' + Number(n).toLocaleString('en-IN', { maximumFractionDigits: 2 }); }
  function num(v) { var x = parseFloat(String(v || '').replace(/[,₹\s]/g, '')); return isFinite(x) ? x : 0; }
  function parts(row) {
    var who = row.querySelector('[data-prod],[data-dprod]'), sel = row.querySelector('[data-worksel],[data-dwork]'), typed = row.querySelector('input[data-work]');
    var o = who.options[who.selectedIndex];
    return { o: o, id: who.value, name: o ? o.getAttribute('data-name') || o.text : '', sel: sel, typed: typed, work: (typed ? typed.value : sel.value).trim(), rate: row.querySelector('input[data-rate],input[data-cf]'), out: row.querySelector('[data-fees]') };
  }
  function price(x) { var w = SAME[x.work] || x.work; return (P[x.id] || []).filter(function (e) { return e[0] === w; })[0]; }
  function set(x, v) { x.rate.value = v; x.rate.setAttribute('data-filled', v); x.rate.dispatchEvent(new Event('input', { bubbles: true })); }
  function paint(row) {
    var x = parts(row), list = P[x.id] || [], hit = price(x), w = SAME[x.work] || x.work;
    var none = x.id && x.id !== 'new' && !hit && D.works.indexOf(w) >= 0, key = JSON.stringify([x.id, w, x.rate.value]);
    if (x.out.getAttribute('data-key') === key && x.out.wired) return;
    x.out.setAttribute('data-key', key); x.out.wired = true;
    x.out.textContent = '';
    x.out.hidden = !list.length && !none;
    if (x.out.hidden) return;
    if (list.length) {
      var h = document.createElement('span'); h.className = 'qfees-h'; h.textContent = 'From your quote sheets'; x.out.appendChild(h);
      list.forEach(function (e) {
        var b = document.createElement('button'), on = hit === e && num(x.rate.value) === e[1], a = document.createElement('span'), c = document.createElement('b');
        b.type = 'button'; b.className = 'qfee' + (on ? ' on' : ''); b.setAttribute('aria-pressed', on);
        a.textContent = e[0]; c.textContent = inr(e[1]); b.appendChild(a); b.appendChild(c);
        b.addEventListener('click', function () {
          var y = parts(row);
          if (y.typed) { y.typed.value = e[0]; y.typed.hidden = true; }
          y.sel.value = e[0];
          set(y, String(e[1])); paint(row);
          var again = row.querySelector('.qfee.on'); if (again) again.focus();
        });
        x.out.appendChild(b);
      });
    }
    if (none) {
      var p = document.createElement('p'); p.textContent = 'No ' + w + ' price for ' + x.name + ' on your quote sheets yet.' + (x.rate.value && x.rate.value === x.rate.getAttribute('data-filled') ? ' This is their usual fee.' : '');
      x.out.appendChild(p);
    }
  }
  function all() { Array.prototype.forEach.call(box.children, paint); }
  box.addEventListener('change', function (e) {
    if (!e.target.matches('[data-prod],[data-dprod],[data-worksel],[data-dwork],[data-work]')) return;
    var row = e.target.closest('.line,.d-row'), x = parts(row), hit = price(x);
    if (x.id && x.id !== 'new' && (x.rate.value.trim() === '' || x.rate.value === x.rate.getAttribute('data-filled'))) {
      var v = hit ? String(hit[1]) : (x.o.getAttribute('data-fee') || x.o.getAttribute('data-cf') || '');
      if (v !== x.rate.value) set(x, v);
    }
    paint(row);
  });
  box.addEventListener('input', function (e) { var r = e.target.closest('.line,.d-row'); if (r) paint(r); });
  box.addEventListener('click', function () { setTimeout(all, 0); });
  new MutationObserver(all).observe(box, { childList: true }); // lines added or removed
  all();
})();
