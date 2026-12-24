#!/usr/bin/env python3
"""Which plugins the e2e smoke tests run for a PR (Bible §13 «Δοκιμές e2e»).

    python3 tests/e2e/bin/changed-plugins.py <base-ref> [<head-ref>]

Prints two lines for $GITHUB_OUTPUT:
    plugins=<slug> <slug> ...   (empty: nothing to test)
    together=0|1                (1: all of them active together in one run)

Rules, to keep CI minutes low:
  - a plugin whose own files changed is tested on its own;
  - a change to Noxpress Core (its one source core/, or sync-core.sh that copies
    it into includes/noxpress-core/ of every plugin) tests the SENTINELS, not
    all plugins; so does a change to an old in-git copy (before Bible 1.233);
  - a change to the e2e tests themselves or to their workflow tests the SENTINELS too;
  - more than MAX_ALONE plugins (e.g. a header bump in every plugin) run once,
    all active together, instead of one by one.
Standard library only.
"""

import os
import subprocess
import sys

ROOT = os.path.dirname(os.path.dirname(os.path.dirname(os.path.dirname(os.path.abspath(__file__)))))
SENTINELS = ['revenue-splitter', 'invoice-details']
MAX_ALONE = 8
CORE = 'includes/noxpress-core/'


def changed_files(base, head):
    # base...head where the history is there; base..head in a shallow CI checkout
    # of the PR's merge commit (the same files there).
    for spec in (f'{base}...{head}', f'{base}..{head}'):
        run = subprocess.run(['git', 'diff', '--name-only', spec], cwd=ROOT, capture_output=True, text=True)
        if run.returncode == 0:
            return [line.strip() for line in run.stdout.splitlines() if line.strip()]
    raise SystemExit(f'git diff {base} {head} failed: {run.stderr.strip()}')


def plan(files):
    own, core_only, harness = set(), set(), False
    for f in files:
        parts = f.split('/')
        if f.startswith('tests/e2e/') or f == '.github/workflows/e2e.yml':
            harness = True
        if f.startswith('core/') or f == '.github/scripts/sync-core.sh':
            harness = True
        if len(parts) < 3 or parts[0] != 'plugins':
            continue
        slug = parts[1]
        if not os.path.isfile(os.path.join(ROOT, 'plugins', slug, slug + '.php')):
            continue  # a removed plugin
        rest = '/'.join(parts[2:])
        if rest.startswith(CORE):
            core_only.add(slug)
        else:
            own.add(slug)
    slugs = sorted(own)
    if (core_only - own) or harness:
        slugs += [s for s in SENTINELS if s not in slugs]
    together = len(slugs) > MAX_ALONE
    return slugs, together


def main():
    if len(sys.argv) < 2:
        print(__doc__)
        return 2
    base = sys.argv[1]
    head = sys.argv[2] if len(sys.argv) > 2 else 'HEAD'
    if base == 'all':
        slugs = sorted(d for d in os.listdir(os.path.join(ROOT, 'plugins'))
                       if os.path.isfile(os.path.join(ROOT, 'plugins', d, d + '.php')))
        together = False
    else:
        slugs, together = plan(changed_files(base, head))
    print('plugins=' + ' '.join(slugs))
    print('together=' + ('1' if together else '0'))
    return 0


if __name__ == '__main__':
    sys.exit(main())
