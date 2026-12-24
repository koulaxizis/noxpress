# Noxpress tests

PHPUnit tests for the money and access logic of the Tier 1 plugins (Bible §13 «Αυτόματα tests»).
They live outside `plugins/`, so they are never part of a plugin zip.

The Playwright smoke tests of every plugin in a real shop (activation, admin pages, cart, checkout,
axe-core) are in [`e2e/`](e2e/README.md) (Bible §13 «Δοκιμές e2e»).

| Suite | What it covers |
| --- | --- |
| `core-updater` | Signed update list (sig3, sig2), rollback, package sha256 and signature, public URLs, one mode per plugin and the error-log reader of the hub's suite status (Bible §16) |
| `revenue-splitter` | Split percentages, ledger entries, VAT, refunds, periods, payable totals |
| `discount-rules` | Rule validation, best price, tiers, buy X pay Y, scopes, schedule, fixed book price floor, order cap |
| `gift-cards` | Codes, issue, balances, refunds, locking on a broken invariant, append-only ledger |
| `login-guard` | TOTP (RFC 6238), two-factor codes, IP and account lockouts, IPv6 /64 |
| `magic-login` | Tokens, expiry, single use, staff refusal, rate limits, forwarded headers |
| `site-bridge` | Read-only SQL checks, secret and personal-data masks, what tools may write, audit rows, connections that end with their administrator |

## Run locally

Needs PHP 7.4 or newer with `mysqli` and `sodium`, Composer, git, curl, unzip and a MySQL or MariaDB
database that the tests may empty (never a real site's database).

```sh
cd tests && composer install && cd ..
.github/scripts/sync-core.sh                       # Noxpress Core from core/ into every plugin
tests/bin/install.sh wp_tests wp wp 127.0.0.1      # WordPress 7.2 + WooCommerce 11.4.1 from GitHub
tests/vendor/bin/phpunit -c tests/phpunit.xml.dist # all suites
tests/vendor/bin/phpunit -c tests/phpunit.xml.dist --testsuite gift-cards
```

`WP_VERSION`, `WC_VERSION` and `NOX_TESTS_TMP` (default `/tmp/noxpress-tests`) change what
`install.sh` downloads and where; pass the same `NOX_TESTS_TMP` to PHPUnit. Noxpress Core lives once,
in `core/`, and its copies in the plugins are not in git: run `sync-core.sh` again after a change there.

## Rules

- A change to the money or access logic of these plugins comes with a test in the same PR.
- A known bug that is not fixed in the same PR is a test that calls `markTestIncomplete()`. It
  becomes a normal test with the fix. Tests are never skipped or removed to make a check pass.
