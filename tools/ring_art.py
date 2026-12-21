#!/usr/bin/env python3
"""Draws the four quarter graphics shown inside the home-page ring (img/ring/*.svg)."""
import os, math
OUT = os.path.join(os.path.dirname(os.path.dirname(os.path.abspath(__file__))), 'img', 'ring')
W = 600
# inner corner of each quarter (where the ring centre is), icon centre
Q = {
 'artists':      ((W, W), (330, 330)),
 'sponsorships': ((0, W), (270, 330)),
 'events':       ((W, 0), (330, 270)),
 'ips':          ((0, 0), (270, 270)),
}
def base(key):
    (cx, cy), _ = Q[key]
    arcs = ''.join(f'<circle cx="{cx}" cy="{cy}" r="{r}" fill="none" stroke="#000" stroke-opacity="{0.10 + (i % 3) * 0.04:.2f}" stroke-width="{2 if i % 2 else 1}"/>' for i, r in enumerate(range(90, 900, 46)))
    dots = ''.join(f'<circle cx="{x}" cy="{y}" r="{1.6 + 2.6 * (1 - math.hypot(x - cx, y - cy) / 850):.2f}" fill="#000" fill-opacity=".18"/>'
                   for x in range(15, W, 30) for y in range(15, W, 30) if math.hypot(x - cx, y - cy) > 520)
    return f'''<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 {W} {W}">
<defs><radialGradient id="g" cx="{cx}" cy="{cy}" r="850" gradientUnits="userSpaceOnUse">
<stop offset="0" stop-color="#ff7a2e"/><stop offset=".45" stop-color="#ec5100"/><stop offset="1" stop-color="#7a2400"/></radialGradient>
<filter id="s" x="-20%" y="-20%" width="140%" height="140%"><feDropShadow dx="0" dy="10" stdDeviation="12" flood-color="#000" flood-opacity=".35"/></filter></defs>
<rect width="{W}" height="{W}" fill="url(#g)"/>{arcs}{dots}'''
def st(w=14, c='#fff'): return f'fill="none" stroke="{c}" stroke-width="{w}" stroke-linecap="round" stroke-linejoin="round"'
ST = st()
STK = st(14, '#000')
def icon(key):
    _, (x, y) = Q[key]
    t = f'translate({x},{y}) scale(1.3) translate(-110,-110)'  # icons drawn in a 220 box
    if key == 'artists':   # stage microphone with sound waves
        g = f'''<rect x="80" y="10" width="60" height="100" rx="30" fill="#000"/>
<path d="M92 34h36M92 56h36M92 78h36" stroke="#ec5100" stroke-width="6" stroke-linecap="round"/>
<path d="M58 88c0 30 23 52 52 52s52-22 52-52" {ST}/><path d="M110 140v50M80 200h60" {ST}/>
<path d="M28 40c-12 18-12 42 0 60M196 40c12 18 12 42 0 60" {st(10)} opacity=".8"/>'''
    elif key == 'sponsorships':  # megaphone: brands, amplified
        g = f'''<path d="M30 92h34l96-52v140l-96-52H30z" fill="#000"/>
<path d="M64 92v36" stroke="#ec5100" stroke-width="5"/>
<path d="M58 128l14 56h26l-10-50" fill="#000"/>
<path d="M178 82c12 8 12 48 0 56M196 62c24 16 24 80 0 96" {st(11)}/>
<circle cx="40" cy="110" r="5" fill="#fff"/>'''
    elif key == 'events':  # ticket stub with a star
        g = f'''<g transform="rotate(-14 110 110)"><path d="M10 60h200v30a20 20 0 0 0 0 40v30H10v-30a20 20 0 0 0 0-40z" fill="#000"/>
<path d="M150 66v108" stroke="#ec5100" stroke-width="5" stroke-dasharray="8 9"/>
<path d="M78 82l10 20 22 3-16 15 4 22-20-11-20 11 4-22-16-15 22-3z" fill="#fff"/>
<path d="M170 92v36" stroke="#fff" stroke-width="8" stroke-linecap="round"/></g>'''
    else:  # ips: chequered race flag (F1 watch parties) + club spark (The Hangout Club)
        cells = ''.join(f'<rect x="{40 + c * 28}" y="{20 + r * 28}" width="28" height="28" fill="{"#000" if (r + c) % 2 == 0 else "#fff"}"/>' for r in range(4) for c in range(5))
        g = f'''<path d="M40 20v196" {st(12)}/>
<g transform="skewY(6)">{cells}</g>
<circle cx="178" cy="176" r="30" fill="#000"/><path d="M178 156v40M158 176h40M164 162l28 28M192 162l-28 28" stroke="#fff" stroke-width="6" stroke-linecap="round"/>'''
    return f'<g filter="url(#s)" transform="{t}">{g}</g>'
for k in Q:
    open(os.path.join(OUT, k + '.svg'), 'w').write(base(k) + icon(k) + '</svg>\n')
    print('wrote', k)
