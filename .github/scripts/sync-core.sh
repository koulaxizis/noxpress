#!/usr/bin/env bash
# Copies Noxpress Core (Bible §16) from core/, its only source in the repo,
# into includes/noxpress-core/ of every suite plugin. The copies are not in
# git (.gitignore): run this after a clone or a change in core/, before
# loading the plugins (tests, a local site) and before building a zip. The
# release workflow runs it, so every zip still carries its own copy and sites
# see no difference.
#
#   .github/scripts/sync-core.sh            into plugins/*/ of this repo
#   .github/scripts/sync-core.sh <dir>      into <dir>/<slug>/ for every suite
#                                           plugin folder found there (e.g. the
#                                           wp-content/plugins of a test site)
#
# A change in core/ bumps the version key in core/loader.php.
set -euo pipefail
root=$(cd "$(dirname "$0")/../.." && pwd)
target=${1:-$root/plugins}
target=$(cd "$target" && pwd)
cd "$root"
src=core
[ -f "$src/loader.php" ] || { echo "core/loader.php is missing" >&2; exit 1; }
n=0
for d in plugins/*/; do
  slug=$(basename "$d")
  [ -f "plugins/$slug/$slug.php" ] || continue
  [ -d "$target/$slug" ] || continue
  rm -rf "$target/$slug/includes/noxpress-core"
  mkdir -p "$target/$slug/includes"
  cp -R "$src" "$target/$slug/includes/noxpress-core"
  n=$((n + 1))
done
echo "Noxpress Core $(grep -oE "candidates'\]\['[0-9.]+'" "$src/loader.php" | grep -oE '[0-9]+\.[0-9]+\.[0-9]+') copied into $n plugins"
