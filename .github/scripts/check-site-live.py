#!/usr/bin/env python3
"""Weekly check of the live noxpress.tech (Bible §13, «Site live»).

Checks, on the deployed site (not the repo copy):
  1. HTTPS 200 for /, /el/ and /support/ (redirects followed).
  2. The TLS certificate of the host expires in more than --min-days days (default 21).
  3. Links of those pages: same-page anchors exist, same-host links answer 200,
     GitHub release downloads exist (through the API, so no download is counted, §17),
     github.com/<repo>/tree/main/<path> links name a folder of this checkout,
     other external links do not answer 404/410 or fail to resolve.
     A 401/403/429/5xx or a timeout of an external host is a warning only
     (many hosts refuse automated requests).
  4. The latest GitHub Pages build of the repository is not «errored» (a build
     superseded by a newer push is a warning when the Pages deployment of the
     head of main succeeded).

Usage: check-site-live.py [--base https://noxpress.tech] [--min-days 21] [--report FILE]
Env: GITHUB_TOKEN and GITHUB_REPOSITORY for the API checks (skipped with a warning without them).
Prints a Markdown report (also to --report) and exits 1 if there is any failure.
Standard library only.
"""

import argparse
import datetime
import html.parser
import json
import os
import socket
import ssl
import sys
import urllib.error
import urllib.parse
import urllib.request

ROOT = os.path.dirname(os.path.dirname(os.path.dirname(os.path.abspath(__file__))))
PAGES = ['/', '/el/', '/support/']
UA = 'noxpress-site-check/1.0 (+https://github.com/koulaxizis/noxpress)'
TIMEOUT = 20


class Links(html.parser.HTMLParser):
    def __init__(self):
        super().__init__(convert_charrefs=True)
        self.ids = set()
        self.links = set()

    def handle_starttag(self, tag, attrs):
        for name, value in attrs:
            if name == 'id' and value:
                self.ids.add(value)
            elif name in ('href', 'src') and value and tag != 'base':
                self.links.add(value.strip())


def fetch(url, method='GET', headers=None):
    """Returns (status, final_url, body) or (None, url, error text)."""
    req = urllib.request.Request(url, method=method, headers=dict({'User-Agent': UA}, **(headers or {})))
    try:
        with urllib.request.urlopen(req, timeout=TIMEOUT) as r:
            body = r.read() if method == 'GET' else b''
            return r.status, r.geturl(), body
    except urllib.error.HTTPError as e:
        return e.code, url, b''
    except (urllib.error.URLError, socket.timeout, ssl.SSLError, ConnectionError, OSError) as e:
        return None, url, str(getattr(e, 'reason', e)).encode()


def cert_days(host):
    ctx = ssl.create_default_context()
    with socket.create_connection((host, 443), timeout=TIMEOUT) as sock:
        with ctx.wrap_socket(sock, server_hostname=host) as tls:
            not_after = tls.getpeercert()['notAfter']
    expires = datetime.datetime.strptime(not_after, '%b %d %H:%M:%S %Y %Z').replace(tzinfo=datetime.timezone.utc)
    return (expires - datetime.datetime.now(datetime.timezone.utc)).days, expires.date().isoformat()


def api(path):
    token = os.environ.get('GITHUB_TOKEN')
    if not token:
        return None, None
    req = urllib.request.Request('https://api.github.com' + path, headers={
        'User-Agent': UA, 'Accept': 'application/vnd.github+json', 'Authorization': 'Bearer ' + token})
    try:
        with urllib.request.urlopen(req, timeout=TIMEOUT) as r:
            return r.status, json.load(r)
    except urllib.error.HTTPError as e:
        return e.code, None
    except (urllib.error.URLError, socket.timeout, OSError):
        return None, None


def pages_deployed_head(repo):
    """The head SHA of main if its «pages build and deployment» run succeeded, else None."""
    status, data = api('/repos/%s/commits/main' % repo)
    sha = (data or {}).get('sha') if status == 200 else None
    if not sha:
        return None
    status, data = api('/repos/%s/actions/runs?head_sha=%s&per_page=30' % (repo, sha))
    for run in ((data or {}).get('workflow_runs') or []) if status == 200 else []:
        if run.get('path', '').startswith('dynamic/pages/') or run.get('name') == 'pages build and deployment':
            if run.get('conclusion') == 'success':
                return sha
    return None


def skip(link):
    return (link.startswith(('mailto:', 'tel:', 'javascript:', 'data:'))
            or '{' in link or '+' in link or link in ('#', ''))


def main():
    ap = argparse.ArgumentParser()
    ap.add_argument('--base', default='https://noxpress.tech')
    ap.add_argument('--min-days', type=int, default=21)
    ap.add_argument('--report')
    args = ap.parse_args()
    base = args.base.rstrip('/')
    host = urllib.parse.urlparse(base).hostname
    repo = os.environ.get('GITHUB_REPOSITORY', 'koulaxizis/noxpress')
    fails, warns, oks = [], [], []

    # 1. Pages.
    parsed = {}
    for page in PAGES:
        status, final, body = fetch(base + page)
        if status == 200:
            oks.append('`%s` 200' % page)
            p = Links()
            p.feed(body.decode('utf-8', 'replace'))
            parsed[final] = p
        else:
            fails.append('`%s` answered %s' % (page, status or body.decode('utf-8', 'replace')))

    # 2. Certificate.
    if urllib.parse.urlparse(base).scheme == 'https':
        try:
            days, date = cert_days(host)
            (oks if days > args.min_days else fails).append(
                'TLS certificate of %s expires %s (%d days)' % (host, date, days))
        except (OSError, ssl.SSLError, KeyError, ValueError) as e:
            fails.append('TLS check of %s failed: %s' % (host, e))

    # 3. Links.
    checked, releases = {}, {}
    for page_url, p in parsed.items():
        for link in sorted(p.links):
            if skip(link):
                continue
            if link.startswith('#'):
                if link[1:] not in p.ids:
                    fails.append('`%s`: anchor `%s` has no element' % (urllib.parse.urlparse(page_url).path, link))
                continue
            url = urllib.parse.urljoin(page_url, link).split('#')[0]
            if url in checked:
                continue
            u = urllib.parse.urlparse(url)
            gh = '/' + repo + '/'
            if u.hostname == 'github.com' and u.path.startswith(gh + 'releases/download/'):
                tag, _, asset = u.path[len(gh + 'releases/download/'):].partition('/')
                if tag not in releases:
                    status, data = api('/repos/%s/releases/tags/%s' % (repo, urllib.parse.quote(tag)))
                    releases[tag] = (status, [a['name'] for a in (data or {}).get('assets', [])])
                status, assets = releases[tag]
                if status is None:
                    checked[url] = ('warn', 'release not checked (no API access)')
                elif status != 200 or asset not in assets:
                    checked[url] = ('fail', 'release asset missing (tag %s, %s)' % (tag, status))
                else:
                    checked[url] = ('ok', '')
                continue
            if u.hostname == 'github.com' and u.path.startswith(gh + 'tree/main/'):
                path = u.path[len(gh + 'tree/main/'):]
                ok = os.path.isdir(os.path.join(ROOT, urllib.parse.unquote(path)))
                checked[url] = ('ok', '') if ok else ('fail', 'folder not in main')
                continue
            status, _, err = fetch(url, method='HEAD')
            if status in (405, 403, 400) or (status and status >= 500):
                status, _, err = fetch(url)
            same = u.hostname == host
            if status == 200 or (status and 200 <= status < 400):
                checked[url] = ('ok', '')
            elif same or status in (404, 410) or (status is None and 'Name or service' in err.decode('utf-8', 'replace')):
                checked[url] = ('fail', str(status or err.decode('utf-8', 'replace')))
            else:
                checked[url] = ('warn', str(status or err.decode('utf-8', 'replace')))
    for url, (state, why) in sorted(checked.items()):
        if state == 'fail':
            fails.append('link %s: %s' % (url, why))
        elif state == 'warn':
            warns.append('link %s: %s (not counted as broken)' % (url, why))
    oks.append('%d links checked' % len(checked))

    # 4. Pages build. A build that GitHub cancelled because a newer push
    # superseded it is reported by the builds API as «errored»; that is only a
    # failure when the current head of main has no successful Pages deployment.
    status, data = api('/repos/%s/pages/builds/latest' % repo)
    if status == 200 and data:
        line = 'latest Pages build: %s (%s)' % (data.get('status'), (data.get('created_at') or '')[:10])
        if data.get('status') != 'errored':
            oks.append(line)
        else:
            head = pages_deployed_head(repo)
            if head:
                warns.append('%s, superseded: the Pages deployment of the head of main (%s) succeeded' % (line, head[:7]))
            else:
                fails.append(line)
    else:
        warns.append('Pages build status not read (%s)' % status)

    out = ['## Site live: %s' % ('FAIL' if fails else 'ok'), '']
    for title, items in (('Failures', fails), ('Warnings', warns), ('OK', oks)):
        if items:
            out += ['### ' + title] + ['- ' + i for i in items] + ['']
    text = '\n'.join(out)
    print(text)
    if args.report:
        with open(args.report, 'w', encoding='utf-8') as f:
            f.write(text)
    return 1 if fails else 0


if __name__ == '__main__':
    sys.exit(main())
