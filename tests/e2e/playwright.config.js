// Playwright settings for the Noxpress e2e smoke tests (Bible §13 «Δοκιμές e2e»).
// The shop is built by bin/setup-site.sh and the run is driven by bin/run.sh.
'use strict';

const path = require('path');
const { defineConfig } = require('@playwright/test');

const TMP = process.env.NOX_E2E_TMP || '/tmp/noxpress-e2e';

module.exports = defineConfig({
  testDir: path.join(__dirname, 'specs'),
  // One shop, one plugin at a time: the steps run in order and never in parallel.
  workers: 1,
  fullyParallel: false,
  retries: 0,
  timeout: 180000,
  expect: { timeout: 15000 },
  reporter: [['list']],
  outputDir: path.join(TMP, 'test-results'),
  globalSetup: require.resolve('./lib/login.js'),
  use: {
    baseURL: process.env.NOX_E2E_URL || 'http://127.0.0.1:8881',
    storageState: path.join(TMP, 'admin.json'),
    locale: 'en-GB',
    viewport: { width: 1280, height: 900 },
    navigationTimeout: 60000,
    actionTimeout: 15000,
    screenshot: 'only-on-failure',
    trace: 'off',
    video: 'off',
    launchOptions: process.env.NOX_E2E_CHROMIUM ? { executablePath: process.env.NOX_E2E_CHROMIUM } : {},
  },
});
