"""Draws the stage scenes behind the page headings (used by tools/build.py).

artists: one spotlight, mic and stool · sponsorships: branded LED wall
events: lighting rig, confetti, crowd · ips: string lights, neon, armchairs

Each scene is a box of 1440 x H units made of layers. Light beams are plain divs and moving
parts sit in their own layer, so the browser only slides or fades them. Styles: "heading scenes" in site/site.css."""
import math

W = 1440
HEIGHT = {'artists': 560, 'sponsorships': 620, 'events': 600, 'ips': 600}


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


def scene(key):
    H = HEIGHT[key]
    return f'<div class="sc" aria-hidden="true"><div class="sc-in">{globals()[key](H)}</div></div>'
