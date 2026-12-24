# Noxpress e2e smoke tests

Playwright smoke tests of every plugin in a real shop (Bible §13 «Δοκιμές e2e»). They live in
`tests/e2e/`, outside `plugins/`, so they are never part of a plugin zip, and they change no plugin
version. CI runs them in the «E2E smoke» workflow (`.github/workflows/e2e.yml`) on every PR that
touches a plugin.

## What one run checks

Two environments, each a fresh shop (WordPress 7.2, WooCommerce 11.4.1, one simple product, a flat
rate, cash on delivery as the test payment, Greek store, euro):

| Environment | Theme | Cart and checkout |
| --- | --- | --- |
| `php7.4-storefront` | Storefront 4.6.2 | classic (shortcodes) |
| `php8.4-twentytwentyfive` | Twenty Twenty-Five | blocks |

First the **bare shop** runs with no Noxpress plugin (the baseline): what WordPress, WooCommerce and
the theme already log, print in the console or fail in axe-core is learnt and left out of every
plugin's results. Then for each plugin, starting from the same clean database:

1. **activation** on the Plugins screen (no fatal error, no «unexpected output»);
2. **admin pages**: every admin menu entry the plugin adds and the tabs of its own screens (links
   that change something, with `_wpnonce` or `action=`, are never followed), plus the product edit
   screen, products, orders, WooCommerce settings and Plugins;
3. **product, cart and checkout** as a visitor: home, shop, product page, add to cart, cart,
   checkout, place the order with cash on delivery, order received; **axe-core** (WCAG 2.1 A and AA)
   on home, shop, product, cart and checkout;
4. **order in the admin**: the orders list and the new order;
5. **deactivation**.

On every page: no new PHP error, warning, notice or deprecation in the debug log, no WordPress
critical-error page, no new console error or uncaught exception, no 5xx response. Nothing leaves the
test shop: the browser and WordPress never reach another host.

## Which plugins a PR tests

`bin/changed-plugins.py` decides, to keep CI minutes low:

- a plugin whose own files changed is tested on its own, in both environments;
- a change only to Noxpress Core (`core/` or `.github/scripts/sync-core.sh`) or only to
  these tests tests the two sentinels, Revenue Splitter and Invoice Details;
- a change to more than 8 plugins runs once with all of them active together;
- «Run workflow» on the «E2E smoke» workflow takes a list of slugs or `all`.

## Known findings

`known-issues.json` lists what already failed when the tests started (2026-12-22): one entry per
finding, by plugin, with `type` (`activation`, `php`, `console`, `http`, `a11y`, `flow`), `env`
(`*`, `storefront`, `twentytwentyfive`, `php7.4`, `php8.4`), `page`, `match` (text the message
contains) and `note`. A known finding is shown in the report but does not fail the run. Every
finding that is **not** in the list fails the run.

- A new finding is fixed in the PR that brings it. It goes into `known-issues.json` only with
  Chris's yes, with a note why.
- A known finding leaves the list in the PR that fixes it.
- axe-core findings of impact `minor` or `moderate` are reported like the others; all are checked
  against the list.

## Run locally

Needs PHP 7.4 or newer with `mysqli`, an empty MySQL or MariaDB database the tests may wipe (never a
real site's), Node 20 or newer, git, curl and unzip. `setup-site.sh` copies Noxpress Core from `core/`
into every plugin of the site, as the release does.

```sh
cd tests/e2e && npm ci && npx playwright install chromium && cd ../..
export DB_NAME=wp_e2e DB_USER=wp DB_PASS=wp NOX_E2E_THEME=storefront NOX_E2E_ENV=php-storefront
tests/e2e/bin/setup-site.sh
PHP_CLI_SERVER_WORKERS=4 php -S 127.0.0.1:8881 -t /tmp/noxpress-e2e/wordpress /tmp/noxpress-e2e/router.php &
tests/e2e/bin/run.sh revenue-splitter gift-cards
```

- `NOX_E2E_TMP` (default `/tmp/noxpress-e2e`), `NOX_E2E_URL` (default `http://127.0.0.1:8881`),
  `NOX_E2E_PHP` (PHP command for wp-cli, e.g. `docker exec -i php74 php`) and `NOX_E2E_CHROMIUM` (a
  Chromium binary of your own) change where and how it runs.
- `NOX_E2E_TOGETHER=1` activates all the given plugins together.
- `NOX_E2E_RECORD=1` never fails and writes `results/new-known-<env>.json` in the shape of
  `known-issues.json`, to review before anything goes into the list.
- Results: `results/<plugin>-<env>.jsonl` (findings), `results/<plugin>-<env>.debug.log` and
  screenshots of failed steps in `test-results/`.
