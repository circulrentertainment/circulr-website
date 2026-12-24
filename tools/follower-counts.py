#!/usr/bin/env python3
"""Reads public follower counts for the monthly check. Python 3 standard library and curl only.

  python3 follower-counts.py links.txt out.json [seconds]

links.txt: one Instagram or YouTube channel link on each line.
out.json: {link: {"n": 1234, "name": "Name on the profile"} or {"why": "..."}}. Running it again carries on where it
stopped, and tries the ones that failed once more. It stops by itself after [seconds] (default 500) and says what is left.
Exit code 0: everything was tried. 3: run it again to go on.
"""
import json, os, re, subprocess, sys, time

UA = 'Mozilla/5.0 Chrome/130'  # a longer name gets a page without the numbers


def get(url):
    r = subprocess.run(['curl', '-sL', '-m', '25', '-A', UA, '-H', 'Accept-Language: en-US', '-w', '\n%{http_code} %{url_effective}', url], capture_output=True)
    body, _, tail = r.stdout.decode('utf-8', 'replace').rpartition('\n')
    code, _, final = tail.partition(' ')
    return body, code, final


def number(s):
    m = re.fullmatch(r'([\d.,]+)\s*([KMB]?)[a-z]*', s.strip().replace('thousand', 'K'), re.I)
    return round(float(m[1].replace(',', '')) * {'': 1, 'K': 1e3, 'M': 1e6, 'B': 1e9}[m[2].upper()]) if m else None


def instagram(link):
    m = re.search(r'instagram\.com/([A-Za-z0-9._]+)', link)
    if not m:
        return {'why': 'not a profile link'}
    body, code, _ = get('https://www.instagram.com/%s/embed/' % m[1])
    c = re.search(r'"contextJSON":("(?:[^"\\]|\\.)*")', body)
    if not c:
        return {'why': 'Instagram did not show this profile (%s)' % code}
    d = (json.loads(json.loads(c[1])) or {}).get('context') or {}
    n = d.get('followers_count')
    if str(d.get('username', '')).lower() != m[1].lower() or not isinstance(n, int) or n < 1:
        return {'why': 'no follower count on the profile'}
    return {'n': n, 'name': d.get('full_name') or ''}


def youtube(link):
    m = re.search(r'youtube\.com/(@[^/?#\s]+|(?:channel|c|user)/[^/?#\s]+)', link)
    if not m:
        return {'why': 'not a channel link'}
    body, code, final = get('https://www.youtube.com/%s?hl=en' % m[1])
    if 'youtube.com' not in final or 'ytInitialData' not in body:
        return {'why': 'YouTube did not show this channel (%s)' % code, 'busy': 'google.com' in final or code == '429'}
    # The channel's own header, not the other channels it shows
    head = body[body.rfind('"pageHeaderViewModel":{'):][:60000] if '"pageHeaderViewModel":{' in body else ''
    c = re.search(r'"(?:accessibilityLabel|content)":"([\d.,]+(?: ?(?:thousand|million|billion|[KMB]))?) subscribers?\b', head)
    n = number(c[1]) if c else None
    if not n:
        return {'why': 'the channel hides its count or shows none'}
    t = re.search(r'<meta property="og:title" content="([^"]*)"', body)
    return {'n': n, 'name': t[1] if t else ''}


def main():
    links = list(dict.fromkeys(l.strip() for l in open(sys.argv[1], encoding='utf-8') if l.strip()))
    out = sys.argv[2]
    stop = time.time() + (int(sys.argv[3]) if len(sys.argv) > 3 else 500)
    done = json.load(open(out)) if os.path.exists(out) else {}
    left = [l for l in links if 'n' not in done.get(l, {}) and done.get(l, {}).get('tries', 0) < 3]
    while left and time.time() < stop:
        l = left.pop(0)
        r = instagram(l) if 'instagram.com' in l else youtube(l) if 'youtube.com' in l else {'why': 'not Instagram or YouTube'}
        if r.pop('busy', False):
            time.sleep(20)
        r['tries'] = done.get(l, {}).get('tries', 0) + 1
        done[l] = r
        if 'why' in r and r['tries'] < 3:
            left.append(l)
        json.dump(done, open(out, 'w'), ensure_ascii=False, indent=0)
        time.sleep(1.2)
    ok = sum('n' in done.get(l, {}) for l in links)
    print('%d of %d read, %d still to try' % (ok, len(links), len(left)))
    for l in links:
        if 'why' in done.get(l, {}) and l not in left:
            print('  not read:', l, '-', done[l]['why'])
    sys.exit(3 if left else 0)


if __name__ == '__main__':
    main()
