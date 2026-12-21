#!/usr/bin/env python3
"""Draws the circle graphics on the Artists category tiles (img/tiles/*.svg).
Only the upper-left part of each circle shows on the page, so icons sit there."""
import os, math
OUT = os.path.join(os.path.dirname(os.path.dirname(os.path.abspath(__file__))), 'img', 'tiles')
W = 600; CX, CY = 300, 300; IX, IY = 225, 205
def st(w=14, c='#fff'): return f'fill="none" stroke="{c}" stroke-width="{w}" stroke-linecap="round" stroke-linejoin="round"'
def base():
    arcs = ''.join(f'<circle cx="{CX}" cy="{CY}" r="{r}" fill="none" stroke="#000" stroke-opacity="{0.10 + (i % 3) * 0.04:.2f}" stroke-width="{2 if i % 2 else 1}"/>' for i, r in enumerate(range(60, 430, 40)))
    dots = ''.join(f'<circle cx="{x}" cy="{y}" r="2.4" fill="#000" fill-opacity=".16"/>' for x in range(15, W, 30) for y in range(15, W, 30) if math.hypot(x - IX, y - IY) > 230)
    return f'''<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 {W} {W}">
<defs><radialGradient id="g" cx="{IX}" cy="{IY}" r="520" gradientUnits="userSpaceOnUse">
<stop offset="0" stop-color="#ff7a2e"/><stop offset=".5" stop-color="#ec5100"/><stop offset="1" stop-color="#7a2400"/></radialGradient>
<filter id="s" x="-20%" y="-20%" width="140%" height="140%"><feDropShadow dx="0" dy="10" stdDeviation="12" flood-color="#000" flood-opacity=".35"/></filter></defs>
<rect width="{W}" height="{W}" fill="url(#g)"/>{arcs}{dots}'''
ICONS = {
 'comedians': f'''<rect x="80" y="10" width="60" height="100" rx="30" fill="#000"/>
<path d="M92 34h36M92 56h36M92 78h36" stroke="#ec5100" stroke-width="6" stroke-linecap="round"/>
<path d="M58 88c0 30 23 52 52 52s52-22 52-52" {st()}/><path d="M110 140v50M80 200h60" {st()}/>
<path d="M28 40c-12 18-12 42 0 60M196 40c12 18 12 42 0 60" {st(10)} opacity=".8"/>''',
 'musicians': f'''<path d="M70 50l120-28v130" {st(14, '#000')}/><path d="M70 50v136" {st(14, '#000')}/>
<path d="M70 70l120-28" stroke="#000" stroke-width="22"/>
<ellipse cx="46" cy="186" rx="30" ry="22" transform="rotate(-20 46 186)" fill="#000"/>
<ellipse cx="166" cy="154" rx="30" ry="22" transform="rotate(-20 166 154)" fill="#000"/>
<circle cx="40" cy="182" r="6" fill="#fff"/><path d="M14 60c-10 14-10 34 0 48" {st(9)} opacity=".8"/>''',
 'creators': f'''<rect x="50" y="8" width="120" height="204" rx="22" fill="#000"/>
<rect x="62" y="30" width="96" height="160" rx="8" fill="#ec5100"/>
<path d="M98 82v56l46-28z" fill="#fff"/><path d="M96 18h28" stroke="#ec5100" stroke-width="5" stroke-linecap="round"/>
<circle cx="196" cy="30" r="14" fill="#fff"/><circle cx="196" cy="30" r="6" fill="#ec5100"/>''',
 'others': f'''<ellipse cx="110" cy="176" rx="96" ry="24" fill="#000"/>
<path d="M54 176V66c0-10 112-10 112 0v110z" fill="#000"/><path d="M54 140h112" stroke="#ec5100" stroke-width="12"/>
<path d="M150 50l50-44" {st(10)}/><path d="M196 2l4 8 8 4-8 4-4 8-4-8-8-4 8-4z" fill="#fff"/>
<path d="M24 40l5 11 11 5-11 5-5 11-5-11-11-5 11-5z" fill="#fff"/><path d="M190 96l3 7 7 3-7 3-3 7-3-7-7-3 7-3z" fill="#fff"/>''',
}
for k, g in ICONS.items():
    t = f'translate({IX},{IY}) scale(1.05) translate(-110,-110)'
    open(os.path.join(OUT, k + '.svg'), 'w').write(base() + f'<g filter="url(#s)" transform="{t}">{g}</g></svg>\n')
    print('wrote', k)
