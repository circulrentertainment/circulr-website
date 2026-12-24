// Reads a contract on this device: PDF text, or OCR for scans, then finds the promises in it by fixed rules.
(function () {
  'use strict';
  var box = document.getElementById('reader'), $ = function (s) { return box.querySelector(s); }, J = function (k) { return JSON.parse(box.getAttribute('data-' + k)); };
  var A = J('assets'), P = J('partners'), CATS = J('cats'), FREQS = J('freqs'), stat = $('[data-status]'), text = $('[data-text]'), out = $('[data-result]'), form = out.querySelector('form'), file = null, B = '/erp-sponsorships/assets/';
  var say = function (t) { stat.textContent = t; }, el = function (t, c, x) { var e = document.createElement(t); if (c) e.className = c; if (x) e.textContent = x; return e; };

  function ocr(canvas, label) {
    var load = window.Tesseract ? Promise.resolve() : new Promise(function (ok, bad) { var s = el('script'); s.src = B + 'ocr/tesseract.min.js'; s.onload = ok; s.onerror = bad; document.head.appendChild(s); });
    return load.then(function () { return window.Tesseract.createWorker('eng', 1, { workerPath: B + 'ocr/worker.min.js', corePath: B + 'ocr', langPath: B + 'ocr', workerBlobURL: false, gzip: false, logger: function (m) { if (m.status === 'recognizing text') say(label + ' ' + Math.round(m.progress * 100) + '%'); } }); })
      .then(function (w) { return w.recognize(canvas).then(function (r) { w.terminate(); return r.data.text || ''; }, function (e) { w.terminate(); throw e; }); });
  }
  function image(f) {
    return new Promise(function (ok, bad) { var u = URL.createObjectURL(f), i = new Image(); i.onload = function () { var k = Math.min(1, 2400 / Math.max(i.naturalWidth, i.naturalHeight)), c = el('canvas'); c.width = i.naturalWidth * k; c.height = i.naturalHeight * k; var g = c.getContext('2d'); g.fillStyle = '#fff'; g.fillRect(0, 0, c.width, c.height); g.drawImage(i, 0, 0, c.width, c.height); URL.revokeObjectURL(u); ok(c); }; i.onerror = bad; i.src = u; });
  }
  async function pdf(f) {
    var lib = await import(B + 'pdfjs/pdf.min.js'); lib.GlobalWorkerOptions.workerSrc = B + 'pdfjs/pdf.worker.min.js';
    var doc = await lib.getDocument({ data: new Uint8Array(await f.arrayBuffer()), isEvalSupported: false, disableFontFace: true, useSystemFonts: false, enableXfa: false }).promise, all = '';
    for (var n = 1; n <= Math.min(doc.numPages, 40); n++) {
      say('Reading page ' + n + ' of ' + doc.numPages); var pg = await doc.getPage(n), c = await pg.getTextContent(), y = null, t = '';
      c.items.forEach(function (i) { if (y !== null && Math.abs(i.transform[5] - y) > 4) t += '\n'; else if (t && !/\s$/.test(t)) t += ' '; t += i.str; y = i.transform[5]; });
      if (t.replace(/\s/g, '').length < 40) { var v = pg.getViewport({ scale: 2 }), cv = el('canvas'); cv.width = v.width; cv.height = v.height; await pg.render({ canvasContext: cv.getContext('2d'), viewport: v }).promise; t = await ocr(cv, 'Reading the scan on page ' + n); }
      all += t + '\n';
    }
    return all;
  }
  async function take(f) {
    file = f; if (!/\.(pdf|jpe?g|png)$/i.test(f.name)) return say('Use a PDF, JPG or PNG file.'); if (f.size > 8388608) return say('That file is larger than 8 MB.');
    try { say('Opening the file'); text.value = /\.pdf$/i.test(f.name) ? await pdf(f) : await ocr(await image(f), 'Reading the picture'); find(); } catch (e) { say('That file couldn’t be read. Paste the text below instead.'); }
  }

  var WORDS = { one: 1, two: 2, three: 3, four: 4, five: 5, six: 6, seven: 7, eight: 8, nine: 9, ten: 10, twelve: 12, twenty: 20, single: 1 };
  var KEYS = [['Naming', /title (sponsor|rights)|naming right|named after|presented by|powered by|associate sponsor/i, 'Title or naming right'], ['Hospitality', /\b(seats?|tickets?|passes|hospitality|tables? for|skybox|lounge|invitations?|meet and greet)\b/i, 'Hospitality seats'], ['Activation', /\b(stalls?|sampling|booths?|activation|half-?time|contests?|games?|kiosks?)\b/i, 'Activation on site'],
    ['Digital', /\b(reels?|posts?|stor(y|ies)|instagram|facebook|youtube|newsletters?|e-?mailers?|website|social media|app)\b/i, 'Social media or digital'], ['Content', /\b(host mention|shout-?outs?|announcements?|interviews?|videos?|photo ?shoot|podcast)\b/i, 'Content or mention'], ['Branding', /\b(logos?|led|banners?|backdrops?|photo wall|standees?|signage|arch|tent cards?|flyers?|posters?|brand(ing|ed)|merchandise)\b/i, 'Branding']];
  var SKIP = /\b(pays?|fee|gst|tds|terminat|governing|jurisdiction|confidential|indemn|liabilit|force majeure|arbitrat|notice period|insurance|warrant)/i, MONTH = 'jan|feb|mar|apr|may|jun|jul|aug|sep|oct|nov|dec';
  function dates(t) {
    var o = [], m, r = new RegExp('(\\d{1,2})(?:st|nd|rd|th)?[\\s,]+(' + MONTH + ')[a-z]*\\.?[\\s,]+(20\\d\\d)|(' + MONTH + ')[a-z]*\\.?\\s+(\\d{1,2})(?:st|nd|rd|th)?,?\\s+(20\\d\\d)|(\\d{1,2})[/.-](\\d{1,2})[/.-](20\\d\\d)', 'gi'), mi = function (s) { return MONTH.split('|').indexOf(s.toLowerCase()) + 1; };
    while ((m = r.exec(t))) { var d = m[1] ? [m[3], mi(m[2]), m[1]] : m[4] ? [m[6], mi(m[4]), m[5]] : [m[9], m[8], m[7]]; if (+d[1] < 13 && +d[2] < 32) o.push(d[0] + '-' + ('0' + d[1]).slice(-2) + '-' + ('0' + d[2]).slice(-2)); } return o;
  }
  function amount(t) { var m, best = 0, r = /(?:₹|rs\.?|inr)\s*([\d,]+(?:\.\d+)?)\s*(lakhs?|lacs?|crores?|cr\b)?/gi; while ((m = r.exec(t))) { var v = parseFloat(m[1].replace(/,/g, '')) * (m[2] ? (/^l/i.test(m[2]) ? 1e5 : 1e7) : 1); if (v > best) best = v; } return best; }
  function clauses(t) {
    var o = [], cur = null, head = ''; t.split(/\n+/).forEach(function (l) {
      l = l.trim(); if (!l) return; var m = l.match(/^(?:clause\s+)?(\d{1,2}(?:\.\d{1,2}){0,2}|\(?[a-z]\)|[•\-–*])[.)]?\s+(.*)$/i);
      if (m) { var no = m[1].replace(/[()]/g, ''); if (/^\d+$/.test(no) && m[2].length < 60 && !/[.;]$/.test(m[2])) { head = no; cur = null; return; } if (/^[a-z]$/i.test(no)) no = head ? head + ' (' + no + ')' : no; if (/^[•\-–*]$/.test(no)) no = head; o.push(cur = { no: no, t: m[2] }); if (/^\d+$/.test(no)) head = no; }
      else if (cur) cur.t += ' ' + l; else o.push(cur = { no: head, t: l });
    }); var s = []; o.forEach(function (c) { c.t.split(/(?<=[.;])\s+(?=[A-Z])/).forEach(function (x) { if (x.length > 12) s.push({ no: c.no, t: x.trim() }); }); }); return s;
  }
  function right(c) {
    var t = c.t; if (SKIP.test(t) && !/\b(logo|seats?|reels?|stall)\b/i.test(t)) return null; var k = KEYS.filter(function (x) { return x[1].test(t); })[0]; if (!k) return null;
    var sure = 1, freq = /per month|every month|each month|monthly|a month/i.test(t) ? 'month' : /per event|every event|each event|(every|each|per) (match|night|show|evening|screening)|at all events/i.test(t) ? 'event' : /season|throughout|during the term|for the year|annual/i.test(t) ? 'season' : 'once'; if (freq !== 'once') sure++;
    var tot = t.match(/(?:for|across|at|during)\s+(\d{1,2}|two|three|four|five|six|seven|eight|nine|ten|twelve)\s+(?:of (?:the|its|our) )?(events?|matches|shows|nights|screenings|months)/i);
    if (tot) { freq = /month/i.test(tot[2]) ? 'month' : 'event'; sure++; }
    var qt = tot ? t.replace(tot[0], ' ') : t, q = 1, m = qt.match(/\b(\d{1,4})\s*(?:\([a-z]+\)\s*)?(?:x\s*)?(?!(?:st|nd|rd|th|%|seconds?|minutes?|days?|metres?|m\b|times))[a-z]/i) || qt.match(new RegExp('\\b(' + Object.keys(WORDS).join('|') + ')\\b(?:\\s*\\((\\d+)\\))?', 'i')); if (m) { q = WORDS[m[1].toLowerCase()] || +m[2] || +m[1] || 1; sure++; }
    var lw = t.toLowerCase(), hit = null, top = 0;
    A.forEach(function (a) { var w = a.name.toLowerCase().split(/[^a-z]+/).filter(function (x) { return x.length > 2 && !/^(the|and|with|for|brand|named|after)$/.test(x); }), n = w.filter(function (x) { return lw.indexOf(x.replace(/s$/, '')) >= 0; }).length / (w.length || 1) + (a.cat === k[0] ? .15 : 0); if (n > top) { top = n; hit = a; } });
    if (top < .6) hit = null; else sure++;
    if (hit && q > 1 && Object.keys(WORDS).some(function (w) { return WORDS[w] === q && new RegExp('\\b' + w + '\\b', 'i').test(hit.name); })) q = 1; // one table for six, not six tables
    var name = hit ? hit.name : t.replace(/^(the )?(organi[sz]er|company|agency|club|circulr\w*|sponsor)\s+(shall|will|agrees to|must|provides?|receives?|gets?)( the sponsor)?( with| to)?\s*(provide|receive|get|be given)?\s*/i, '').replace(/[.;]$/, ''); name = name.charAt(0).toUpperCase() + name.slice(1); if (name.length > 90) name = k[2] + ': ' + name.slice(0, 70).replace(/\s\S*$/, '') + '…';
    return { name: name, cat: hit ? hit.cat : k[0], freq: freq, qty: q, times: tot ? WORDS[tot[1].toLowerCase()] || +tot[1] : 0, asset: hit ? hit.id : 0, approval: /approv/i.test(t), clause: c.no, text: t, sure: sure };
  }
  function pick(label, list, v) { var l = el('label', '', label), s = el('select'); list.forEach(function (x) { var o = el('option', '', x[1]); o.value = x[0]; if (String(x[0]) === String(v)) o.selected = true; s.appendChild(o); }); l.appendChild(s); return [l, s]; }
  function inp(label, v) { var l = el('label', '', label), i = el('input'); i.value = v; l.appendChild(i); return [l, i]; }
  var got = [];
  function row(r) {
    var d = el('div', 'right-row'), c = el('input'), n = inp('Right', r.name), cat = pick('Category', CATS.map(function (x) { return [x, x]; }), r.cat), fr = pick('How often', Object.keys(FREQS).map(function (k) { return [k, FREQS[k]]; }), r.freq), q = inp('How many each', r.qty), as = pick('From inventory', [[0, 'Not linked']].concat(A.map(function (a) { return [a.id, a.name]; })), r.asset);
    c.type = 'checkbox'; c.checked = true; c.setAttribute('aria-label', 'Keep this right'); c.onchange = function () { d.classList.toggle('off', !c.checked); }; q[1].inputMode = 'numeric';
    d.append(c, n[0], cat[0], fr[0], q[0], as[0]); var b = el('blockquote', '', (r.clause ? 'Clause ' + r.clause + ': ' : '') + '“' + r.text + '”' + (r.times ? ' (' + r.times + ' in all)' : '')); if (r.text) d.appendChild(b);
    var ap = el('label', 'check'), ai = el('input'); ai.type = 'checkbox'; ai.checked = r.approval; ap.append(ai, el('span', '', 'The sponsor approves the artwork first')); d.appendChild(ap); if (r.text && r.sure < 3) d.appendChild(el('blockquote', 'late', 'Check this one: some details were not clear in the text.'));
    got.push(function () { return c.checked && n[1].value.trim() ? { name: n[1].value, cat: cat[1].value, freq: fr[1].value, qty: q[1].value, times: r.times, asset: as[1].value, approval: ai.checked, clause: r.clause, text: r.text } : null; }); return d;
  }
  function find() {
    var t = text.value.trim(); if (t.length < 30) return say('Paste some clauses, or choose a file first.'); var R = [], last = null; clauses(t).forEach(function (c) { var x = right(c); if (x) R.push(last = x); else if (last && last.clause === c.no && /approv/i.test(c.t)) { last.approval = true; last.text += ' ' + c.t; } });
    var H = out.querySelector('[data-rights]'); H.textContent = ''; got = [];
    R.forEach(function (r) { H.appendChild(row(r)); }); var more = el('button', 'btn sm', 'Add one it missed'); more.type = 'button'; more.onclick = function () { H.insertBefore(row({ name: '', cat: CATS[0], freq: 'event', qty: 1, times: 0, asset: 0, approval: false, clause: '', text: '', sure: 9 }), more); }; H.appendChild(more);
    var d = dates(t).sort(), v = amount(t), p = P.filter(function (x) { return t.toLowerCase().indexOf(x.name.toLowerCase()) >= 0; })[0], nm = t.match(/(?:between|and)\s+(?:M\/s\.?\s+)?([A-Z][\w&.' -]{2,60}?)\s*\((?:the\s+)?["“']?(?:the\s+)?Sponsor/i) || t.match(/Sponsor\s*:\s*([^\n]{3,60})/i);
    form.partner_id.value = p ? p.id : ''; form.new_partner.value = p ? '' : nm ? nm[1].trim() : ''; $('[data-newp]').hidden = !!p; form.start_on.value = d.length > 1 ? d[0] : ''; form.end_on.value = d.length > 1 ? d[d.length - 1] : ''; form.value.value = v || ''; form.title.value = (p ? p.name : nm ? nm[1].trim() : 'Sponsorship') + (d[0] ? ' ' + d[0].slice(0, 4) : ''); form.querySelector('[name=text]').value = t;
    out.hidden = false; say(R.length ? 'Found ' + R.length + ' promises. Check them below.' : 'No rights were found. Add them by hand below, or paste clearer text.'); out.scrollIntoView({ behavior: 'smooth' });
  }
  form.partner_id.addEventListener('change', function () { $('[data-newp]').hidden = !!this.value; });
  form.addEventListener('submit', function (e) { var r = got.map(function (f) { return f(); }).filter(Boolean); if (!r.length) { e.preventDefault(); return say('Tick at least one right.'); } form.data.value = JSON.stringify({ rights: r }); if (file) try { var d = new DataTransfer(); d.items.add(file); form.file.files = d.files; } catch (x) {} });
  $('[data-file]').addEventListener('change', function () { if (this.files[0]) take(this.files[0]); }); $('[data-read]').addEventListener('click', function () { file = null; find(); });
  var dz = $('[data-drop]'); ['dragover', 'dragleave', 'drop'].forEach(function (n) { dz.addEventListener(n, function (e) { e.preventDefault(); dz.classList.toggle('over', n === 'dragover'); if (n === 'drop' && e.dataTransfer.files[0]) take(e.dataTransfer.files[0]); }); });
  $('[data-sample]').addEventListener('click', function () { file = null; var n = new Date(), y = n.getFullYear();
    text.value = 'SPONSORSHIP AGREEMENT between Your Company ("the Organiser") and Glowfox Lighting ("the Sponsor").\n1. Term\n1.1 This agreement runs from ' + n.getDate() + ' ' + n.toLocaleString('en', { month: 'long' }) + ' ' + y + ' to 31 March ' + (n.getMonth() < 3 ? y : y + 1) + '.\n2. Fee\n2.1 The Sponsor pays Rs. 6,50,000 plus GST in two parts.\n3. Rights\n3.1 The Organiser shall show the Sponsor\'s logo on the main stage LED at every event. The Sponsor approves the artwork first.\n3.2 The Organiser shall publish one Instagram reel with the brand every month.\n3.3 The Sponsor receives six (6) hospitality seats at a sponsor table for each event.\n3.4 The host will make 2 host mention announcements on stage per event.\n3.5 The Sponsor may set up one sampling stall at 3 events of its choice.\n4. Ending\n4.1 Either side may terminate with 30 days notice.'; find(); });
})();
