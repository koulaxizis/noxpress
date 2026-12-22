#!/usr/bin/env bash
# Runs the e2e smoke tests (Bible §13 «Δοκιμές e2e») against the shop that
# setup-site.sh built and that a PHP server already serves at NOX_E2E_URL.
#
#   tests/e2e/bin/run.sh <slug> [<slug> ...]     one plugin at a time, each from a clean shop
#   NOX_E2E_TOGETHER=1 tests/e2e/bin/run.sh ...   all the given plugins active together
#
# First it runs the bare shop (no Noxpress plugin) to learn what WordPress,
# WooCommerce and the theme already report, then each plugin. Same environment
# as setup-site.sh, plus NOX_E2E_ENV (label, e.g. php7.4-storefront).
# Exit code 1 when any plugin has a new finding.
set -uo pipefail

HERE=$(cd "$(dirname "$0")" && pwd)
E2E=$(cd "$HERE/.." && pwd)
TMP=${NOX_E2E_TMP:-/tmp/noxpress-e2e}
PHP=${NOX_E2E_PHP:-php}
export NOX_E2E_TMP="$TMP" NOX_E2E_ENV=${NOX_E2E_ENV:-local}
WP_DIR="$TMP/wordpress"
wp() { $PHP "$TMP/wp-cli.phar" --path="$WP_DIR" --allow-root "$@"; }

[ $# -gt 0 ] || { echo "Usage: run.sh <slug> [<slug> ...]"; exit 2; }
for slug in "$@"; do
	[ -f "$WP_DIR/wp-content/plugins/$slug/$slug.php" ] || { echo "Unknown plugin: $slug"; exit 2; }
done

mkdir -p "$TMP/results"
rm -f "$TMP/results/"*"-$NOX_E2E_ENV.jsonl"
cd "$E2E"

wp eval-file "$HERE/db-snapshot.php" save >/dev/null || exit 1
: > "$TMP/debug.log"
echo "::group::Baseline (no Noxpress plugin, $NOX_E2E_ENV)"
NOX_E2E_BASELINE=1 NOX_E2E_PLUGINS= npx playwright test || { echo "The bare shop failed: the test site is broken, not a plugin."; exit 1; }
echo "::endgroup::"

fail=0
one() {
	wp eval-file "$HERE/db-snapshot.php" restore >/dev/null || return 1
	: > "$TMP/debug.log"
	echo "::group::$1 ($NOX_E2E_ENV)"
	NOX_E2E_BASELINE= NOX_E2E_PLUGINS="$1" npx playwright test
	local rc=$?
	echo "::endgroup::"
	cp "$TMP/debug.log" "$TMP/results/${1//,/+}-$NOX_E2E_ENV.debug.log" 2>/dev/null
	return $rc
}
if [ "${NOX_E2E_TOGETHER:-}" = 1 ]; then
	one "$(IFS=,; echo "$*")" || fail=1
else
	for slug in "$@"; do one "$slug" || fail=1; done
fi
wp eval-file "$HERE/db-snapshot.php" restore >/dev/null

node "$HERE/report.js" "$TMP/results" "$NOX_E2E_ENV"
exit $fail
