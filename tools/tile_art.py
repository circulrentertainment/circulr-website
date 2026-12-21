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
L = 'fill="none" stroke="#fff" stroke-width="13" stroke-linecap="round" stroke-linejoin="round"'
def spark(x, y, r, c='#fff'):
    k = r * .28
    return f'<path d="M{x} {y-r}Q{x+k} {y-k} {x+r} {y}Q{x+k} {y+k} {x} {y+r}Q{x-k} {y+k} {x-r} {y}Q{x-k} {y-k} {x} {y-r}z" fill="{c}"/>'
# every icon: drawn around (110,110) inside a black badge, white line style
ICONS = {
 'comedians': f'''<rect x="84" y="40" width="52" height="84" rx="26" fill="#fff"/>
<path d="M96 68h28M96 88h28" stroke="#000" stroke-width="6" stroke-linecap="round"/>
<path d="M62 106c0 27 21 46 48 46s48-19 48-46" {L}/><path d="M110 152v26M84 180h52" {L}/>''',
 'musicians': f'''<path d="M86 152V62l70-16v90" {L}/><path d="M86 66l70-16" stroke="#fff" stroke-width="20" stroke-linecap="round"/>
<ellipse cx="70" cy="154" rx="22" ry="17" transform="rotate(-18 70 154)" fill="#fff"/>
<ellipse cx="140" cy="138" rx="22" ry="17" transform="rotate(-18 140 138)" fill="#fff"/>''',
 'creators': f'''<rect x="68" y="36" width="84" height="148" rx="18" {L}/>
<path d="M100 86v48l40-24z" fill="#fff" stroke="#fff" stroke-width="6" stroke-linejoin="round"/>
<path d="M98 56h24" stroke="#fff" stroke-width="8" stroke-linecap="round"/>''',
 'others': spark(104, 116, 62) + spark(160, 62, 20) + spark(58, 170, 14),
}
for k, g in ICONS.items():
    t = f'translate({IX},{IY}) scale(1.15) translate(-110,-110)'
    badge = '<circle cx="110" cy="110" r="104" fill="#000"/><circle cx="110" cy="110" r="104" fill="none" stroke="#fff" stroke-opacity=".12" stroke-width="2"/>'
    open(os.path.join(OUT, k + '.svg'), 'w').write(base() + f'<g filter="url(#s)" transform="{t}">{badge}{g}</g></svg>\n')
    print('wrote', k)
