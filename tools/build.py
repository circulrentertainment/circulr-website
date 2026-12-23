#!/usr/bin/env python3
"""Generates the static pages of circulrentertainment.com.
Run from the repo root:  python3 tools/build.py
Shared look and behaviour live in site/site.css and site/site.js; the roster lives in site/artists.js."""
import os, sys, json, html
sys.path.insert(0, os.path.dirname(os.path.abspath(__file__)))
import scene_art, images

ROOT = os.path.dirname(os.path.dirname(os.path.abspath(__file__)))
DOMAIN = 'https://circulrentertainment.com'
PHONE, PHONE_TXT = '+919282041414', '+91 92820 41414'
EMAIL, IG = 'circulrentertainment@gmail.com', 'circulrentertainment'
WA = 'https://wa.me/919282041414'
VER = '20270130'
UPDATED = '2026-12-23'  # shown to search engines in sitemap.xml: change it when the pages change
PAGES = []
e = html.escape
# Instagram handles live in site/artists.js (window.CIRCULR_IG); names with a handle become links.
_ig = {'Varun Grover': 'vidushak'}
_ig.update(__import__('re').findall(r'^  "([^"]+)": "([^"]+)"', open(os.path.join(ROOT, 'site', 'artists.js')).read().split('CIRCULR_IG', 1)[-1], __import__('re').M))
_av = set(__import__('re').findall(r'"([a-z0-9-]+)"', open(os.path.join(ROOT, 'site', 'artists.js')).read().split('CIRCULR_AV', 1)[-1]))
def avatar(n):
    k = __import__('re').sub(r'[^a-z0-9]+', '-', n.lower()).strip('-')
    if k in _av: return f'<i class="av" title="{e(n)}"><img src="/img/avatars/{k}.jpg" alt="" loading="lazy" width="80" height="80"></i>'
    p = n.split()
    return f'<i class="av ini" aria-hidden="true">{e((p[0][0] + (p[-1][0] if len(p) > 1 else "")).upper())}</i>'
def ig(n, cls='ig'):
    h = _ig.get(n)
    if not h: return e(n)
    url = h if h.startswith('http') else f'https://www.instagram.com/{h}/'
    where = 'YouTube' if 'youtu' in url else 'Instagram'
    return f'<a class="{cls}" href="{e(url)}" target="_blank" rel="noopener" title="{e(n)} on {where}">{e(n)}</a>'

NAV = [('Artists', '/artists/'), ('Sponsorships', '/sponsorships/'), ('Events', '/events/'), ('IPs', '/ips/'), ('About', '/#about'), ('Contact', '#contact')]
OP_URL = 'https://onepartnr.com/'

def head(title, desc, path, extra=''):
    url = DOMAIN + path
    return f'''<!DOCTYPE html>
<html lang="en" class="js-off" data-theme="dark">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<title>{e(title)}</title>
<meta name="description" content="{e(desc)}">
<link rel="canonical" href="{url}">
<meta name="theme-color" content="#070707">
<script>try{{var t=localStorage.getItem('c_theme');if(t==="light"||t==="dark")document.documentElement.setAttribute('data-theme',t)}}catch(e){{}}</script>
<meta property="og:type" content="website">
<meta property="og:site_name" content="Circulr Entertainment">
<meta property="og:title" content="{e(title)}">
<meta property="og:description" content="{e(desc)}">
<meta property="og:url" content="{url}">
<meta property="og:image" content="{DOMAIN}/img/circulr-logo.png">
<meta name="twitter:card" content="summary_large_image">
<link rel="icon" type="image/png" sizes="32x32" href="/img/favicon-32.png">
<link rel="icon" type="image/png" sizes="48x48" href="/img/favicon-48.png">
<link rel="icon" type="image/png" sizes="512x512" href="/img/favicon-512.png">
<link rel="apple-touch-icon" href="/img/apple-touch-icon.png">
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Archivo:wdth,wght@62..125,400..900&family=Montserrat:wght@400;500;600;700;800&family=JetBrains+Mono:wght@400;500&display=swap" rel="stylesheet">
<link rel="stylesheet" href="/site/site.css?v={VER}">
{extra}</head>
<body>
<a class="skip" href="#main">Skip to content</a>
<div class="progress" aria-hidden="true"></div>
'''

THEME = '<button class="theme" type="button" aria-label="Switch to light mode"><svg class="moon" viewBox="0 0 24 24"><path d="M20 14.5A8 8 0 0 1 9.5 4a8 8 0 1 0 10.5 10.5z"/></svg><svg class="sun" viewBox="0 0 24 24"><circle cx="12" cy="12" r="4.2"/><path d="M12 2v2.4M12 19.6V22M2 12h2.4M19.6 12H22M4.9 4.9l1.7 1.7M17.4 17.4l1.7 1.7M4.9 19.1l1.7-1.7M17.4 6.6l1.7-1.7"/></svg></button>'

def header(active, dark=False):
    links = ''.join(f'<a class="l{" on" if n == active else ""}" href="{h}">{n}</a>' for n, h in NAV)
    big = ''.join(f'<a class="big" href="{h}"><span>{n}</span></a>' for n, h in NAV if n != 'Contact')
    return f'''<header class="hdr{" on-dark" if dark else ""}">
  <a class="logo" href="/" aria-label="Circulr Entertainment home"><img src="/img/circulr-wordmark.png" alt="Circulr Entertainment" width="900" height="164"></a>
  <nav class="nav" aria-label="Main">{links}{THEME}<button class="btn" type="button" data-book data-magnetic=".25" data-cursor="Book">Book now <span class="arw">→</span></button>
  <button class="burger" type="button" aria-label="Menu" aria-expanded="false"><i></i><i></i></button></nav>
</header>
<div class="mmenu" aria-hidden="true">{big}
  <div class="mct"><a class="tel" href="tel:{PHONE}">{PHONE_TXT}</a><span class="ics"><a href="{WA}" target="_blank" rel="noopener" aria-label="WhatsApp" title="WhatsApp">{ic('wa')}</a><a href="mailto:{EMAIL}" aria-label="Email" title="Email">{ic('mail')}</a><a href="https://instagram.com/{IG}" target="_blank" rel="noopener" aria-label="Instagram" title="Instagram">{ic('ig')}</a></span></div>
</div>
'''

ICONS = {"call": "<path d=\"M5 4h4l2 5-2.5 1.5a11 11 0 0 0 5 5L15 13l5 2v4a2 2 0 0 1-2 2A16 16 0 0 1 3 6a2 2 0 0 1 2-2\"/>", "wa": "<path d=\"M3 21l1.7-5A8.5 8.5 0 1 1 8 19.4z\"/><path d=\"M9 9.5c.5 2.5 2.5 4.5 5 5l1.2-1.2 2 .8-.5 1.6c-3.6.4-8.4-4.4-8-8l1.6-.5.8 2z\"/>", "mail": "<rect x=\"3\" y=\"5\" width=\"18\" height=\"14\" rx=\"2\"/><path d=\"M3 7l9 6 9-6\"/>", "ig": "<rect x=\"3\" y=\"3\" width=\"18\" height=\"18\" rx=\"5\"/><circle cx=\"12\" cy=\"12\" r=\"4\"/><circle cx=\"17.3\" cy=\"6.7\" r=\".6\"/>"}
def ic(k): return f'<i><svg viewBox="0 0 24 24">{ICONS[k]}</svg></i>'

def footer():
    return f'''<footer class="foot" id="contact">
  <div class="fring" aria-hidden="true"></div>
  <p class="mono">Have something in mind?</p>
  <h2 class="disp big" data-split>Let's make<br>it happen.</h2>
  <div class="row">
    <button class="btn k" type="button" data-book data-magnetic=".3" data-cursor="Book">Start a booking <span class="arw">→</span></button>
    <div class="contact" aria-label="Contact details">
      <a class="ct" href="tel:{PHONE}">{ic('call')}<span><small>Call</small>{PHONE_TXT}</span></a>
      <a class="ct" href="{WA}" target="_blank" rel="noopener">{ic('wa')}<span><small>WhatsApp</small>{PHONE_TXT}</span></a>
      <a class="ct" href="mailto:{EMAIL}">{ic('mail')}<span><small>Email</small>{EMAIL}</span></a>
      <a class="ct" href="https://instagram.com/{IG}" target="_blank" rel="noopener">{ic('ig')}<span><small>Instagram</small>@{IG}</span></a>
    </div>
  </div>
  <div class="bottom mono">
    <span>© Circulr Entertainment · Guwahati → Pan-India</span>
    <span><a href="/artists/">Artists</a> · <a href="/sponsorships/">Sponsorships</a> · <a href="/events/">Events</a> · <a href="/ips/">IPs</a> · <a href="/the-hangout-club/" data-no-trans>The Hangout Club</a> · <a href="/formula-1-community/">The Formula 1 Community</a> · <a href="/privacy/">Privacy</a></span>
  </div>
</footer>
<div class="mbar"><a href="tel:{PHONE}">Call</a><a href="{WA}" target="_blank" rel="noopener">WhatsApp</a><button class="bkb" type="button" data-book>Book now</button></div>
'''

def tail(scripts=()):
    s = ''.join(f'<script src="{x}?v={VER}" defer></script>\n' for x in scripts)
    return s + f'<script src="/site/site.js?v={VER}" defer></script>\n</body>\n</html>\n'

def phead(crumbs, h1, lede, cls='', scene=''):
    import re as _re
    longest = max(len(w) for w in _re.split(r'<br>|\s+', html.unescape(_re.sub(r'&shy;', '', h1))) if w)
    fs = f' style="font-size:min(190px,12.4vw,calc((100vw - 2 * var(--pad)) / {longest * 0.9:.2f}))"'
    cr = ' / '.join(f'<a href="{h}">{n}</a>' if h else f'<b>{n}</b>' for n, h in crumbs)
    sec = f' scene sc-{scene}" style="--h:{scene_art.HEIGHT[scene]}' if scene else ''
    return f'''<section class="phead{sec}">
  <div class="crumb mono"><span>{cr}</span><span>Circulr Entertainment</span></div>
  <div class="title"><h1 class="disp{cls}"{fs} data-split>{h1}</h1><p class="lede" data-reveal>{lede}</p></div>
{scene_art.scene(scene) if scene else ''}</section>
'''

def ldjson(d): return '<script type="application/ld+json">' + json.dumps({'@context': 'https://schema.org', **d}, ensure_ascii=False).replace('</', '<\\/') + '</script>\n'

CRUMBS = {'/artists/': 'Artists', '/sponsorships/': 'Sponsorships', '/events/': 'Events', '/ips/': 'IPs', '/privacy/': 'Privacy',
          '/artists/stand-up-comedians/': 'Stand-Up Comedians', '/artists/musicians/': 'Musicians', '/artists/content-creators/': 'Content Creators', '/artists/others/': 'Others',
          '/the-hangout-club/': 'The Hangout Club', '/formula-1-community/': 'The Formula 1 Community'}
def crumbs_ld(path):
    trail = ['/'] + (['/artists/'] if path.startswith('/artists/') and path != '/artists/' else ['/ips/'] if path in ('/the-hangout-club/', '/formula-1-community/') else []) + [path]
    return ldjson({'@type': 'BreadcrumbList', 'itemListElement': [{'@type': 'ListItem', 'position': i + 1, 'name': CRUMBS.get(p, 'Home'), 'item': DOMAIN + p} for i, p in enumerate(trail)]})

def event_ld(name, date, venue, blurb, img, path):
    """Event details for search engines. date must read like 'Sunday, 27 September 2026'; anything else is left out."""
    from datetime import datetime
    try: day = datetime.strptime(date.split(', ')[-1], '%d %B %Y').strftime('%Y-%m-%d')
    except ValueError: return ''
    place, _, area = venue.partition(', ')
    ev = {'@type': 'Event', 'name': html.unescape(name), 'startDate': day, 'eventStatus': 'https://schema.org/EventScheduled', 'eventAttendanceMode': 'https://schema.org/OfflineEventAttendanceMode',
          'location': {'@type': 'Place', 'name': html.unescape(place), 'address': {'@type': 'PostalAddress', 'streetAddress': area, 'addressLocality': 'Guwahati', 'addressRegion': 'Assam', 'addressCountry': 'IN'}},
          'description': html.unescape(blurb), 'url': DOMAIN + path, 'organizer': {'@type': 'Organization', 'name': 'Circulr Entertainment', 'url': DOMAIN}}
    if img: ev['image'] = DOMAIN + img
    return ldjson(ev)

def page(path, title, desc, active, body, scripts=(), extra='', dest=None):
    PAGES.append(path)
    if path != '/': extra += crumbs_ld(path)
    out = head(title, desc, path, extra) + header(active, 'class="phead scene' in body) + '<main id="main">\n' + body + '</main>\n' + footer() + tail(scripts)
    i = out.index('<body>')
    out = out[:i] + __import__('re').sub(r'>([^<]*)', lambda m: '>' + __import__('re').sub(r'\bIPs\b', 'IP<span class="lc">s</span>', m.group(1)), out[i:])
    out = images.lighten(out)
    fp = os.path.join(ROOT, dest) if dest else (os.path.join(ROOT, path.strip('/'), 'index.html') if path != '/' else os.path.join(ROOT, 'index.html'))
    os.makedirs(os.path.dirname(fp), exist_ok=True)
    open(fp, 'w').write(out)
    print('wrote', os.path.relpath(fp, ROOT))

def arrow(): return '<span class="arrowc" aria-hidden="true">→</span>'

def rows(items):
    return '<div class="rows">' + ''.join(
        f'<div class="row-i" data-reveal><span class="n mono">{i+1:02d}</span><h3>{t}</h3><p>{d}</p>{arrow()}</div>'
        for i, (t, d) in enumerate(items)) + '</div>'

def steps(items, cls='steps4'):
    return f'<div class="{cls}">' + ''.join(
        f'<div class="step" data-reveal style="transition-delay:{i*0.08:.2f}s"><div class="k">{i+1:02d}</div><h4>{t}</h4><p>{d}</p></div>'
        for i, (t, d) in enumerate(items)) + '</div>'

def cards(items, filters=None, cls='cards'):
    f = ''
    if filters:
        f = '<div class="filters" data-filters>' + ''.join(
            f'<button class="chip" type="button" data-f="{k}" aria-pressed="{str(k=="all").lower()}">{n}</button>' for k, n in filters) + '</div>'
    c = ''.join(
        f'<figure class="card" data-type="{t}" data-reveal style="margin:0;transition-delay:{(i%3)*0.08:.2f}s"><img src="/img/{img}" alt="{e(alt)}" loading="lazy"><figcaption class="cap"><span class="mono">{e(tag)}</span><b>{e(name)}</b><span>{e(sub)}</span></figcaption></figure>'
        for i, (t, img, tag, name, sub, alt) in enumerate(items))
    return f + f'<div class="{cls}">' + c + '</div>'

def sec(label, h2, p, inner):
    return f'''<section class="sec">
  <div class="sec-h"><div><p class="mono label" data-reveal>{label}</p><h2 class="disp" data-split>{h2}</h2></div>{f'<p data-reveal>{p}</p>' if p else ''}</div>
  {inner}
</section>
'''

def cta(h2, btn, book, title=''):
    t = f' data-title="{e(title)}"' if title else ''
    return f'''<section class="cta-band"><h2 class="disp" data-split>{h2}</h2>
  <button class="btn" type="button" data-book="{book}"{t} data-magnetic=".3" data-cursor="Book">{btn} <span class="arw">→</span></button></section>
'''

# ------------------------------------------------------------------ HOME
QUADS = [
    ('01 / Talent', 'Artists', 'Comedians, musicians, creators and more, <b>booked end to end</b>.', '/artists/'),
    ('02 / Brands', 'Sponsorships', 'Brands and stages, <b>matched with intent</b>.', '/sponsorships/'),
    ('03 / Live', 'Events', 'Shows, tours and IPs, <b>booked and produced end to end</b>.', '/events/'),
    ('04 / Communities', 'IPs', 'The Hangout Club and our <b>F1 community &amp; watch parties</b>.', '/ips/'),
]
quad = ''.join(f'<a class="q" href="{h}" data-cursor="Explore"><span class="n mono">{n}</span><h2 class="disp" data-split data-delay="{0.15*i:.2f}">{t}</h2><p class="sub">{s}</p><span class="go" aria-hidden="true">→</span></a>'
               for i, (n, t, s, h) in enumerate(QUADS))
# The wheel in the middle: hovering a service turns it to that service's four pictures (photos in img/wheel, 600x600).
WHEEL = [
    ['biswa-kalyan-rath', 'anjana-padmanabhan', 'naman-anand', 'rahul-dua'],
    ['/img/f1c/partners/red-bull.svg', '/img/f1c/partners/monster-energy.png', '/img/wheel/heineken-on-dark.png', None],
    ['ranveer-singh', 'zaeden', 'arjun-kanungo', 'shahid-kapoor'],
    ['/img/thc-logo-1600.png', 'f1-group', 'trivia-group', '/img/f1c/f1c-logo-new.png']  # logos on opposite quarters,
]
def wheel_pic(p, first):
    if p is None: return '<span class="wa yb disp">Your<br>brand<br><b>here</b></span>'
    src = 'src' if first else 'data-src'  # the first set loads with the page, the rest right after it
    if p.startswith('/'): return f'<span class="wa lg"><img {src}="{p}" alt=""></span>'
    return f'<img class="wa" {src}="/img/wheel/{p}.jpg?v={VER}" alt="" width="600" height="600">'
wheel = ''.join(f'<div class="wl{" on" if k == 0 else ""}">' + ''.join(f'<div class="ws s{j+1}"><div class="wi">{wheel_pic(p, k == 0)}</div></div>' for j, p in enumerate(ps)) + '</div>' for k, ps in enumerate(WHEEL))
ring = f'''<div class="ringwrap" aria-hidden="true">
  <svg class="ringtxt" viewBox="0 0 580 580"><defs><path id="rp" d="M290,290 m-272,0 a272,272 0 1,1 544,0 a272,272 0 1,1 -544,0"/></defs>
  <text fill="#8a8a8a" font-family="JetBrains Mono, monospace" font-size="12.5" letter-spacing="4"><textPath href="#rp" textLength="1700" lengthAdjust="spacing">CIRCULR ENTERTAINMENT ✺ TALENT · SPONSORSHIPS · EVENTS · IP&#115; ✺ GUWAHATI → PAN-INDIA ✺ BOOK YOUR ARTIST ✺</textPath></text></svg>
  <div class="ring"><div class="wheel"><div class="wturn">{wheel}<i class="cross1"></i><i class="cross2"></i></div></div><div class="core"><img src="/img/circulr-wordmark.png" alt=""></div></div>
</div>'''
names = ['Abhishek Upmanyu', 'Gaurav Kapoor', 'Varun Grover', 'Anirban Dasgupta', 'Gurleen Pannu', 'Raunaq Rajani', 'Shamik Chakrabarti', 'Suhani Shah']
mq = ''.join(f'<span>{ig(n, "ig mq")}</span><span class="st">✺</span>' for n in names)
home = f'''<section class="hero">
  <h1 class="skip">Circulr Entertainment: artists, sponsorships, events and IPs</h1>
  <div class="quad">{quad}</div>
  {ring}
  <p class="hint mono">Hover a service ✺ click to explore</p>
</section>
<div class="marquee" aria-label="Some of the artists we work with"><div class="track">{mq}{mq}</div></div>
<section class="about" id="about">
  <div>
    <p class="mono label" data-reveal>About Circulr</p>
    <h2 class="disp" data-split>Born in the Northeast. Booked across India.</h2>
    <p class="t" data-reveal>Circulr Entertainment is a talent management and live events company from Guwahati. We bring artists to audiences, brands to stages and ideas to life, and we take care of everything in between: the booking, the production and the night itself.</p>
    <p class="t" data-reveal style="margin-top:18px">One team for the artist, the brand and the audience.</p>
  </div>
  <div class="founder" data-reveal>
    <div class="mono-ring"><svg viewBox="0 0 132 132" class="spin"><circle cx="66" cy="66" r="64" fill="none" stroke="#ec5100" stroke-width="1.5" stroke-dasharray="4 7"/></svg><b>VJ</b></div>
    <p class="mono label" style="margin:0">Founder</p>
    <div class="nm">Vaibhav Jain</div>
    <p>Vaibhav founded Circulr Entertainment after years in event management, talent management and artist bookings. Before Circulr, he worked in artist and tour management, planning nationwide tours for leading stand-up comedians and working with artists, brands and corporate clients.</p>
    <p>That experience led him to build a company that connects great talent with meaningful opportunities. Today he leads Circulr’s talent management, live events, brand collaborations and original IPs, with one goal: to build one of India’s most trusted entertainment companies.</p>
  </div>
  <div>
    <p class="mono label" data-reveal>What we've done</p>
    <ul class="exp">
      <li data-reveal><span class="mono">Talent</span>Stand-up shows &amp; tours</li>
      <li data-reveal><span class="mono">Brands</span>Artist × brand campaigns</li>
      <li data-reveal><span class="mono">Live</span>Concerts &amp; college fests</li>
      <li data-reveal><span class="mono">Film</span>Movie promotions</li>
      <li data-reveal><span class="mono">IPs</span>The Hangout Club &amp; F1 watch parties</li>
    </ul>
  </div>
</section>
<section class="crew" data-reveal>
  <figure><img src="/img/founder-group.jpg" alt="Vaibhav Jain with artists and collaborators Circulr has worked with" width="2400" height="992" loading="lazy"><figcaption class="mono">Vaibhav with the artists &amp; collaborators we’ve worked with</figcaption></figure>
</section>
'''
ld = json.dumps({"@context": "https://schema.org", "@type": "Organization", "name": "Circulr Entertainment", "url": DOMAIN,
                 "logo": DOMAIN + "/img/circulr-logo.png", "email": EMAIL, "telephone": PHONE,
                 "address": {"@type": "PostalAddress", "addressLocality": "Guwahati", "addressRegion": "Assam", "addressCountry": "IN"},
                 "founder": {"@type": "Person", "name": "Vaibhav Jain"}, "sameAs": [f"https://instagram.com/{IG}"]})
page('/', 'Circulr Entertainment | Artists, Sponsorships, Events & IPs',
     'Circulr Entertainment is a talent management and live events company from Guwahati, booking comedians, musicians and creators and producing events across India.',
     '', home, extra=f'<script type="application/ld+json">{ld}</script>\n')

# ------------------------------------------------------------------ ARTISTS
TILES = [
    ('stand-up-comedians', 'Stand-Up<br>Comedians', 'Our full roster of comedians, searchable by name and city.', 'tiles/comedians-photo.jpg', 'Roster'),
    ('musicians', 'Musicians', 'Singers, bands and live acts for stages of every size.', 'tiles/musicians-photo.jpg', 'Roster'),
    ('content-creators', 'Content<br>Creators', 'Creators for campaigns, collaborations and appearances.', 'tiles/creators-photo.jpg', 'Roster'),
    ('others', 'Others', 'Mentalists, magicians and acts that don’t fit a box.', 'tiles/others-photo.jpg', 'Roster'),
]
tiles = ''.join(f'''<a class="tile" href="/artists/{s}/" data-cursor="Open" data-reveal style="transition-delay:{(i%2)*0.1:.1f}s">
  <div class="circ{' ph' if not img else ' pic' if img.endswith('.jpg') else ''}"{f' style="background-image:url(/img/{img})"' if img else ''}></div>
  <div class="top"><span class="mono">{i+1:02d} / {tag}</span>{arrow()}</div>
  <div><h2 class="disp">{t}</h2><p class="meta">{m}</p></div></a>''' for i, (s, t, m, img, tag) in enumerate(TILES))
FAQ = [
    ('How do I book an artist?', 'Open the artist’s category, tap their name and tell us your date, city and type of event. It takes under a minute, and we reply within one working day.'),
    ('What if I don’t have an artist in mind?', 'Tap “Book now”, leave the artist blank and tell us about your event. We’ll suggest artists who fit it.'),
    ('What can I book an artist for?', 'Corporate shows, college fests, weddings, birthdays and other private events, and brand collaborations such as reels and campaign shoots.'),
    ('Do you work outside Guwahati?', 'Yes. We’re based in Guwahati and book artists and produce events across India.'),
    ('Can you run the whole event, not only the artist?', 'Yes. We can take care of the concept, planning, production and show day. See the <a href="/events/">Events page</a>.'),
    ('What if my date isn’t fixed yet?', 'Send your request anyway and switch on “My dates are flexible” in the form.'),
]
faq_html = sec('Good to know', 'Booking<br>questions', '', '<div class="faq">' + ''.join(f'<details data-reveal><summary><h3>{q}</h3><i aria-hidden="true"></i></summary><p>{a}</p></details>' for q, a in FAQ) + '</div>')
faq_ld = ldjson({'@type': 'FAQPage', 'mainEntity': [{'@type': 'Question', 'name': q, 'acceptedAnswer': {'@type': 'Answer', 'text': a.replace('href="/', f'href="{DOMAIN}/')}} for q, a in FAQ]})
page('/artists/', 'Artists | Circulr Entertainment', 'Book stand-up comedians, musicians, content creators and other acts through Circulr Entertainment.',
     'Artists', phead([('Home', '/'), ('Artists', '')], 'Artists', 'Pick a category, find your artist and send a booking request in under a minute.', scene='artists') +
     f'<section class="tiles">{tiles}</section>\n' + faq_html + cta('Not sure who<br>fits best?', 'Ask us', '', 'Help me pick an artist'), extra=faq_ld)

def catalogue(key, role):
    return f'''<section data-catalogue="{key}" data-role="{e(role)}">
  <div class="bar"><label class="search"><span aria-hidden="true">⌕</span><input type="search" placeholder="Search by name" aria-label="Search artists"></label><span class="cat-chips" style="display:contents"></span></div>
  <nav class="az" aria-label="Jump to letter"></nav>
  <div class="cat-list" aria-live="polite"></div>
</section>
'''

# Featured comedians (photos from Circulr's own shows) and a log of recent work.
_roster = {}
_src = open(os.path.join(ROOT, 'site', 'artists.js')).read()
for _n, _c in __import__('re').findall(r'\["([^"]+)", "([^"]+)"', _src): _roster.setdefault(_n, _c)

FEAT = [('Abhishek Upmanyu', 'abhishek-upmanyu-thane.jpg'), ('Gaurav Kapoor', 'gaurav-kapoor-mumbai.jpg'),
        ('Anirban Dasgupta', 'anirban-dasgupta-pune.jpg'), ('Varun Grover', 'varun-grover-mumbai.jpg'),
        ('Gurleen Pannu', 'gurleen-pannu-pune.jpg'), ('Raunaq Rajani', 'raunaq-rajani-starbucks.jpg'),
        ('Shamik Chakrabarti', 'shamik-chakrabarti-pretoria-capitals-sa20.jpg'), ('Inder Sahani', 'inder-sahani-noida.jpg'),
        ('Joel Dsouza', 'joel-dsouza-pune.jpg'), ('Daniel Fernandes', 'daniel-fernandes-mumbai.jpg'),
        ('Inder Sahani', 'inder-sahani-mumbai.jpg'), ('Varun Grover', 'varun-grover-mumbai-2.jpg'), ('Joel Dsouza', 'joel-dsouza-karjat.jpg'), ('Piyush Sharma', 'piyush-sharma-mumbai.jpg'), ('Relationshit Advice', 'relationshit-advice-mumbai-wide.jpg', 'Comedy talk show · Mumbai'),
        ('Nation Wants To Guess', 'nation-wants-to-guess-mumbai-wide.jpg', 'Comedy quiz show · Mumbai')]
def featured(items=None, role='Stand-up comedian', loop=False, blurb='A few of the comedians we’ve put on stage. Tap one to start a booking, or search the full roster below.'):
    def card(n, img, show=None, city=None):
        # A show is a picture only; an artist opens a booking for that artist.
        if show:
            return f'''<div class="fc show">
<div class="im" style="background-image:url(/img/{img})"></div><div class="tx"><span><b>{e(n)}</b><span class="mono">{e(show)}</span></span></div></div>'''
        else:
            c = city or _roster.get(n, '')
            attrs, sub, name = f'data-book data-artist="{e(n)}" data-city="{e(c)}" data-role="{e(role)}"', c, ig(n)
        return f"""<div role="button" tabindex="0" class="fc" {attrs} data-cursor="Book">
<div class="im" style="background-image:url(/img/{img})"></div><div class="tx"><span><b>{name}</b><span class="mono">{e(sub)}</span></span>{arrow()}</div></div>"""
    c = ''.join(card(*it) for it in (items or FEAT))
    n = len(items or FEAT)
    # loop: the cards run twice in a moving track. The copy stays clickable but is hidden from screen readers and skipped by Tab.
    c2 = c.replace('tabindex="0"', 'tabindex="-1"').replace('<a ', '<a tabindex="-1" ')
    strip = (f'<div class="cfeat loop" data-reveal><div class="ltrack" style="--dur:{n * 5}s">{c}<div class="lcopy" aria-hidden="true">{c2}</div></div></div>'
             if loop else f'<div class="cfeat" data-reveal>{c}</div>')
    return f"""<section class="seclite"><div class="sec-h"><div><p class="mono label" data-reveal>Featured</p><h2 class="disp" data-split>On stage<br>with Circulr</h2></div><p data-reveal>{blurb}</p></div>
{strip}</section>
"""
FEAT_MUSIC = [('Arjun Kanungo', 'arjun-kanungo-nm-umang.jpg', None, 'Mumbai'), ('Zaeden', 'zaeden-nm-umang-live.jpg', None, 'Mumbai'),
              ('Zaeden', 'zaeden-shor-sharaaba.jpg', None, 'Mumbai')]
FEAT_OTHERS = [('Ranveer Singh', 'ranveer-singh-nm-umang.jpg', None, 'Mumbai')]
WORK = [('Abhishek Upmanyu', 'Live show', 'Thane'), ('Gaurav Kapoor', 'Live show', 'Mumbai'), ('Anirban Dasgupta', 'Live show', 'Pune'),
        ('Varun Grover', 'Live show', 'Mumbai'), ('Gurleen Pannu', 'Live show', 'Pune'),
        ('Inder Sahani', 'Live show', 'Noida'), ('Joel Dsouza', 'Live show', 'Pune'),
        ('Daniel Fernandes', 'Live show', 'Mumbai'),
        ('Joel Dsouza', 'Live show', 'Karjat'), ('Piyush Sharma', 'Live show', 'Mumbai'), ('Inder Sahani', 'Live show', 'Mumbai'), ('Raunaq Rajani', 'Relationshit Advice · Live show', 'Mumbai'),
        ('Raunaq Rajani', 'Brand collaboration · Starbucks', 'Content'), ('Gurleen Pannu', 'Brand collaboration · Swiggy Servd', 'Content'),
        ('Shamik Chakrabarti', 'Brand collaboration · Pretoria Capitals (SA20)', 'Content')]
def worklog(rows=None, what='comedians'):
    r = ''.join(f'<div class="logr"><b class="nmr">{avatar(a)}{ig(a)}</b><span>{e(w)}</span><span class="mono">{e(c)}</span></div>' for a, w, c in (rows or WORK))
    return f"""<section class="sec"><div class="sec-h"><div><p class="mono label" data-reveal>Our work</p><h2 class="disp" data-split>Previous<br>work</h2></div><p data-reveal>Shows we’ve produced and brand work we’ve delivered with {what}.</p></div>
<div class="logc" data-reveal><div class="logr hd"><span>Artist</span><span>What</span><span>Where</span></div>{r}</div></section>
"""

page('/artists/stand-up-comedians/', 'Book Stand-Up Comedians | Circulr Entertainment',
     'Book India’s best stand-up comedians for corporate shows, college fests, brand collaborations and private events through Circulr Entertainment.',
     'Artists', phead([('Home', '/'), ('Artists', '/artists/'), ('Stand-Up Comedians', '')], 'Stand-Up<br>Comedians',
                      'Search the roster, tap a name and tell us about your event. We handle the rest.', scene='comedians') +
     featured(loop=True) + catalogue('comedians', 'Stand-up comedian') + worklog() + cta('Don’t see<br>your pick?', 'Tell us who', ''), scripts=['/site/artists.js'])
page('/artists/others/', 'Mentalists, Magicians & More | Circulr Entertainment',
     'Book mentalists, magicians and unique acts for your event through Circulr Entertainment.',
     'Artists', phead([('Home', '/'), ('Artists', '/artists/'), ('Others', '')], 'Others',
                      'Mind-readers, magicians and acts that make a room lean in.', scene='others') +
     featured(FEAT_OTHERS, 'Actor', blurb='A few of the names we’ve put on stage. Tap one to start a booking, or search the full roster below.') +
     catalogue('others', 'Artist') + cta('Looking for<br>something else?', 'Tell us', ''), scripts=['/site/artists.js'])

page('/artists/musicians/', 'Book Singers & Musicians | Circulr Entertainment',
     'Book singers and live acts for concerts, college fests, corporate nights and weddings through Circulr Entertainment.',
     'Artists', phead([('Home', '/'), ('Artists', '/artists/'), ('Musicians', '')], 'Musicians',
                      'Singers and live acts for stages of every size. Tap a name and tell us about your event.', scene='musicians') +
     featured(FEAT_MUSIC, 'Singer', blurb='A few of the singers we’ve put on stage. Tap one to start a booking, or search the full roster below.') +
     catalogue('musicians', 'Singer') + cta('Looking for<br>a different sound?', 'Tell us', ''), scripts=['/site/artists.js'])
page('/artists/content-creators/', 'Book Content Creators | Circulr Entertainment',
     'Book content creators for brand campaigns, collaborations and appearances through Circulr Entertainment.',
     'Artists', phead([('Home', '/'), ('Artists', '/artists/'), ('Content Creators', '')], 'Content<br>Creators',
                      'Creators for campaigns, collaborations and appearances. Tap a name and share your brief.', scene='creators') +
     catalogue('creators', 'Content creator') + cta('Need a different<br>creator?', 'Tell us', ''), scripts=['/site/artists.js'])

# ------------------------------------------------------------------ SPONSORSHIPS
# Sponsorships are run together with our partner agency OnePartnr (onepartnr.com).
partner = f"""<div class="partner" data-reveal>
  <a class="pl" href="{OP_URL}" target="_blank" rel="noopener" aria-label="OnePartnr website" data-cursor="Visit"><img class="ic" src="/img/partners/onepartnr-icon.png" alt="" width="75" height="120"><span class="dv"></span><img class="wm" src="/img/partners/onepartnr-wordmark.png" alt="OnePartnr" width="600" height="74"></a>
  <div><p class="mono lab">Partner agency · Sponsorships</p><p><b>OnePartnr</b> is a sponsorship agency working across sports, entertainment and culture. It handles a partnership from start to finish: setting clear goals, finding and packaging the right opportunities, taking them to brands, bringing activations to life and showing what each deal delivered. Circulr brings the artists, shows and audiences; OnePartnr makes the commercial side work for both the brand and the property.</p><div class="tags"><span>Sponsorship strategy</span><span>Sales &amp; representation</span><span>Brand activations</span><span>Measurement</span></div></div>
  <a class="btn ghost" href="{OP_URL}" target="_blank" rel="noopener" data-cursor="Visit">Meet OnePartnr <span class="arw">↗</span></a>
</div>"""
split = """<div class="split2">
  <div data-reveal><p class="mono label">If you’re a brand</p><h3>Show up where your audience already is</h3><p>Comedy nights, concerts, college fests and audience communities: we put your brand inside moments people actually care about.</p>
    <ul><li>A shortlist of shows, artists and events that suit your brand</li><li>A straight answer on whether a deal is worth it</li><li>On-ground ideas that feel part of the night, not an ad break</li><li>A clean wrap-up of what went live</li></ul></div>
  <div data-reveal style="transition-delay:.1s"><p class="mono label">If you run an event or show</p><h3>Bring in brands that belong there</h3><p>Got a show, tour, fest or community with a loyal crowd? We help you package it and find the brands who will pay to be part of it.</p>
    <ul><li>A clear sponsor offer, built around your crowd</li><li>A deck brands will actually read</li><li>Introductions and pitches to the right teams</li><li>Support through the event and into next season</li></ul></div>
</div>"""
looks = '<div class="evals">' + ''.join(
    f'<div class="eval" data-reveal style="transition-delay:{(i%3)*0.08:.2f}s"><span class="k">{k}</span><h4>{t}</h4><p>{d}</p></div>'
    for i, (k, t, d) in enumerate([
        ('THE CROWD', 'Who’s in the room?', 'Are these the people your brand wants to talk to?'),
        ('THE DEAL', 'What do you actually get?', 'Every deliverable written down, nothing left vague.'),
        ('THE CLUTTER', 'Who else is there?', 'Competing brands nearby, and whether your category is yours alone.'),
        ('THE PRICE', 'Does the number make sense?', 'A fee that matches what’s on offer.'),
        ('THE MOMENT', 'Can it come alive?', 'Room for an experience people remember.'),
        ('THE FOLLOW-UP', 'What happens after?', 'Content, learnings and a reason to come back.')])) + '</div>'
inds = '<div class="inds">' + ''.join(
    f'<div class="ind" data-reveal style="transition-delay:{i*0.08:.2f}s"><span class="mono label">0{i+1}</span><h3>{t}</h3><p>{d}</p><div class="tags">{"".join(f"<span>{x}</span>" for x in tags)}</div></div>'
    for i, (t, d, tags) in enumerate([
        ('Comedy', 'Stand-up shows, tours and creator content with built-in audiences.', ['Live shows', 'Tours', 'Creator content']),
        ('Live music', 'Concerts and music nights where brands can be part of the experience.', ['Concerts', 'Music nights', 'College stages']),
        ('Sport & community', 'Screenings, audience meet-ups, fests and clubs with loyal regulars.', ['Watch parties', 'College fests', 'Community nights'])])) + '</div>'
spons = phead([('Home', '/'), ('Sponsorships', '')], 'Sponsorships', 'Brands and stages, matched with intent. We connect brands with the shows, artists and communities their audience loves.', scene='sponsorships') + \
    f'<section class="seclite">{partner}</section>\n' + \
    sec('Who it’s for', 'Brands and<br>the stages', 'A good sponsorship works for both sides. We sit in the middle and make sure it does.', split) + \
    sec('What we handle', 'From idea<br>to wrap-up', 'You tell us the goal. We take care of the rest.', rows([
        ('Plan', 'Work out what the sponsorship should do for you, and how we’ll know it worked.'),
        ('Pitch', 'Put the offer together and get it in front of the right people.'),
        ('Produce', 'Bring the partnership to life at the show and online, on time.'),
        ('Prove', 'Share what went live and what to do better next time.')])) + \
    sec('How it runs', 'Brief to<br>encore', '', steps([
        ('Brief', 'Your goal, audience and budget.'), ('Shortlist', 'Options that fit, and why.'),
        ('Close', 'Terms agreed, deliverables locked.'), ('Go live', 'The night, the content, the buzz.'),
        ('Wrap', 'A clear recap you can share.'), ('Encore', 'Plan the next one, better.')], 'steps6')) + \
    sec('Before you sign', 'What we<br>look at', 'Six questions we answer for you before any money changes hands.', looks) + \
    sec('Where we play', 'Comedy, music<br>&amp; community', '', inds) + \
    cta('Let’s build<br>a partnership.', 'Start a conversation', 'sponsorship')
page('/sponsorships/', 'Sponsorships | Circulr Entertainment × OnePartnr', 'Brand sponsorships for comedy, live music and community events, with Circulr’s partner agency OnePartnr.', 'Sponsorships', spons)

# ------------------------------------------------------------------ EVENTS
work = [
    ('live', 'abhishek-upmanyu-thane.jpg', 'Live show · Thane', 'Abhishek Upmanyu', 'Stand-up comedy', 'Abhishek Upmanyu live in Thane'),
    ('live', 'gaurav-kapoor-mumbai.jpg', 'Live show · Mumbai', 'Gaurav Kapoor', 'Stand-up comedy', 'Gaurav Kapoor live in Mumbai'),
    ('live', 'anirban-dasgupta-pune.jpg', 'Live show · Pune', 'Anirban Dasgupta', 'Stand-up comedy', 'Anirban Dasgupta live in Pune'),
    ('live', 'varun-grover-mumbai.jpg', 'Live show · Mumbai', 'Varun Grover', 'Stand-up comedy', 'Varun Grover live in Mumbai'),
    ('live', 'gurleen-pannu-pune.jpg', 'Live show · Pune', 'Gurleen Pannu', 'Stand-up comedy', 'Gurleen Pannu live in Pune'),
    ('music', 'neha-kakkar-nm-umang.jpg', 'Concert · Umang', 'Neha Kakkar', 'Live music', 'Neha Kakkar performing at Umang'),
    ('music', 'arjun-kanungo-nm-umang.jpg', 'Concert · Umang', 'Arjun Kanungo', 'Live music', 'Arjun Kanungo performing at Umang'),
    ('music', 'zaeden-umang.jpg', 'Concert · Umang', 'Zaeden', 'Live music', 'Zaeden performing at Umang'),
    ('film', 'ranveer-singh-jayeshbhai-jordaar.jpg', 'Film promotion', 'Jayeshbhai Jordaar', 'Ranveer Singh', 'Ranveer Singh promoting Jayeshbhai Jordaar'),
    ('film', 'shahid-kapoor-jersey.jpg', 'Film promotion', 'Jersey', 'Shahid Kapoor', 'Shahid Kapoor promoting Jersey'),
    ('film', 'amitabh-bachchan-jhund.jpg', 'Film promotion', 'Jhund', 'Amitabh Bachchan', 'Amitabh Bachchan promoting Jhund'),
    ('film', 'ar-rahman-tiger-shroff-tara-sutaria-heropanti-2.jpg', 'Film promotion', 'Heropanti 2', 'A.R. Rahman, Tiger Shroff & Tara Sutaria', 'Heropanti 2 promotion'),
    ('film', 'john-abraham-arjun-kapoor-disha-patani-ek-villain-returns.jpg', 'Film promotion', 'Ek Villain Returns', 'John Abraham, Arjun Kapoor & Disha Patani', 'Ek Villain Returns promotion'),
]
events = phead([('Home', '/'), ('Events', '')], 'Events', 'Shows, tours and IPs, booked and produced end to end. You bring the occasion, we handle the rest.', scene='events') + \
    sec('What we produce', 'Built for<br>the room', '', rows([
        ('Comedy shows', 'Single shows, multi-city tours and comedy nights.'),
        ('Concerts', 'Music nights, from intimate gigs to big stages.'),
        ('Corporate', 'Annual days, offsites, launches and award nights.'),
        ('College fests', 'Headliners, line-ups and full fest production.'),
        ('Community', 'Trivia, karaoke, game nights and more.')])) + \
    sec('Process', 'Idea to<br>applause', '', steps([
        ('Concept', 'We shape the format around your audience.'), ('Plan', 'Artists, venue, tech and timelines, locked.'),
        ('Produce', 'Stage, sound, ticketing and promotion.'), ('Show day', 'We run the floor so you can enjoy it.')])) + \
    sec('Work', 'Previous<br>events', '', cards(work, [('all', 'All'), ('live', 'Live shows'), ('music', 'Concerts'), ('film', 'Film promotions')])) + \
    cta('Got a date<br>in mind?', 'Plan an event', 'event')
page('/events/', 'Events | Circulr Entertainment', 'Comedy shows, concerts, corporate events, and college fests, booked and produced end to end by Circulr Entertainment.', 'Events', events)

# ------------------------------------------------------------------ IPs
THC_COMMUNITY = 'https://chat.whatsapp.com/FZE2sFg0kLG0MPNhZTaiVO'
F1_COMMUNITY = 'https://chat.whatsapp.com/EXBt4PJMYFrI2WowjM1lCa?mode=gi_t'
ipcards = f"""<div class="ips2">
  <article class="ccard" data-reveal>
    <div class="vis"><i class="r spin"></i><img src="/img/thc-logo.png" alt="The Hangout Club" loading="lazy"></div>
    <div class="txt"><p class="mono label">Community</p><h3>The Hangout Club</h3>
      <p>A community space by Circulr Entertainment: regular meet-ups where strangers turn into regulars.</p>
      <div class="tags"><span>Trivia nights</span><span>Karaoke</span><span>Game nights</span><span>Sports screenings</span><span>Pub quizzes</span></div>
      <div class="acts"><a class="btn" href="/the-hangout-club/" data-no-trans data-cursor="Visit">Visit the club <span class="arw">→</span></a><a class="btn ghost" href="{THC_COMMUNITY}" target="_blank" rel="noopener" data-cursor="Join">Join the community</a></div></div>
  </article>
  <article class="ccard" data-reveal style="transition-delay:.1s">
    <div class="vis f1c-vis"><i class="r spin"></i><img class="d" src="/img/f1c/f1c-logo-new.png" alt="The Formula 1 Community" loading="lazy"><img class="l" src="/img/f1c/f1c-logo-new-boxed.png" alt="" loading="lazy"></div>
    <div class="txt"><p class="mono label">Motorsport community</p><h3>The Formula 1 Community</h3>
      <p>Race weekends, together. Guwahati’s first F1 screenings, hosted with our venue partner Knox: 7 sold-out watch parties in the 2026 season, and more coming in 2027.</p>
      <div class="tags"><span>Race-day screenings</span><span>Venue partner: Knox</span><span>Media partner: Gplus</span></div>
      <div class="acts"><a class="btn" href="/formula-1-community/" data-cursor="Visit">Visit the community <span class="arw">→</span></a><a class="btn ghost" href="{F1_COMMUNITY}" target="_blank" rel="noopener" data-cursor="Join">Join the community</a></div></div>
  </article>
</div>"""
workedips = '<div class="ips2 worked">' + ''.join(f'''<article class="ccard" data-reveal style="transition-delay:{i*0.1:.1f}s">
    <div class="vis logo" style="background:{bg}"><img src="/img/ips/{f}.jpg" alt="{n} logo" width="800" height="800" loading="lazy"></div>
    <div class="txt"><p class="mono label">{k}</p><h3>{n}</h3><p>{d}</p></div>
  </article>''' for i, (f, k, n, d, bg) in enumerate([
    ('nation-wants-to-guess', 'Comedy quiz show', 'Nation Wants To Guess', 'A comedy quiz show by Gursimran Khamba.', '#000'),
    ('relationshit-advice', 'Comedy talk show', 'Relationshit Advice', 'A comedy talk show by Raunaq Rajani.', '#131521;--fit:cover')])) + '</div>'
ips = phead([('Home', '/'), ('IPs', '')], 'IPs', 'Communities we built and run ourselves, and the comedy IPs we’ve worked on, with the brands, venues and audiences who make them happen.', scene='ips') + \
    sec('Our IPs', 'Built by<br>Circulr', 'Come along, or partner with us as a brand.', ipcards) + \
    sec('IPs we’ve worked with', 'IPs we’ve<br>worked with', 'Comedy formats we’ve helped bring to audiences.', workedips)
page('/ips/', 'IPs: The Hangout Club & F1 Watch Parties | Circulr Entertainment', 'The Hangout Club and Circulr’s F1 community and watch parties in Guwahati.', 'IPs', ips)

# ------------------------------------------------------------------ THE HANGOUT CLUB
# Served from public_html/the-hangout-club/ (copied there by tools/deploy-hangout.sh).
# Upcoming events: (name, kind, date, time, venue, blurb, register_link or '')
THC_UPCOMING = []
# Past events: (name, kind, date, venue, blurb, [photo files in /img/thc/], placeholder count)
THC_PAST = [
    ('F.R.I.E.N.D.S. Trivia Night', 'Trivia night', 'Sunday, 27 September 2026', 'AB’s Social, Dighalipukhuri, Guwahati',
     'The one where it all began. The first Hangout Club night: teams, solo players and duos battling it out over everything Ross, Rachel, Monica, Chandler, Joey and Phoebe.',
     [('friends-trivia-room.jpg', '50% 62%', 'Teams watching a question on screen at the F.R.I.E.N.D.S. Trivia Night'),
      ('friends-trivia-princess-consuela.jpg', '50% 60%', 'Team Princess Consuela'),
      ('friends-trivia-unagis.jpg', '50% 62%', 'Team unaGis'),
      ('friends-trivia-smelly-cats.jpg', '50% 60%', 'Team Smelly Cats'),
      ('friends-trivia-ugly-naked-guys.jpg', '50% 55%', 'Team Ugly Naked Guys'),
      ('friends-trivia-smelly-cats-prize.jpg', '50% 52%', 'Team Smelly Cats with their prize')], 0),
]

def thc_up():
    if not THC_UPCOMING:
        return f"""<div class="thc-empty" data-reveal>
    <div class="ringmark" aria-hidden="true"><i class="r spin"></i><span class="mono">Soon</span></div>
    <div><p class="mono label">Next hangout</p><h3>Dates coming soon</h3>
      <p>Karaoke, game nights, sports screenings and pub quizzes are lining up next. The community hears about every event first, before it goes anywhere else.</p>
      <div class="acts"><a class="btn" href="{THC_COMMUNITY}" target="_blank" rel="noopener" data-cursor="Join">Join the WhatsApp community <span class="arw">→</span></a></div></div>
  </div>"""
    out = ''
    for i, (n, k, d, t, v, b, link) in enumerate(THC_UPCOMING):
        go = f'<a class="btn" href="{link}" data-cursor="Register">Register <span class="arw">→</span></a>' if link else f'<a class="btn" href="{THC_COMMUNITY}" target="_blank" rel="noopener">Get updates <span class="arw">→</span></a>'
        out += f"""<article class="ccard thc-ev" data-reveal style="transition-delay:{i*0.1:.1f}s"><div class="txt"><p class="mono label">{e(k)}</p><h3>{e(n)}</h3>
      <dl class="thc-meta"><div><dt class="mono">Date</dt><dd>{e(d)}</dd></div><div><dt class="mono">Time</dt><dd>{e(t)}</dd></div><div><dt class="mono">Venue</dt><dd>{e(v)}</dd></div></dl>
      <p>{e(b)}</p><div class="acts">{go}</div></div></article>"""
    return f'<div class="ips2">{out}</div>'

def thc_past():
    out = ''
    for n, k, d, v, b, photos, ph in THC_PAST:
        tiles = ''.join(f'<figure class="thc-ph has" data-reveal style="transition-delay:{(j%5)*0.06:.2f}s"><img src="/img/thc/{f}" alt="{e(alt)}" loading="lazy" style="object-position:{pos}"></figure>' for j, (f, pos, alt) in enumerate(photos))
        tiles += ''.join(f'<figure class="thc-ph" data-reveal style="transition-delay:{(j%3)*0.06:.2f}s" aria-label="Photo coming soon"><i class="r" aria-hidden="true"></i><span class="mono">Photo coming soon</span></figure>' for j in range(max(0, ph - len(photos))))
        out += f"""<article class="thc-past">
    <div class="thc-past-h" data-reveal><div><p class="mono label">{e(k)} · Past event</p><h3>{e(n)}</h3></div>
      <dl class="thc-meta"><div><dt class="mono">Date</dt><dd>{e(d)}</dd></div><div><dt class="mono">Venue</dt><dd>{e(v)}</dd></div></dl></div>
    <p class="thc-past-b" data-reveal>{e(b)}</p>
    <div class="thc-grid{' photos' if photos else ''}">{tiles}</div>
  </article>"""
    return out

thc_intro = f"""<article class="ccard thc-intro" data-reveal>
    <div class="vis photo"><img src="/img/thc/friends-trivia-room.jpg" alt="A Hangout Club trivia night in full swing" loading="lazy"></div>
    <div class="txt"><p class="mono label">A community space by Circulr</p><h3>Come for the game.<br>Stay for the people.</h3>
      <p>The Hangout Club is Circulr Entertainment’s community in Guwahati: easy-going nights out built around a game, a quiz or a mic, where you can come alone and leave with a crew.</p>
      <div class="tags"><span>Trivia nights</span><span>Karaoke</span><span>Game nights</span><span>Sports screenings</span><span>Pub quizzes</span></div>
      <div class="acts"><a class="btn" href="{THC_COMMUNITY}" target="_blank" rel="noopener" data-cursor="Join">Join the community <span class="arw">→</span></a><a class="btn ghost" href="#upcoming">Upcoming events</a></div></div>
  </article>"""
thc = '''<section class="phead thc-head">
  <div class="crumb mono"><span><a href="/">Home</a> / <a href="/ips/">IPs</a> / <b>The Hangout Club</b></span><span>Circulr Entertainment</span></div>
  <div class="title"><h1 class="thc-logo-h1" data-reveal><img src="/img/thc-logo-1600.png" alt="The Hangout Club" width="1600" height="533"></h1><p class="lede" data-reveal>Trivia nights, karaoke, game nights, sports screenings and pub quizzes in Guwahati. Come solo, bring a friend, or bring the whole team.</p></div>
</section>
''' + \
    '<section class="sec thc-top">' + thc_intro + '</section>\n' + \
    sec('Formats', 'What happens<br>at the club', 'Every night is built around one simple idea that gets a room talking.', rows([
        ('Trivia nights', 'Themed quizzes on shows, films, music and more. Play as a team, or come solo and we’ll find you one.'),
        ('Karaoke', 'An open mic, a crowd that sings along, and zero judgement.'),
        ('Game nights', 'Board games, party games and friendly rivalries.'),
        ('Sports screenings', 'Big matches on a big screen, with a room full of fans.'),
        ('Pub quizzes', 'Quick-fire rounds and bragging rights.')])) + \
    '<div id="upcoming"></div>' + sec('Upcoming', 'Upcoming<br>events', 'What’s next at the club.', thc_up()) + \
    sec('Archive', 'Past<br>events', 'Nights we’ve already hosted.', thc_past())
page('/the-hangout-club/', 'The Hangout Club | Circulr Entertainment', 'The Hangout Club by Circulr Entertainment: trivia nights, karaoke, game nights, sports screenings and pub quizzes in Guwahati.', 'IPs', thc, dest='hangout-club/index.php',
     extra=''.join(event_ld(n, d, v, b, '/img/thc/' + ph[0][0], '/the-hangout-club/') for n, k, d, v, b, ph, _ in THC_PAST) + ''.join(event_ld(n, d, v, b, '', '/the-hangout-club/') for n, k, d, t, v, b, link in THC_UPCOMING))

# ------------------------------------------------------------------ THE FORMULA 1 COMMUNITY
# Upcoming screenings: (race, kind, date, time, venue, blurb, register_link or '')
F1_UPCOMING = []
# Previous screenings: (name, kind, date or '', venue, blurb, [photo files in /img/f1c/], placeholder count)
F1_PAST = [
    ('The 2026 season', 'Watch parties', '7 sold-out watch parties', 'Knox, Guwahati',
     'Seven sold-out Grand Prix watch parties on the big screen with our venue partner Knox: a room full of racing fans, every overtake, every pit stop and every finish, watched together.',
     [('screening-04.jpg', '50% 55%', 'Fans at a race-day screening at Knox', 1),
      ('screening-01.jpg', '50% 45%', 'Two fans showing off their team jerseys', 0),
      ('screening-02.jpg', '50% 55%', 'Friends at a screening, one in a team shirt', 0),
      ('screening-03.jpg', '50% 50%', 'Thumbs up from a table of fans', 0),
      ('screening-06.jpg', '50% 45%', 'Two fans laughing during the race', 0),
      ('screening-07.jpg', '50% 55%', 'Friends at the bar during a screening', 0),
      ('screening-05.jpg', '50% 55%', 'A big table of fans at Knox', 1),
      ('screening-09.jpg', '50% 45%', 'The room watching the race', 0),
      ('screening-10.jpg', '50% 55%', 'Three fans at a table', 0),
      ('screening-08.jpg', '50% 50%', 'A group of friends at Knox', 1),
      ('screening-11.jpg', '50% 55%', 'Fans at a screening', 0),
      ('screening-12.jpg', '50% 40%', 'Two fans at a screening', 0)], 0),
]

def f1_up():
    if not F1_UPCOMING:
        return f"""<div class="thc-empty" data-reveal>
    <div class="ringmark" aria-hidden="true"><i class="r spin"></i><span class="mono">Soon</span></div>
    <div><p class="mono label">Next screening</p><h3>Dates coming soon</h3>
      <p>The next race-day screenings are being lined up. The community hears about every screening first, before it goes anywhere else.</p>
      <div class="acts"><a class="btn" href="{F1_COMMUNITY}" target="_blank" rel="noopener" data-cursor="Join">Join the WhatsApp community <span class="arw">→</span></a></div></div>
  </div>"""
    out = ''
    for i, (n, k, d, t, v, b, link) in enumerate(F1_UPCOMING):
        go = f'<a class="btn" href="{link}" data-cursor="Register">Register <span class="arw">→</span></a>' if link else f'<a class="btn" href="{F1_COMMUNITY}" target="_blank" rel="noopener">Get updates <span class="arw">→</span></a>'
        out += f"""<article class="ccard thc-ev" data-reveal style="transition-delay:{i*0.1:.1f}s"><div class="txt"><p class="mono label">{e(k)}</p><h3>{e(n)}</h3>
      <dl class="thc-meta"><div><dt class="mono">Date</dt><dd>{e(d)}</dd></div><div><dt class="mono">Time</dt><dd>{e(t)}</dd></div><div><dt class="mono">Venue</dt><dd>{e(v)}</dd></div></dl>
      <p>{e(b)}</p><div class="acts">{go}</div></div></article>"""
    return f'<div class="ips2">{out}</div>'

def f1_past():
    out = ''
    for n, k, d, v, b, photos, ph in F1_PAST:
        tiles = ''.join(f'<figure class="thc-ph has{" w" if wide else ""}" data-reveal style="transition-delay:{(j%5)*0.06:.2f}s"><img src="/img/f1c/{f}" alt="{e(alt)}" loading="lazy" style="object-position:{pos}"></figure>' for j, (f, pos, alt, wide) in enumerate(photos))
        tiles += ''.join(f'<figure class="thc-ph" data-reveal style="transition-delay:{(j%3)*0.06:.2f}s" aria-label="Photo coming soon"><i class="r" aria-hidden="true"></i><span class="mono">Photo coming soon</span></figure>' for j in range(max(0, ph - len(photos))))
        meta = (f'<div><dt class="mono">Season</dt><dd>{e(d)}</dd></div>' if d else '') + f'<div><dt class="mono">Venue</dt><dd>{e(v)}</dd></div>'
        out += f"""<article class="thc-past">
    <div class="thc-past-h" data-reveal><div><p class="mono label">{e(k)} · Previous</p><h3>{e(n)}</h3></div>
      <dl class="thc-meta">{meta}</dl></div>
    <p class="thc-past-b" data-reveal>{e(b)}</p>
    <div class="thc-grid{' f1g' if photos else ''}">{tiles}</div>
  </article>"""
    return out

F1_PARTNERS = [  # (role, name, logo file in /img/f1c/partners/, tile background)
    ('Venue partner', 'Knox', 'knox.png', '#fff'),
    ('Promotional media partner', 'Gplus', 'gplus.png', '#fff'),
    ('Ticketing partner', 'SortMyScene', 'sortmyscene.png', '#fff'),
    ('Previous sponsor', 'Red Bull', 'red-bull.svg', '#fff'),
    ('Previous sponsor', 'Monster Energy', 'monster-energy.png', '#fff'),
    ('Previous sponsor', 'Heineken', 'heineken.png', '#fff'),
]
f1_partners = '<div class="f1p">' + ''.join(f'''<figure class="f1p-i" data-reveal style="transition-delay:{(i%3)*0.08:.2f}s">
    <div class="lg" style="background:{bg}"><img src="/img/f1c/partners/{f}" alt="{e(n)}" loading="lazy"></div>
    <figcaption><span class="mono">{e(r)}</span><b>{e(n)}</b></figcaption></figure>''' for i, (r, n, f, bg) in enumerate(F1_PARTNERS)) + '</div>'

f1_intro = f"""<article class="ccard thc-intro" data-reveal>
    <div class="vis f1c-vis"><i class="r spin"></i><img class="d" src="/img/f1c/f1c-logo-new.png" alt="The Formula 1 Community logo" loading="lazy"><img class="l" src="/img/f1c/f1c-logo-new-boxed.png" alt="" loading="lazy"></div>
    <div class="txt"><p class="mono label">A motorsport community by Circulr</p><h3>Race weekends,<br>together.</h3>
      <p>The Formula 1 Community is Circulr Entertainment’s home for racing fans in Guwahati: Grand Prix screenings on a big screen with our venue partner Knox, and a room full of people who care about the race as much as you do.</p>
      <p style="margin-top:12px">We hosted <b>7 sold-out watch parties</b> in the 2026 season, and we’re planning even more for 2027.</p>
      <div class="tags"><span>Race-day screenings</span><span>Venue partner: Knox</span><span>Media partner: Gplus</span><span>Ticketing partner: SortMyScene</span></div>
      <div class="acts"><a class="btn" href="{F1_COMMUNITY}" target="_blank" rel="noopener" data-cursor="Join">Join the community <span class="arw">→</span></a><a class="btn ghost" href="#upcoming">Upcoming screenings</a></div></div>
  </article>"""
f1 = '''<section class="phead thc-head">
  <div class="crumb mono"><span><a href="/">Home</a> / <a href="/ips/">IPs</a> / <b>The Formula 1 Community</b></span><span>Circulr Entertainment</span></div>
  <div class="title"><h1 class="thc-logo-h1 f1c-logo-h1" data-reveal><img class="d" src="/img/f1c/f1c-logo-new.png" alt="The Formula 1 Community" width="968" height="360"><img class="l" src="/img/f1c/f1c-logo-new-boxed.png" alt="" width="1036" height="429"></h1><p class="lede" data-reveal>Grand Prix screenings in Guwahati. Come for the race, stay for the people who love it as much as you do.</p></div>
</section>
''' + \
    '<section class="sec thc-top">' + f1_intro + '</section>\n' + \
    sec('What to expect', 'Race day<br>at the community', 'Everything you love about a Grand Prix, shared with a room full of fans.', rows([
        ('Race-day screenings', 'Grand Prix races live on a big screen, with sound that does the cars justice.'),
        ('A room full of fans', 'Cheer every overtake and groan at every safety car with people who get it.'),
        ('The community', 'A WhatsApp community for race chat, predictions and the first word on every screening.')])) + \
    '<div id="upcoming"></div>' + sec('Upcoming', 'Upcoming<br>screenings', 'The next races we’re screening.', f1_up()) + \
    sec('Archive', 'Previous<br>screenings', 'Race days we’ve already hosted.', f1_past()) + \
    sec('Partners', 'Our<br>partners', 'The venue, media and ticketing partners and the brands behind our race days.', f1_partners)
page('/formula-1-community/', 'The Formula 1 Community | Circulr Entertainment', 'The Formula 1 Community by Circulr Entertainment: Grand Prix screenings in Guwahati with venue partner Knox.', 'IPs', f1,
     extra=''.join(event_ld(n, d, v, b, '', '/formula-1-community/') for n, k, d, t, v, b, link in F1_UPCOMING))

# ------------------------------------------------------------------ PRIVACY
def psec(h, *ps): return f'<section><h2>{h}</h2>' + ''.join(p if p.startswith('<ul') else f'<p>{p}</p>' for p in ps) + '</section>'
def ul(*xs): return '<ul>' + ''.join(f'<li>{x}</li>' for x in xs) + '</ul>'
contact_line = f'<a href="mailto:{EMAIL}">{EMAIL}</a> or <a href="tel:{PHONE}">{PHONE_TXT}</a>'
privacy = phead([('Home', '/'), ('Privacy', '')], 'Privacy', 'What we collect on this website, why, and how to have it changed or deleted.') + \
    '<div class="legal"><p class="mono">Last updated: 23 December 2026</p>' + \
    psec('Who we are', f'Circulr Entertainment is a talent management and live events company in Guwahati, Assam, India. For anything on this page, contact us at {contact_line}.') + \
    psec('When you send a booking request', 'We collect what you type into the form:', ul('your name, phone number and email', 'your organisation, if you add it', 'the artist or service you’re asking about, and your event’s date, city, audience size, budget and other details'),
         'We use this to reply to you, plan the booking and keep a record of it. We don’t sell it or use it for advertising. We share it with an artist, their team, a venue or a supplier only as far as your booking needs.',
         'To stop spam, we also keep a scrambled code made from your internet address. It can’t be read as an address.') + \
    psec('When you register for a Hangout Club event', 'We collect the name, phone number and email of each person you register, your team name and any choices the form asks for, such as a character. We use them to run the event and contact you about it. If you register other people, please check with them first.') + \
    psec('Visitor counts', 'We count visits to see which pages and artists people are interested in and which part of the booking form causes trouble. The counts:', ul('use no cookies and are kept on our own website, not with an advertising or analytics company', 'record the page, the artist or button tapped, the step of the form reached, the type of device and the website you came from', 'never include what you type', 'use a code that changes every day, so we can’t follow you from one day to the next'),
         'If your browser is set to ask websites not to track you, we don’t count your visit.') + \
    psec('What is stored in your browser', 'Your choice of dark or light mode, the artists you shortlist, and a few notes about your visit, such as whether you’ve seen the opening animation. Your shortlist stays on your device until you send it to us or share it. The Hangout Club registration page uses one cookie, which keeps its form secure and ends with your visit.') + \
    psec('Other companies involved', ul('<b>Our web hosting company</b> stores the website, its database and our records.', '<b>Google</b> provides the fonts on this site, so your browser contacts Google when a page opens. Booking requests and Hangout Club registrations are also copied to our private Google Sheets, and our email is with Gmail.', '<b>WhatsApp, Instagram, YouTube and other sites</b> we link to have their own privacy policies.'),
         'Some of these companies may store information outside India.') + \
    psec('How long we keep it', 'We keep booking requests and registrations for as long as we need them to handle your booking or event and to meet our legal and accounting duties. You can ask us to delete yours sooner.') + \
    psec('Your choices', f'You can ask us for a copy of your information, ask us to correct or delete it, or withdraw your permission for us to use it. Write to {contact_line}. If you’re not happy with our answer, you can complain to the Data Protection Board of India.') + \
    psec('Children', 'This website isn’t meant for children. If you think a child has sent us their details, tell us and we’ll delete them.') + \
    psec('Changes', 'If we change how we use information, we’ll update this page and the date at the top.') + '</div>\n'
page('/privacy/', 'Privacy | Circulr Entertainment', 'How Circulr Entertainment collects, uses and protects the information you share on this website.', '', privacy)

# ------------------------------------------------------------------ FOR SEARCH ENGINES
with open(os.path.join(ROOT, 'sitemap.xml'), 'w') as f:
    f.write('<?xml version="1.0" encoding="UTF-8"?>\n<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">\n'
            + ''.join(f'  <url><loc>{DOMAIN}{p}</loc><lastmod>{UPDATED}</lastmod></url>\n' for p in PAGES) + '</urlset>\n')
with open(os.path.join(ROOT, 'robots.txt'), 'w') as f: f.write(f'User-agent: *\nDisallow: /api/\n\nSitemap: {DOMAIN}/sitemap.xml\n')
print('wrote sitemap.xml, robots.txt')
