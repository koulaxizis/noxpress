#!/usr/bin/env python3
"""Weekly Noxpress repo consistency check (copy of routines/repo-consistency/check.py, run by the «Repo facts» workflow, Bible 1.212).

Usage: python3 -I check.py <noxpress checkout> [--since <sha>] [--pr] [--json out.json]
  --pr: the checkout is main with one open PR merged in locally; a header
        newer than its release is then expected and reported as info.

Checks (each finding has an id, a severity and a one-line message):
  R  release.yml: AUTO list, slug_of / name_of maps, Core-copy loop,
     header comment; .github/scripts/sync-core.sh list.
  U  every uninstall.php suite slug list holds every plugin.
  C  Core catalog lists every plugin, no duplicate keys; Core copies
     identical; Core version key bumped on every Core change.
  B  Bible: changelog versions unique and descending, header version newest,
     §14 rules numbered 1..N without duplicates, §8 menu priorities unique
     and matching the code.
  V  each plugin's Version header matches its newest release tag
     (git ls-remote) and updates.json.
Exit code: 0 = clean, 1 = findings, 2 = the check itself failed.
"""
import json
import os
import re
import subprocess
import sys
from collections import Counter


def read(path):
    with open(path, encoding="utf-8") as fh:
        return fh.read()


def vkey(v):
    return tuple(int(x) for x in re.findall(r"\d+", v))


def main():
    if len(sys.argv) < 2:
        print(__doc__)
        return 2
    repo = os.path.abspath(sys.argv[1])
    out_json = sys.argv[sys.argv.index("--json") + 1] if "--json" in sys.argv else None
    findings = []
    info = []

    def add(fid, sev, msg):
        findings.append({"id": fid, "severity": sev, "message": msg})

    pdir = os.path.join(repo, "plugins")
    slugs = sorted(
        d for d in os.listdir(pdir)
        if os.path.isfile(os.path.join(pdir, d, d + ".php"))
    )
    S = set(slugs)

    def header(slug, field):
        m = re.search(r"^\s*\*\s*" + re.escape(field) + r":\s*(.+?)\s*$",
                      read(os.path.join(pdir, slug, slug + ".php")), re.M)
        return m.group(1) if m else ""

    # ---------------------------------------------------------------- R
    rel = read(os.path.join(repo, ".github/workflows/release.yml"))
    m = re.search(r"^\s*AUTO:\s*'([^']*)'", rel, re.M)
    auto = m.group(1).split() if m else []
    for c, n in Counter(auto).items():
        if n > 1:
            add("R1", "high", f"release.yml AUTO lists code '{c}' {n} times")

    def case_map(fn):
        mm = re.search(fn + r"\(\)\s*\{\s*case \"\$1\" in(.*?)esac", rel, re.S)
        pairs = re.findall(r"^\s*([a-z]{2})\)\s*echo\s+\"?([^\";\n]+?)\"?\s*;;", mm.group(1), re.M) if mm else []
        return pairs

    slug_pairs = case_map("slug_of")
    name_pairs = case_map("name_of")
    code_of = {}
    for c, s in slug_pairs:
        if s in code_of:
            add("R2", "high", f"release.yml slug_of maps two codes to {s}: {code_of[s]}, {c}")
        code_of[s] = c
    codes = [c for c, _ in slug_pairs]
    for c, n in Counter(codes).items():
        if n > 1:
            add("R2", "high", f"release.yml slug_of has code '{c}' {n} times")
    names = dict(name_pairs)
    for s in slugs:
        c = code_of.get(s)
        if not c:
            add("R3", "high", f"{s}: no code in release.yml slug_of (never released)")
            continue
        if c not in auto:
            add("R4", "high", f"{s} ({c}): missing from release.yml AUTO (never released automatically)")
        if c not in names:
            add("R5", "medium", f"{s} ({c}): missing from release.yml name_of")
        elif names[c] != header(s, "Plugin Name"):
            add("R5", "low", f"{s} ({c}): name_of '{names[c]}' differs from Plugin Name '{header(s, 'Plugin Name')}'")
        if not re.search(r"^#\s+.*\b" + c + r" → " + re.escape(s) + r"\b", rel, re.M):
            add("R6", "low", f"{s} ({c}): missing from the code list in release.yml's header comment")
    for c in auto:
        if c not in codes:
            add("R4", "high", f"release.yml AUTO has unknown code '{c}'")
    for s in code_of:
        if s not in S:
            add("R3", "medium", f"release.yml slug_of maps '{code_of[s]}' to {s}, which has no plugin folder")

    core_loop = re.search(r"ref=plugins/revenue-splitter/includes/noxpress-core\s*\n\s*for slug in ([^;]+);", rel)
    loop = set(core_loop.group(1).split()) if core_loop else set()
    for s in sorted(S - loop - {"revenue-splitter"}):
        add("R7", "medium", f"{s}: missing from release.yml «Check Noxpress Core copies» loop")
    for s in sorted(loop - S):
        add("R7", "low", f"release.yml Core-copy loop lists {s}, which has no plugin folder")
    sync = read(os.path.join(repo, ".github/scripts/sync-core.sh"))
    sm = re.search(r"for slug in ([^;]+);", sync)
    sset = set(sm.group(1).split()) if sm else set()
    for s in sorted(S - sset - {"revenue-splitter"}):
        add("R8", "medium", f"{s}: missing from .github/scripts/sync-core.sh")
    for s in sorted(sset - S):
        add("R8", "low", f"sync-core.sh lists {s}, which has no plugin folder")

    # ---------------------------------------------------------------- U
    for s in slugs:
        up = os.path.join(pdir, s, "uninstall.php")
        if not os.path.isfile(up):
            add("U1", "medium", f"{s}: no uninstall.php")
            continue
        src = read(up)
        lists = []
        for am in re.finditer(r"array\(([^()]*)\)", src):
            items = re.findall(r"'([a-z0-9-]+)'", am.group(1))
            if sum(1 for i in items if i in S) >= 10:
                lists.append(items)
        if not lists:
            add("U1", "high", f"{s}/uninstall.php: no suite slug list found")
        for i, items in enumerate(lists, 1):
            miss = sorted(S - set(items))
            extra = sorted(set(items) - S)
            dup = sorted(k for k, n in Counter(items).items() if n > 1)
            tag = f" (list {i})" if len(lists) > 1 else ""
            if miss:
                add("U2", "high", f"{s}/uninstall.php{tag} misses: {', '.join(miss)}")
            if extra:
                add("U3", "low", f"{s}/uninstall.php{tag} lists unknown slugs: {', '.join(extra)}")
            if dup:
                add("U3", "low", f"{s}/uninstall.php{tag} repeats: {', '.join(dup)}")

    # ---------------------------------------------------------------- C
    core_dir = os.path.join(pdir, "revenue-splitter/includes/noxpress-core")
    core = read(os.path.join(core_dir, "class-noxpress-core.php"))
    cm = re.search(r"function catalog\(\)\s*:\s*array\s*\{\s*return array\((.*?)\n\t\t\);", core, re.S)
    keys = re.findall(r"^\t\t\t'([a-z0-9-]+)'\s*=>\s*array\(", cm.group(1), re.M) if cm else []
    if not keys:
        add("C0", "high", "could not read the Core catalog (Noxpress_Core::catalog())")
    for k, n in Counter(keys).items():
        if n > 1:
            add("C1", "high", f"Core catalog has key '{k}' {n} times")
    for s in sorted(S - set(keys)):
        add("C2", "high", f"{s}: missing from the Core catalog (hub never shows it)")
    for s in sorted(set(keys) - S):
        add("C3", "low", f"Core catalog lists {s}, which has no plugin folder")
    differ = []
    for s in slugs:
        if s == "revenue-splitter":
            continue
        d = os.path.join(pdir, s, "includes/noxpress-core")
        r = subprocess.run(["diff", "-rq", core_dir, d], capture_output=True, text=True)
        if r.returncode != 0:
            differ.append(s)
    if len(differ) > 5:
        add("C4", "high", f"{len(differ)} plugins' Core copies differ from Revenue Splitter's: RS copy changed without sync-core.sh?")
    else:
        for s in differ:
            add("C4", "high", f"{s}: Core copy differs from Revenue Splitter's (run sync-core.sh)")
    loader = read(os.path.join(core_dir, "loader.php"))
    km = re.search(r"noxpress_core_candidates'\]\['([\d.]+)'\]", loader)
    core_key = km.group(1) if km else ""
    # History: every main commit (first parent) since the last run that
    # changes the Core folder must raise the key, and no key may be
    # introduced twice. --since <sha> comes from state.json.
    rel_core = "plugins/revenue-splitter/includes/noxpress-core"
    since = sys.argv[sys.argv.index("--since") + 1] if "--since" in sys.argv else ""

    def key_at(ref):
        t = subprocess.run(["git", "-C", repo, "show", f"{ref}:{rel_core}/loader.php"],
                           capture_output=True, text=True).stdout
        mk = re.search(r"noxpress_core_candidates'\]\['([\d.]+)'\]", t)
        return mk.group(1) if mk else ""
    if since:
        rng = f"{since}..HEAD"
        log = subprocess.run(["git", "-C", repo, "log", "--first-parent", "--format=%H %s", rng, "--", rel_core],
                             capture_output=True, text=True).stdout.split("\n")
        all_keys = {}
        for line in subprocess.run(["git", "-C", repo, "log", "--first-parent", "--format=%H", since, "--", rel_core],
                                   capture_output=True, text=True).stdout.split():
            k = key_at(line)
            if k:
                all_keys.setdefault(k, line[:7])
        for line in reversed([x for x in log if x.strip()]):
            sha, subj = line.split(" ", 1)
            after, before = key_at(sha), key_at(sha + "^1")
            if after and before and vkey(after) <= vkey(before):
                add("C5", "medium", f"commit {sha[:7]} «{subj[:70]}» changed Core without raising the key ({before} → {after})")
            elif after and after != before and after in all_keys:
                add("C5", "high", f"Core key {after} introduced twice: {all_keys[after]} and {sha[:7]}")
            if after:
                all_keys.setdefault(after, sha[:7])

    # ---------------------------------------------------------------- B
    bible = read(os.path.join(repo, "Noxpress_bible.md"))
    hm = re.search(r"^- \*\*Έκδοση:\*\*\s*([\d.]+)", bible, re.M)
    hv = hm.group(1) if hm else ""
    cl = re.findall(r"^- \*\*(1\.\d+)\*\*", bible, re.M)
    for v, n in Counter(cl).items():
        if n > 1:
            add("B1", "high", f"Bible changelog has version {v} {n} times")
    if hv in cl:
        add("B1", "high", f"Bible header version {hv} also appears as a changelog entry")
    if cl and hv and vkey(hv) <= vkey(cl[0]):
        add("B1", "high", f"Bible header version {hv} is not newer than the top changelog entry {cl[0]}")
    for a, b in zip(cl, cl[1:]):
        if vkey(a) <= vkey(b):
            add("B2", "medium", f"Bible changelog out of order: {a} before {b}")
        elif vkey(a)[1] - vkey(b)[1] > 1:
            info.append(f"Bible changelog skips {b} → {a} (numbers taken by parallel PRs; not an error)")
    if core_key and ("Core " + core_key) not in bible:
        add("B3", "medium", f"Core key {core_key} (loader.php) is not mentioned anywhere in the Bible")
    s14 = re.search(r"^## §14 .*?$(.*?)^## §15 ", bible, re.S | re.M)
    nums = [int(x) for x in re.findall(r"^(\d+)\. ", s14.group(1), re.M)] if s14 else []
    for n, k in Counter(nums).items():
        if k > 1:
            add("B4", "high", f"Bible §14.{n} exists {k} times")
    if nums and sorted(set(nums)) != list(range(1, max(nums) + 1)):
        gaps = sorted(set(range(1, max(nums) + 1)) - set(nums))
        add("B4", "low", f"Bible §14 numbering gaps: {gaps}")
    if nums and nums != sorted(nums):
        add("B4", "low", "Bible §14 rules are not in numeric order")
    s8 = re.search(r"Προτεραιότητες `admin_menu`:\*\*\s*\n\s*- (.*?)\n", bible)
    bmenu = [int(x) for x in re.findall(r"\b[A-Z]{2,4} (\d+)\b", s8.group(1))] if s8 else []
    bmenu += [int(x) for x in re.findall(r"· (\d+) «", s8.group(1))] if s8 else []
    for n, k in Counter(bmenu).items():
        if k > 1:
            add("B5", "high", f"Bible §8 menu priority {n} used {k} times")
    code_prio = {}
    for s in slugs:
        nums_s = set()
        for root, _, files in os.walk(os.path.join(pdir, s)):
            if "noxpress-core" in root:
                continue
            for f in files:
                if not f.endswith(".php"):
                    continue
                t = read(os.path.join(root, f))
                for am in re.finditer(r"add_action\(\s*'admin_menu',[^;]*?,\s*([0-9]+|self::[A-Z_]+|[A-Z_]+)\s*\)", t):
                    v = am.group(1)
                    if not v.isdigit():
                        cn = v.split("::")[-1]
                        cm2 = re.search(r"const\s+" + cn + r"\s*=\s*(\d+)", t) or \
                            re.search(r"define\(\s*'" + cn + r"',\s*(\d+)", t)
                        v = cm2.group(1) if cm2 else ""
                    if v:
                        nums_s.add(int(v))
        code_prio[s] = nums_s
    owner = {}
    for s, ns in code_prio.items():
        for n in ns:
            if n in owner and owner[n] != s:
                add("B6", "high", f"menu priority {n} used by both {owner[n]} and {s}")
            owner[n] = s
            if bmenu and n not in bmenu:
                add("B6", "medium", f"{s}: admin_menu priority {n} is not in Bible §8")
    for n in bmenu:
        if n not in owner and n != 5:
            add("B6", "low", f"Bible §8 lists menu priority {n}, but no plugin in the repo uses it")

    # ---------------------------------------------------------------- V
    r = subprocess.run(["git", "-C", repo, "ls-remote", "--tags", "origin", "nox-*"],
                       capture_output=True, text=True, timeout=120)
    if r.returncode != 0:
        add("V0", "high", "git ls-remote failed, release check skipped: " + r.stderr.strip()[:200])
        tags = {}
    else:
        tags = {}
        for ref in re.findall(r"refs/tags/nox-([a-z]{2})-(\d+\.\d+\.\d+)$", r.stdout, re.M):
            tags.setdefault(ref[0], []).append(ref[1])
    try:
        upd = json.load(open(os.path.join(repo, "updates.json"), encoding="utf-8")).get("plugins", {})
    except Exception:
        upd = {}
    for s in slugs:
        v = header(s, "Version")
        c = code_of.get(s)
        if not c or not tags:
            continue
        rel_v = sorted(tags.get(c, []), key=vkey)
        latest = rel_v[-1] if rel_v else ""
        if not latest:
            add("V1", "high", f"{s} {v}: no release at all (nox-{c}-*)")
        elif v != latest:
            if vkey(v) > vkey(latest):
                if "--pr" in sys.argv:
                    info.append(f"{s}: {latest} → {v} (released on merge)")
                else:
                    add("V1", "high", f"{s}: header {v} is newer than the newest release {latest} (not released)")
            else:
                add("V1", "medium", f"{s}: header {v} is older than the newest release {latest}")
        beta = ((upd.get(s) or {}).get("beta") or {}).get("version", "")
        if latest and beta and beta != latest:
            add("V2", "medium", f"{s}: updates.json beta {beta} differs from newest release {latest}")
        if latest and s not in upd:
            add("V2", "medium", f"{s}: missing from updates.json")

    summary = {
        "plugins": len(slugs),
        "core_key": core_key,
        "bible": hv,
        "s14_rules": max(nums) if nums else 0,
        "head": subprocess.run(["git", "-C", repo, "rev-parse", "HEAD"], capture_output=True, text=True).stdout.strip(),
        "findings": findings,
        "info": info,
    }
    sev_order = {"high": 0, "medium": 1, "low": 2}
    findings.sort(key=lambda f: (sev_order[f["severity"]], f["id"]))
    print(f"Plugins: {len(slugs)} · Core {core_key} · Bible {hv} · §14 rules: {summary['s14_rules']}")
    for i in info:
        print(f"[info] {i}")
    if not findings:
        print("No findings.")
    for f in findings:
        print(f"[{f['severity']}] {f['id']}: {f['message']}")
    if out_json:
        with open(out_json, "w", encoding="utf-8") as fh:
            json.dump(summary, fh, ensure_ascii=False, indent=1)
    return 1 if findings else 0


if __name__ == "__main__":
    try:
        sys.exit(main())
    except Exception as exc:  # the check itself broke: say so, never stay silent
        print(f"CHECK FAILED: {type(exc).__name__}: {exc}")
        sys.exit(2)
