#!/usr/bin/env python3
"""Generates the static pages of circulrentertainment.com.
Run from the repo root:  python3 tools/build.py
Shared look and behaviour live in site/site.css and site/site.js; the roster lives in site/artists.js."""
import os, json, html

ROOT = os.path.dirname(os.path.dirname(os.path.abspath(__file__)))
DOMAIN = 'https://circulrentertainment.com'
PHONE, PHONE_TXT = '+919282041414', '+91 92820 41414'
EMAIL, IG = 'circulrentertainment@gmail.com', 'circulrentertainment'
WA = 'https://wa.me/919282041414'
VER = '20261221'
e = html.escape

NAV = [('Artists', '/artists/'), ('Sponsorships', '/sponsorships/'), ('Events', '/events/'), ('IPs', '/ips/'), ('About', '/#about')]

def head(title, desc, path, extra=''):
    url = DOMAIN + path
    return f'''<!DOCTYPE html>
<html lang="en" class="js-off">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<title>{e(title)}</title>
<meta name="description" content="{e(desc)}">
<link rel="canonical" href="{url}">
<meta name="theme-color" content="#000000">
<meta property="og:type" content="website">
<meta property="og:site_name" content="Circulr Entertainment">
<meta property="og:title" content="{e(title)}">
<meta property="og:description" content="{e(desc)}">
<meta property="og:url" content="{url}">
<meta property="og:image" content="{DOMAIN}/img/circulr-logo.png">
<meta name="twitter:card" content="summary_large_image">
<link rel="icon" href="/img/circulr-logo-header.png">
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Archivo:wdth,wght@62..125,400..900&family=Inter:wght@400;500;600&family=JetBrains+Mono:wght@400;500&display=swap" rel="stylesheet">
<link rel="stylesheet" href="/site/site.css?v={VER}">
{extra}</head>
<body>
<a class="skip" href="#main">Skip to content</a>
<div class="progress" aria-hidden="true"></div>
'''

def header(active):
    links = ''.join(f'<a class="l{" on" if n == active else ""}" href="{h}">{n}</a>' for n, h in NAV)
    big = ''.join(f'<a class="big" href="{h}"><span>{n}</span></a>' for n, h in NAV)
    return f'''<header class="hdr">
  <a class="logo" href="/" aria-label="Circulr Entertainment home"><img src="/img/circulr-logo-header.png" alt="Circulr Entertainment" width="160" height="44"></a>
  <nav class="nav" aria-label="Main">{links}<button class="btn" type="button" data-book data-magnetic=".25" data-cursor="Book">Book now <span class="arw">→</span></button>
  <button class="burger" type="button" aria-label="Menu" aria-expanded="false"><i></i><i></i></button></nav>
</header>
<div class="mmenu" aria-hidden="true">{big}
  <div class="foot mono"><a href="tel:{PHONE}">Call</a><a href="{WA}" target="_blank" rel="noopener">WhatsApp</a><a href="mailto:{EMAIL}">Email</a><a href="https://instagram.com/{IG}" target="_blank" rel="noopener">Instagram</a></div>
</div>
'''

def footer():
    return f'''<footer class="foot">
  <div class="fring" aria-hidden="true"></div>
  <p class="mono">Have something in mind?</p>
  <h2 class="disp big" data-split>Let's make<br>it happen.</h2>
  <div class="row">
    <button class="btn k" type="button" data-book data-magnetic=".3" data-cursor="Book">Start a booking <span class="arw">→</span></button>
    <div class="contact">
      <a href="tel:{PHONE}">{PHONE_TXT}</a>
      <a href="mailto:{EMAIL}">{EMAIL}</a>
      <a href="https://instagram.com/{IG}" target="_blank" rel="noopener">@{IG}</a>
    </div>
  </div>
  <div class="bottom mono">
    <span>© Circulr Entertainment · Guwahati → Pan-India</span>
    <span><a href="/artists/">Artists</a> · <a href="/sponsorships/">Sponsorships</a> · <a href="/events/">Events</a> · <a href="/ips/">IPs</a> · <a href="/the-hangout-club/" data-no-trans>The Hangout Club</a></span>
  </div>
</footer>
<div class="mbar"><a href="tel:{PHONE}">Call</a><a href="{WA}" target="_blank" rel="noopener">WhatsApp</a><button class="bkb" type="button" data-book>Book now</button></div>
'''

def tail(scripts=()):
    s = ''.join(f'<script src="{x}?v={VER}" defer></script>\n' for x in scripts)
    return s + f'<script src="/site/site.js?v={VER}" defer></script>\n</body>\n</html>\n'

def phead(crumbs, h1, lede, cls=''):
    import re as _re
    longest = max(len(w) for w in _re.split(r'<br>|\s+', html.unescape(_re.sub(r'&shy;', '', h1))) if w)
    fs = f' style="font-size:min(190px,12.4vw,calc((100vw - 2 * var(--pad)) / {longest * 0.9:.2f}))"'
    cr = ' / '.join(f'<a href="{h}">{n}</a>' if h else f'<b>{n}</b>' for n, h in crumbs)
    return f'''<section class="phead">
  <div class="crumb mono"><span>{cr}</span><span>Circulr Entertainment</span></div>
  <div class="title"><h1 class="disp{cls}"{fs} data-split>{h1}</h1><p class="lede" data-reveal>{lede}</p></div>
</section>
'''

def page(path, title, desc, active, body, scripts=(), extra=''):
    out = head(title, desc, path, extra) + header(active) + '<main id="main">\n' + body + '</main>\n' + footer() + tail(scripts)
    fp = os.path.join(ROOT, path.strip('/'), 'index.html') if path != '/' else os.path.join(ROOT, 'index.html')
    os.makedirs(os.path.dirname(fp), exist_ok=True)
    open(fp, 'w').write(out)
    print('wrote', os.path.relpath(fp, ROOT))

def arrow(): return '<span class="arrowc" aria-hidden="true">→</span>'

def rows(items):
    return '<div class="rows">' + ''.join(
        f'<div class="row-i" data-reveal><span class="n mono">{i+1:02d}</span><h3>{t}</h3><p>{d}</p>{arrow()}</div>'
        for i, (t, d) in enumerate(items)) + '</div>'

def steps(items):
    return '<div class="steps4">' + ''.join(
        f'<div class="step" data-reveal style="transition-delay:{i*0.08:.2f}s"><div class="k">{i+1:02d}</div><h4>{t}</h4><p>{d}</p></div>'
        for i, (t, d) in enumerate(items)) + '</div>'

def cards(items, filters=None):
    f = ''
    if filters:
        f = '<div class="filters" data-filters>' + ''.join(
            f'<button class="chip" type="button" data-f="{k}" aria-pressed="{str(k=="all").lower()}">{n}</button>' for k, n in filters) + '</div>'
    c = ''.join(
        f'<figure class="card" data-type="{t}" data-reveal style="margin:0;transition-delay:{(i%3)*0.08:.2f}s"><img src="/img/{img}" alt="{e(alt)}" loading="lazy"><figcaption class="cap"><span class="mono">{e(tag)}</span><b>{e(name)}</b><span>{e(sub)}</span></figcaption></figure>'
        for i, (t, img, tag, name, sub, alt) in enumerate(items))
    return f + '<div class="cards">' + c + '</div>'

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
    ('01 / Talent', 'Artists', 'Comedians, musicians, creators and more, <b>booked end to end</b>.', '/artists/', 'abhishek-upmanyu-thane.jpg'),
    ('02 / Brands', 'Sponsorships', 'Brands and stages, <b>matched with intent</b>.', '/sponsorships/', 'raunaq-rajani-starbucks.jpg'),
    ('03 / Live', 'Events', 'Shows, tours and nights out, <b>produced start to finish</b>.', '/events/', 'gaurav-kapoor-mumbai.jpg'),
    ('04 / Originals', 'IPs', 'Our own formats and communities, <b>built to last</b>.', '/ips/', 'gurleen-pannu-pune.jpg'),
]
quad = ''.join(f'<a class="q" href="{h}" data-cursor="Explore"><span class="n mono">{n}</span><h2 class="disp" data-split data-delay="{0.15*i:.2f}">{t}</h2><p class="sub">{s}</p><span class="go" aria-hidden="true">→</span></a>'
               for i, (n, t, s, h, _) in enumerate(QUADS))
qis = ''.join(f'<div class="qi q{i+1}" style="background-image:url(/img/{img})"></div>' for i, (*_, img) in enumerate(QUADS))
ring = f'''<div class="ringwrap" aria-hidden="true">
  <svg class="ringtxt" viewBox="0 0 580 580"><defs><path id="rp" d="M290,290 m-272,0 a272,272 0 1,1 544,0 a272,272 0 1,1 -544,0"/></defs>
  <text fill="#8a8a8a" font-family="JetBrains Mono, monospace" font-size="12" letter-spacing="5.2"><textPath href="#rp">CIRCULR ENTERTAINMENT ✺ TALENT · SPONSORSHIPS · EVENTS · ORIGINAL IPS ✺ GUWAHATI → PAN-INDIA ✺ CIRCULR ENTERTAINMENT ✺ BOOK YOUR NIGHT ✺</textPath></text></svg>
  <div class="ring">{qis}<i class="cross1"></i><i class="cross2"></i><div class="core"><img src="/img/circulr-logo-header.png" alt=""></div></div>
</div>'''
names = ['Abhishek Upmanyu', 'Gaurav Kapoor', 'Varun Grover', 'Anirban Dasgupta', 'Gurleen Pannu', 'Raunaq Rajani', 'Shamik Chakrabarti', 'Suhani Shah']
mq = ''.join(f'<span>{n}</span><span class="st">✺</span>' for n in names)
home = f'''<section class="hero">
  <h1 class="skip">Circulr Entertainment: artists, sponsorships, events and original IPs</h1>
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
    <p class="t" data-reveal style="margin-top:18px">One team for the artist, the brand and the crowd.</p>
  </div>
  <div class="founder" data-reveal>
    <div class="mono-ring"><svg viewBox="0 0 132 132" class="spin"><circle cx="66" cy="66" r="64" fill="none" stroke="#ec5100" stroke-width="1.5" stroke-dasharray="4 7"/></svg><b>VJ</b></div>
    <p class="mono label" style="margin:0">Founder</p>
    <div class="nm">Vaibhav Jain</div>
    <p>Vaibhav started Circulr to give the Northeast a front-row seat to India's best live entertainment, and to give artists and brands a partner who treats every show like the only one.</p>
  </div>
  <div>
    <p class="mono label" data-reveal>What we've done</p>
    <ul class="exp">
      <li data-reveal><span class="mono">Talent</span>Stand-up shows &amp; tours</li>
      <li data-reveal><span class="mono">Brands</span>Artist × brand campaigns</li>
      <li data-reveal><span class="mono">Live</span>Concerts &amp; college fests</li>
      <li data-reveal><span class="mono">Film</span>Movie promotions</li>
      <li data-reveal><span class="mono">IPs</span>The Hangout Club</li>
    </ul>
  </div>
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
    ('stand-up-comedians', 'Stand-Up<br>Comedians', 'Our full roster of comedians, searchable by name and city.', 'abhishek-upmanyu-thane.jpg', 'Roster'),
    ('musicians', 'Musicians', 'Singers, bands and live acts for stages of every size.', 'arjun-kanungo-nm-umang.jpg', 'Coming soon'),
    ('content-creators', 'Content<br>Creators', 'Creators for campaigns, collaborations and appearances.', 'raunaq-rajani-starbucks.jpg', 'Coming soon'),
    ('others', 'Others', 'Mentalists, magicians and acts that don’t fit a box.', '', 'Roster'),
]
tiles = ''.join(f'''<a class="tile" href="/artists/{s}/" data-cursor="Open" data-reveal style="transition-delay:{(i%2)*0.1:.1f}s">
  <div class="circ{' ph' if not img else ''}"{f' style="background-image:url(/img/{img})"' if img else ''}></div>
  <div class="top"><span class="mono">{i+1:02d} / {tag}</span>{arrow()}</div>
  <div><h2 class="disp">{t}</h2><p class="meta">{m}</p></div></a>''' for i, (s, t, m, img, tag) in enumerate(TILES))
page('/artists/', 'Artists | Circulr Entertainment', 'Book stand-up comedians, musicians, content creators and other acts through Circulr Entertainment.',
     'Artists', phead([('Home', '/'), ('Artists', '')], 'Artists', 'Pick a category, find your artist and send a booking request in under a minute.') +
     f'<section class="tiles">{tiles}</section>\n' + cta('Not sure who<br>fits best?', 'Ask us', '', 'Help me pick an artist'))

def catalogue(key, role):
    return f'''<section data-catalogue="{key}" data-role="{e(role)}">
  <div class="bar"><label class="search"><span aria-hidden="true">⌕</span><input type="search" placeholder="Search by name" aria-label="Search artists"></label><span class="cat-chips" style="display:contents"></span></div>
  <nav class="az" aria-label="Jump to letter"></nav>
  <div class="cat-list" aria-live="polite"></div>
</section>
'''
page('/artists/stand-up-comedians/', 'Book Stand-Up Comedians | Circulr Entertainment',
     'Book India’s best stand-up comedians for corporate shows, college fests, brand collaborations and private events through Circulr Entertainment.',
     'Artists', phead([('Home', '/'), ('Artists', '/artists/'), ('Stand-Up Comedians', '')], 'Stand-Up<br>Comedians',
                      'Search the roster, tap a name and tell us about your event. We handle the rest.') +
     catalogue('comedians', 'Stand-up comedian') + cta('Don’t see<br>your pick?', 'Tell us who', ''), scripts=['/site/artists.js'])
page('/artists/others/', 'Mentalists, Magicians & More | Circulr Entertainment',
     'Book mentalists, magicians and unique acts for your event through Circulr Entertainment.',
     'Artists', phead([('Home', '/'), ('Artists', '/artists/'), ('Others', '')], 'Others',
                      'Mind-readers, magicians and acts that make a room lean in.') +
     catalogue('others', 'Artist') + cta('Looking for<br>something else?', 'Tell us', ''), scripts=['/site/artists.js'])

def soon(path, h1, crumb, title, desc, h2, p, book_title):
    body = phead([('Home', '/'), ('Artists', '/artists/'), (crumb, '')], h1, desc) + f'''<section class="soon">
  <div><p class="mono label" data-reveal>Roster coming soon</p><h2 class="disp" data-split>{h2}</h2>
  <p data-reveal>{p}</p><button class="btn" type="button" data-book data-title="{e(book_title)}" data-magnetic=".3" data-cursor="Book" data-reveal>Send an enquiry <span class="arw">→</span></button></div>
  <div class="bigring" aria-hidden="true"><i class="r"></i><i class="r r2"></i><i class="r r3"></i><div class="orbit spin"><i class="dot"></i></div></div>
</section>
'''
    page(path, title, desc, 'Artists', body)
soon('/artists/musicians/', 'Musicians', 'Musicians', 'Book Musicians | Circulr Entertainment',
     'Singers, bands and live acts for concerts, college fests, corporate nights and weddings.', 'The line-up<br>is loading.',
     'We are putting the musician roster online. Tell us your date, city and the sound you want, and we’ll come back with options.', 'Musician enquiry')
soon('/artists/content-creators/', 'Content<br>Creators', 'Content Creators', 'Book Content Creators | Circulr Entertainment',
     'Creators for brand campaigns, collaborations and appearances.', 'Creators,<br>on their way.',
     'The creator roster goes live soon. Share your brief and we’ll suggest creators that fit your brand and budget.', 'Content creator enquiry')

# ------------------------------------------------------------------ SPONSORSHIPS
split = '''<div class="split2">
  <div data-reveal><p class="mono label">For brands</p><h3>Find the right stage</h3><p>We match your brand with artists, events and audiences that already fit what you stand for.</p>
    <ul><li>Artist-led content and campaigns</li><li>Event and tour sponsorships</li><li>On-ground activations and sampling</li><li>College and community reach</li></ul></div>
  <div data-reveal style="transition-delay:.1s"><p class="mono label">For organisers</p><h3>Bring the right brands</h3><p>Got an event, fest or tour? We package it, pitch it and bring in partners who add to the experience.</p>
    <ul><li>Sponsorship decks and packaging</li><li>Brand outreach and pitching</li><li>Deliverables planning on the day</li><li>Recap content for partners</li></ul></div>
</div>'''
spons = phead([('Home', '/'), ('Sponsorships', '')], 'Sponsorships', 'Brands and stages, matched with intent. We make partnerships that audiences actually enjoy.', ' long') + \
    sec('Two sides', 'Who we<br>work with', 'Whether you’re a brand or an organiser, we sit in the middle and make it work for both.', split) + \
    sec('Formats', 'How brands<br>show up', '', rows([
        ('Title sponsorship', 'Own the show. Naming, stage presence and a story built around your brand.'),
        ('Activations', 'On-ground experiences that people line up for, not walk past.'),
        ('Artist content', 'Reels, collabs and campaigns made with artists audiences already love.'),
        ('Sampling', 'Put your product in the right hands, at the right moment.')])) + \
    sec('Process', 'Brief to<br>recap', '', steps([
        ('Brief', 'Tell us the goal, audience and budget.'), ('Match', 'We shortlist artists, events and formats.'),
        ('Activate', 'We run it on the ground and online.'), ('Recap', 'You get the content and a clear wrap-up.')])) + \
    sec('Brand work', 'Recent<br>collabs', '', cards([
        ('b', 'raunaq-rajani-starbucks.jpg', 'Starbucks', 'Raunaq Rajani', 'Artist × brand content', 'Raunaq Rajani for Starbucks'),
        ('b', 'gurleen-pannu-swiggy-servd.jpg', 'Swiggy Servd', 'Gurleen Pannu', 'Artist × brand content', 'Gurleen Pannu for Swiggy Servd'),
        ('b', 'shamik-chakrabarti-pretoria-capitals-sa20.jpg', 'Pretoria Capitals · SA20', 'Shamik Chakrabarti', 'Sports × comedy content', 'Shamik Chakrabarti for Pretoria Capitals')])) + \
    cta('Let’s build<br>a partnership.', 'Start a brief', 'sponsorship')
page('/sponsorships/', 'Sponsorships | Circulr Entertainment', 'Brand sponsorships, activations and artist-led campaigns, plus sponsor outreach for event organisers.', 'Sponsorships', spons)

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
events = phead([('Home', '/'), ('Events', '')], 'Events', 'Shows, tours and nights out, produced start to finish. You bring the occasion, we bring the night.') + \
    sec('What we produce', 'Built for<br>the room', '', rows([
        ('Comedy shows', 'Single shows, multi-city tours and comedy nights.'),
        ('Concerts', 'Music nights, from intimate gigs to big stages.'),
        ('Corporate', 'Annual days, offsites, launches and award nights.'),
        ('College fests', 'Headliners, line-ups and full fest production.'),
        ('Private', 'Weddings, birthdays and celebrations, done properly.'),
        ('Community', 'Trivia, karaoke, game nights and more.')])) + \
    sec('Process', 'Idea to<br>applause', '', steps([
        ('Concept', 'We shape the format around your audience.'), ('Plan', 'Artists, venue, tech and timelines, locked.'),
        ('Produce', 'Stage, sound, ticketing and promotion.'), ('Show day', 'We run the floor so you can enjoy it.')])) + \
    sec('Work', 'Recent<br>nights', '', cards(work, [('all', 'All'), ('live', 'Live shows'), ('music', 'Concerts'), ('film', 'Film promotions')])) + \
    cta('Got a date<br>in mind?', 'Plan an event', 'event')
page('/events/', 'Events | Circulr Entertainment', 'Comedy shows, concerts, corporate events, college fests and private celebrations, produced end to end by Circulr Entertainment.', 'Events', events)

# ------------------------------------------------------------------ IPs
feature = '''<div class="feature">
  <div class="vis" data-reveal><i class="r spin"></i><img src="/img/thc-logo.png" alt="The Hangout Club" loading="lazy"></div>
  <div class="txt" data-reveal style="transition-delay:.1s"><p class="mono label">Our community IP</p><h3>The Hangout Club</h3>
    <p>A community space by Circulr Entertainment: regular nights out where strangers turn into regulars.</p>
    <div class="tags"><span>Trivia nights</span><span>Karaoke</span><span>Game nights</span><span>Sports screenings</span><span>Pub quizzes</span></div>
    <a class="btn" href="/the-hangout-club/" data-no-trans data-cursor="Visit">Visit The Hangout Club <span class="arw">→</span></a></div>
</div>'''
ips = phead([('Home', '/'), ('IPs', '')], 'Original<br>IPs', 'Our own formats and communities, built to last, and open to the right brand partners.') + \
    sec('What we build', 'Formats<br>we own', '', rows([
        ('Comedy specials', 'Shows and line-ups built around a theme, a city or a crowd.'),
        ('Web formats', 'Repeatable digital series made with artists.'),
        ('Brand properties', 'Co-created IPs that a brand can own for the long run.'),
        ('Community nights', 'Recurring experiences that build a loyal crowd.')])) + \
    sec('Featured', 'The Hangout<br>Club', '', feature) + \
    cta('Partner on<br>an IP.', 'Talk to us', 'ip')
page('/ips/', 'Original IPs | Circulr Entertainment', 'Original comedy formats, community nights and brand properties by Circulr Entertainment, including The Hangout Club.', 'IPs', ips)
