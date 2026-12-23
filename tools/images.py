"""Lighter copies of the photos, made while the pages are built.
The originals in img/ are never changed. Copies go to img/opt/ as WebP, named after the original, its width and a
short fingerprint of its contents, so replacing a photo gives a new name and browsers never show the old one."""
import os, re, hashlib
from PIL import Image, ImageOps

ROOT = os.path.dirname(os.path.dirname(os.path.abspath(__file__)))
OUT = os.path.join(ROOT, 'img', 'opt')
SKIP = re.compile(r'^(avatars/|opt/|favicon|apple-touch|circulr-wordmark|circulr-logo)|\.svg$')  # already small, or needed as they are
_seen = {}

def _info(rel):
    if rel not in _seen:
        fp = os.path.join(ROOT, 'img', rel)
        raw = open(fp, 'rb').read()
        with Image.open(fp) as im: size = ImageOps.exif_transpose(im).size
        _seen[rel] = (fp, hashlib.sha1(raw).hexdigest()[:8], size[0], len(raw))
    return _seen[rel]

def copy(rel, width):
    """Path of a WebP copy at most `width` wide; the original when a copy would not be smaller."""
    fp, tag, w0, bytes0 = _info(rel)
    w = min(width, w0)
    name = re.sub(r'[^a-z0-9]+', '-', os.path.splitext(rel)[0].lower()).strip('-') + f'-{w}.{tag}.webp'
    dst = os.path.join(OUT, name)
    if not os.path.exists(dst):
        os.makedirs(OUT, exist_ok=True)
        im = ImageOps.exif_transpose(Image.open(fp))
        logo = rel.endswith('.png')
        im = im.convert('RGBA' if logo else 'RGB')
        if w < w0: im = im.resize((w, round(im.height * w / im.width)), Image.LANCZOS)
        im.save(dst, 'WEBP', quality=90 if logo else 78, method=6)
    if os.path.getsize(dst) >= bytes0: return '/img/' + rel
    return '/img/opt/' + name

def _sizes(tag, before):
    if 'founder-group' in tag: return '94vw'
    if re.search(r'class="thc-ph has"[^<]*$', before): return '(max-width:820px) 48vw, 26vw'
    return '(max-width:820px) 92vw, 46vw'

def _img(html, m):
    tag, attr, rel = m.group(0), m.group(1), m.group(2)
    if SKIP.search(rel): return tag
    before = html[max(0, m.start() - 260):m.start()]
    old = f'{attr}="/img/{m.group(2)}{m.group(3) or ""}"'
    if rel.startswith('wheel/') or 'class="wa lg"' in before[-20:]: return tag.replace(old, f'{attr}="{copy(rel, 600)}"')
    w0 = _info(rel)[2]
    widths = [w for w in (480, 960, 1600) if w < w0] + ([min(w0, 2400)] if w0 <= 1600 or 'founder-group' in rel else [])
    if len(widths) < 2: return tag.replace(old, f'{attr}="{copy(rel, 1600)}"')
    done = [(copy(rel, w), min(w, w0)) for w in widths]
    lazy = 'auto, ' if 'loading="lazy"' in tag else ''
    return tag.replace(old, f'{attr}="{done[1][0]}" srcset="{", ".join(f"{p} {w}w" for p, w in done)}" sizes="{lazy}{_sizes(tag, before)}"')

def lighten(html):
    """Points every photo on a built page at its lighter copy."""
    html = re.sub(r'<img\b[^>]*?\b((?:data-)?src)="/img/([^"?]+)(\?[^"]*)?"[^>]*>', lambda m: _img(html, m), html)
    return re.sub(r'url\(/img/([^)?]+\.(?:jpe?g|png))\)', lambda m: m.group(0) if SKIP.search(m.group(1)) else f'url({copy(m.group(1), 640)})', html)
