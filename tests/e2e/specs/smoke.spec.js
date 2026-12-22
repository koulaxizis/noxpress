// Smoke test of one Noxpress plugin (or several together) in a real shop
// (Bible §13 «Δοκιμές e2e»): activation, every admin page it adds, the product
// page, cart and checkout with the test payment, the order in the admin and
// deactivation, with no new PHP error, console error or broken response, and
// axe-core on the visitor pages.
//
// NOX_E2E_PLUGINS  comma-separated slugs (empty in the baseline run)
// NOX_E2E_ENV      label such as php7.4-storefront
// NOX_E2E_BASELINE 1: the bare shop, records what WordPress/WooCommerce/theme already do
// NOX_E2E_RECORD   1: never fail, write every unknown finding (to build known-issues.json)
'use strict';

const fs = require('fs');
const path = require('path');
const { test, expect } = require('@playwright/test');
const { Watch, normalize, site, TMP, BASELINE_FILE, IS_BASELINE } = require('../lib/watch');
const { matchKnown } = require('../lib/known');

const SLUGS = (process.env.NOX_E2E_PLUGINS || '').split(',').map((s) => s.trim()).filter(Boolean);
const ENV = process.env.NOX_E2E_ENV || 'local';
const RECORD = process.env.NOX_E2E_RECORD === '1';
// The same file label as run.sh: too many slugs for a file name become a count.
const JOINED = SLUGS.join('+');
const LABEL = IS_BASELINE ? 'baseline' : JOINED.length > 120 ? `together-${SLUGS.length}-plugins` : JOINED;
const RESULTS = path.join(TMP, 'results');
const all = [];
const menuSeen = [];

// Links that change something are never followed by a smoke test.
const UNSAFE = /_wpnonce|[?&](action|doaction|delete|trash|export|download|run|reset|purge|flush)=|logout|customize\.php|site-editor\.php|plugin-install|theme-install|update-core|wc-addons|wc-admin&path=%2Fextensions/i;

test.describe.configure({ mode: 'default' });

// Findings are written at once: a failed test restarts the browser worker.
function done(watch) {
  fs.mkdirSync(RESULTS, { recursive: true });
  for (const f of watch.findings) {
    const entry = IS_BASELINE ? null : matchKnown(f, SLUGS, ENV);
    const row = { ...f, step: watch.label, known: entry ? entry.note || true : false };
    all.push(row);
    fs.appendFileSync(path.join(RESULTS, `${LABEL}-${ENV}.jsonl`), JSON.stringify(row) + '\n');
  }
  if (IS_BASELINE) {
    // The bare shop must buy cleanly, or the test site itself is broken.
    const broken = watch.findings.filter((f) => f.type === 'flow' || f.type === 'http');
    expect(broken, 'The bare shop (no Noxpress plugin) failed').toEqual([]);
    return;
  }
  if (RECORD) return;
  const fresh = watch.findings.filter((f) => !matchKnown(f, SLUGS, ENV));
  const text = fresh.map((f) => `- [${f.type}] ${f.page}: ${f.message}`).join('\n');
  expect(fresh, `New findings in «${watch.label}» (fix them; see tests/e2e/README.md):\n${text}`).toEqual([]);
}

async function visit(page, watch, url, where) {
  let res;
  watch.where = where;
  try {
    res = await page.goto(url, { waitUntil: 'load' });
  } catch (e) {
    watch.add('flow', `Could not open ${url}: ${e.message.split('\n')[0]}`, where);
    return null;
  }
  await page.waitForTimeout(400);
  if (res && res.status() >= 400 && res.status() !== 404) watch.add('http', `${res.status()} ${url}`, where);
  await watch.page(page, where);
  return res;
}

function rel(href) {
  return href.replace(/^https?:\/\/[^/]+/, '').replace(/#.*$/, '');
}

test.afterAll(async () => {
  fs.mkdirSync(RESULTS, { recursive: true });
  if (IS_BASELINE) {
    const base = { php: [], console: [], a11y: [], menu: menuSeen };
    for (const f of all) {
      if (f.type === 'php') base.php.push(normalize(f.message));
      else if (f.type === 'console') base.console.push(normalize(f.message));
      else if (f.type === 'a11y') base.a11y.push(`${f.page}|${normalize(f.message)}`);
    }
    fs.writeFileSync(BASELINE_FILE, JSON.stringify(base, null, 1));
  }
});

test('activation', async ({ page }) => {
  test.skip(IS_BASELINE, 'baseline: no plugin');
  const watch = new Watch('activation').attach(page);
  for (const slug of SLUGS) {
    await visit(page, watch, '/wp-admin/plugins.php', 'plugins');
    const link = page.locator(`#activate-${slug}`);
    if (!(await link.count())) {
      watch.add('activation', `${slug}: no Activate link on the Plugins screen`, 'plugins');
      continue;
    }
    await Promise.all([page.waitForLoadState('load'), link.click()]);
    await page.waitForURL(/plugins\.php/, { timeout: 60000 }).catch(() => {});
    await watch.page(page, 'plugins');
    const body = (await page.locator('#wpbody-content').innerText().catch(() => '')) || '';
    if (/unexpected output during activation/i.test(body)) {
      watch.add('activation', `${slug}: ${body.match(/[^\n]*unexpected output[^\n]*/i)[0]}`, 'plugins');
    }
    if (/could not be activated because it triggered a fatal error|Plugin could not be activated/i.test(body)) {
      watch.add('activation', `${slug}: could not be activated`, 'plugins');
    }
    if (!(await page.locator(`#deactivate-${slug}`).count())) {
      watch.add('activation', `${slug}: not active after Activate`, 'plugins');
    }
  }
  done(watch);
});

test('admin pages', async ({ page }) => {
  test.setTimeout(600000);
  const watch = new Watch('admin pages').attach(page);
  await visit(page, watch, '/wp-admin/', 'dashboard');
  const menu = await page.$$eval('#adminmenu a[href]', (as) => as.map((a) => a.getAttribute('href')));
  const norm = [...new Set(menu.map((h) => (h.startsWith('http') ? rel(h) : h.replace(/^\/?(wp-admin\/)?/, ''))))];
  if (IS_BASELINE) menuSeen.push(...norm);
  const { baseline } = require('../lib/watch');
  const pages = IS_BASELINE ? [] : norm.filter((h) => !baseline.menu.includes(h) && !UNSAFE.test(h));
  // Screens of WooCommerce that suite plugins often extend.
  const fixed = [
    ['product edit', `post.php?post=${site.product_id}&action=edit`],
    ['products', 'edit.php?post_type=product'],
    ['orders', 'admin.php?page=wc-orders'],
    ['wc settings', 'admin.php?page=wc-settings'],
    ['plugins', 'plugins.php'],
  ];
  const queue = [...pages.map((h) => [h, h]), ...fixed];
  const visited = new Set();
  while (queue.length) {
    const [where, href] = queue.shift();
    if (visited.has(href) || visited.size > 80) continue;
    visited.add(href);
    const res = await visit(page, watch, href.startsWith('/') ? href : `/wp-admin/${href}`, where);
    if (!res) continue;
    // Tabs of the plugin's own screens (same ?page=), never action links.
    const m = href.match(/[?&]page=([^&]+)/);
    if (!m || !pages.includes(where)) continue;
    const tabs = await page.$$eval('#wpbody-content a[href]', (as) => as.map((a) => a.href)).catch(() => []);
    let added = 0;
    for (const t of tabs) {
      const r = rel(t).replace(/^\/wp-admin\//, '');
      if (!r.startsWith('admin.php?') || !r.includes(`page=${m[1]}`) || r === href || UNSAFE.test(r)) continue;
      if (!/[?&](tab|section|view|sub)=/.test(r) || visited.has(r) || added >= 15) continue;
      queue.push([`${where} › ${r.match(/[?&](tab|section|view|sub)=([^&]+)/)[2]}`, r]);
      added++;
    }
  }
  done(watch);
});

test('product, cart and checkout', async ({ browser }) => {
  const context = await browser.newContext({ storageState: { cookies: [], origins: [] } });
  const page = await context.newPage();
  const watch = new Watch('product, cart and checkout').attach(page);
  try {
    await visit(page, watch, '/', 'home');
    await watch.a11y(page, 'home');
    await visit(page, watch, site.shop_url, 'shop');
    await watch.a11y(page, 'shop');
    await visit(page, watch, site.product_url, 'product');
    await watch.a11y(page, 'product');

    watch.where = 'product';
    const add = page.locator('.single_add_to_cart_button, button[name="add-to-cart"]').first();
    await add.click();
    await page.waitForLoadState('load');
    await page.waitForTimeout(800);
    await watch.page(page, 'product');

    await visit(page, watch, site.cart_url, 'cart');
    await expect(page.getByText('Noxpress test product').first()).toBeVisible();
    await watch.a11y(page, 'cart');

    await visit(page, watch, site.checkout_url, 'checkout');
    if (site.checkout === 'classic') await classicCheckout(page);
    else await blockCheckout(page);
    await watch.a11y(page, 'checkout');

    const place = site.checkout === 'classic'
      ? page.locator('#place_order')
      : page.locator('.wc-block-components-checkout-place-order-button');
    await place.click();
    await page.waitForURL(/order-received/, { timeout: 60000 });
    await page.waitForTimeout(500);
    await watch.page(page, 'order received');
    await expect(page.locator('.woocommerce-order-overview, .wc-block-order-confirmation-summary, .woocommerce-thankyou-order-received').first()).toBeVisible();
  } catch (e) {
    const notice = await page.locator('.woocommerce-error, .wc-block-components-notice-banner.is-error, .wc-block-components-validation-error').allInnerTexts().catch(() => []);
    watch.add('flow', `${e.message.split('\n')[0]}${notice.length ? ` | ${notice.join(' / ').replace(/\s+/g, ' ')}` : ''}`);
  }
  await watch.page(page, watch.where);
  await context.close();
  done(watch);
});

async function classicCheckout(page) {
  await page.locator('#billing_first_name').waitFor();
  await page.fill('#billing_first_name', 'Maria');
  await page.fill('#billing_last_name', 'Papadopoulou');
  await page.selectOption('#billing_country', 'GR').catch(() => {});
  await page.fill('#billing_address_1', 'Odos Ermou 10');
  await page.fill('#billing_city', 'Athina');
  if (await page.locator('select#billing_state').count()) await page.selectOption('#billing_state', 'I');
  await page.fill('#billing_postcode', '10563');
  if (await page.locator('#billing_phone').count()) await page.fill('#billing_phone', '2101234567');
  await page.fill('#billing_email', 'maria@example.org');
  await page.waitForTimeout(1500); // update_order_review
  await page.locator('.blockUI').first().waitFor({ state: 'detached', timeout: 30000 }).catch(() => {});
  const cod = page.locator('#payment_method_cod');
  if (await cod.count()) await cod.check({ force: true });
  const terms = page.locator('#terms');
  if (await terms.count()) await terms.check({ force: true });
}

async function blockCheckout(page) {
  await page.locator('#email').waitFor();
  await page.locator('#email').fill('maria@example.org');
  const country = page.locator('#shipping-country, #billing-country').first();
  if (await country.count()) await country.selectOption('GR').catch(() => {});
  await page.locator('#shipping-first_name, #billing-first_name').first().fill('Maria');
  await page.locator('#shipping-last_name, #billing-last_name').first().fill('Papadopoulou');
  await page.locator('#shipping-address_1, #billing-address_1').first().fill('Odos Ermou 10');
  await page.locator('#shipping-city, #billing-city').first().fill('Athina');
  const state = page.locator('select#shipping-state, select#billing-state').first();
  if (await state.count()) await state.selectOption('I').catch(() => {});
  await page.locator('#shipping-postcode, #billing-postcode').first().fill('10563');
  const phone = page.locator('#shipping-phone, #billing-phone').first();
  if (await phone.count()) await phone.fill('2101234567');
  await page.waitForTimeout(1500);
  const cod = page.locator('#radio-control-wc-payment-method-options-cod');
  if (await cod.count()) await cod.check({ force: true });
  const terms = page.locator('.wc-block-checkout__terms input[type="checkbox"]');
  if (await terms.count()) await terms.check({ force: true });
  await page.waitForTimeout(800);
}

test('order in the admin', async ({ page }) => {
  const watch = new Watch('order in the admin').attach(page);
  await visit(page, watch, '/wp-admin/admin.php?page=wc-orders', 'orders');
  const first = page.locator('#the-list tr a.order-view').first();
  if (await first.count()) {
    const href = await first.getAttribute('href');
    await visit(page, watch, href, 'order edit');
  } else if (!IS_BASELINE) {
    watch.add('flow', 'No order in the orders list after checkout', 'orders');
  }
  done(watch);
});

test('deactivation', async ({ page }) => {
  test.skip(IS_BASELINE, 'baseline: no plugin');
  const watch = new Watch('deactivation').attach(page);
  for (const slug of SLUGS) {
    await visit(page, watch, '/wp-admin/plugins.php', 'plugins');
    const link = page.locator(`#deactivate-${slug}`);
    if (!(await link.count())) continue;
    await Promise.all([page.waitForLoadState('load'), link.click()]);
    await page.waitForURL(/plugins\.php/, { timeout: 60000 }).catch(() => {});
    await watch.page(page, 'plugins');
    if (!(await page.locator(`#activate-${slug}`).count())) {
      watch.add('activation', `${slug}: still active after Deactivate`, 'plugins');
    }
  }
  done(watch);
});
