// Logs in as the test administrator once per run and keeps the cookies.
'use strict';

const path = require('path');
const { chromium } = require('@playwright/test');

module.exports = async (config) => {
  const { baseURL, launchOptions } = config.projects[0].use;
  const TMP = process.env.NOX_E2E_TMP || '/tmp/noxpress-e2e';
  const browser = await chromium.launch(launchOptions);
  const page = await browser.newPage({ baseURL });
  await page.goto('/wp-login.php');
  await page.fill('#user_login', 'admin');
  await page.fill('#user_pass', 'admin');
  await Promise.all([page.waitForURL(/wp-admin/), page.click('#wp-submit')]);
  await page.context().storageState({ path: path.join(TMP, 'admin.json') });
  await browser.close();
};
