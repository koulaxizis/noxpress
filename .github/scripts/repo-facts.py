#!/usr/bin/env python3
"""Repo facts: one digest of the repository's own checks (Bible §13, 1.212).

Runs, on a checkout of main, the checks that a script can do without a model
(ROUTING.md tier 0) and writes one Markdown body with a JSON block, which the
«Repo facts» workflow puts in the single open issue labelled `repo-facts`.
The Friday repo consistency routine reads that issue first: when its head is
main's head and every check is clean, the routine skips its own runs of them.

Checks: repo-consistency.py (R/U/C/B/V without --since), check-plugin-headers,
check-site-cards, check-public-routes, check-privacy, build-site --check.
Nothing here is secret: file names, plugin versions and check messages only.

Usage: python3 -I .github/scripts/repo-facts.py <checkout> <out.md>
Exit 0 always (the facts are the result); 2 only when it cannot write.
"""
import json
import os
import subprocess
import sys
from datetime import datetime, timezone

CHECKS = [
    ("consistency", ["python3", "-I", ".github/scripts/repo-consistency.py", ".", "--json", "{tmp}/consistency.json"]),
    ("plugin-headers", ["python3", "-I", ".github/scripts/check-plugin-headers.py"]),
    ("site-cards", ["python3", "-I", ".github/scripts/check-site-cards.py"]),
    ("public-routes", ["python3", "-I", ".github/scripts/check-public-routes.py"]),
    ("privacy", ["python3", "-I", ".github/scripts/check-privacy.py"]),
    ("site-build", ["python3", "-I", ".github/scripts/build-site.py", "--check"]),
]


def tail(text, n=25):
    lines = [l for l in text.splitlines() if l.strip() and not l.startswith("[info]")]
    return lines[-n:]


def main():
    if len(sys.argv) < 3:
        print(__doc__)
        return 2
    repo = os.path.abspath(sys.argv[1])
    out = sys.argv[2]
    tmp = os.path.dirname(os.path.abspath(out))
    head = subprocess.run(["git", "rev-parse", "HEAD"], cwd=repo, capture_output=True, text=True).stdout.strip()
    facts = {"v": 1, "head": head, "at": datetime.now(timezone.utc).strftime("%Y-%m-%dT%H:%M:%SZ"), "checks": {}}
    for name, cmd in CHECKS:
        cmd = [c.replace("{tmp}", tmp) for c in cmd]
        try:
            r = subprocess.run(cmd, cwd=repo, capture_output=True, text=True, timeout=600)
            code, text = r.returncode, (r.stdout or "") + (r.stderr or "")
        except Exception as e:  # noqa: BLE001 - the facts record the failure.
            code, text = 2, "could not run: %s" % type(e).__name__
        facts["checks"][name] = {"exit": code, "ok": code == 0, "last_lines": tail(text)}
    cj = os.path.join(tmp, "consistency.json")
    if os.path.exists(cj):
        try:
            with open(cj, encoding="utf-8") as f:
                c = json.load(f)
            facts["suite"] = {k: c.get(k) for k in ("plugins", "core_key", "bible", "s14_rules")}
            facts["checks"]["consistency"]["findings"] = c.get("findings", [])
        except ValueError:
            pass
    facts["clean"] = all(v["ok"] for v in facts["checks"].values())
    lines = [
        "Repo facts for `%s` (%s). All clean: **%s**." % (head[:12], facts["at"], "yes" if facts["clean"] else "no"),
        "",
        "| Check | Result |",
        "|---|---|",
    ]
    for name, v in facts["checks"].items():
        lines.append("| %s | %s |" % (name, "ok" if v["ok"] else "exit %d" % v["exit"]))
    lines += ["", "Written by the «Repo facts» workflow (Bible §13). The Friday repo consistency routine reads the JSON below.", "", "```json", json.dumps(facts, ensure_ascii=False, indent=1), "```", ""]
    try:
        with open(out, "w", encoding="utf-8") as f:
            f.write("\n".join(lines))
    except OSError:
        return 2
    print("clean" if facts["clean"] else "not clean", head)
    return 0


if __name__ == "__main__":
    sys.exit(main())
