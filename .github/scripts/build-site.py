#!/usr/bin/env python3
"""Builds the generated parts of noxpress.tech (Bible §13, «Site: παραγόμενα μέρη»).

index.html stays the one source the threads edit: cards, EN/EL dictionaries
(`var EN = {...}`, `var EL = {...}` in the first inline script) and markup.
This script writes what is derived from it and from the repo:

  1. In every plugin card of index.html
       - the screenshot media/shots/<slug>.webp (when there is one) at the top
         of «All features», where it loads only when the card is opened;
       - the requirements line `<div class="reqs" data-cat="<cat>">` right under
         `.meta`, from the plugin header (Requires at least, Requires PHP,
         WC requires at least) and the Hub category of updates.json;
       - the «What's new» button, linking the release of the version the card
         downloads (`releases/tag/nox-<code>-<version>`).
  2. The JSON-LD block (`<script type="application/ld+json" id="nx-jsonld">`),
     one SoftwareApplication per plugin from updates.json.
  3. The plugin list of README.md (between the plugins:start / plugins:end
     markers), grouped by Hub category, from updates.json.
  4. el/index.html: the same page pre-rendered in Greek (every [data-i18n] gets
     its EL string, [data-i18n-attr] its attributes), with lang, title,
     description, canonical, og:* and JSON-LD in Greek, so search engines see
     the Greek text without JavaScript.
  5. The plugin count at the start of the tagline (`tagline`, EN and EL, and
     the page's default text), from the number of plugin cards.
  6. llms.txt (llmstxt.org): what Noxpress is, how to install it and every
     plugin with its description and version, for AI assistants.

Usage:
  build-site.py            write index.html, el/index.html, README.md and llms.txt
  build-site.py --check    write nothing; report what is stale. Exit 1 only on
                           errors that need a person (a card without category,
                           an EN key missing from EL...). Stale generated parts
                           are warnings: the «Site build» workflow rewrites them
                           on main after every merge and release.

Standard library and node (to read the dictionaries, as check-site-js.py does).
"""

import argparse
import html as htmlmod
import json
import os
import re
import struct
import subprocess
import sys
from html.parser import HTMLParser

ROOT = os.path.dirname(os.path.dirname(os.path.dirname(os.path.abspath(__file__))))
SITE = 'https://noxpress.tech'
REPO = 'https://github.com/koulaxizis/noxpress'

CATS = {
    # Hub categories (Noxpress Core, class-noxpress-core.php), same order as the Hub.
    'shop': ('Shop & products', 'Κατάστημα & προϊόντα'),
    'orders': ('Orders & customers', 'Παραγγελίες & πελάτες'),
    'money': ('Money & reports', 'Χρήματα & αναφορές'),
    'publishing': ('Publishing & creators', 'Εκδόσεις & δημιουργοί'),
    'speed': ('Speed & SEO', 'Ταχύτητα & SEO'),
    'comms': ('Communication', 'Επικοινωνία'),
    'system': ('Security & system', 'Ασφάλεια & σύστημα'),
}


def read(path):
    with open(os.path.join(ROOT, path), encoding='utf-8') as f:
        return f.read()


def write(path, text):
    full = os.path.join(ROOT, path)
    os.makedirs(os.path.dirname(full), exist_ok=True)
    with open(full, 'w', encoding='utf-8', newline='\n') as f:
        f.write(text)


def header(slug):
    src = read(os.path.join('plugins', slug, slug + '.php'))[:6000]

    def field(name):
        m = re.search(r'^\s*\*\s*' + re.escape(name) + r':\s*(.+?)\s*$', src, re.M)
        return m.group(1) if m else ''
    return {
        'wp': field('Requires at least'),
        'php': field('Requires PHP'),
        'wc': field('WC requires at least'),
        'plugins': field('Requires Plugins'),
    }


def reqs_text(h):
    parts = []
    if h['wp']:
        parts.append('WordPress %s+' % h['wp'])
    if h['php']:
        parts.append('PHP %s+' % h['php'])
    if h['wc'] or 'woocommerce' in h['plugins'].lower():
        parts.append('WooCommerce %s+' % h['wc'] if h['wc'] else 'WooCommerce')
    return ' · '.join(parts)


def webp_size(path):
    """(width, height) of a WebP file, from its header (VP8, VP8L or VP8X)."""
    with open(path, 'rb') as f:
        head = f.read(30)
    if head[:4] != b'RIFF' or head[8:12] != b'WEBP':
        return None
    kind = head[12:16]
    if kind == b'VP8X':
        w = 1 + int.from_bytes(head[24:27], 'little')
        h = 1 + int.from_bytes(head[27:30], 'little')
        return w, h
    if kind == b'VP8 ':
        w, h = struct.unpack('<HH', head[26:30])
        return w & 0x3fff, h & 0x3fff
    if kind == b'VP8L':
        b = int.from_bytes(head[21:25], 'little')
        return (b & 0x3fff) + 1, ((b >> 14) & 0x3fff) + 1
    return None


SHOT_RE = re.compile(r'\n[ \t]*<figure class="card-shot">.*?</figure>', re.S)


def shot_markup(slug, name, indent):
    """Screenshot inside «All features» (media/shots/<slug>.webp), or '' without one."""
    rel = 'media/shots/%s.webp' % slug
    full = os.path.join(ROOT, rel)
    if not os.path.isfile(full):
        return ''
    size = webp_size(full) or (1120, 700)
    return ('\n%s<figure class="card-shot"><a href="%s"><img src="%s" width="%d" height="%d" loading="lazy" decoding="async" alt="%s"></a>'
            '<figcaption data-i18n="shot_cap">Its screen in WP admin, on a demo shop.</figcaption></figure>') % (
        indent, rel, rel, size[0], size[1], htmlmod.escape(name, quote=True))


def card_bounds(page, slug):
    start = page.find('<article class="card" id="%s">' % slug)
    if start < 0:
        return None
    return start, page.index('</article>', start)


def update_cards(page, manifest, errors):
    for slug in sorted(manifest):
        b = card_bounds(page, slug)
        if not b:
            errors.append('%s: in updates.json but has no card' % slug)
            continue
        start, end = b
        card = page[start:end]
        cat = manifest[slug].get('cat', '')
        if cat not in CATS:
            errors.append('%s: category «%s» is not one of the Hub categories %s' % (slug, cat, ', '.join(CATS)))
        line = '<div class="reqs" data-cat="%s">%s</div>' % (cat, htmlmod.escape(reqs_text(header(slug)), quote=False))
        if re.search(r'<div class="reqs"[^>]*>.*?</div>', card):
            card = re.sub(r'<div class="reqs"[^>]*>.*?</div>', lambda m: line, card, count=1)
        else:
            m = re.search(r'(\n([ \t]*)<div class="meta">.*?</div>)', card)
            if not m:
                errors.append('%s: card has no <div class="meta">' % slug)
                continue
            card = card[:m.end()] + '\n' + m.group(2) + line + card[m.end():]
        card = SHOT_RE.sub('', card)
        m = re.search(r'\n([ \t]*)<summary>.*?</summary>', card)
        if m:
            card = card[:m.end()] + shot_markup(slug, manifest[slug].get('name', slug), m.group(1)) + card[m.end():]
        elif os.path.isfile(os.path.join(ROOT, 'media', 'shots', slug + '.webp')):
            errors.append('%s: has a screenshot but no <details class="more"> to put it in' % slug)
        tag = re.search(r'/releases/download/(nox-[a-z]{2}-[0-9.]+)/', card)
        if not tag:
            errors.append('%s: card has no download link' % slug)
            continue
        new = '<a class="btn" href="%s/releases/tag/%s" rel="noopener" data-i18n="whats_new">What’s new</a>' % (REPO, tag.group(1))
        card, n = re.subn(r'<a class="btn" href="%s/releases(?:/tag/[^"]*)?" rel="noopener" data-i18n="(?:rs_releases|whats_new)">[^<]*</a>' % re.escape(REPO), lambda m: new, card, count=1)
        if not n:
            errors.append('%s: card has no Releases / What’s new button' % slug)
        page = page[:start] + card + page[end:]
    return page


def latest(entry):
    for ch in ('beta', 'stable'):
        if isinstance(entry.get(ch), dict) and entry[ch].get('version'):
            return entry[ch]
    return {}


def jsonld(manifest, lang):
    base = SITE + ('/el/' if lang == 'el' else '/')
    apps = []
    for slug in sorted(manifest, key=lambda s: manifest[s].get('name', s).lower()):
        e = manifest[slug]
        rel = latest(e)
        h = header(slug)
        cat = CATS.get(e.get('cat', ''), ('', ''))
        app = {
            '@type': 'SoftwareApplication',
            '@id': base + '#' + slug,
            'name': e.get('name', slug),
            'description': e.get('desc_el' if lang == 'el' else 'desc_en', ''),
            'url': base + '#' + slug,
            'applicationCategory': 'BusinessApplication',
            'applicationSubCategory': cat[1] if lang == 'el' else cat[0],
            'operatingSystem': 'WordPress %s+' % h['wp'] if h['wp'] else 'WordPress',
            'softwareRequirements': reqs_text(h),
            'softwareVersion': rel.get('version', ''),
            'downloadUrl': rel.get('zip', ''),
            'license': 'https://opensource.org/licenses/MIT',
            'isAccessibleForFree': True,
            'inLanguage': ['en', 'el'],
            'offers': {'@type': 'Offer', 'price': '0', 'priceCurrency': 'EUR'},
            'author': {'@id': SITE + '/#author'},
        }
        if rel.get('published'):
            app['datePublished'] = rel['published']
        apps.append({k: v for k, v in app.items() if v != ''})
    graph = [
        {
            '@type': 'Person',
            '@id': SITE + '/#author',
            'name': 'Christos Koulaxizis',
            'url': 'https://koulaxizis.gr',
        },
        {
            '@type': 'WebSite',
            '@id': SITE + '/#website',
            'url': base,
            'name': 'Noxpress',
            'inLanguage': lang,
            'publisher': {'@id': SITE + '/#author'},
        },
    ] + apps
    # One line per node: small, and a release changes one line of the diff.
    body = '{"@context": "https://schema.org", "@graph": [\n' + ',\n'.join(
        json.dumps(n, ensure_ascii=False) for n in graph) + '\n]}'
    # Never let a description close the script element.
    body = body.replace('</', '<\\/')
    return '<script type="application/ld+json" id="nx-jsonld">\n' + body + '\n</script>'


JSONLD_RE = re.compile(r'<script type="application/ld\+json" id="nx-jsonld">.*?</script>', re.S)


def put_jsonld(page, block, errors):
    if JSONLD_RE.search(page):
        return JSONLD_RE.sub(lambda m: block, page, count=1)
    if '</head>' not in page:
        errors.append('index.html: no </head>')
        return page
    return page.replace('</head>', block + '\n</head>', 1)


README_RE = re.compile(r'(<!-- plugins:start[^>]*-->\n).*?(<!-- plugins:end -->)', re.S)


def readme_list(manifest):
    """The plugin list of README.md, grouped by Hub category, one line each."""
    out = []
    for key, (label, _) in CATS.items():
        rows = sorted((s for s in manifest if manifest[s].get('cat') == key), key=lambda s: manifest[s].get('name', s).lower())
        if not rows:
            continue
        out.append('### %s\n' % label)
        for slug in rows:
            desc = re.sub(r'\s+', ' ', manifest[slug].get('desc_en', '')).strip()
            out.append('- [%s](%s/#%s): %s' % (manifest[slug].get('name', slug), SITE, slug, desc))
        out.append('')
    return '\n'.join(out)


def llms_txt(manifest, page):
    """llms.txt (llmstxt.org): what the site is, for AI assistants, from the same sources as the cards."""
    m = re.search(r'<p class="tagline" data-i18n="tagline">(.*?)</p>', page, re.S)
    tagline = re.sub(r'<[^>]+>', '', m.group(1)).strip() if m else 'Free WordPress and WooCommerce plugins.'
    out = ['# Noxpress', '', '> %s' % htmlmod.unescape(tagline), '',
           'Free and open source (MIT), made by Christos Koulaxizis. No licence keys, ads or tracking. '
           'Every plugin works on its own on any WordPress theme; together they share one "Noxpress" menu in WP admin, '
           'with a hub that installs, updates and removes them from signed releases (Stable or Beta channel). '
           'Every plugin speaks English and Greek. New releases ship as beta until they are tested on a live shop.', '',
           '## Install', '',
           '- [Install in three steps](%s/#install): download any plugin .zip (each one carries the hub), upload it under Plugins > Add New Plugin > Upload Plugin, then open the Noxpress menu.' % SITE,
           '- [All releases with notes](%s/releases)' % REPO,
           '- [Source code](%s)' % REPO, '']
    for key, (label, _) in CATS.items():
        rows = sorted((s for s in manifest if manifest[s].get('cat') == key), key=lambda s: manifest[s].get('name', s).lower())
        if not rows:
            continue
        out += ['## %s' % label, '']
        for slug in rows:
            e = manifest[slug]
            desc = re.sub(r'\s+', ' ', e.get('desc_en', '')).strip()
            st = e.get('stable') if isinstance(e.get('stable'), dict) else {}
            be = e.get('beta') if isinstance(e.get('beta'), dict) else {}
            vers = []
            if st.get('version'):
                vers.append('stable %s' % st['version'])
            if be.get('version') and be.get('version') != st.get('version'):
                vers.append('beta %s' % be['version'])
            ver = ', '.join(vers)
            out.append('- [%s](%s/#%s): %s%s' % (e.get('name', slug), SITE, slug, desc, (' (%s)' % ver) if ver else ''))
        out.append('')
    out += ['## Optional', '',
            '- [Greek version of the site](%s/el/)' % SITE,
            '- [Support the work](%s/support/): merch, a one-time donation or paid services; nothing is unlocked.' % SITE,
            '- [Privacy](%s/privacy/)' % SITE, '']
    return '\n'.join(out)


# --- Greek page --------------------------------------------------------------

def dictionaries(page):
    start = page.find('var EN = {')
    end = page.find('var TITLE_EN')
    end = page.find('\n', page.find('var DESC_EL', end))
    if start < 0 or end < 0:
        raise SystemExit('index.html: cannot find the EN/EL dictionaries (var EN … var DESC_EL)')
    js = page[start:end] + '\nprocess.stdout.write(JSON.stringify({EN: EN, EL: EL, TITLE_EL: TITLE_EL, DESC_EL: DESC_EL}));\n'
    res = subprocess.run(['node', '-'], input=js, capture_output=True, text=True, encoding='utf-8')
    if res.returncode:
        raise SystemExit('index.html: the EN/EL dictionaries do not run in node:\n' + res.stderr[:2000])
    return json.loads(res.stdout)


VOID = {'area', 'base', 'br', 'col', 'embed', 'hr', 'img', 'input', 'link', 'meta', 'source', 'track', 'wbr'}


class I18nScan(HTMLParser):
    """Finds the [data-i18n] / [data-i18n-attr] elements with their offsets."""

    def __init__(self, text):
        super().__init__(convert_charrefs=False)
        self.text = text
        self.lines = [0]
        for i, ch in enumerate(text):
            if ch == '\n':
                self.lines.append(i + 1)
        self.stack = []
        self.found = []  # (key, start_of_inner, end_of_inner)
        self.attrs_found = []  # (tag_start, tag_end, spec)

    def pos(self):
        line, col = self.getpos()
        return self.lines[line - 1] + col

    def handle_starttag(self, tag, attrs):
        start = self.pos()
        raw = self.get_starttag_text()
        end = start + len(raw)
        a = dict(attrs)
        if 'data-i18n-attr' in a:
            self.attrs_found.append((start, end, a['data-i18n-attr']))
        if tag in VOID:
            return
        self.stack.append((tag, end, a.get('data-i18n')))

    def handle_startendtag(self, tag, attrs):
        start = self.pos()
        raw = self.get_starttag_text()
        a = dict(attrs)
        if 'data-i18n-attr' in a:
            self.attrs_found.append((start, start + len(raw), a['data-i18n-attr']))

    def handle_endtag(self, tag):
        at = self.pos()
        for i in range(len(self.stack) - 1, -1, -1):
            if self.stack[i][0] == tag:
                _, inner, key = self.stack[i]
                if key:
                    self.found.append((key, inner, at))
                del self.stack[i:]
                return


def absolute_urls(page):
    """Relative src/href/poster → root-absolute, so /el/ loads the same files."""
    def fix(m):
        attr, url = m.group(1), m.group(2)
        if re.match(r'^(?:[a-z][a-z0-9+.-]*:|/|#|\?)', url, re.I) or not url:
            return m.group(0)
        return '%s="/%s"' % (attr, url)
    return re.sub(r'\b(href|src|poster)="([^"]*)"', fix, page)


def build_el(page, manifest, errors, warnings):
    d = dictionaries(page)
    en, el = d['EN'], d['EL']
    for key in sorted(set(en) - set(el)):
        errors.append('EL dictionary: key «%s» is missing (the Greek page would show English)' % key)

    scan = I18nScan(page)
    scan.feed(page)
    scan.close()
    edits = []
    for key, a, b in scan.found:
        if key in el:
            edits.append((a, b, el[key]))
        elif key not in en:
            warnings.append('data-i18n="%s" has no EN/EL string' % key)
    for a, b, spec in scan.attrs_found:
        tag = page[a:b]
        for pair in spec.split(';'):
            if ':' not in pair:
                continue
            attr, key = [x.strip() for x in pair.split(':', 1)]
            if key not in el:
                errors.append('data-i18n-attr: EL key «%s» is missing' % key)
                continue
            val = htmlmod.escape(htmlmod.unescape(re.sub(r'<[^>]+>', '', el[key])), quote=True)
            tag, n = re.subn(r'(\s%s=")[^"]*(")' % re.escape(attr), lambda m: m.group(1) + val + m.group(2), tag, count=1)
            if not n:
                tag = tag[:-1].rstrip('/').rstrip() + ' %s="%s">' % (attr, val)
        edits.append((a, b, tag, 'tag'))
    # The outermost element wins, as in the browser: drop edits inside another.
    edits.sort(key=lambda e: (e[0], -e[1]))
    kept = []
    covered = -1  # end of the last replaced inner HTML
    for e in edits:
        if e[0] < covered:
            continue
        kept.append(e)
        if len(e) == 3:
            covered = e[1]
    out = page
    for e in sorted(kept, key=lambda e: e[0], reverse=True):
        out = out[:e[0]] + e[2] + out[e[1]:]

    title = htmlmod.escape(d['TITLE_EL'], quote=False)
    desc = htmlmod.escape(d['DESC_EL'], quote=True)
    out = out.replace('<html lang="en">', '<html lang="el">', 1)
    pre = '<link rel="preload" href="/fonts/inter-latin.woff2" as="font" type="font/woff2" crossorigin>'
    out = out.replace(pre, pre + '\n' + pre.replace('inter-latin', 'inter-greek'), 1)
    out = re.sub(r'<title>.*?</title>', lambda m: '<title>%s</title>' % title, out, count=1, flags=re.S)
    out = re.sub(r'<meta name="description" content="[^"]*"', lambda m: '<meta name="description" content="%s"' % desc, out, count=1)
    out = re.sub(r'<meta property="og:title" content="[^"]*"', lambda m: '<meta property="og:title" content="%s"' % title, out, count=1)
    out = re.sub(r'<meta property="og:description" content="[^"]*"', lambda m: '<meta property="og:description" content="%s"' % desc, out, count=1)
    out = out.replace('<link rel="canonical" href="%s/" />' % SITE, '<link rel="canonical" href="%s/el/" />' % SITE, 1)
    out = out.replace('<meta property="og:url" content="%s/" />' % SITE, '<meta property="og:url" content="%s/el/" />' % SITE, 1)
    out = out.replace('<meta property="og:locale" content="en_US" />', '<meta property="og:locale" content="el_GR" />', 1)
    out = out.replace('<meta property="og:locale:alternate" content="el_GR" />', '<meta property="og:locale:alternate" content="en_US" />', 1)
    out = re.sub(r'(<button type="button" class="dl-close" id="dlClose" aria-label=")[^"]*(")', lambda m: m.group(1) + htmlmod.escape(el.get('dl_close', 'Κλείσιμο'), quote=True) + m.group(2), out, count=1)
    out = put_jsonld(out, jsonld(manifest, 'el'), errors)
    out = absolute_urls(out)
    # The dictionaries are only the source of this page: the Greek is already
    # in the markup, so the copy here would be ~250 KB of dead weight.
    a, b = out.find('var EN = {'), out.find('var TITLE_EN')
    if 0 <= a < b:
        out = out[:a] + 'var EN = {}, EL = {}; // the EN/EL strings live in index.html (build-site.py)\n\n\t' + out[b:]
    stamp = '<!-- Generated by .github/scripts/build-site.py from index.html. Do not edit: edit index.html (EN/EL dictionaries) instead. -->\n'
    return out.replace('<!DOCTYPE html>\n', '<!DOCTYPE html>\n' + stamp, 1)


def tagline_count(page):
    """The tagline opens with the number of plugins (taste review 2026-12-22)."""
    start = page.find('<section class="plugins" id="plugins">')
    end = page.find('</section>', start)
    n = len(re.findall(r'<article class="card" id="[a-z0-9-]+">', page[start:end])) if start >= 0 else 0
    if not n:
        return page
    page = re.sub(r'(<p class="tagline" data-i18n="tagline">)\d+ ', lambda m: '%s%d ' % (m.group(1), n), page, count=1)
    return re.sub(r"(\ttagline: ')\d+ ", lambda m: '%s%d ' % (m.group(1), n), page)


def main():
    ap = argparse.ArgumentParser()
    ap.add_argument('--check', action='store_true', help='write nothing, report stale parts')
    args = ap.parse_args()

    manifest = json.loads(read('updates.json')).get('plugins', {})
    src = read('index.html')
    errors, warnings = [], []

    page = update_cards(src, manifest, errors)
    page = tagline_count(page)
    page = put_jsonld(page, jsonld(manifest, 'en'), errors)
    el = build_el(page, manifest, errors, warnings)
    old_readme = read('README.md') if os.path.exists(os.path.join(ROOT, 'README.md')) else ''
    readme = README_RE.sub(lambda m: m.group(1) + readme_list(manifest) + m.group(2), old_readme, count=1)
    old_el = read('el/index.html') if os.path.exists(os.path.join(ROOT, 'el', 'index.html')) else ''
    llms = llms_txt(manifest, page)
    old_llms = read('llms.txt') if os.path.exists(os.path.join(ROOT, 'llms.txt')) else ''

    if args.check:
        if page != src:
            warnings.append('index.html: requirements lines, «What’s new» links, the tagline count or JSON-LD are stale (run python3 .github/scripts/build-site.py, or let «Site build» fix it on main)')
        if readme != old_readme:
            warnings.append('README.md: the plugin list is stale (rebuilt on main by «Site build»)')
        if el != old_el:
            warnings.append('el/index.html is stale (rebuilt on main by «Site build»)')
        if llms != old_llms:
            warnings.append('llms.txt is stale (rebuilt on main by «Site build»)')
    else:
        if page != src:
            write('index.html', page)
            print('index.html: updated')
        if readme != old_readme:
            write('README.md', readme)
            print('README.md: updated')
        if el != old_el:
            write('el/index.html', el)
            print('el/index.html: updated')
        if llms != old_llms:
            write('llms.txt', llms)
            print('llms.txt: updated')

    for w in warnings:
        print('::warning::' + w if os.environ.get('GITHUB_ACTIONS') else 'warning: ' + w)
    for e in errors:
        print('::error::' + e if os.environ.get('GITHUB_ACTIONS') else 'error: ' + e)
    if errors:
        sys.exit(1)
    print('ok')


if __name__ == '__main__':
    main()
