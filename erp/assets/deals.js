/* The deal form: usual fees fill in, artists can be added, and the margin follows. */
(function () {
  'use strict';
  var f = document.querySelector('form[data-deal]');
  if (!f) return;
  var rows = f.querySelector('[data-dealrows]');
  function num(v) { var x = parseFloat(String(v || '').replace(/[,₹\s]/g, '')); return isFinite(x) ? x : 0; }
  function inr(x) { return (x < 0 ? '−' : '') + '₹' + Math.abs(x).toLocaleString('en-IN', { maximumFractionDigits: 2 }); }
  function all() { return Array.prototype.slice.call(rows.children); }
  function sum(sel) { return all().reduce(function (t, r) { return t + num(r.querySelector(sel).value); }, 0); }
  function show() {
    var a = sum('[data-cf]:not(select):not(option)'), b = sum('[data-af]:not(select):not(option)'), c = num(f.querySelector('[data-oc]').value), left = a - b - c;
    f.querySelector('[data-m=in]').textContent = inr(a);
    f.querySelector('[data-m=out]').textContent = '−' + inr(b);
    f.querySelector('[data-m=left]').textContent = inr(left) + (a > 0 ? ' (' + Math.round(left / a * 100) + '%)' : '');
    all().forEach(function (r) { r.querySelector('.d-name').hidden = !!r.querySelector('[data-dprod]').value; r.querySelector('[data-drop]').hidden = rows.children.length < 2; });
  }
  function wire(r) {
    var s = r.querySelector('[data-dprod]');
    s.addEventListener('change', function () {
      var o = s.options[s.selectedIndex];
      [['input[data-cf]', 'data-cf'], ['input[data-af]', 'data-af']].forEach(function (x) {
        var i = r.querySelector(x[0]), v = o ? o.getAttribute(x[1]) || '' : '';
        if (i.value === '' || i.value === i.getAttribute('data-filled')) { i.value = v; i.setAttribute('data-filled', v); }
      });
      show();
    });
    r.querySelector('[data-drop]').addEventListener('click', function () { if (rows.children.length > 1) { r.remove(); show(); } });
  }
  var blank = rows.firstElementChild.cloneNode(true);
  Array.prototype.forEach.call(blank.querySelectorAll('input'), function (i) { i.value = ''; i.removeAttribute('value'); });
  Array.prototype.forEach.call(blank.querySelectorAll('option[selected]'), function (o) { o.removeAttribute('selected'); });
  all().forEach(wire);
  f.querySelector('[data-dadd]').addEventListener('click', function () {
    var r = blank.cloneNode(true);
    r.querySelector('select').value = '';
    rows.appendChild(r); wire(r); show();
    r.querySelector('select, input').focus();
  });
  f.addEventListener('input', show);
  show();
})();
