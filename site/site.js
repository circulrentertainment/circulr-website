/* Circulr Entertainment — interactions, animations and booking */
(function(){
'use strict';

/* ===== Settings =====
   API_URL: the PHP booking endpoint. If it can't be reached, the form falls back to SHEET_URL,
   the Google Apps Script web app (see tools/google-apps-script.gs), then to WhatsApp / email. */
var CFG = {
  API_URL: '/api/booking.php', // our own PHP endpoint (stores the request, emails it, copies it to the Sheet)
  SHEET_URL: 'https://script.google.com/macros/s/AKfycbw1rDtmOsSKFSZ7FLi1X12IGVaQzyMwnr9A9o8rdPVS4rItKx-ehe2NVkifVrQAbe4nnw/exec',
  WHATSAPP: '919282041414',
  EMAIL: 'circulrentertainment@gmail.com'
};

var doc = document.documentElement, body = document.body;
var reduce = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
var fine = window.matchMedia('(hover:hover) and (pointer:fine)').matches;
doc.classList.remove('js-off');
function $(s, r){ return (r || document).querySelector(s); }
function $$(s, r){ return Array.prototype.slice.call((r || document).querySelectorAll(s)); }
function esc(s){ return String(s == null ? '' : s).replace(/[&<>"']/g, function(c){ return {'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]; }); }
/* ===== Visitor counts (our own, see api/hit.php) =====
   No cookies and nothing typed is ever sent: only which page, which artist and which step.
   Left out: browsers that ask not to be tracked, and browsers used for the ERP. */
var noCount = navigator.webdriver || navigator.globalPrivacyControl || navigator.doNotTrack === '1';
try { if(localStorage.getItem('c_team')) noCount = true; } catch(e){}
function hit(kind, label, from){
  if(noCount || !navigator.sendBeacon) return;
  var w = Math.min(screen.width, screen.height);
  var h = { k: kind, p: location.pathname, l: String(label || '').slice(0, 80), d: fine || w > 1100 ? 'Computer' : w >= 600 ? 'Tablet' : 'Phone' };
  if(from) h.r = from;
  try { navigator.sendBeacon('/api/hit.php', new Blob([JSON.stringify(h)], {type:'application/json'})); } catch(e){}
}
(function(){
  var from = '';
  try {
    if(!sessionStorage.getItem('c_from')){
      sessionStorage.setItem('c_from', '1');
      var u = (location.search.match(/[?&]utm_source=([\w.-]{1,40})/) || [])[1], ref = document.referrer ? new URL(document.referrer).hostname : '';
      from = u || (ref && ref.replace(/^www\./,'') !== location.hostname.replace(/^www\./,'') ? ref : 'direct');
    }
  } catch(e){}
  hit('view', '', from);
})();
document.addEventListener('click', function(e){
  var a = e.target.closest && e.target.closest('a[href]'); if(!a) return;
  var h = a.getAttribute('href');
  if(/^tel:/.test(h)) hit('contact', 'Call');
  else if(/^mailto:|^https:\/\/mail\.google\.com\//.test(h)) hit('contact', 'Email');
  else if(/^https:\/\/wa\.me\/\d/.test(h)) hit('contact', 'WhatsApp');
  else if(a.classList.contains('ig')) hit('profile', a.textContent.trim());
}, true);
var LOGO = '/img/circulr-wordmark.png';
var mainEl = document.querySelector('main');
function enterMain(delay){ if(!mainEl || reduce) return; setTimeout(function(){ mainEl.classList.add('enter'); }, delay || 0); }

/* ===== Loader (first visit in a session) and page transitions ===== */
var wipe = document.createElement('div'); wipe.className = 'wipe'; wipe.setAttribute('aria-hidden','true');
wipe.innerHTML = '<img src="' + LOGO + '" alt=""><span class="wcap">Connecting Talent, Brands &amp; Experiences</span>';
body.appendChild(wipe);
var seen = false, trans = false;
try { seen = sessionStorage.getItem('c_seen') === '1'; trans = sessionStorage.getItem('c_trans') === '1'; sessionStorage.removeItem('c_trans'); } catch(e){}
var startDelay = 0;

if(!seen && !reduce){
  try { sessionStorage.setItem('c_seen','1'); } catch(e){}
  var ld = document.createElement('div'); ld.className = 'loader'; ld.setAttribute('aria-hidden','true');
  ld.innerHTML = '<div class="lring"><svg viewBox="0 0 200 200"><circle cx="100" cy="100" r="98"/></svg><div class="lc"><img src="' + LOGO + '" alt=""></div></div><div class="pct">000</div><div class="lcap">Connecting Talent, Brands &amp; Experiences</div><div class="tag mono">Talent · Sponsorships · Events · IP<span class="lc">s</span></div>';
  body.appendChild(ld);
  var circ = $('circle', ld), len = 2 * Math.PI * 98, pct = $('.pct', ld);
  ld.style.setProperty('--len', len);
  var t0 = performance.now(), dur = 900;
  (function tick(now){
    var p = Math.min(1, (now - t0) / dur), e = 1 - Math.pow(1 - p, 3);
    circ.style.strokeDashoffset = len * (1 - e);
    pct.textContent = ('00' + Math.round(e * 100)).slice(-3);
    if(p < 1) requestAnimationFrame(tick);
    else setTimeout(function(){ ld.classList.add('done'); enterMain(250); setTimeout(function(){ ld.remove(); }, 1100); }, 120);
  })(t0);
  startDelay = 1050;
} else if(trans && !reduce){
  // arrive covered, then close the circle back to the centre: the exit mirrors the entry
  wipe.classList.add('cover');
  var reveal = function(){
    requestAnimationFrame(function(){ requestAnimationFrame(function(){
      setTimeout(function(){
        wipe.classList.add('out'); wipe.classList.remove('cover');
        enterMain(40);
        setTimeout(function(){ wipe.classList.remove('out'); }, 620);
      }, 40);
    }); });
  };
  if(document.fonts && document.fonts.ready){ Promise.race([document.fonts.ready, new Promise(function(r){ setTimeout(r, 250); })]).then(reveal); } else reveal();
  startDelay = 350;
}

function internal(a){
  if(!a || a.target === '_blank' || a.hasAttribute('download') || a.dataset.noTrans !== undefined) return false;
  var href = a.getAttribute('href') || '';
  if(!href || href.charAt(0) === '#' || /^(mailto|tel|https?:\/\/(?!circulrentertainment\.com)|javascript)/i.test(href)) return false;
  if(a.origin !== location.origin) return false;
  if(a.pathname === location.pathname && a.hash) return false;
  return true;
}
document.addEventListener('click', function(e){
  var a = e.target.closest('a');
  if(!a || e.defaultPrevented || e.metaKey || e.ctrlKey || e.shiftKey || e.altKey || e.button !== 0) return;
  if(!internal(a) || reduce) return;
  e.preventDefault();
  wipe.style.setProperty('--x', e.clientX + 'px'); wipe.style.setProperty('--y', e.clientY + 'px');
  wipe.classList.remove('out'); void wipe.offsetWidth; wipe.classList.add('in');
  try { sessionStorage.setItem('c_trans','1'); } catch(err){}
  setTimeout(function(){ location.href = a.href; }, 430);
});
window.addEventListener('pageshow', function(e){ if(e.persisted){ wipe.className = 'wipe'; } });

/* ===== Header, progress, mobile menu ===== */
var hdr = $('.hdr'), prog = $('.progress'), lastY = window.scrollY;
function onScroll(){
  var y = window.scrollY, h = doc.scrollHeight - innerHeight;
  if(prog) prog.style.transform = 'scaleX(' + (h > 0 ? y / h : 0) + ')';
  if(hdr){
    hdr.classList.toggle('stuck', y > 30);
    var hide = y > lastY && y > 300 && !body.classList.contains('menu-open');
    hdr.classList.toggle('hide', hide);
    body.classList.toggle('hdr-shown', !hide && y > 30);
  }
  lastY = y;
}
var scrollQueued = false;
addEventListener('scroll', function(){ if(!scrollQueued){ scrollQueued = true; requestAnimationFrame(function(){ scrollQueued = false; onScroll(); }); } }, {passive:true}); onScroll();
var burger = $('.burger');
if(burger){
  burger.addEventListener('click', function(){
    var open = !body.classList.contains('menu-open');
    body.classList.toggle('menu-open', open);
    burger.setAttribute('aria-expanded', open);
    $('.mmenu').setAttribute('aria-hidden', !open);
  });
}

/* ===== Theme switch (dark by default, remembered) ===== */
function savedTheme(){ try { var t = localStorage.getItem('c_theme'); return t === 'light' ? 'light' : 'dark'; } catch(e){ return 'dark'; } }
function applyTheme(t){ doc.setAttribute('data-theme', t); $$('meta[name=theme-color]').forEach(function(m){ m.content = t === 'light' ? '#f3efe9' : '#070707'; }); $$('.theme').forEach(function(b){ b.setAttribute('aria-pressed', t === 'light'); b.setAttribute('aria-label', t === 'light' ? 'Switch to dark mode' : 'Switch to light mode'); }); }
applyTheme(savedTheme());
addEventListener('pageshow', function(){ applyTheme(savedTheme()); });
addEventListener('storage', function(e){ if(e.key === 'c_theme') applyTheme(savedTheme()); });
$$('.theme').forEach(function(t){
  function label(){ var l = doc.getAttribute('data-theme') === 'light'; t.setAttribute('aria-label', l ? 'Switch to dark mode' : 'Switch to light mode'); t.setAttribute('aria-pressed', l); }
  label();
  t.addEventListener('click', function(){
    var next = doc.getAttribute('data-theme') === 'light' ? 'dark' : 'light';
    doc.classList.add('theming');
    try { localStorage.setItem('c_theme', next); } catch(e){}
    applyTheme(next);
    setTimeout(function(){ doc.classList.remove('theming'); }, 600);
  });
});

/* ===== Custom cursor ===== */
if(fine && !reduce){
  var cur = document.createElement('div'); cur.className = 'cur';
  var dot = document.createElement('div'); dot.className = 'cur-dot';
  body.appendChild(cur); body.appendChild(dot);
  var mx = -100, my = -100, cx = -100, cy = -100;
  var curRunning = false, curDown = false;
  function loop(){
    cx += (mx - cx) * .22; cy += (my - cy) * .22;
    if(Math.abs(mx - cx) < .3 && Math.abs(my - cy) < .3){ cx = mx; cy = my; curRunning = false; }
    cur.style.transform = 'translate3d(' + cx + 'px,' + cy + 'px,0)' + (curDown ? ' scale(.82)' : '');
    if(curRunning) requestAnimationFrame(loop);
  }
  function kick(){ if(!curRunning){ curRunning = true; requestAnimationFrame(loop); } }
  addEventListener('mousemove', function(e){
    mx = e.clientX; my = e.clientY;
    dot.style.transform = 'translate3d(' + mx + 'px,' + my + 'px,0)';
    if(!body.classList.contains('has-cursor')){ body.classList.add('has-cursor'); cx = mx; cy = my; }
    kick();
  }, {passive:true});
  document.addEventListener('mouseleave', function(){ body.classList.remove('has-cursor'); });
  addEventListener('mousedown', function(){ curDown = true; body.classList.add('cur-down'); kick(); });
  addEventListener('mouseup', function(){ curDown = false; body.classList.remove('cur-down'); kick(); });
  document.addEventListener('mouseover', function(e){
    var t = e.target.closest('.av:not(.ini),[data-cursor],a,button,input,select,textarea,label');
    body.classList.toggle('cur-link', !!t);
  });
}

/* ===== Split text + reveal on scroll ===== */
$$('[data-split]').forEach(function(el){
  var base = parseFloat(el.dataset.delay || 0), i = 0;
  function walk(node){
    $$(':scope > *', node).forEach(walk);
    Array.prototype.slice.call(node.childNodes).forEach(function(n){
      if(n.nodeType !== 3 || !n.textContent.trim()) return;
      var frag = document.createDocumentFragment();
      n.textContent.split(/(\s+)/).forEach(function(word){
        if(!word) return;
        if(/^\s+$/.test(word)){ frag.appendChild(document.createTextNode(' ')); return; }
        var w = document.createElement('span'); w.className = 'w';
        word.split('').forEach(function(ch){
          var c = document.createElement('span'); c.className = 'c'; c.textContent = ch;
          c.style.transitionDelay = (base + i++ * 0.028) + 's';
          w.appendChild(c);
        });
        frag.appendChild(w);
      });
      n.parentNode.replaceChild(frag, n);
    });
  }
  el.setAttribute('aria-label', el.textContent.replace(/\s+/g,' ').trim());
  walk(el);
});
var io = 'IntersectionObserver' in window ? new IntersectionObserver(function(ents){
  ents.forEach(function(en){ if(en.isIntersecting){ en.target.classList.add('in'); io.unobserve(en.target); } });
}, {rootMargin:'0px 0px -8% 0px', threshold:.05}) : null;
setTimeout(function(){
  $$('[data-split],[data-reveal]').forEach(function(el){ if(io && !reduce) io.observe(el); else el.classList.add('in'); });
}, startDelay);

/* ===== Magnetic elements ===== */
if(fine && !reduce){
  $$('[data-magnetic]').forEach(function(el){
    var s = parseFloat(el.dataset.magnetic) || .3;
    el.addEventListener('mousemove', function(e){
      var r = el.getBoundingClientRect();
      el.style.transform = 'translate(' + (e.clientX - r.left - r.width/2) * s + 'px,' + (e.clientY - r.top - r.height/2) * s + 'px)';
    });
    el.addEventListener('mouseleave', function(){ el.style.transform = ''; });
  });
}

/* ===== Home: quadrants + ring ===== */
var quads = $$('.q'), wheel = $('.ring .wheel'), sets = $$('.ring .wl');
if(quads.length && wheel){
  var cur_i = -1, auto = null, hovering = false, turn = 0;
  function loadWheel(){ $$('img[data-src]', wheel).forEach(function(m){ m.src = m.dataset.src; m.removeAttribute('data-src'); }); }
  if(document.readyState === 'complete') loadWheel(); else window.addEventListener('load', loadWheel);
  function setQ(i, again){
    if(i === cur_i && !again) return;
    if(cur_i > -1 && !reduce){ turn += 180; wheel.style.setProperty('--a', turn + 'deg'); }
    cur_i = i;
    quads.forEach(function(q, k){ q.classList.toggle('on', k === i); });
    sets.forEach(function(s, k){ s.classList.toggle('on', k === i); });
  }
  function cycle(){ if(!hovering) setQ((cur_i + 1) % 4); }
  quads.forEach(function(q, k){
    q.addEventListener('mouseenter', function(){ hovering = true; setQ(k, true); });
    q.addEventListener('mouseleave', function(){ hovering = false; });
    q.addEventListener('focus', function(){ setQ(k); });
  });
  setTimeout(function(){ setQ(0); auto = setInterval(cycle, 4500); }, startDelay + 900);
}
/* rotate ring text faster while scrolling */
var rt = $$('.ringtxt'), rot = 0, vel = 0, prevY = scrollY;
if(rt.length && !reduce){
  var rtVisible = true, rtRunning = false;
  function spinLoop(){
    var y = scrollY; vel += (y - prevY) * .04; prevY = y; vel *= .9;
    rot += .06 + vel; rt.forEach(function(s){ s.style.transform = 'rotate(' + rot + 'deg)'; });
    if(rtVisible) requestAnimationFrame(spinLoop); else rtRunning = false;
  }
  function startSpin(){ if(!rtRunning){ rtRunning = true; prevY = scrollY; requestAnimationFrame(spinLoop); } }
  if('IntersectionObserver' in window){
    new IntersectionObserver(function(es){ rtVisible = es.some(function(x){ return x.isIntersecting; }); if(rtVisible) startSpin(); }).observe(rt[0].closest('svg') || rt[0]);
  }
  startSpin();
}

/* ===== Shortlist =====
   Up to MAXPICK artists, kept only on this device. Each is {n: name, c: city, r: role, p: has a photo}. */
var MAXPICK = 5, picks = [];
function slugOf(n){ return n.toLowerCase().replace(/[^a-z0-9]+/g, '-').replace(/^-|-$/g, ''); }
function readPicks(){
  var a = []; try { a = JSON.parse(localStorage.getItem('c_short') || '[]'); } catch(e){}
  if(!Array.isArray(a)) a = [];
  var known = null, R = window.CIRCULR_ARTISTS;
  if(R){ known = {}; Object.keys(R).forEach(function(k){ R[k].forEach(function(x){ known[x[0]] = 1; }); }); }
  picks = a.filter(function(x){ return x && typeof x.n === 'string' && x.n && (!known || known[x.n]); }).slice(0, MAXPICK)
    .map(function(x){ return { n: x.n, c: String(x.c || ''), r: String(x.r || 'Artist'), p: !!x.p }; });
}
function savePicks(){ try { localStorage.setItem('c_short', JSON.stringify(picks)); } catch(e){} drawPicks(); }
function picked(n){ return picks.some(function(x){ return x.n === n; }); }
function pickPic(x){
  if(x.p) return '<i class="pk"><img src="/img/avatars/' + slugOf(x.n) + '.jpg" alt=""></i>';
  return '<i class="pk ini" aria-hidden="true">' + esc(x.n.split(/\s+/).map(function(w){ return w.charAt(0); }).join('').slice(0,2).toUpperCase()) + '</i>';
}
function pickPics(a){ return '<span class="pks" aria-hidden="true">' + a.map(pickPic).join('') + '</span>'; }
function pickBtn(n){
  var on = picked(n);
  return '<button type="button" class="sl' + (on ? ' on' : '') + '" data-pick="' + esc(n) + '" aria-pressed="' + on + '" aria-label="' + (on ? 'Remove ' : 'Add ') + esc(n) + (on ? ' from' : ' to') + ' your shortlist"></button>';
}
var slBar = document.createElement('div'); slBar.className = 'slbar'; slBar.hidden = true;
slBar.innerHTML = '<span class="slp"></span><span class="slt" role="status"></span><button class="btn" type="button" data-list>View list <span class="arw">→</span></button>';
body.appendChild(slBar);
function drawPicks(){
  var show = picks.length > 0 && !/^\/the-hangout-club\//.test(location.pathname); // that page has its own sign-up
  slBar.hidden = !show; body.classList.toggle('has-picks', show);
  $('.slp', slBar).innerHTML = pickPics(picks);
  $('.slt', slBar).textContent = picks.length + ' shortlisted'; slBar.classList.remove('full');
  $$('.sl').forEach(function(b){
    var n = b.dataset.pick, on = picked(n);
    b.classList.toggle('on', on); b.setAttribute('aria-pressed', on);
    b.setAttribute('aria-label', (on ? 'Remove ' : 'Add ') + n + (on ? ' from' : ' to') + ' your shortlist');
    var c = b.closest('.cell'); if(c) c.classList.toggle('has', on);
  });
}
function togglePick(x){
  if(picked(x.n)) picks = picks.filter(function(y){ return y.n !== x.n; });
  else if(picks.length >= MAXPICK){
    $('.slt', slBar).textContent = 'Up to ' + MAXPICK + ' artists'; slBar.classList.remove('full'); void slBar.offsetWidth; slBar.classList.add('full');
    return;
  } else { picks.push(x); hit('pick', x.n); }
  savePicks();
}
readPicks(); drawPicks();
addEventListener('storage', function(e){ if(e.key === 'c_short'){ readPicks(); drawPicks(); } });
addEventListener('pageshow', function(e){ if(e.persisted){ readPicks(); drawPicks(); } });
slBar.addEventListener('click', function(e){ if(e.target.closest('[data-list]')) openList(); });

/* ===== Catalogue ===== */
var cat = $('[data-catalogue]');
if(cat && window.CIRCULR_ARTISTS){
  var AV = {}; (window.CIRCULR_AV || []).forEach(function(k){ AV[k] = 1; });
  function avatar(n){
    var k = n.toLowerCase().replace(/[^a-z0-9]+/g, '-').replace(/^-|-$/g, '');
    if(AV[k]) return '<i class="av" title="' + esc(n) + '"><img src="/img/avatars/' + k + '.jpg" alt="" loading="lazy" width="80" height="80"></i>';
    var p = n.split(/\s+/), ini = (p[0].charAt(0) + (p.length > 1 ? p[p.length - 1].charAt(0) : '')).toUpperCase();
    return '<i class="av ini" aria-hidden="true">' + esc(ini) + '</i>';
  }
  var IG = window.CIRCULR_IG || {}, list = window.CIRCULR_ARTISTS[cat.dataset.catalogue] || [], role = cat.dataset.role || 'Artist';
  var grid = $('.cat-list', cat), q = $('.search input', cat), chipsEl = $('.cat-chips', cat), azEl = $('.az', cat);
  var city = 'All';
  var counts = {}; list.forEach(function(a){ counts[a[1]] = (counts[a[1]] || 0) + 1; });
  var cities = Object.keys(counts).sort(function(a,b){ return counts[b] - counts[a] || a.localeCompare(b); });
  chipsEl.innerHTML = ['All'].concat(cities).map(function(c){
    return '<button class="chip" type="button" data-city="' + esc(c) + '" aria-pressed="' + (c === 'All') + '">' + esc(c) + '</button>';
  }).join('');
  function render(animate){
    var term = (q.value || '').trim().toLowerCase();
    var rows = list.filter(function(a){ return (city === 'All' || a[1] === city) && (!term || a[0].toLowerCase().indexOf(term) > -1); });
    var groups = {}, order = [];
    rows.forEach(function(a){ var L = a[0].charAt(0).toUpperCase(); if(!groups[L]){ groups[L] = []; order.push(L); } groups[L].push(a); });
    var n = 0;
    grid.innerHTML = rows.length ? order.map(function(L){
      return '<section class="grp" id="l-' + L + '"><div class="L disp">' + L + '</div><div class="cells">' + groups[L].map(function(a){
        var d = animate ? ' style="animation-delay:' + Math.min(n++ * 0.012, .6) + 's"' : '';
        var h = IG[a[0]], url = h && (/^https?:/.test(h) ? h : 'https://www.instagram.com/' + h + '/'), nm = h ? '<a class="ig" href="' + esc(url) + '" target="_blank" rel="noopener" title="' + esc(a[0]) + (/youtu/.test(url) ? ' on YouTube' : ' on Instagram') + '">' + esc(a[0]) + '</a>' : esc(a[0]);
        return '<div role="button" tabindex="0" class="cell' + (animate ? ' enter' : '') + (picked(a[0]) ? ' has' : '') + '"' + d + ' data-cursor="Book" data-artist="' + esc(a[0]) + '" data-city="' + esc(a[1]) + '"><b class="nmr">' + avatar(a[0]) + nm + '</b><span class="mono">' + esc(a[2] || a[1]) + (a[2] ? ' · ' + esc(a[1]) : '') + '</span><em>Book →</em>' + pickBtn(a[0]) + '</div>';
      }).join('') + '</div></section>';
    }).join('') : '<p class="empty">No match. Try another name or city, or <button type="button" class="chip" data-book>tell us who you\'re looking for</button></p>';
    azEl.innerHTML = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ'.split('').map(function(L){ return groups[L] ? '<a href="#l-' + L + '">' + L + '</a>' : '<span>' + L + '</span>'; }).join('');
  }
  render(true);
  q.addEventListener('input', function(){ render(false); });
  chipsEl.addEventListener('click', function(e){
    var b = e.target.closest('.chip'); if(!b) return;
    city = b.dataset.city;
    $$('.chip', chipsEl).forEach(function(c){ c.setAttribute('aria-pressed', c === b); });
    render(true);
  });
  grid.addEventListener('mousemove', function(e){
    var c = e.target.closest('.cell'); if(!c) return;
    var r = c.getBoundingClientRect();
    c.style.setProperty('--mx', (e.clientX - r.left) + 'px'); c.style.setProperty('--my', (e.clientY - r.top) + 'px');
  });
  grid.addEventListener('click', function(e){
    var v = e.target.closest('.av');
    if(v){ var on = !v.classList.contains('big'); $$('.av.big', grid).forEach(function(x){ x.classList.remove('big'); }); v.classList.toggle('big', on); return; }
    var c = e.target.closest('.cell'); if(!c || e.target.closest('a.ig')) return;
    if(e.target.closest('.sl')){ togglePick({ n: c.dataset.artist, c: c.dataset.city, r: role, p: !!AV[slugOf(c.dataset.artist)] }); return; }
    openBooking({artist: c.dataset.artist, city: c.dataset.city, role: role});
  });
}

/* ===== Work filters (service pages) ===== */
$$('[data-filters]').forEach(function(f){
  var cards = $$('.card', f.parentNode);
  f.addEventListener('click', function(e){
    var b = e.target.closest('.chip'); if(!b) return;
    $$('.chip', f).forEach(function(c){ c.setAttribute('aria-pressed', c === b); });
    cards.forEach(function(c){ c.classList.toggle('hide', b.dataset.f !== 'all' && c.dataset.type !== b.dataset.f); });
  });
});

/* ===== Booking ===== */
var BUDGETS = ['Not decided yet','Under ₹1 lakh','₹1–5 lakh','₹5–15 lakh','₹15–50 lakh','₹50 lakh +'];
var AUD = ['Under 100','100–300','300–700','700–1,500','1,500+'];
var TYPES = {
  brand:{label:'Brand collaboration', hint:'Reels, posts & campaign content', multi:true, what:'What do you need? (pick all that apply)', opts:['Instagram Reel','Post','Story','Collab reel','Campaign shoot','Other'], org:'Brand / company', extra:[['product','Brand or product to promote','text',true]], dates:'Go-live date', city:false, aud:false},
  corporate:{label:'Corporate show', hint:'Annual days, offsites, launches', what:'Type of event', opts:['Annual day','Offsite','Product launch','Awards night','Town hall','Other'], org:'Company', dates:'Event date', city:true, aud:true},
  college:{label:'College show', hint:'Fests & college events', what:'Type of event', opts:['Cultural fest','Comedy night','Freshers / farewell','Other'], org:'College / fest name', extra:[['entry','Entry','chips',false,['Ticketed','Free entry','Not decided']]], dates:'Event date', city:true, aud:true},
  private:{label:'Private show', hint:'Weddings, parties & celebrations', what:'Occasion', opts:['Wedding','Birthday','Anniversary','House party','Other'], org:'Organisation (optional)', extra:[['venue','Venue','chips',false,['Indoor','Outdoor','Not sure yet']]], dates:'Event date', city:true, aud:true, audLabel:'Number of guests'},
  other:{label:'Other', hint:'Tell us what you have in mind', what:'What is it for?', opts:['Event appearance','Shoot','Podcast / show','Other'], org:'Organisation', dates:'Date(s)', city:true, aud:false, detailsReq:true},
  sponsorship:{label:'Sponsorship', what:'I am a', opts:['Brand','Property (event, festival, league, show)','Other'], extra:[['format','Help with (pick all that apply)','chips',false,['Planning the deal','Finding brands or properties','Making it happen on ground','Reporting & renewals','Not sure yet'],true]], org:'Brand / organisation', dates:'Event or campaign date', city:true, aud:true},
  event:{label:'Event production', what:'Type of event', opts:['Concert / music night','Corporate event','College fest','Comedy show / tour','Community event','Other'], org:'Organisation', dates:'Event date', city:true, aud:true}
};
var ARTIST_TYPES = ['brand','corporate','college','private','other'];
/* Content creators are booked for brand work, not shows. */
function typesFor(){
  if(state.picks) return state.picks.every(function(x){ return /creator/i.test(x.r); }) ? ['brand','other'] : ARTIST_TYPES;
  return (/creator/i.test(state.role || '') || /^\/artists\/content-creators\//.test(location.pathname)) ? ['brand','other'] : ARTIST_TYPES; }

var bk = document.createElement('div'); bk.className = 'bk'; bk.setAttribute('aria-hidden','true');
bk.innerHTML = '<div class="dim" data-close></div><div class="panel" role="dialog" aria-modal="true" aria-label="Booking request"><div class="ph"><span class="mono">Booking request</span><button class="x" type="button" data-close aria-label="Close">✕</button></div><div class="prog"><i></i><i></i><i></i></div><div class="body"></div></div>';
body.appendChild(bk);
var bBody = $('.body', bk), bProg = $$('.prog i', bk), state = {}, lastFocus = null;

function progress(n){ bProg.forEach(function(i, k){ i.classList.toggle('on', k < n); }); }
function whoHTML(){
  if(state.picks) return '<div class="slw">' + pickPics(state.picks) + '<span><span class="mono">Your ' + (state.picks.length > 1 ? state.picks.length + ' picks' : 'pick') + '</span><b>' + esc(state.artist) + '</b></span><button type="button" data-list>Edit</button></div>';
  if(state.artist){
    var ini = state.artist.split(/\s+/).map(function(w){ return w.charAt(0); }).join('').slice(0,2).toUpperCase();
    var slug = state.artist.toLowerCase().replace(/[^a-z0-9]+/g, '-').replace(/^-|-$/g, '');
    var pic = (window.CIRCULR_AV || []).indexOf(slug) > -1 ? '<img src="/img/avatars/' + slug + '.jpg" alt="">' : esc(ini);
    return '<div class="who"><div class="bav' + (pic.charAt(0) === '<' ? ' pic' : '') + '">' + pic + '</div><div><b>' + esc(state.artist) + '</b><span class="mono">' + esc(state.role || 'Artist') + (state.city ? ' · ' + esc(state.city) : '') + '</span></div></div>';
  }
  return '<div class="who"><div class="av">✺</div><div><b>' + esc(state.title || 'Book with Circulr') + '</b><span class="mono">We reply within one working day</span></div></div>';
}
function formLeft(){ // closed without sending: which question was last?
  if(!state.opened || state.sent || state.gone) return;
  state.gone = true; hit('left', !state.type ? 'Choosing what to book' : state.last || 'Didn’t start filling it in');
}
function fieldName(el){ var f = el.closest('.f[data-f]'), l = f && $('.lab', f); return l ? l.textContent.replace(/\s*\*\s*$/, '').trim() : ''; }
function touched(el){
  var n = fieldName(el); if(!n) return;
  if(!state.last) hit('start', TYPES[state.type].label);
  state.last = n;
}
/* The shortlist opens in the same panel as the booking form */
function listHTML(){
  if(!picks.length) return '<div class="stepv"><h3 class="disp slh">Your picks</h3><p class="slx">Your shortlist is empty. Tap + next to an artist to add them.</p>' + addMore() + '</div>';
  var text = 'My artist shortlist from Circulr Entertainment:\n' + picks.map(function(x, i){ return (i + 1) + '. ' + x.n + ' (' + x.r + (x.c ? ', ' + x.c : '') + ')'; }).join('\n') + '\n\nhttps://circulrentertainment.com/artists/';
  return '<div class="stepv sll"><h3 class="disp slh">Your picks</h3><p class="slx">Send one request and we’ll check ' + (picks.length > 1 ? 'all of them' : 'them') + ' for your date. This is an enquiry, not a confirmed booking.</p><ul>' +
    picks.map(function(x){ return '<li>' + pickPic(x) + '<span><b>' + esc(x.n) + '</b><span class="mono">' + esc(x.r) + (x.c ? ' · ' + esc(x.c) : '') + '</span></span><button type="button" data-drop="' + esc(x.n) + '" aria-label="Remove ' + esc(x.n) + '">Remove</button></li>'; }).join('') + '</ul>' +
    (picks.length < MAXPICK ? addMore() : '<p class="slx slm">That’s the most you can shortlist. Remove one to add another.</p>') +
    '<div class="slf"><button type="button" class="btn" data-check>Check availability <span class="arw">→</span></button><a class="btn ghost" href="https://wa.me/?text=' + encodeURIComponent(text) + '" target="_blank" rel="noopener">Share list on WhatsApp</a><small>Kept only on this device. No sign-up.</small></div></div>';
}
function addMore(){ return '<a class="sla" href="/artists/"' + (cat ? ' data-close' : '') + '>+ Add ' + (picks.length ? 'another' : 'an') + ' artist</a>'; }
function drawList(){
  $('.ph .mono', bk).textContent = 'Your shortlist · ' + picks.length + ' of ' + MAXPICK;
  bBody.innerHTML = listHTML();
}
function openList(){
  formLeft();
  if(!bk.classList.contains('open')) lastFocus = document.activeElement;
  state = { list: true };
  bk.classList.add('listing'); bBody.scrollTop = 0; $('.panel', bk).setAttribute('aria-label', 'Your shortlist');
  drawList(); showPanel();
  if(fine){ var x = $('.x', bk); setTimeout(function(){ x.focus(); }, 50); }
}
function step1(){
  progress(1); bBody.scrollTop = 0;
  bBody.innerHTML = '<div class="stepv">' + whoHTML() + '<div class="bq">What would you like to book?</div>' +
    typesFor().map(function(k, i){ var t = TYPES[k];
      return '<button type="button" class="opt" data-type="' + k + '"><span class="n mono">0' + (i+1) + '</span><span><b>' + t.label + '</b><small>' + t.hint + '</small></span><span class="arrowc">→</span></button>';
    }).join('') + '<p class="mono" style="color:var(--g);margin-top:18px">Step 1 of 2 · takes under a minute</p></div>';
}
function chipsHTML(name, opts, multi){
  return '<div class="chips"' + (multi ? ' data-multi role="group"' : ' role="radiogroup"') + '>' + opts.map(function(o){ return '<button type="button" class="chip"' + (multi ? '' : ' role="radio" aria-checked="false"') + ' aria-pressed="false" data-name="' + name + '" data-val="' + esc(o) + '">' + esc(o) + '</button>'; }).join('') + '</div>';
}
function fld(name, label, html, req, full){
  return '<div class="f' + (full ? ' full' : '') + '" data-f="' + name + '"><span class="lab mono">' + label + (req ? ' <span class="req">*</span>' : '') + '</span>' + html + '<span class="emsg"></span></div>';
}
function input(name, type, ph, ac){ return '<input class="fi" name="' + name + '" type="' + type + '" placeholder="' + esc(ph || '') + '"' + (ac ? ' autocomplete="' + ac + '"' : '') + '>'; }
function step2(type){
  state.type = type; var t = TYPES[type];
  hit('step', t.label);
  progress(2);
  var h = '<div class="stepv">' + whoHTML() + '<div class="bq">' + t.label + (state.preset ? '' : ' <button type="button" class="mono" data-change>Change</button>') + '</div><form novalidate class="fg">';
  h += '<div class="hp" aria-hidden="true"><label>Leave empty<input name="website" tabindex="-1" autocomplete="off"></label></div>';
  if(!state.artist && !state.preset) h += fld('artist','Artist (if you have one in mind)', input('artist','text','e.g. Kenny Sebastian'), false, true);
  h += fld('name','Your name', input('name','text','Full name','name'), true);
  h += fld('org', t.org.replace(' (optional)','') + (/optional/.test(t.org) ? ' (optional)' : ' (optional)'), input('org','text','', 'organization'), false);
  h += fld('what', t.what, chipsHTML('what', t.opts, t.multi), true, true);
  (t.extra || []).forEach(function(x){
    h += x[2] === 'chips' ? fld(x[0], x[1], chipsHTML(x[0], x[4], x[5]), x[3], true) : fld(x[0], x[1], input(x[0],'text',''), x[3], true);
  });
  h += fld('date', t.dates, '<input class="fi" name="date" type="date"><label class="tog"><input type="checkbox" name="flexible"><i></i>My dates are flexible</label>', true, !t.city);
  if(t.city) h += fld('city','City / venue', input('city','text','e.g. Bengaluru · Taj MG Road'), true);
  if(t.aud) h += fld('audience', t.audLabel || 'Audience size', chipsHTML('audience', AUD), false, true);
  h += fld('phone','Phone / WhatsApp', input('phone','tel','+91','tel'), true);
  h += fld('email','Email', input('email','email','you@company.com','email'), true);
  h += fld('budget','Budget range', '<select class="fi" name="budget"><option value="">Select a range</option>' + BUDGETS.map(function(b){ return '<option>' + b + '</option>'; }).join('') + '</select>', false, true);
  h += fld('details', 'Anything else we should know', '<textarea class="fi" name="details" placeholder="Format, timings, audience, references…"></textarea>', !!t.detailsReq, true);
  h += '<div class="f full bnav">' + (state.preset ? '<span></span>' : '<button type="button" class="back" data-back>← Back</button>') +
       '<button type="submit" class="btn sbtn" data-cursor="Send"><span class="lb">Send request <span class="arw">→</span></span><span class="ld"><svg viewBox="0 0 50 50"><circle cx="25" cy="25" r="20" fill="none" stroke="#fff" stroke-width="4" stroke-linecap="round" stroke-dasharray="80 200"/></svg></span></button></div>';
  h += '<p class="mono f full" style="color:var(--g);margin:6px 0 0">Your details are only used to reply to this request. <a href="/privacy/" target="_blank" style="text-decoration:underline">Privacy</a></p></form></div>';
  bBody.innerHTML = h; bBody.scrollTop = 0;
  var first = $('input[name="name"], input[name="artist"]', bBody); if(first && fine) first.focus();
}
function collect(form){
  var d = {};
  $$('input,select,textarea', form).forEach(function(el){
    if(!el.name) return;
    d[el.name] = el.type === 'checkbox' ? (el.checked ? 'Yes' : 'No') : el.value.trim();
  });
  $$('.chip[aria-pressed="true"]', form).forEach(function(c){ var k = c.dataset.name; d[k] = d[k] ? d[k] + ', ' + c.dataset.val : c.dataset.val; });
  return d;
}
function validate(form, d){
  var t = TYPES[state.type], ok = true;
  function bad(name, msg){ var f = $('[data-f="' + name + '"]', form); if(f){ f.classList.add('err'); $('.emsg', f).textContent = msg; } if(ok){ ok = false; var el = f && $('input,select,textarea,.chip', f); if(el) el.focus(); } }
  $$('.f.err', form).forEach(function(f){ f.classList.remove('err'); });
  if(!d.name) bad('name','Please add your name.');
  if(!d.what) bad('what', t.multi ? 'Please pick at least one.' : 'Please pick one.');
  (t.extra || []).forEach(function(x){ if(x[3] && !d[x[0]]) bad(x[0], 'Please fill this in.'); });
  if(!d.date && d.flexible !== 'Yes') bad('date','Pick a date, or switch on “My dates are flexible”.');
  if(t.city && !d.city) bad('city','Please add the city or venue.');
  if(!/^[+\d][\d\s-]{8,}$/.test(d.phone || '')) bad('phone','Please add a phone number we can reach on WhatsApp.');
  if(!/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(d.email || '')) bad('email','Please add a valid email.');
  if(t.detailsReq && !d.details) bad('details','A line or two helps us reply with the right options.');
  return ok;
}
function summary(p){
  var L = ['New ' + p.request + ' request / Circulr Entertainment'];
  if(p.artist) L.push((state.picks && state.picks.length > 1 ? 'Artists: ' : 'Artist: ') + p.artist);
  [['What',p.what],['Name',p.name],['Organisation',p.org],['Date',p.date + (p.flexible === 'Yes' && p.date !== 'Flexible' ? ' (flexible)' : '')],['City / venue',p.city],['Audience',p.audience],['Budget',p.budget],['Phone',p.phone],['Email',p.email],['Details',p.extra],['Notes',p.details]].forEach(function(r){ if(r[1] && String(r[1]).trim()) L.push(r[0] + ': ' + r[1]); });
  return L.join('\n');
}
function submit(form){
  var d = collect(form);
  if(d.website) return; // bot
  if(!validate(form, d)){ var bad = $('.f.err', form); if(bad) hit('error', fieldName(bad)); return; }
  var t = TYPES[state.type];
  var extra = (t.extra || []).map(function(x){ return d[x[0]] ? x[1] + ': ' + d[x[0]] : ''; }).filter(Boolean).join(' | ');
  var p = { request: t.label, artist: state.artist || d.artist || '', artist_city: state.city || '', what: d.what || '', name: d.name, org: d.org || '',
    date: d.date || (d.flexible === 'Yes' ? 'Flexible' : ''), flexible: d.flexible || 'No', city: d.city || '', audience: d.audience || '', budget: d.budget || '',
    phone: d.phone, email: d.email, extra: extra, details: d.details || '', page: location.pathname };
  var btn = $('.sbtn', form); btn.classList.add('loading');
  var minWait = new Promise(function(r){ setTimeout(r, 1300); });
  function viaSheet(){ return CFG.SHEET_URL ? fetch(CFG.SHEET_URL, {method:'POST', mode:'no-cors', headers:{'Content-Type':'text/plain;charset=utf-8'}, body: JSON.stringify(p)}).then(function(){ return true; }, function(){ return false; }) : Promise.resolve(false); }
  var payload = JSON.stringify(Object.assign({ website: d.website || '', elapsed: Date.now() - (state.opened || 0) }, p));
  var send = fetch(CFG.API_URL, {method:'POST', credentials:'same-origin', headers:{'Content-Type':'application/json'}, body: payload})
    .then(function(r){ return r.json().catch(function(){ return {}; }).then(function(j){ return { status: r.status, ok: !!j.ok }; }); })
    .then(function(r){ return r.ok ? true : (r.status === 429 || r.status === 422 ? false : viaSheet()); }, viaSheet);
  Promise.all([send, minWait]).then(function(r){ done(p, r[0]); });
}
function done(p, logged){
  state.sent = true; if(logged){
    if(state.picks){ state.picks.forEach(function(x){ hit('sent', x.n); }); picks = []; savePicks(); }
    else hit('sent', state.artist);
  }
  progress(3);
  var text = summary(p);
  var wa = 'https://wa.me/' + CFG.WHATSAPP + '?text=' + encodeURIComponent(text);
  var subject = encodeURIComponent(p.request + (p.artist ? ': ' + p.artist : '') + ' — ' + p.name), mailBody = encodeURIComponent(text);
  var mail = 'mailto:' + CFG.EMAIL + '?subject=' + subject + '&body=' + mailBody;
  // A computer often has no mail app set up, and then a mailto link does nothing. Open Gmail in a new tab there.
  var gmail = 'https://mail.google.com/mail/?view=cm&fs=1&to=' + encodeURIComponent(CFG.EMAIL) + '&su=' + subject + '&body=' + mailBody;
  bBody.innerHTML = '<div class="stepv done"><svg class="chk" viewBox="0 0 120 120"><circle cx="60" cy="60" r="54"/><path d="M38 62l15 15 30-33"/></svg>' +
    (logged ? '<h3>Request<br><span class="o">received.</span></h3><p>Thanks, ' + esc(p.name.split(' ')[0]) + '. Our team has your request and will reply within one working day. Want a faster reply? Send it to us on WhatsApp too.</p>'
            : '<h3>Almost<br><span class="o">there.</span></h3><p>Thanks, ' + esc(p.name.split(' ')[0]) + '. Tap below to send your request to our team on WhatsApp or email. Everything is already filled in.</p>') +
    '<div class="acts"><a class="btn wapp" href="' + wa + '" target="_blank" rel="noopener" data-cursor="Open">WhatsApp us <span class="arw">→</span></a><a class="btn ghost" href="' + (fine ? gmail + '" target="_blank" rel="noopener' : mail) + '">Email instead</a><button class="btn ghost" type="button" data-close>Close</button></div>' +
    (fine ? '<p class="alt">Don’t use Gmail? Write to <a href="' + mail + '">' + esc(CFG.EMAIL) + '</a></p>' : '') + '</div>';
}
function openBooking(o){
  o = o || {};
  if(o.type && !TYPES[o.type]) o.type = '';
  state = { artist: o.artist || '', city: o.city || '', role: o.role || '', preset: o.type && !ARTIST_TYPES.includes(o.type) ? o.type : '', title: o.title || '', opened: Date.now() };
  if(o.picks && o.picks.length){
    state.picks = o.picks.slice(); state.artist = state.picks.map(function(x){ return x.n; }).join(', ');
    if(state.picks.length === 1) state.city = state.picks[0].c;
  }
  bk.classList.remove('listing'); $('.panel', bk).setAttribute('aria-label', 'Booking request'); $('.ph .mono', bk).textContent = 'Booking request';
  if(!bk.classList.contains('open')) lastFocus = document.activeElement;
  if(state.picks) state.picks.forEach(function(x){ hit('open', x.n); });
  else hit('open', state.artist || '(' + (state.title || (state.preset ? TYPES[state.preset].label : 'Book now')) + ')');
  if(state.preset) step2(state.preset); else if(o.type) step2(o.type); else step1();
  showPanel();
}
function showPanel(){
  bk.classList.add('open'); bk.setAttribute('aria-hidden','false'); body.classList.add('bk-open');
  body.style.overflow = 'hidden';
  setTimeout(function(){ var x = $('.x', bk); if(x && !fine) x.focus(); }, 50);
}
function closeBooking(){
  formLeft();
  bk.classList.remove('open'); bk.setAttribute('aria-hidden','true'); body.classList.remove('bk-open');
  body.style.overflow = '';
  if(lastFocus && lastFocus.focus) lastFocus.focus();
}
window.openBooking = openBooking;
bk.addEventListener('click', function(e){
  if(e.target.closest('[data-close]')){ e.preventDefault(); closeBooking(); return; }
  if(e.target.closest('[data-list]')){ openList(); return; }
  if(e.target.closest('[data-check]')){ openBooking({ picks: picks }); return; }
  var drop = e.target.closest('[data-drop]');
  if(drop){ picks = picks.filter(function(x){ return x.n !== drop.dataset.drop; }); savePicks(); drawList(); var nx = $('[data-drop],.sla', bBody); if(nx) nx.focus(); return; }
  var opt = e.target.closest('.opt'); if(opt){ step2(opt.dataset.type); return; }
  if(e.target.closest('[data-back]') || e.target.closest('[data-change]')){ step1(); return; }
  var ch = e.target.closest('.chip[data-name]');
  if(ch){
    if(ch.parentNode.hasAttribute('data-multi')) ch.setAttribute('aria-pressed', ch.getAttribute('aria-pressed') !== 'true');
    else $$('.chip[data-name="' + ch.dataset.name + '"]', bBody).forEach(function(c){ var on = c === ch; c.setAttribute('aria-pressed', on); c.setAttribute('aria-checked', on); });
    var f = ch.closest('.f'); if(f) f.classList.remove('err');
    touched(ch);
  }
});
bk.addEventListener('submit', function(e){ e.preventDefault(); submit(e.target); });
addEventListener('pagehide', function(){ if(bk.classList.contains('open')) formLeft(); });
bk.addEventListener('input', function(e){ touched(e.target); var f = e.target.closest('.f'); if(f) f.classList.remove('err'); });
addEventListener('keydown', function(e){
  var rb = e.target.closest && e.target.closest('[role="button"]');
  if(rb && e.target === rb && (e.key === 'Enter' || e.key === ' ')){ e.preventDefault(); rb.click(); return; }
  if(e.key === 'Escape'){ if(bk.classList.contains('open')) closeBooking(); else if(body.classList.contains('menu-open') && burger) burger.click(); }
  if(e.key === 'Tab' && bk.classList.contains('open')){
    var f = $$('button,a[href],input:not([tabindex="-1"]),select,textarea', $('.panel', bk)).filter(function(el){ return el.offsetParent !== null; });
    if(!f.length) return;
    if(e.shiftKey && document.activeElement === f[0]){ e.preventDefault(); f[f.length-1].focus(); }
    else if(!e.shiftKey && document.activeElement === f[f.length-1]){ e.preventDefault(); f[0].focus(); }
  }
});
document.addEventListener('click', function(e){
  if(!e.target.closest('.av')) $$('.av.big').forEach(function(x){ x.classList.remove('big'); });
  var b = e.target.closest('[data-book]'); if(!b || e.target.closest('a.ig')) return;
  e.preventDefault();
  if(body.classList.contains('menu-open') && burger) burger.click();
  openBooking({ type: b.dataset.book || '', title: b.dataset.title || '', artist: b.dataset.artist || '', city: b.dataset.city || '', role: b.dataset.role || '' });
});
if(location.hash === '#book') setTimeout(function(){ openBooking({}); }, startDelay + 200);

})();
