"""Draws the stage scenes behind the page headings (used by tools/build.py).

artists: one spotlight, mic and stool · sponsorships: branded LED wall
events: lighting rig, confetti, crowd · ips: string lights, neon, armchairs
Artist category pages: comedians: brick wall and neon laugh · musicians: band set-up, the bass drum is a turning record
creators: ring light, phone and pop-up reactions · others: cards going in and out of a magician's hat

Each scene is a box of 1440 x H units made of layers. Light beams are plain divs and moving
parts sit in their own layer, so the browser only slides or fades them. Styles: "heading scenes" in site/site.css."""
import math

W = 1440
HEIGHT = {'artists': 560, 'sponsorships': 620, 'events': 600, 'ips': 600, 'comedians': 600, 'musicians': 600, 'creators': 600, 'others': 600}


class Rand:
    """Small fixed-seed generator, so every build draws the same picture."""
    def __init__(self, seed=11): self.s = seed
    def __call__(self):
        self.s = self.s * 16807 % 2147483647
        return self.s / 2147483647


n = lambda v: f'{v:.1f}'.rstrip('0').rstrip('.')

DEFS = '''<defs>
<radialGradient id="sc-pool"><stop offset="0" stop-color="#ffe9d8" stop-opacity=".95"/><stop offset=".6" stop-color="#ff8a45" stop-opacity=".45"/><stop offset="1" stop-color="#ec5100" stop-opacity="0"/></radialGradient>
<radialGradient id="sc-haze"><stop offset="0" stop-color="#ec5100" stop-opacity=".6"/><stop offset="1" stop-color="#ec5100" stop-opacity="0"/></radialGradient>
<radialGradient id="sc-glow"><stop offset="0" stop-color="#ff8a45" stop-opacity=".85"/><stop offset="1" stop-color="#ec5100" stop-opacity="0"/></radialGradient>
<linearGradient id="sc-floor" x2="0" y2="1"><stop offset="0" stop-color="#4a1a02"/><stop offset="1" stop-color="#120600"/></linearGradient>
<linearGradient id="sc-curtain" x2="0" y2="1"><stop offset="0" stop-color="#2a0d00"/><stop offset="1" stop-color="#8a2f00"/></linearGradient>
<linearGradient id="sc-fade" gradientUnits="userSpaceOnUse" x1="150" x2="900"><stop offset="0" stop-color="#fff" stop-opacity="0"/><stop offset="1" stop-color="#fff"/></linearGradient>
<linearGradient id="sc-fade2" gradientUnits="userSpaceOnUse" x1="690" x2="1110"><stop offset="0" stop-color="#fff" stop-opacity="0"/><stop offset="1" stop-color="#fff"/></linearGradient>
<mask id="sc-m" maskUnits="userSpaceOnUse" x="0" y="0" width="1440" height="900"><rect width="1440" height="900" fill="url(#sc-fade)"/></mask>
<mask id="sc-m2" maskUnits="userSpaceOnUse" x="0" y="-300" width="1440" height="1200"><rect y="-300" width="1440" height="1200" fill="url(#sc-fade2)"/></mask>
</defs>'''


def layer(g, H, cls=''):
    return f'<svg class="sc-l{" " + cls if cls else ""}" viewBox="0 0 {W} {H}">{g}</svg>'


def beam(H, x, y, x2, y2, half, cls='', o=.8, i=0):
    """A light beam from (x, y) to (x2, y2), `half` wide each side at its far end."""
    L = math.hypot(x2 - x, y2 - y)
    rot, spread = math.degrees(math.atan2(-(x2 - x), y2 - y)), math.degrees(math.atan2(half, L))
    return (f'<i class="sc-beam{" " + cls if cls else ""}" style="left:{(x - half) / W * 100:.2f}%;top:{y / H * 100:.2f}%;width:{2 * half / W * 100:.2f}%;'
            f'height:{L / H * 100:.2f}%;--r:{rot:.1f}deg;--a:{spread:.1f}deg;opacity:{o};animation-delay:{-1.7 * i:.1f}s"></i>')


def ellipse(cx, cy, rx, ry, fill, extra=''):
    return f'<ellipse cx="{n(cx)}" cy="{n(cy)}" rx="{n(rx)}" ry="{n(ry)}" fill="{fill}"{extra}/>'


def floor(H, h):
    return f'<rect y="{H - h}" width="{W}" height="{h}" fill="url(#sc-floor)" mask="url(#sc-m)"/>'


def artists(H):
    f = H - 70
    cur = ''.join(f'<rect x="{x}" y="-300" width="35" height="{f + 300}" fill="url(#sc-curtain)" opacity="{.35 + .45 * abs(math.sin(x / 19)):.2f}"/>' for x in range(700, 1440, 34))
    back = DEFS + f'<g mask="url(#sc-m2)">{cur}</g>' + floor(H, 70) + ellipse(1215, H - 36, 205, 30, 'url(#sc-pool)')
    m, t = H - 38, H - 273
    front = (f'<g stroke="#050505" stroke-linecap="round" fill="#050505"><path d="M1200 {m}V{t}" stroke-width="6"/><path d="M1156 {m + 4}h88" stroke-width="9"/><path d="M1200 {t}l-30 -22" stroke-width="7"/>'
             f'<g transform="translate(1166 {t - 26}) rotate(-52)"><rect x="-8" y="-6" width="16" height="42" rx="6"/><circle cy="-14" r="17" fill="#1b1b1b" stroke="#ffb27d" stroke-width="2.5"/><path d="M-14 -14h28M0 -30v32" stroke="#ffb27d" stroke-width="1.3"/></g></g>'
             f'<g stroke="#050505" stroke-width="7" stroke-linecap="round"><path d="M1282 {H - 138}l-16 104M1322 {H - 138}l16 104M1277 {H - 80}h50"/><rect x="1270" y="{H - 150}" width="64" height="13" rx="6" fill="#050505"/></g>'
             f'<rect x="1296" y="{H - 184}" width="13" height="34" rx="4" fill="#ffd9bd" opacity=".85"/>'
             '<path d="M1140 34V92" stroke="#1c0a02" stroke-width="5"/><rect x="1120" y="90" width="40" height="24" rx="6" fill="#0c0c0c" stroke="#5a2408" stroke-width="2"/><ellipse cx="1140" cy="114" rx="15" ry="5" fill="#fff"/>')
    return layer(back, H) + beam(H, 1140, 112, 1215, H - 36, 215, 'w', .85) + layer(front, H)


def sponsorships(H):
    x, y, w, h = 800, H - 240, 470, 176
    dots = ''.join(f'<path d="M{x + 8} {b}h{w - 10}"/>' for b in range(y + 8, y + h, 11))
    stacks = ''.join('<g fill="#0c0c0c" stroke="#5a2408" stroke-width="2">' + ''.join(
        f'<rect x="{a}" y="{H - 212 + k * 56}" width="52" height="52" rx="4"/><circle cx="{a + 26}" cy="{H - 186 + k * 56}" r="16"/>' for k in range(3)) + '</g>' for a in (718, 1300))
    back = DEFS + ellipse(1040, H - 120, 560, 230, 'url(#sc-haze)') + floor(H, 46)
    front = (f'<rect x="{x - 13}" y="{y - 13}" width="{w + 26}" height="{h + 26}" rx="10" fill="#050505"/><rect x="{x}" y="{y}" width="{w}" height="{h}" fill="#ec5100"/>'
             f'<g stroke="#000" stroke-opacity=".16" stroke-width="3" stroke-linecap="round" stroke-dasharray="0 11">{dots}</g>' + stacks + ellipse(1035, H - 40, 330, 20, 'url(#sc-glow)', ' opacity=".7"'))
    msg = ''.join(layer(f'<g class="disp" text-anchor="middle" font-size="50"><text x="{x + w / 2:.0f}" y="{y + 80}" fill="#fff">{a}</text><text x="{x + w / 2:.0f}" y="{y + 136}" fill="#000">{b}</text></g>', H, f'sc-msg m{i}')
                  for i, (a, b) in enumerate([('Your brand', 'here'), ('Title', 'sponsor'), ('Stage', 'partner')]))
    return layer(back, H) + beam(H, 735, H - 290, 640, H - 20, 95, 'sway', .6) + beam(H, 1335, H - 290, 1420, H - 20, 95, 'sway', .6, 2) + layer(front, H) + msg


def events(H):
    R = Rand()
    rig = [640, 790, 940, 1090, 1240, 1390]
    truss = ''.join(f'<path d="M{x} 92l22 34l22 -34M{x} 126l22 -34l22 34"/>' for x in range(560, 1440, 44))
    lamps = ''.join(f'<rect x="{x - 15}" y="124" width="30" height="22" rx="5" fill="#171717"/><circle cx="{x}" cy="148" r="34" fill="url(#sc-glow)"/><circle cx="{x}" cy="148" r="11" fill="#fff"/>' for x in rig)
    conf = ['', '', '']
    for k in range(96):
        x, y, a = 640 + R() * 790, 120 + R() * (H - 300), R() * 180
        conf[k // 3 % 3] += f'<rect x="{x:.0f}" y="{y:.0f}" width="{5 + R() * 7:.0f}" height="{9 + R() * 9:.0f}" rx="1.5" transform="rotate({a:.0f} {x:.0f} {y:.0f})" fill="{("#ec5100", "#fff", "#ff9b5e")[k % 3]}" opacity="{.45 + R() * .5:.2f}"/>'
    crowd, x = '', -760
    while x < 1470:
        r, y = 17 + R() * 7, H - 92 + R() * 26
        crowd += f'<circle cx="{n(x)}" cy="{n(y)}" r="{n(r)}"/><path d="M{n(x - r * 2.1)} {H + 10}Q{n(x - r * 2.1)} {n(y + r)} {n(x)} {n(y + r * .9)}T{n(x + r * 2.1)} {H + 10}z"/>'
        if R() > .55: crowd += f'<path d="M{n(x + r)} {n(y + r * 2)}L{n(x + r + 6 + R() * 10)} {n(y - 50 - R() * 26)}" stroke="#040404" stroke-width="11" stroke-linecap="round"/>'
        x += 40 + R() * 22
    down = ''.join(beam(H, x, 140, x + d, H, 105, 'sway', .75, k) for k, (x, d) in enumerate(zip(rig, (-190, 130, -120, 130, -130, 170))))
    up = ''.join(beam(H, x, H - 60, x + d, 100, 70, 'sway', .5, k + .5) for k, (x, d) in enumerate(((700, -260), (1000, 20), (1300, 240))))
    return (layer(DEFS + ellipse(1040, H - 60, 760, 300, 'url(#sc-haze)'), H) + up + down
            + layer(f'<g stroke="#55504c" stroke-width="3" fill="none"><path d="M540 92H2000M540 126H2000" stroke-width="5"/>{truss}</g>' + lamps, H)
            + ''.join(layer(c, H, f'sc-conf c{i}') for i, c in enumerate(conf)) + layer(f'<g fill="#040404">{crowd}</g>', H))


def ips(H):
    wire, bulbs, glows = '', '', ['', '']
    for x1, y1, x2, y2, sag in ((400, 150, 930, 200, 110), (930, 200, 1460, 140, 120)):
        cx, cy = (x1 + x2) / 2, (y1 + y2) / 2 + sag
        wire += f'<path d="M{x1} {y1}Q{n(cx)} {n(cy)} {x2} {y2}" stroke="#4d423b" stroke-width="3" fill="none"/>'
        for k in range(1, 9):
            t = k / 9
            x, y = (1 - t) ** 2 * x1 + 2 * t * (1 - t) * cx + t * t * x2, (1 - t) ** 2 * y1 + 2 * t * (1 - t) * cy + t * t * y2
            bulbs += f'<rect x="{n(x - 4)}" y="{n(y)}" width="8" height="9" fill="#2a2a2a"/><circle cx="{n(x)}" cy="{n(y + 17)}" r="9.5" fill="#fff1e4"/>'
            glows[k % 2] += f'<circle cx="{n(x)}" cy="{n(y + 17)}" r="38" fill="url(#sc-glow)"/>'
    def chair(x, s):
        return (f'<g transform="translate({x} {H - 44}) scale({s} 1)"><path d="M-62 -128q0 -26 26 -26h12q20 0 22 24l6 62h52q18 0 18 18v26h-136z" fill="#b03c00"/>'
                '<path d="M-62 -128q0 -26 26 -26h12q20 0 22 24l6 62h-20q-34 0 -34 44h-12z" fill="#ec5100"/><path d="M-50 -24l-7 24M62 -24l7 24" stroke="#1a0a02" stroke-width="8" stroke-linecap="round"/></g>')
    c = H - 218
    neon = (f'<circle cx="1030" cy="{c}" r="135" fill="url(#sc-glow)" opacity=".7"/><g fill="none" stroke-linecap="round" stroke-linejoin="round"><circle cx="1030" cy="{c}" r="72" stroke="#ec5100" stroke-width="14" opacity=".55"/><circle cx="1030" cy="{c}" r="72" stroke="#ffb98c" stroke-width="6"/>'
            f'<path d="M1012 {c + 34}v-15a27 23 0 1 1 18 6h-4z" stroke="#fff" stroke-width="6"/></g>')
    room = (chair(860, 1) + chair(1200, -1) + f'<g stroke="#050505" stroke-width="7" stroke-linecap="round"><path d="M1030 {H - 98}V{H - 40}M1000 {H - 38}h60"/></g><rect x="982" y="{H - 106}" width="96" height="11" rx="5" fill="#ffb98c"/>'
            f'<rect x="1002" y="{H - 134}" width="16" height="28" rx="4" fill="#fff1e4"/><rect x="1040" y="{H - 134}" width="16" height="28" rx="4" fill="#fff1e4"/>')
    return (layer(DEFS + ellipse(1030, H - 60, 470, 200, 'url(#sc-haze)', ' opacity=".8"') + floor(H, 44) + ellipse(1030, H - 30, 330, 17, '#a33c06', ' opacity=".7"') + wire, H)
            + layer(glows[0], H, 'sc-tw t0') + layer(glows[1], H, 'sc-tw t1') + layer(bulbs, H) + layer(neon, H, 'sc-neon') + layer(room, H))


# ------------------------------------------------------------------ artist category pages
PAINT = DEFS.replace('</defs>', '<linearGradient id="sc-or" x2="0" y2="1"><stop offset="0" stop-color="#ff7a2e"/><stop offset="1" stop-color="#b03c00"/></linearGradient>'
                     '<linearGradient id="sc-dk" x2="0" y2="1"><stop offset="0" stop-color="#2b2320"/><stop offset="1" stop-color="#0d0a09"/></linearGradient>'
                     '<radialGradient id="sc-spot"><stop offset="0" stop-color="#ffd9bd" stop-opacity=".62"/><stop offset=".85" stop-color="#ff9b5e" stop-opacity=".38"/><stop offset="1" stop-color="#ff8a45" stop-opacity="0"/></radialGradient></defs>')


def at(g, x, y, r=0, s=1):
    return f'<g transform="translate({x} {y}) rotate({r}) scale({s})">{g}</g>'


def piece(g, H, x, y, w, h, cls, style=''):
    """A small picture of its own, centred on (x, y), so it can move without redrawing the scene. `g` is drawn around 0,0."""
    return (f'<svg class="sc-p {cls}" viewBox="{n(-w / 2)} {n(-h / 2)} {w} {h}" style="left:{(x - w / 2) / W * 100:.2f}%;top:{(y - h / 2) / H * 100:.2f}%;'
            f'width:{w / W * 100:.2f}%;height:{h / H * 100:.2f}%{";" + style if style else ""}">{g}</svg>')


def label(t, size, y, fill='#fff', extra=''):
    return f'<text y="{y}" class="disp" text-anchor="middle" font-size="{size}" fill="{fill}"{extra}>{t}</text>'


HEART = '<path d="M0 14C-26 -4 -20 -24 -8 -22C-3 -21 0 -16 0 -13C0 -16 3 -21 8 -22C20 -24 26 -4 0 14z" fill="{}"/>'
PALE = 'url(#sc-pool)'


def comedians(H):
    bricks = ''
    tones = ('#3b1505', '#451a07', '#331104', '#4e1f0a')
    for row in range(6):
        for col in range(-1, 5):
            bricks += f'<rect x="{col * 64 + (32 if row % 2 else 0)}" y="{row * 27}" width="60" height="23" rx="2" fill="{tones[(row * 5 + col % 5 * 3 + (row + col % 5) // 3) % 4]}"/>'
    wall = (f'<pattern id="sc-brick" width="320" height="162" patternUnits="userSpaceOnUse">{bricks}</pattern>'
            f'<g mask="url(#sc-m2)"><rect x="690" y="-300" width="750" height="{H + 248}" fill="url(#sc-brick)"/></g>')
    m, t = H - 38, H - 253
    front = (f'<g stroke="#050505" stroke-linecap="round" fill="#050505"><path d="M1180 {m}V{t}" stroke-width="6"/><path d="M1136 {m + 4}h88" stroke-width="9"/><path d="M1180 {t}l-30 -22" stroke-width="7"/>'
             f'<g transform="translate(1146 {t - 26}) rotate(-52)"><rect x="-8" y="-6" width="16" height="42" rx="6"/><circle cy="-14" r="17" fill="#1b1b1b" stroke="#ffb27d" stroke-width="2.5"/><path d="M-14 -14h28M0 -30v32" stroke="#ffb27d" stroke-width="1.3"/></g></g>'
             f'<g stroke="#050505" stroke-width="7" stroke-linecap="round"><path d="M1282 {H - 138}l-16 100M1322 {H - 138}l16 100M1277 {H - 80}h50"/><rect x="1270" y="{H - 150}" width="64" height="13" rx="6" fill="#050505"/></g><rect x="1296" y="{H - 184}" width="13" height="34" rx="4" fill="#ffd9bd"/>'
             f'<path d="M905 {H - 104}V{H - 42}M880 {H - 40}h50" stroke="#050505" stroke-width="7" stroke-linecap="round"/><rect x="858" y="{H - 112}" width="94" height="11" rx="5" fill="#ec5100"/><rect x="896" y="{H - 134}" width="18" height="22" rx="4" fill="#ffb27d"/>')
    flame = '<circle r="46" fill="url(#sc-glow)"/><path d="M0 -18q8 12 0 19q-8 -7 0 -19" fill="#fff"/>'
    def ha(style):
        return ''.join(label('HA', 82, 29, 'none', f' stroke="{c}" stroke-width="{w}" stroke-linejoin="round" opacity="{o}"') for c, w, o in style)
    unlit = ha((('#6b2c0c', 3.5, 1),))
    lit = '<ellipse rx="118" ry="95" fill="url(#sc-haze)"/>' + ha((('#ec5100', 16, .28), ('#ec5100', 9, .55), ('#ffd3b0', 3.5, 1)))
    neon = ''.join(piece(unlit, H, x, 197, 240, 190, 'sc-off') + piece(lit, H, x, 197, 240, 190, f'sc-ha h{k}') for k, x in enumerate((996, 1160, 1324)))
    return (layer(PAINT + wall + f'<circle cx="1170" cy="{H - 205}" r="165" fill="url(#sc-spot)"/>' + floor(H, 52) + ellipse(1180, H - 32, 210, 20, PALE), H)
            + neon + layer(front, H) + piece(flame, H, 905, H - 136, 100, 100, 'sc-flame'))


def musicians(H):
    def cymbal(x, y, r):
        return (f'<path d="M{x} {y}V{H - 42}M{x - 24} {H - 40}L{x} {H - 74}L{x + 24} {H - 40}" stroke="#7d6a5f" stroke-width="4" fill="none" stroke-linecap="round"/>'
                f'<ellipse cx="{x}" cy="{y}" rx="66" ry="9" fill="#ffb27d" transform="rotate({r} {x} {y})"/><circle cx="{x}" cy="{y - 7}" r="6" fill="#fff"/>')
    def drum(x, y, w, h):
        k = n(w * .24)
        return (f'<path d="M{x - w} {y}V{y + h}a{w} {k} 0 0 0 {2 * w} 0V{y}z" fill="url(#sc-or)"/><ellipse cx="{x}" cy="{y}" rx="{w}" ry="{k}" fill="#fff1e4" stroke="#1b1210" stroke-width="4"/>'
                f'<path d="M{x - w} {y + h}a{w} {k} 0 0 0 {2 * w} 0" stroke="#1b1210" stroke-width="4" fill="none"/>')
    kit = (cymbal(1035, 322, -9) + cymbal(1300, 312, 9) + f'<path d="M1300 {H - 90}l-14 48M1350 {H - 90}l14 48M1015 {H - 120}V{H - 42}" stroke="#7d6a5f" stroke-width="5"/>'
           + drum(1118, 372, 42, 42) + drum(1214, 372, 42, 42) + drum(1322, 440, 48, 72) + drum(1018, 450, 46, 30) + f'<circle cx="1166" cy="{H - 122}" r="86" fill="#1b1210"/>')
    guitar = ('<path d="M-12 -190h24l4 -34h-32z" fill="#1b1210" stroke="#ffb27d" stroke-width="2"/><rect x="-7" y="-192" width="14" height="150" fill="#2a1207" stroke="#ffb27d" stroke-width="1.5"/>'
              '<path d="M-10 -62c-26 -26 -52 -14 -44 16c4 18 0 24 -10 40c-22 38 6 66 58 66s86 -26 66 -66c-10 -18 -14 -24 -8 -42c10 -26 -16 -44 -34 -16c-6 9 -18 11 -28 2z" fill="url(#sc-or)" stroke="#ffd3b0" stroke-width="3"/>'
              '<path d="M-3 -190V30M3 -190V30" stroke="#fff" stroke-width="1.2"/><rect x="-18" y="26" width="36" height="8" rx="3"/><rect x="-16" y="-14" width="32" height="9" rx="3"/>')
    amp = f'<rect x="1384" y="{H - 250}" width="100" height="208" rx="8" fill="#14100e" stroke="#6b2c0c" stroke-width="3"/>' + ''.join(f'<circle cx="1434" cy="{H - y}" r="34" fill="#070606" stroke="#ec5100" stroke-width="3"/>' for y in (190, 96))
    # the shine and the note make the turning visible
    record = ('<circle r="78" fill="#ec5100"/>' + ''.join(f'<circle r="{r}" fill="none" stroke="#000" stroke-opacity=".22" stroke-width="2"/>' for r in range(34, 78, 9))
              + '<path d="M0 0L-26 -73.500A78 78 0 0 1 14 -76.700Z" fill="#fff" opacity=".34"/><path d="M0 0L26 73.500A78 78 0 0 1 -14 76.700Z" fill="#fff" opacity=".34"/>'
              '<circle r="26"/><path d="M-6 8a5 4 0 1 1 -1 -4V-14l18 -4v20a5 4 0 1 1 -3 -4v-12l-12 3z" fill="#fff"/>').replace('.500', '.5').replace('.700', '.7')
    lights = ''.join(beam(H, x, H - 60, x + d, 40, 75, 'sway', .6, k) for k, (x, d) in enumerate(((960, -150), (1080, -50), (1240, 60), (1370, 150))))
    return (layer(PAINT + haze(H) + floor(H, 50), H) + lights + layer(ellipse(1160, H - 34, 300, 20, PALE, ' opacity=".8"') + amp + kit + at(guitar, 925, H - 104, -7, .86), H)
            + piece(record, H, 1166, H - 122, 160, 160, 'sc-spin'))


def haze(H):
    return ellipse(1145, H - 90, 480, 250, 'url(#sc-haze)')


def creators(H):
    x, y = 1140, 270
    softbox = (f'<path d="M0 40V{H - 292}M0 {H - 372}l-46 80M0 {H - 372}l46 80" stroke="#5e4c43" stroke-width="6" stroke-linecap="round"/>'
               '<path d="M-64 -56L54 -76V62L-64 40z" fill="#fff1e4" stroke="#1b1210" stroke-width="7"/><path d="M54 -76L80 -12V6L54 62z" fill="#1b1210"/>')
    tripod = f'<path d="M{x} {y + 128}V{H - 60}M{x} {H - 190}L{x - 74} {H - 42}M{x} {H - 190}L{x + 74} {H - 42}" stroke="#7d6a5f" stroke-width="7" stroke-linecap="round" fill="none"/>'
    ring = (f'<circle cx="{x}" cy="{y}" r="250" fill="url(#sc-glow)" opacity=".55"/><circle cx="{x}" cy="{y}" r="122" fill="#120a06" stroke="#ff9b5e" stroke-width="40" opacity=".5"/><circle cx="{x}" cy="{y}" r="122" fill="none" stroke="#fff4ea" stroke-width="27"/>')
    phone = (f'<rect x="{x - 46}" y="{y - 84}" width="92" height="172" rx="15" fill="#050505" stroke="#ffb98c" stroke-width="3"/><rect x="{x - 39}" y="{y - 76}" width="78" height="156" rx="9" fill="url(#sc-or)"/>'
             f'<circle cx="{x}" cy="{y - 22}" r="17" fill="#ffd9bd"/><path d="M{x - 30} {y + 42}q0 -40 30 -40t30 40z" fill="#ffd9bd"/><rect x="{x - 32}" y="{y + 56}" width="64" height="6" rx="3" fill="#fff" opacity=".5"/><rect x="{x - 32}" y="{y + 56}" width="38" height="6" rx="3" fill="#fff"/>')
    def pill(t, w, bg, fg, r, heart=False):
        return at(f'<rect x="{-w / 2}" y="-27" width="{w}" height="54" rx="27" fill="{bg}"/>' + (at(HEART.format(fg), -w / 2 + 36, 4) if heart else '') + f'<g transform="translate({18 if heart else 0} 0)">{label(t, 26, 9, fg)}</g>', 0, 0, r)
    pops = (piece(pill('24K', 150, '#ec5100', '#fff', -7, True), H, 925, 220, 180, 90, 'sc-pop p0') + piece(pill('Collab?', 176, '#fff', '#000', 5), H, 946, 412, 196, 90, 'sc-pop p1')
            + piece(pill('LIVE', 104, '#c81e00', '#fff', 4), H, 1300, 405, 130, 80, 'sc-pop p2'))
    hearts = piece(at(HEART.format('#ec5100'), 0, 5, -14, 1.6), H, 1010, 150, 80, 80, 'sc-up') + piece(at(HEART.format('#ffb98c'), 0, 4, 16, 1.2), H, 1290, 140, 64, 64, 'sc-up u1')
    return layer(PAINT + haze(H) + floor(H, 46) + ellipse(x, H - 34, 230, 16, PALE, ' opacity=".7"') + at(softbox, 1385, 250) + tripod + ring + phone, H) + hearts + pops


SUIT = {'heart': '<path d="M0 16C-28 -4 -21 -25 -8 -22C-3 -21 0 -16 0 -12C0 -16 3 -21 8 -22C21 -25 28 -4 0 16z"/>', 'diamond': '<path d="M0 -22L17 0L0 22L-17 0z"/>',
        'spade': '<path d="M0 -22C28 0 21 16 10 14C6 13 3 10 2 8L7 22H-7L-2 8C-3 10 -6 13 -10 14C-21 16 -28 0 0 -22z"/>', 'club': '<path d="M-6 22L-2 8A10 10 0 1 1 -8 -7A10 10 0 1 1 8 -7A10 10 0 1 1 2 8L6 22z"/>'}


def others(H):
    def card(suit):
        if not suit: return '<rect x="-37" y="-52" width="74" height="104" rx="9" fill="#ec5100" stroke="#fff8f2" stroke-width="5"/><path d="M0 -32L20 0L0 32L-20 0z" fill="none" stroke="#fff" stroke-width="3"/>'
        s, c = SUIT[suit], '#ec5100' if suit in ('heart', 'diamond') else '#111'
        return f'<rect x="-37" y="-52" width="74" height="104" rx="9" fill="#fff8f2" stroke="#1b1210" stroke-width="2"/><g fill="{c}">{at(s, 0, 2, 0, 1.25)}{at(s, -22, -34, 0, .42)}{at(s, 22, 34, 180, .42)}</g>'
    hat = (f'<path d="M1078 372L1096 {H - 118}H1204L1222 372z" fill="url(#sc-dk)" stroke="#6b2c0c" stroke-width="2"/><path d="M1082 400L1085 430H1215L1218 400z" fill="#ec5100"/>'
           # front half of the brim: cards pass behind it
           '<path d="M1032 368a118 23 0 0 0 236 0h-44a74 13 0 0 1 -148 0z" fill="#1d1613" stroke="#ffb98c" stroke-width="3" stroke-linejoin="round"/>')
    brim = '<ellipse cx="1150" cy="368" rx="118" ry="23" fill="#1d1613" stroke="#ffb98c" stroke-width="3"/><ellipse cx="1150" cy="367" rx="74" ry="13" fill="#ffd9bd"/>'
    table = (f'<path d="M930 {H - 118}H1370L1395 {H + 5}H905z" fill="#8a2f00"/><path d="M930 {H - 118}H1370l4 18H926z" fill="#ec5100"/>'
             + ''.join(f'<path d="M{a} {H - 100}l{(a - 1150) * .05:.0f} 105" stroke="#5a1e02" stroke-width="4"/>' for a in range(960, 1360, 48)))
    wand = at('<rect x="-88" y="-6" width="176" height="12" rx="5" fill="#0b0908" stroke="#6b2c0c" stroke-width="1.5"/><rect x="-88" y="-6" width="26" height="12" rx="4" fill="#fff"/><rect x="62" y="-6" width="26" height="12" rx="4" fill="#fff"/>', 1310, H - 140, -10)
    cards = ''
    # x, y, tilt, suit, size: where each card floats; it leaves from and returns to the hat's mouth at (1150, 400)
    for k, (x, y, r, suit, s) in enumerate(((1010, 300, -34, 'heart', 1), (1243, 212, 20, 'club', 1), (940, 180, -28, '', .72), (1150, 150, 3, 'diamond', 1), (1300, 310, 36, '', 1), (1062, 205, -20, 'spade', 1), (1375, 190, 30, '', .72))):
        cards += piece(at(card(suit), 0, 0, r, s), H, x, y, 136, 136, 'sc-card', f'--dx:{(1150 - x) / 1.36:.0f}%;--dy:{(400 - y) / 1.36:.0f}%;animation-delay:{-1.3 * k:.1f}s')
    star = lambda x, y, s, c='#fff': at(f'<path d="M0 -14Q2 -2 14 0Q2 2 0 14Q-2 2 -14 0Q-2 -2 0 -14z" fill="{c}"/>', x, y, 0, s)
    a = star(1110, 290, 1.4) + star(1005, 120, 1.3, '#ffb98c') + star(1300, 120, 1.7) + star(1400, 300, 1.2, '#ff9b5e')
    b = star(1200, 295, 1, '#ffb98c') + star(900, 290, 1.2) + star(1155, 250, .8)
    return (layer(PAINT + haze(H) + ellipse(1150, 300, 270, 240, 'url(#sc-glow)', ' opacity=".55"') + floor(H, 40) + table + brim, H)
            + layer(a, H, 'sc-tw t0') + layer(b, H, 'sc-tw t1') + cards + layer(hat + wand, H))


def scene(key):
    H = HEIGHT[key]
    return f'<div class="sc" aria-hidden="true"><div class="sc-in">{globals()[key](H)}</div></div>'
