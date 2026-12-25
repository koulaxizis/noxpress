#!/usr/bin/env python3
"""Builds the "What's new" RSS feeds of noxpress.tech (Bible §25).

    whatsnew/en.xml   English
    whatsnew/el.xml   Greek (read by the koulaxizis.gr Updates, FEEDS-1)

One item per day (Athens time) that had news a visitor notices:
  * published GitHub releases nox-* (plugins and Android apps, beta or
    stable); the first release of a code is a new plugin or app;
  * a plugin that became stable (its stable version in updates.json changed);
  * a new presentation video (media/videos/<slug>.mp4 added to main).

An item is written only once its day is over, and is then frozen in
.github/whatsnew/state.json: its guid, text and date never change, so a
reader never gets the same item twice. Drafts and releases that still wait
for the Approve on GitHub are not public, so they never appear.

Data only from public sources: the GitHub releases API, updates.json and the
git history of media/videos. No AI model, no third party.

    python3 .github/whatsnew/build-whatsnew.py            # build, write if changed
    python3 .github/whatsnew/build-whatsnew.py --check    # write nothing, exit 1 if stale
    --releases FILE   read the releases from a JSON file instead of the API
    --today YYYY-MM-DD   pretend today is this day (Athens), for tests

Prints "changed" or "unchanged".
"""

import argparse
import datetime as dt
import html
import json
import os
import re
import subprocess
import sys
import urllib.request
from email.utils import format_datetime

try:
    from zoneinfo import ZoneInfo
    ATHENS = ZoneInfo('Europe/Athens')
except Exception:  # pragma: no cover, Python < 3.9
    ATHENS = dt.timezone(dt.timedelta(hours=2))

ROOT = os.path.abspath(os.path.join(os.path.dirname(__file__), '..', '..'))
STATE = os.path.join(ROOT, '.github', 'whatsnew', 'state.json')
OUT = {'en': os.path.join(ROOT, 'whatsnew', 'en.xml'), 'el': os.path.join(ROOT, 'whatsnew', 'el.xml')}
REPO = 'koulaxizis/noxpress'
SITE = 'https://noxpress.tech'
RELEASES = 'https://github.com/%s/releases' % REPO
SUPPORT = SITE + '/support/'
KX = 'https://koulaxizis.gr/ns/updates'
MAX_ITEMS = 20
TAG = re.compile(r'^nox-([a-z]+)-(\d+\.\d+\.\d+)$')

CHANNEL = {
    'en': {
        'title': "Noxpress: What's new",
        'link': SITE + '/',
        'desc': 'New versions of Noxpress, the free WordPress and WooCommerce plugin suite: new plugins, '
                'updates, stable versions and presentation videos, one item per day.',
    },
    'el': {
        'title': 'Noxpress: Τι νέο υπάρχει',
        'link': SITE + '/el/',
        'desc': 'Νέες εκδόσεις του Noxpress, της δωρεάν σουίτας plugins για WordPress και WooCommerce: '
                'νέα plugins, ενημερώσεις, σταθερές εκδόσεις και βίντεο παρουσίασης, ένα θέμα τη μέρα.',
    },
}


# ---------------------------------------------------------------- sources

def fetch_releases():
    token = os.environ.get('GH_TOKEN') or os.environ.get('GITHUB_TOKEN') or ''
    out, page = [], 1
    while True:
        req = urllib.request.Request('https://api.github.com/repos/%s/releases?per_page=100&page=%d' % (REPO, page))
        req.add_header('Accept', 'application/vnd.github+json')
        req.add_header('User-Agent', 'noxpress-whatsnew')
        if token:
            req.add_header('Authorization', 'Bearer ' + token)
        with urllib.request.urlopen(req, timeout=60) as r:
            batch = json.load(r)
        if not batch:
            return out
        out.extend(batch)
        if len(batch) < 100:
            return out
        page += 1
        if page > 50:
            raise SystemExit('releases: more than 5000, stopping')


def parse_time(s):
    return dt.datetime.strptime(s, '%Y-%m-%dT%H:%M:%SZ').replace(tzinfo=dt.timezone.utc)


def athens_day(t):
    return t.astimezone(ATHENS).date().isoformat()


def clean_change(text):
    """A change line for visitors: no markdown links/bold, no Bible references."""
    text = re.sub(r'\[([^\]]+)\]\([^)]+\)', r'\1', text)
    text = text.replace('**', '')
    text = re.sub(r'\s*\((?:see )?Bible §[^)]*\)', '', text)
    text = re.sub(r'\s+', ' ', text).strip()
    if len(text) > 500:
        cut = text[:500].rsplit(' ', 1)[0]
        text = cut.rstrip(',;:') + '…'
    return text


def changes(body):
    m = re.search(r'^###\s*Changes\s*$(.*?)(?=^###\s|\Z)', body or '', re.M | re.S)
    if not m:
        return []
    lines, cur = [], None
    for raw in m.group(1).splitlines():
        s = raw.strip()
        if re.match(r'^[*-]\s+', s):
            if cur:
                lines.append(cur)
            cur = re.sub(r'^[*-]\s+', '', s)
        elif s and cur is not None:
            cur += ' ' + s
        elif not s and cur:
            lines.append(cur)
            cur = None
    if cur:
        lines.append(cur)
    return [clean_change(x) for x in lines if clean_change(x)]


def releases_events(raw, manifest):
    """Published nox-* releases, oldest first, with the facts an item needs."""
    rels = []
    for r in raw:
        if r.get('draft') or not r.get('published_at'):
            continue
        m = TAG.match(r.get('tag_name', ''))
        if not m:
            continue
        code, version = m.group(1), m.group(2)
        name = (r.get('name') or '').replace('(beta)', '').strip()
        name = re.sub(r'\s+v?%s$' % re.escape(version), '', name).strip() or code
        slug = ''
        for a in r.get('assets') or []:
            if a.get('name', '').endswith('.zip'):
                slug = a['name'][:-4]
                break
        rels.append({
            'tag': r['tag_name'], 'code': code, 'version': version, 'name': name,
            'slug': slug if slug in manifest else '',
            'app': code in ('sba', 'loa'), 'time': parse_time(r['published_at']),
            'changes': changes(r.get('body')),
        })
    rels.sort(key=lambda x: (x['time'], x['tag']))
    seen = set()
    for x in rels:
        x['new'] = x['code'] not in seen
        seen.add(x['code'])
    return rels


def video_events():
    """First time each media/videos/*.mp4 reached main (needs full history)."""
    res = subprocess.run(
        ['git', '-C', ROOT, 'log', '--no-renames', '--diff-filter=A', '--name-only', '--format=@%cI', 'HEAD', '--', 'media/videos/'],
        capture_output=True, text=True, check=True)
    first, when = {}, None
    for line in res.stdout.splitlines():
        if line.startswith('@'):
            when = dt.datetime.fromisoformat(line[1:]).astimezone(dt.timezone.utc)
        elif line.endswith('.mp4') and when is not None:
            first[os.path.basename(line)[:-4]] = when  # log is newest first: last wins = first add
    return first


# ---------------------------------------------------------------- texts

def join(items, lang):
    word = ' and ' if lang == 'en' else ' και '
    if len(items) <= 1:
        return ''.join(items)
    return ', '.join(items[:-1]) + word + items[-1]


def label(x):
    return '%s %s' % (x['name'], x['version'])


def video_name(slug, manifest, lang):
    if slug == 'hub':
        return 'Noxpress Hub'
    if slug == 'suite':
        return 'Noxpress' if lang == 'en' else 'όλη τη σουίτα'
    return manifest.get(slug, {}).get('name') or slug


def anchor(slug, lang):
    base = SITE + ('/el/' if lang == 'el' else '/')
    return base + ('#' + slug if slug else '')


def item_link(day, lang):
    """One page for the item: the card when the day is about one plugin."""
    slugs = {x['slug'] for x in day['releases'] if x['slug']} | {s['slug'] for s in day['stable']}
    slugs |= {v for v in day['videos'] if v not in ('hub', 'suite')}
    things = len({x['code'] for x in day['releases']}) + len(day['stable']) + len(day['videos'])
    if len(slugs) == 1 and all(x['slug'] for x in day['releases']):
        return anchor(slugs.pop(), lang)
    if things == 1 and day['releases']:
        return 'https://github.com/%s/releases/tag/%s' % (REPO, day['releases'][0]['tag'])
    if not day['releases'] and not day['stable']:
        return anchor('', lang)
    return anchor('plugins', lang)


def beta_tag(xs):
    # New plugins and apps always ship as beta first (Bible §13). Whether an
    # update was beta is not kept by GitHub once it is promoted, so updates
    # carry no channel in the title.
    return ' (beta)' if xs and all(x['new'] for x in xs) else ''


def title(day, manifest, lang):
    en = lang == 'en'
    parts = []
    new = [x for x in day['releases'] if x['new']]
    upd = [x for x in day['releases'] if not x['new']]
    if new:
        names = [x['name'] for x in new]
        if len(new) > 3:
            parts.append(('%d new plugins' if en else '%d νέα plugins') % len(new) + beta_tag(new))
        elif all(x['app'] for x in new):
            parts.append(('new app ' if en else 'νέα εφαρμογή ') + join(names, lang) + beta_tag(new) if len(new) == 1
                         else ('new apps ' if en else 'νέες εφαρμογές ') + join(names, lang) + beta_tag(new))
        else:
            single = len(new) == 1
            parts.append(('new plugin ' if single else 'new plugins ') if en else ('νέο plugin ' if single else 'νέα plugins '))
            parts[-1] += join(names, lang) + beta_tag(new)
    if upd:
        codes = sorted({x['code'] for x in upd})
        if len(codes) <= 2:
            latest = {}
            for x in upd:
                latest[x['code']] = x
            parts.append(join([label(latest[c]) for c in codes], lang) + beta_tag(upd))
        else:
            parts.append(('updates to %d plugins' if en else 'ενημερώσεις σε %d plugins') % len(codes) + beta_tag(upd))
    if day['stable']:
        st = day['stable']
        if len(st) <= 2:
            parts.append(('%s is stable' if en else 'σταθερό το %s') % join(['%s %s' % (s['name'], s['version']) for s in st], lang)
                         if len(st) == 1 else
                         ('%s are stable' if en else 'σταθερά τα %s') % join(['%s %s' % (s['name'], s['version']) for s in st], lang))
        else:
            parts.append(('%d plugins become stable' if en else '%d plugins γίνονται σταθερά') % len(st))
    if day['videos']:
        vs = day['videos']
        if len(vs) <= 2:
            parts.append(('video: ' if en else 'βίντεο: ') + join([video_name(v, manifest, lang) for v in vs], lang))
        else:
            parts.append(('%d new videos' if en else '%d νέα βίντεο') % len(vs))
    return 'Noxpress: ' + '; '.join(parts)


def esc(s):
    return html.escape(s, quote=True)


def latest_per_code(xs):
    """One line per plugin: its last version of the day, with the changes of all."""
    by, order = {}, []
    for x in xs:
        if x['code'] not in by:
            by[x['code']] = dict(x, changes=[])
            order.append(x['code'])
        cur = by[x['code']]
        cur.update(version=x['version'], tag=x['tag'])
        cur['changes'] = cur['changes'] + [c for c in x['changes'] if c not in cur['changes']]
    return [by[c] for c in order]


def description(day, manifest, lang):
    en = lang == 'en'
    out = []
    new = [x for x in day['releases'] if x['new']]
    upd = latest_per_code([x for x in day['releases'] if not x['new']])
    for x in new:
        desc = manifest.get(x['slug'], {}).get('desc_en' if en else 'desc_el', '') if x['slug'] else ''
        what = ('New app' if x['app'] else 'New plugin') if en else ('Νέα εφαρμογή' if x['app'] else 'Νέο plugin')
        link = anchor(x['slug'], lang) if x['slug'] else 'https://github.com/%s/releases/tag/%s' % (REPO, x['tag'])
        out.append('<p><strong>%s</strong>: <a href="%s">%s</a> (beta)%s</p>' % (
            what, esc(link), esc(label(x)), ('. ' + esc(desc)) if desc else ''))
        if en and x['changes']:
            out.append('<ul>%s</ul>' % ''.join('<li>%s</li>' % esc(c) for c in x['changes']))
    if upd:
        if en:
            groups, order = {}, []
            for x in upd:
                key = tuple(x['changes'])
                if key not in groups:
                    groups[key] = []
                    order.append(key)
                groups[key].append(x)
            lis = []
            for key in order:
                names = ', '.join('<a href="https://github.com/%s/releases/tag/%s">%s</a>' % (REPO, esc(x['tag']), esc(label(x))) for x in groups[key])
                text = ' '.join(key) if key else 'See the release notes.'
                lis.append('<li><strong>%s</strong>: %s</li>' % (names, esc(text)))
            out.append('<p><strong>Updates</strong>%s:</p><ul>%s</ul>' % (beta_tag(upd), ''.join(lis)))
        else:
            names = ', '.join('<a href="https://github.com/%s/releases/tag/%s">%s</a>' % (REPO, esc(x['tag']), esc(label(x))) for x in upd)
            out.append('<p><strong>Ενημερώσεις</strong>%s: %s. Οι αλλαγές κάθε έκδοσης είναι στις σημειώσεις της στο GitHub.</p>' % (beta_tag(upd), names))
    if day['stable']:
        names = ', '.join('<a href="%s">%s %s</a>' % (esc(anchor(s['slug'], lang)), esc(s['name']), esc(s['version'])) for s in day['stable'])
        out.append(('<p><strong>Now stable</strong>, after testing: %s.</p>' if en else '<p><strong>Σταθερές πλέον</strong>, μετά από δοκιμές: %s.</p>') % names)
    if day['videos']:
        names = ', '.join('<a href="%s">%s</a>' % (esc(anchor('' if v in ('hub', 'suite') else v, lang)), esc(video_name(v, manifest, lang))) for v in day['videos'])
        out.append(('<p><strong>New presentation video</strong>: %s.</p>' if en else '<p><strong>Νέο βίντεο παρουσίασης</strong>: %s.</p>') % names)
    out.append(('<p>Free forever. Support: <a href="%s">%s</a></p>' if en else '<p>Δωρεάν για πάντα. Στήριξη: <a href="%s">%s</a></p>') % (SUPPORT, SUPPORT))
    return ''.join(out)


LIMIT = 280  # X's limit, the strictest of the social networks (FEEDS-1)


def first_clause(text):
    """The first sentence of a description, without its end mark."""
    m = re.match(r'(.+?[.!;·])(\s|$)', text or '')
    return (m.group(1) if m else (text or '')).rstrip('.!;·').strip()


def list_text(names, more, lang):
    """«A, B και άλλα 3» / «A, B and 3 more»."""
    if not more:
        return join(names, lang)
    tail = ('%d more' if lang == 'en' else 'άλλα %d') % more
    return join(names + [tail], lang)


def summary_parts(day, manifest, lang):
    """The sentences of the summary, each with detail levels, richest first."""
    en = lang == 'en'
    parts = []
    new = [x for x in day['releases'] if x['new']]
    upd = latest_per_code([x for x in day['releases'] if not x['new']])
    if new:
        def p_new(k, new=new):
            if len(new) == 1:
                x = new[0]
                what = ('new app' if x['app'] else 'new plugin') if en else ('νέα εφαρμογή' if x['app'] else 'νέο plugin')
                desc = first_clause(manifest.get(x['slug'], {}).get('desc_en' if en else 'desc_el', '')) if x['slug'] else ''
                return '%s %s (beta)%s.' % (what, label(x), (': ' + desc) if desc and k else '')
            what = ('new plugins' if en else 'νέα plugins')
            shown = new[:max(k, 1)] if k < len(new) else new
            if k == 0:
                return ('%d new plugins (beta).' if en else '%d νέα plugins (beta).') % len(new)
            return '%s %s (beta).' % (what, list_text([x['name'] for x in shown], len(new) - len(shown), lang))
        parts.append([p_new, 1 if len(new) == 1 else len(new)])
    if upd:
        # Plugins with changes of their own first, the shared ones (e.g. a new Core) after.
        counts = {}
        for x in upd:
            counts[tuple(x['changes'])] = counts.get(tuple(x['changes']), 0) + 1
        ordered = sorted(upd, key=lambda x: counts[tuple(x['changes'])])

        def p_upd(k, ordered=ordered):
            n = len(ordered)
            if n == 1:
                x = ordered[0]
                if en:
                    detail = first_clause(x['changes'][0]) if x['changes'] else ''
                    detail = re.sub(r'^(?:New|Fixed|Fix|Improved)\s*:\s*', '', detail)
                    detail = (': ' + detail[:1].upper() + detail[1:]) if detail else ''
                else:
                    # The changelogs are English only (Bible §9): say what the plugin does.
                    detail = first_clause(manifest.get(x['slug'], {}).get('desc_el', '')) if x['slug'] else ''
                    detail = (' (%s)' % (detail[:1].lower() + detail[1:])) if detail else ''
                head = ('New version %s' if en else 'Νέα έκδοση %s') % label(x)
                return '%s%s.' % (head, detail if k >= 2 else '')
            if k >= n:
                if n <= 3:
                    return ('New versions: %s.' if en else 'Νέες εκδόσεις: %s.') % join([label(x) for x in ordered], lang)
                return ('Updates to %d plugins: %s.' if en else 'Ενημερώσεις σε %d plugins: %s.') % (n, join([label(x) for x in ordered], lang))
            if k == 0:
                return ('Updates to %d plugins.' if en else 'Ενημερώσεις σε %d plugins.') % n
            names = [label(x) for x in ordered[:k]]
            return ('Updates to %d plugins, among them %s.' if en else 'Ενημερώσεις σε %d plugins, ανάμεσά τους %s.') % (n, join(names, lang))
        parts.append([p_upd, 2 if len(upd) == 1 else min(len(upd), 6)])
    if day['stable']:
        st = day['stable']

        def p_st(k, st=st):
            if k == 0:
                return ('%d plugins are now stable.' if en else '%d plugins είναι πλέον σταθερά.') % len(st)
            shown = st[:k]
            names = list_text(['%s %s' % (x['name'], x['version']) for x in shown], len(st) - len(shown), lang)
            if len(st) == 1:
                return ('Now stable: %s.' if en else 'Σταθερό πλέον: %s.') % names
            return ('Now stable: %s.' if en else 'Σταθερά πλέον: %s.') % names
        parts.append([p_st, len(st)])
    if day['videos']:
        vs = [video_name(v, manifest, lang) for v in day['videos']]

        def p_vid(k, vs=vs):
            if k == 0:
                return ('%d new presentation videos.' if en else '%d νέα βίντεο παρουσίασης.') % len(vs)
            shown = vs[:k]
            names = list_text(shown, len(vs) - len(shown), lang)
            if len(vs) == 1:
                return ('New presentation video: %s.' if en else 'Νέο βίντεο παρουσίασης: %s.') % names
            return ('New presentation videos: %s.' if en else 'Νέα βίντεο παρουσίασης: %s.') % names
        parts.append([p_vid, len(vs) if len(vs) > 1 else 1])
    return parts


def summary(day, manifest, lang, link):
    """kx:summary: plain sentences and exactly one link, at most LIMIT characters.

    Every part starts at its richest form; while the text is too long, the
    longest part loses one detail (a name from its list, the description of a
    new plugin) until it fits. The counts always stay, so nothing is dropped
    without a trace."""
    parts = summary_parts(day, manifest, lang)

    def text():
        body = ' '.join(f(k) for f, k in parts)
        return 'Noxpress: %s %s' % (body[:1].lower() + body[1:], link)

    t = text()
    while len(t) > LIMIT:
        cands = [p for p in parts if p[1] > 0]
        if not cands:
            break
        longest = max(cands, key=lambda p: len(p[0](p[1])))
        longest[1] -= 1
        t = text()
    if len(t) > LIMIT:  # cannot happen with the counts alone; keep the contract anyway
        room = LIMIT - len(link) - 2
        t = t[:room].rsplit(' ', 1)[0] + '… ' + link
    return t


# ---------------------------------------------------------------- build

def make_item(day_key, day, manifest):
    times = [x['time'] for x in day['releases']] + [s['time'] for s in day['stable']] + [day['video_times'][v] for v in day['videos']]
    when = max(times)
    item = {'guid': 'noxpress-whatsnew-' + day_key, 'day': day_key, 'pubDate': format_datetime(when.astimezone(dt.timezone.utc))}
    for lang in ('en', 'el'):
        item[lang] = {'title': title(day, manifest, lang), 'link': item_link(day, lang), 'description': description(day, manifest, lang)}
    for lang in ('en', 'el'):
        item[lang]['summary'] = summary(day, manifest, lang, item[lang]['link'])
    item['tags'] = [x['tag'] for x in day['releases']]
    item['stable'] = ['%s@%s' % (s['slug'], s['version']) for s in day['stable']]
    item['videos'] = list(day['videos'])
    cats = []
    if any(x['new'] for x in day['releases']):
        cats.append('new-plugin')
    if any(not x['new'] for x in day['releases']):
        cats.append('updates')
    if day['stable']:
        cats.append('stable')
    if day['videos']:
        cats.append('video')
    item['categories'] = cats
    return item


def feed(lang, items):
    c = CHANNEL[lang]
    self_url = '%s/whatsnew/%s.xml' % (SITE, lang)
    last = items[0]['pubDate'] if items else format_datetime(dt.datetime(2026, 12, 25, tzinfo=dt.timezone.utc))
    ns = ' xmlns:kx="%s"' % KX
    lines = [
        '<?xml version="1.0" encoding="UTF-8"?>',
        '<rss version="2.0" xmlns:atom="http://www.w3.org/2005/Atom"%s>' % ns,
        '  <channel>',
        '    <title>%s</title>' % esc(c['title']),
        '    <link>%s</link>' % c['link'],
        '    <description>%s</description>' % esc(c['desc']),
        '    <language>%s</language>' % lang,
        '    <lastBuildDate>%s</lastBuildDate>' % last,
        '    <atom:link href="%s" rel="self" type="application/rss+xml"/>' % self_url,
        '    <image>',
        '      <url>%s/media/og-image.png</url>' % SITE,
        '      <title>%s</title>' % esc(c['title']),
        '      <link>%s</link>' % c['link'],
        '    </image>',
    ]
    for it in items[:MAX_ITEMS]:
        t = it[lang]
        lines += [
            '    <item>',
            '      <title>%s</title>' % esc(t['title']),
            '      <link>%s</link>' % esc(t['link']),
            '      <guid isPermaLink="false">%s</guid>' % it['guid'],
            '      <pubDate>%s</pubDate>' % it['pubDate'],
            '      <description>%s</description>' % esc(t['description']),
        ]
        lines += ['      <category>%s</category>' % c for c in it.get('categories', [])]
        lines.append('      <kx:summary>%s</kx:summary>' % esc(t['summary']))
        lines.append('    </item>')
    lines += ['  </channel>', '</rss>', '']
    return '\n'.join(lines)


def main():
    ap = argparse.ArgumentParser()
    ap.add_argument('--check', action='store_true')
    ap.add_argument('--releases')
    ap.add_argument('--today')
    args = ap.parse_args()

    now = dt.datetime.now(dt.timezone.utc)
    today = args.today or athens_day(now)
    with open(os.path.join(ROOT, 'updates.json'), encoding='utf-8') as f:
        manifest = json.load(f).get('plugins', {})
    if args.releases:
        with open(args.releases, encoding='utf-8') as f:
            raw = json.load(f)
    else:
        raw = fetch_releases()

    first_run = not os.path.exists(STATE)
    state = {'stable': {}, 'stable_events': [], 'items': []}
    if not first_run:
        with open(STATE, encoding='utf-8') as f:
            state.update(json.load(f))

    # Stable: a changed stable version is an event of the day it is seen.
    # The first run only records what is stable already.
    for slug, p in sorted(manifest.items()):
        ver = (p.get('stable') or {}).get('version')
        if not ver or state['stable'].get(slug) == ver:
            continue
        if not first_run:
            state['stable_events'].append({'slug': slug, 'name': p.get('name') or slug, 'version': ver,
                                           'time': now.strftime('%Y-%m-%dT%H:%M:%SZ')})
        state['stable'][slug] = ver

    rels = releases_events(raw, manifest)
    videos = video_events()

    done_tags = {t for it in state['items'] for t in it.get('tags', [])}
    done_stable = {s for it in state['items'] for s in it.get('stable', [])}
    done_videos = {v for it in state['items'] for v in it.get('videos', [])}
    last_day = max((it['day'] for it in state['items']), default='')

    def bucket(t):
        d = athens_day(t)
        return d if d > last_day else today  # late arrival for a frozen day: goes with today

    days = {}

    def day(d):
        return days.setdefault(d, {'releases': [], 'stable': [], 'videos': [], 'video_times': {}})

    for x in rels:
        if x['tag'] not in done_tags:
            day(bucket(x['time']))['releases'].append(x)
    for s in state['stable_events']:
        key = '%s@%s' % (s['slug'], s['version'])
        if key not in done_stable:
            s2 = dict(s, time=parse_time(s['time']))
            day(bucket(s2['time']))['stable'].append(s2)
    for v, t in sorted(videos.items(), key=lambda kv: kv[1]):
        if v not in done_videos:
            d = day(bucket(t))
            d['videos'].append(v)
            d['video_times'][v] = t

    for d in sorted(days):
        if d >= today:
            continue  # the day is not over: its item is written tomorrow
        if not (days[d]['releases'] or days[d]['stable'] or days[d]['videos']):
            continue
        state['items'].append(make_item(d, days[d], manifest))

    state['items'].sort(key=lambda it: it['day'])
    newest = list(reversed(state['items']))
    # Items that left the feed keep only what tells what they covered.
    for it in newest[MAX_ITEMS:]:
        for k in ('en', 'el', 'categories', 'pubDate'):
            it.pop(k, None)
    outputs = {OUT['en']: feed('en', newest), OUT['el']: feed('el', newest)}
    outputs[STATE] = json.dumps(state, ensure_ascii=False, indent=1, sort_keys=True) + '\n'

    changed = False
    for path, text in outputs.items():
        old = open(path, encoding='utf-8').read() if os.path.exists(path) else None
        if old != text:
            changed = True
            if not args.check:
                os.makedirs(os.path.dirname(path), exist_ok=True)
                with open(path, 'w', encoding='utf-8') as f:
                    f.write(text)
    print('changed' if changed else 'unchanged')
    if args.check and changed:
        sys.exit(1)


if __name__ == '__main__':
    main()
