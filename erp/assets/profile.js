/* One-page artist profiles: fits the page, turns it into a real PDF in the browser, and keeps the PDF in the ERP for emails. */
(function () {
  'use strict';
  var W = 595.28, H = 841.89, V = (document.currentScript.src.split('?')[1] || '');

  // ---------- fitting the name and the text ----------
  function fit(pf) {
    var MM = pf.offsetWidth / 210, h = pf.querySelector('[data-pf-name]'), full = h.dataset.full || (h.dataset.full = h.textContent.trim()), room = 183 * MM;
    function size(lines, most) {
      h.textContent = '';
      lines.forEach(function (l, i) { if (i) h.appendChild(document.createElement('br')); h.appendChild(document.createTextNode(l)); });
      h.style.fontSize = '50pt';
      return Math.min(most, 50 * room / h.offsetWidth);
    }
    var words = full.split(/\s+/), best = [full], pt = size([full], 73.8), i, two, s;
    if (pt < 56 && words.length > 1) {
      pt = 0;
      for (i = 1; i < words.length; i++) {
        two = [words.slice(0, i).join(' '), words.slice(i).join(' ')];
        s = size(two, 62);
        if (s > pt + 0.1) { pt = s; best = two; }
      }
    }
    size(best, 99);
    h.style.fontSize = pt.toFixed(1) + 'pt';
    pf.classList.toggle('two', best.length > 1);
    var b = pf.querySelector('[data-pf-body]'), over;
    s = 1;
    do { pf.style.setProperty('--s', s.toFixed(2)); over = b.scrollHeight > b.clientHeight + 1; s -= 0.03; } while (over && s >= 0.72);
    return !over;
  }
  var FONTS = ['PfA-700', 'PfA-900', 'PfM-500', 'PfM-600', 'PfM-700'], FILES = { PfA: 'archivo', PfM: 'montserrat' };
  function fonts() { return Promise.all(FONTS.map(function (f) { return document.fonts.load(f.slice(4) + ' 20px ' + f.slice(0, 3)); })); }

  // ---------- making the PDF: the page is laid out by the browser, then drawn at the same places ----------
  var tools = null;
  function script(src) { return new Promise(function (ok, no) { var s = document.createElement('script'); s.src = '/erp/assets/pf/' + src + '?' + V; s.onload = ok; s.onerror = no; document.head.appendChild(s); }); }
  function bytes(u) { return fetch(u).then(function (r) { if (!r.ok) throw new Error(u); return r.arrayBuffer(); }); }
  function load() {
    if (!tools) {
      tools = Promise.all([script('pdf-lib.min.js'), script('fontkit.umd.min.js'), fonts()].concat(FONTS.map(function (f) { return bytes('/erp/assets/pf/' + FILES[f.slice(0, 3)] + '-' + f.slice(4) + '.ttf?' + V); }), [bytes('/img/circulr-wordmark.png')]))
        .then(function (r) { return { fonts: r.slice(3, 3 + FONTS.length), logo: r[3 + FONTS.length] }; });
      tools.catch(function () { tools = null; });
    }
    return tools;
  }
  function photo(pf) { // the picture with its shading, as one JPG
    var c = document.createElement('canvas'), g = c.getContext('2d'), img = pf.querySelector('[data-pf-img]'), cs = getComputedStyle(pf);
    c.width = 1300; c.height = Math.round(1300 * 182 / 210);
    g.fillStyle = '#1a1a1a'; g.fillRect(0, 0, c.width, c.height);
    if (img) {
      var x = parseFloat(cs.getPropertyValue('--x')) / 100, y = parseFloat(cs.getPropertyValue('--y')) / 100, z = parseFloat(cs.getPropertyValue('--z'));
      var k = Math.max(c.width / img.naturalWidth, c.height / img.naturalHeight), w = img.naturalWidth * k, h = img.naturalHeight * k;
      g.imageSmoothingQuality = 'high';
      g.save(); g.translate(x * c.width, y * c.height); g.scale(z, z); g.translate(-x * c.width, -y * c.height);
      g.drawImage(img, (c.width - w) * x, (c.height - h) * y, w, h); g.restore();
    }
    var l = g.createLinearGradient(0, 0, 0, c.height), t = pf.classList.contains('two') ? [92, 140, 174] : [108, 148, 181];
    [[0, 0.62], [40, 0], [t[0], 0], [t[1], 0.72], [t[2], 1], [182, 1]].forEach(function (s) { l.addColorStop(s[0] / 182, 'rgba(0,0,0,' + s[1] + ')'); });
    g.fillStyle = l; g.fillRect(0, 0, c.width, c.height);
    return new Promise(function (ok, no) { c.toBlob(function (b) { b ? b.arrayBuffer().then(ok, no) : no(new Error('photo')); }, 'image/jpeg', 0.84); });
  }
  function make(html) {
    var off = document.createElement('div');
    off.className = 'pf-off'; off.setAttribute('aria-hidden', 'true'); off.innerHTML = html;
    document.body.appendChild(off);
    var pf = off.querySelector('.pf'), img = pf.querySelector('[data-pf-img]');
    pf.querySelectorAll('[data-pf-name]').forEach(function (h) { h.removeAttribute('data-full'); h.innerHTML = h.innerHTML.replace(/<br>/g, ' '); });
    return Promise.all([load(), img ? img.decode() : null]).then(function (r) {
      var L = window.PDFLib, box, k;
      fit(pf);
      box = pf.getBoundingClientRect(); k = W / box.width;
      return Promise.all([L.PDFDocument.create(), photo(pf)]).then(function (d) {
        var doc = d[0];
        doc.registerFontkit(window.fontkit);
        doc.setTitle(pf.querySelector('[data-pf-name]').dataset.full + ' - Circulr Entertainment'); doc.setAuthor('Circulr Entertainment'); doc.setCreator('Circulr Entertainment'); doc.setProducer('Circulr Entertainment');
        return Promise.all([doc.embedJpg(d[1]), doc.embedPng(r[0].logo)].concat(r[0].fonts.map(function (f) { return doc.embedFont(f, { subset: true, features: { liga: false, clig: false } }); }))).then(function (e) {
          var page = doc.addPage([W, H]), F = {}, links = [], ctx = document.createElement('canvas').getContext('2d');
          FONTS.forEach(function (f, i) { F[f] = { font: e[2 + i], has: new Set(e[2 + i].getCharacterSet()) }; });
          function at(q) { return { x: (q.left - box.left) * k, y: H - (q.bottom - box.top) * k, width: q.width * k, height: q.height * k }; }
          function rgb(s) { var m = s.match(/[\d.]+/g).map(Number); return L.rgb(m[0] / 255, m[1] / 255, m[2] / 255); }
          page.drawRectangle({ x: 0, y: 0, width: W, height: H, color: L.rgb(0, 0, 0) });
          page.drawImage(e[0], at(pf.querySelector('.ph').getBoundingClientRect()));
          page.drawImage(e[1], at(pf.querySelector('.logo').getBoundingClientRect()));
          page.drawRectangle(Object.assign(at(pf.querySelector('.ft').getBoundingClientRect()), { color: L.rgb(236 / 255, 81 / 255, 0) }));
          var b = at(pf.querySelector('[data-pf-body]').getBoundingClientRect());
          page.drawRectangle({ x: b.x, y: b.y + b.height - 0.7, width: b.width, height: 0.7, color: L.rgb(0.29, 0.29, 0.29) });
          var walk = document.createTreeWalker(pf, NodeFilter.SHOW_TEXT), n, range = document.createRange();
          while ((n = walk.nextNode())) {
            if (!n.textContent.trim()) continue;
            var cs = getComputedStyle(n.parentElement), px = parseFloat(cs.fontSize), f = F[cs.fontFamily.replace(/["']/g, '').slice(0, 3) + '-' + cs.fontWeight], big = px > 24, re = big ? /\S/gu : /\S+/gu, m;
            ctx.font = cs.fontWeight + ' ' + px + 'px ' + cs.fontFamily;
            var up = ctx.measureText('H').fontBoundingBoxAscent, down = ctx.measureText('H').fontBoundingBoxDescent;
            while ((m = re.exec(n.textContent))) {
              range.setStart(n, m.index); range.setEnd(n, m.index + m[0].length);
              // A long word can wrap; then it is drawn letter by letter
              if (!big && range.getClientRects().length > 1) { re = /\S/gu; re.lastIndex = m.index; big = true; continue; }
              var q = range.getBoundingClientRect(), t = (cs.textTransform === 'uppercase' ? m[0].toUpperCase() : m[0]).split('');
              t = Array.from(t.join('')).filter(function (c) { return f.has.has(c.codePointAt(0)); }).join('');
              if (!t || !q.width) continue;
              var s = px * k, base = q.top + (q.height - up - down) / 2 + up, gap = big ? 0 : (q.width * k - f.font.widthOfTextAtSize(t, s)) / Array.from(t).length;
              page.pushOperators(L.pushGraphicsState(), L.setCharacterSpacing(gap));
              page.drawText(t, { x: (q.left - box.left) * k, y: H - (base - box.top) * k, size: s, font: f.font, color: rgb(cs.color) });
              page.pushOperators(L.popGraphicsState());
            }
          }
          pf.querySelectorAll('a[href]').forEach(function (a) {
            Array.prototype.forEach.call(a.getClientRects(), function (q) {
              var c = at(q);
              links.push(doc.context.register(doc.context.obj({ Type: 'Annot', Subtype: 'Link', Rect: [c.x, c.y, c.x + c.width, c.y + c.height], Border: [0, 0, 0], A: { Type: 'Action', S: 'URI', URI: L.PDFString.of(a.getAttribute('href')) } })));
            });
          });
          page.node.set(L.PDFName.of('Annots'), doc.context.obj(links));
          return doc.save();
        });
      });
    }).then(function (o) { off.remove(); return new Blob([o], { type: 'application/pdf' }); }, function (e) { off.remove(); throw e; });
  }

  // ---------- keeping it in the ERP, for emails ----------
  var token = document.querySelector('input[name=_csrf]');
  function send(id, o) {
    var d = new FormData();
    d.append('_csrf', token ? token.value : '');
    Object.keys(o).forEach(function (k) { if (o[k] instanceof Blob) d.append(k, o[k], k === 'pdf' ? 'profile.pdf' : 'photo.jpg'); else d.append(k, o[k]); });
    return fetch('/erp/?p=outreach_profile_pdf' + (id ? '&id=' + id : ''), { method: 'POST', body: d }).then(function (r) { return r.json(); });
  }
  function keep(id) {
    return fetch('/erp/?p=outreach_profile_pdf&part=1&id=' + id).then(function (r) { return r.json(); }).then(function (o) {
      if (!o.ok) throw new Error('gone');
      if (o.state !== 'make') return o.state;
      return make(o.html).then(function (b) { return send(id, { act: 'keep', mark: o.mark, pdf: b }); }).then(function (r) { if (!r.ok) throw new Error(r.why || 'not kept'); return 'ready'; });
    });
  }
  window.CirculrProfile = { make: make, keep: keep };

  document.querySelectorAll('[data-pf-keep]').forEach(function (box) { // refreshes the emailed PDF when anything on it has changed
    var go = document.querySelectorAll('[data-pf-wait]'), was = [], say = function (s) { box.querySelectorAll('[data-pf-say]').forEach(function (e) { e.hidden = e.dataset.pfSay !== s; }); var c = document.querySelector('[data-pf-chip]'); if (c && s === 'ready') { c.textContent = 'PDF ready'; c.className = 'chip s-paid'; } };
    if (box.dataset.pfState !== 'make') return;
    go.forEach(function (b) { was.push(b.disabled); b.disabled = true; });
    keep(box.dataset.pfKeep).then(say, function (e) { if (window.console) console.warn(e); say('fail'); }).then(function () { go.forEach(function (b, i) { b.disabled = was[i]; }); });
  });

  // ---------- many at once, and loading a profiles file ----------
  var many = document.querySelector('[data-pf-many]');
  if (many) {
    var out = many.querySelector('[data-pf-out]'), all = many.querySelector('[data-pf-all]'), pack = many.querySelector('[data-pf-pack]'), busy = false;
    window.addEventListener('beforeunload', function (e) { if (busy) e.preventDefault(); });
    var run = function (list, one, done) {
      var bad = [], n = 0;
      busy = true; all.disabled = pack.disabled = true;
      return list.reduce(function (p, x) {
        return p.then(function () { out.textContent = 'Working on ' + (++n) + ' of ' + list.length + ': ' + x.name + '. Keep this page open.'; return one(x); }).catch(function (e) { if (window.console) console.warn(x.name, e); bad.push(x.name + (e && e.why ? ' (' + e.why + ')' : '')); });
      }, Promise.resolve()).then(function () { busy = false; all.disabled = pack.disabled = false; out.textContent = done(list.length - bad.length) + (bad.length ? ' Not done: ' + bad.join(', ') + '.' : '') + ' Refresh the page to see them.'; });
    };
    all.addEventListener('click', function () {
      var list = JSON.parse(all.dataset.pfAll);
      if (!list.length) { out.textContent = 'Every artist with a photo already has an up-to-date PDF.'; return; }
      run(list, function (x) { return keep(x.id); }, function (k) { return k + ' made.'; });
    });
    pack.addEventListener('change', function () {
      var f = pack.files[0];
      if (!f) return;
      f.text().then(function (t) { var o = JSON.parse(t); if (o.type !== 'circulr-profiles' || !Array.isArray(o.artists)) throw 0; return o.artists; }).then(function (l) {
        return run(l, function (x) {
          var pic = x.photo; x = Object.assign({}, x); delete x.photo;
          return (pic ? blob(pic) : Promise.resolve(null)).then(function (b) { var o = { act: 'load', one: JSON.stringify(x) }; if (b) o.photo = b; return send(0, o); }).then(function (r) {
            if (!r.ok) throw r;
            if (r.state === 'none') throw { why: 'needs a photo' };
            return keep(r.id);
          });
        }, function (k) { return k + ' ready.'; });
      }, function () { out.textContent = 'That isn’t a Circulr profiles file.'; }).then(function () { pack.value = ''; });
    });
  }
  var auto = document.querySelector('[data-pf-auto]');
  if (auto) { // PDFs that went out of date are made again while a page is open. Leaving early is fine: the rest are made next time.
    var todo = JSON.parse(auto.dataset.pfAuto), made = 0, missed = [];
    todo.reduce(function (p, x, i) {
      return p.then(function () { auto.textContent = 'Updating profile PDFs with the latest details: ' + (i + 1) + ' of ' + todo.length + '. You can keep working.'; return keep(x.id); }).then(function () { made++; }, function (e) { if (window.console) console.warn(x.name, e); missed.push(x.name); });
    }, Promise.resolve()).then(function () { auto.textContent = made + (made === 1 ? ' profile PDF is' : ' profile PDFs are') + ' up to date.' + (missed.length ? ' Not done: ' + missed.join(', ') + '. They’re tried again on the next page you open.' : ''); });
  }
  function blob(b64) { var s = atob(b64), u = new Uint8Array(s.length), i; for (i = 0; i < s.length; i++) u[i] = s.charCodeAt(i); return Promise.resolve(new Blob([u], { type: 'image/jpeg' })); }

  // ---------- the edit page ----------
  var pf = document.querySelector('.pf-prev [data-pf]'), form = document.querySelector('[data-pf-form]');
  if (!pf || !form) return;
  var long = document.querySelector('[data-pf-long]');
  fonts().then(function () { long.hidden = fit(pf); }, function () { long.hidden = fit(pf); });
  ['x', 'y', 'z'].forEach(function (k) {
    form.elements[k].addEventListener('input', function () { pf.style.setProperty('--' + k, k === 'z' ? this.value / 100 : this.value + '%'); });
  });
  var cat = form.querySelector('[data-pf-cat]'), dirty = false;
  form.addEventListener('input', function () { dirty = true; });
  if (cat) cat.addEventListener('change', function () {
    if (!cat.value) return;
    form.querySelectorAll('[data-cats]').forEach(function (c) { c.checked = c.getAttribute('data-cats').split('|').indexOf(cat.value) > -1; });
  });
  var down = document.querySelector('[data-pf-down]');
  if (down) down.addEventListener('click', function () {
    var was = down.textContent;
    if (dirty && !window.confirm('Your latest changes aren’t saved, so they won’t be in the PDF. Download it anyway?')) return;
    down.disabled = true; down.textContent = 'Making the PDF…';
    make(down.dataset.html).then(function (b) {
      var a = document.createElement('a');
      if (window.circulrSave) return window.circulrSave(b, down.dataset.pfDown + '.pdf');
      a.href = URL.createObjectURL(b); a.download = down.dataset.pfDown + '.pdf'; a.click();
    }, function (e) { if (window.console) console.warn(e); window.alert('The PDF couldn’t be made. Refresh the page and try again.'); }).then(function () { down.disabled = false; down.textContent = was; });
  });

  // ---------- the photo: a PDF becomes a picture, and a very large one is made smaller before it uploads ----------
  var file = form.elements.photo, note = form.querySelector('[data-pf-note]'), wait = null;
  function say(t, bad) { note.textContent = t; note.classList.toggle('bad', !!bad); }
  function show(c, b) {
    var img = pf.querySelector('[data-pf-img]');
    if (!img) { img = document.createElement('img'); img.setAttribute('data-pf-img', ''); img.alt = ''; pf.querySelector('.ph').appendChild(img); }
    img.src = URL.createObjectURL(b);
    say(c.width < 1000 ? 'This photo is only ' + c.width + ' pixels wide, so it will look soft. Use a larger one if you can.' : 'Looks good. Save to keep it.', c.width < 1000);
  }
  function put(src, w, h) {
    var k = Math.min(1, 2000 / Math.max(w, h)), c = document.createElement('canvas'), g = c.getContext('2d');
    c.width = Math.round(w * k); c.height = Math.round(h * k);
    g.fillStyle = '#000'; g.fillRect(0, 0, c.width, c.height); g.imageSmoothingQuality = 'high';
    g.drawImage(src, 0, 0, c.width, c.height);
    return new Promise(function (ok, no) {
      c.toBlob(function (b) {
        if (!b) return no();
        var dt = new DataTransfer();
        dt.items.add(new File([b], 'photo.jpg', { type: 'image/jpeg' }));
        file.files = dt.files;
        show(c, b);
        ok();
      }, 'image/jpeg', 0.9);
    });
  }
  function read(f) {
    if (/\.pdf$/i.test(f.name) || f.type === 'application/pdf') return window.CirculrRead.pdfPageCanvas(f).then(function (c) { return put(c, c.width, c.height); });
    return new Promise(function (ok, no) {
      var i = new Image();
      i.onload = function () { put(i, i.naturalWidth, i.naturalHeight).then(ok, no); };
      i.onerror = no;
      i.src = URL.createObjectURL(f);
    });
  }
  file.addEventListener('change', function () {
    var f = file.files && file.files[0];
    if (!f || !window.DataTransfer) return;
    say('Getting the photo ready…');
    var mine = wait = read(f).catch(function () { file.value = ''; say('That file couldn’t be opened. Try a JPG or PNG.', true); }).then(function () { if (wait === mine) wait = null; });
  });
  form.addEventListener('submit', function (e) { if (wait) { e.preventDefault(); say('Still getting the photo ready. Try again in a moment.'); } });
})();
