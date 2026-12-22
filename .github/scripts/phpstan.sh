#!/usr/bin/env bash
# PHPStan of the suite (workflow «PHP checks», Bible §10).
#
#   .github/scripts/phpstan.sh <qa-dir> [--generate-baseline]
#
# <qa-dir> is the Composer folder with phpstan/phpstan,
# szepeviktor/phpstan-wordpress, php-stubs/woocommerce-stubs and
# php-stubs/wp-cli-stubs. The level is in LEVEL below. Findings already
# listed in .github/phpstan/baseline.neon do not fail; anything new does.
# --generate-baseline rewrites that file (only after a change of level,
# stubs or PHPStan, never to hide a finding of new code).
set -euo pipefail

LEVEL=5
QA=${1:?qa dir}
MODE=${2:-}
ROOT=$(cd "$(dirname "$0")/../.." && pwd)
CONF=$(mktemp -d)/phpstan.neon

# The copies of Noxpress Core are identical to Revenue Splitter's (checked by
# the lint job): analyse that one only, but keep scanning all, as WordPress
# loads whichever copy is newest.
skip=$(for d in "$ROOT"/plugins/*/includes/noxpress-core; do
	[ "$d" = "$ROOT/plugins/revenue-splitter/includes/noxpress-core" ] || printf '      - %s\n' "$d"
done)

baseline=''
if [ "$MODE" != '--generate-baseline' ] && [ -f "$ROOT/.github/phpstan/baseline.neon" ]; then
	baseline="  - $ROOT/.github/phpstan/baseline.neon"
fi

cat > "$CONF" <<EOF
includes:
  - $QA/vendor/szepeviktor/phpstan-wordpress/extension.neon
$baseline
parameters:
  level: $LEVEL
  paths: [ $ROOT/plugins ]
  excludePaths:
    analyse:
      - '*/vendor/*'
$skip
  bootstrapFiles: [ $ROOT/.github/phpstan/bootstrap.php ]
  scanFiles:
    - $QA/vendor/php-stubs/woocommerce-stubs/woocommerce-stubs.php
    - $ROOT/.github/phpstan/action-scheduler-stubs.php
  scanDirectories:
    - $QA/vendor/php-stubs/wp-cli-stubs
  ignoreErrors:
    # WooCommerce e-mail templates get their variables from wc_get_template().
    - message: '#^Variable \\\$[a-z_]+ might not be defined\.\$#'
      path: '*/templates/*'
  reportUnmatchedIgnoredErrors: false
EOF

if [ "$MODE" = '--generate-baseline' ]; then
	exec "$QA/vendor/bin/phpstan" analyse -c "$CONF" --no-progress --memory-limit=2G \
		--generate-baseline "$ROOT/.github/phpstan/baseline.neon" --allow-empty-baseline
fi
exec "$QA/vendor/bin/phpstan" analyse -c "$CONF" --no-progress --memory-limit=2G --error-format=table
