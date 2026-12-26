/* Admin, Theme: the colour wheel, the hex code and the live preview. Saving is an ordinary form. */
(function () {
  'use strict';
  function rgb(h) { return [1, 3, 5].map(function (i) { return parseInt(h.substr(i, 2), 16); }); }
  function hex(s) {
    s = s.trim().replace(/^#/, '').toLowerCase();
    if (/^[0-9a-f]{3}$/.test(s)) s = s.replace(/./g, '$&$&');
    return /^[0-9a-f]{6}$/.test(s) ? '#' + s : '';
  }
  function toHsv(h) {
    var c = rgb(h).map(function (x) { return x / 255; }), x = Math.max.apply(0, c), n = Math.min.apply(0, c), d = x - n, a = 0;
    if (d) a = x === c[0] ? ((c[1] - c[2]) / d + 6) % 6 : x === c[1] ? (c[2] - c[0]) / d + 2 : (c[0] - c[1]) / d + 4;
    return [a * 60, x ? d / x : 0, x];
  }
  function fromHsv(a, s, v) {
    return '#' + [5, 3, 1].map(function (n) { var k = (n + a / 60) % 6; return ('0' + Math.round(255 * (v - v * s * Math.max(0, Math.min(k, 4 - k, 1)))).toString(16)).slice(-2); }).join('');
  }
  function light(h) { return rgb(h).reduce(function (t, c, i) { c /= 255; return t + [.2126, .7152, .0722][i] * (c <= .04045 ? c / 12.92 : Math.pow((c + .055) / 1.055, 2.4)); }, 0); }
  function contrast(a, b) { a = light(a); b = light(b); return (Math.max(a, b) + .05) / (Math.min(a, b) + .05); }
  var loaded = {};
  Array.prototype.forEach.call(document.querySelectorAll('[data-theme-for]'), function (f) {
    function $(s) { return f.querySelector(s); }
    var site = f.getAttribute('data-theme-for') === 'site', wheel = $('[data-th-wheel]'), dot = wheel.firstElementChild, box = $('[data-th-hex]'), sw = $('[data-th-sw]'),
      v = $('[data-th-v]'), bad = $('[data-th-bad]'), warn = $('[data-th-warn]'), font = $('[data-th-font]'), pre = $('.th-pre'), hsv = toHsv(hex(box.value) || '#ec5100');
    function paint(c) {
      sw.style.background = c;
      var r = hsv[0] * Math.PI / 180;
      dot.style.left = 50 + Math.sin(r) * hsv[1] * 50 + '%'; dot.style.top = 50 - Math.cos(r) * hsv[1] * 50 + '%'; dot.style.background = c;
      wheel.style.setProperty('--dim', 1 - hsv[2]);
      wheel.setAttribute('aria-valuenow', Math.round(hsv[0]) % 360); wheel.setAttribute('aria-valuetext', c);
      v.value = Math.round(hsv[2] * 100);
      pre.style.setProperty('--c', c); pre.style.setProperty('--c-on', contrast('#ffffff', c) >= 2.6 ? '#fff' : '#000'); pre.style.setProperty('--c-on2', contrast('#000000', c) >= 4 ? '#000' : '#fff');
      var m = [];
      if (site && contrast(c, '#070707') < 3) m.push('This colour is very dark, so links and headings in it will be hard to see on the website’s black background. A brighter shade works better.');
      if (site && contrast(c, '#f3efe9') < 2) m.push('This colour is very light, so it will be hard to see when a visitor switches the website to its light version.');
      if (!site && contrast(c, '#ffffff') < 2) m.push('This colour is very light, so borders and highlights in it will be hard to see on white.');
      if (!site && contrast(c, '#0c0c0c') < 1.6) m.push('This colour is almost black, so the open page will be hard to spot in the menu.');
      warn.textContent = m.join(' '); warn.hidden = !m.length;
    }
    function set() { var c = fromHsv(hsv[0], hsv[1], hsv[2]); box.value = c; bad.hidden = true; box.setCustomValidity(''); paint(c); }
    function pick(e) {
      var b = wheel.getBoundingClientRect(), x = (e.clientX - b.left) / b.width * 2 - 1, y = (e.clientY - b.top) / b.height * 2 - 1;
      hsv[0] = (Math.atan2(x, -y) * 180 / Math.PI + 360) % 360; hsv[1] = Math.min(1, Math.sqrt(x * x + y * y));
      if (hsv[2] < .06) hsv[2] = 1; // from black, every colour would look the same
      set();
    }
    wheel.addEventListener('pointerdown', function (e) { if (e.button) return; e.preventDefault(); wheel.focus(); wheel.setPointerCapture(e.pointerId); pick(e); });
    wheel.addEventListener('pointermove', function (e) { if (wheel.hasPointerCapture(e.pointerId)) pick(e); });
    wheel.addEventListener('keydown', function (e) {
      var k = { ArrowRight: [3, 0], ArrowLeft: [-3, 0], ArrowUp: [0, .04], ArrowDown: [0, -.04] }[e.key];
      if (!k) return;
      e.preventDefault(); hsv[0] = (hsv[0] + k[0] + 360) % 360; hsv[1] = Math.max(0, Math.min(1, hsv[1] + k[1])); set();
    });
    v.addEventListener('input', function () { hsv[2] = v.value / 100; set(); });
    box.addEventListener('input', function () {
      var c = hex(box.value); box.setCustomValidity(c ? '' : 'Type a code such as #ec5100.'); if (c) { bad.hidden = true; hsv = toHsv(c); paint(c); }
    });
    box.addEventListener('change', function () { var c = hex(box.value); bad.hidden = !!c; if (c) box.value = c; });
    function type() {
      var o = font.options[font.selectedIndex], u = o.getAttribute('data-url');
      if (u && !loaded[u]) { loaded[u] = 1; var l = document.createElement('link'); l.rel = 'stylesheet'; l.href = u; document.head.appendChild(l); }
      pre.style.setProperty('--f', o.getAttribute('data-stack') || "Montserrat,system-ui,sans-serif");
      pre.classList.toggle('orig', !u);
    }
    font.addEventListener('change', type);
    $('[data-th-reset]').addEventListener('click', function (e) { if (!confirm(this.getAttribute('data-th-reset'))) e.preventDefault(); });
    paint(hex(box.value) || '#ec5100'); type();
  });
})();
