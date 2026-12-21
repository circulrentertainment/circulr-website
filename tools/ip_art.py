#!/usr/bin/env python3
"""Title-card graphics for IPs Circulr has worked with (img/ips/*.svg).
Swap in real key art by replacing the files or the image paths in build.py."""
import os
OUT = os.path.join(os.path.dirname(os.path.dirname(os.path.abspath(__file__))), 'img', 'ips')
F = "font-family=\"Archivo Black, Archivo, Arial Black, sans-serif\" font-weight=\"900\""
def card(name, bg, fg, lines, glyph, tag):
    t = ''.join(f'<text x="60" y="{150 + i * 118}" {F} font-size="112" letter-spacing="-4" fill="{c}">{w}</text>' for i, (w, c) in enumerate(lines))
    rings = ''.join(f'<circle cx="640" cy="640" r="{r}" fill="none" stroke="{fg}" stroke-opacity="{.10 + (i % 3) * .05:.2f}" stroke-width="2"/>' for i, r in enumerate(range(60, 760, 48)))
    svg = f'''<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 800 800">
<rect width="800" height="800" fill="{bg}"/>{rings}
<g transform="translate(560 560)">{glyph}</g>
{t}
</svg>
'''
    open(os.path.join(OUT, name + '.svg'), 'w').write(svg)
    print('wrote', name)
# Relationshit Advice: orange card, broken heart
heart = '<path d="M0 60 C-90 0 -150 -60 -110 -120 C-80 -165 -25 -150 0 -110 C25 -150 80 -165 110 -120 C150 -60 90 0 0 60 Z" fill="#000"/><path d="M0 -110 L-18 -70 L14 -40 L-12 -5 L6 30" fill="none" stroke="#ec5100" stroke-width="12" stroke-linejoin="round"/>'
card('relationshit-advice', '#ec5100', '#000', [('RELATION', '#000'), ('SHIT', '#fff'), ('ADVICE', '#000')], heart, 'A CIRCULR IP')
# Nation Wants To Guess: black card, giant question mark
q = '<circle cx="0" cy="0" r="150" fill="#ec5100"/><text x="0" y="78" text-anchor="middle" ' + F + ' font-size="230" fill="#000">?</text>'
card('nation-wants-to-guess', '#0b0b0b', '#ec5100', [('NATION', '#fff'), ('WANTS TO', '#ec5100'), ('GUESS', '#fff')], q, 'A CIRCULR IP')
