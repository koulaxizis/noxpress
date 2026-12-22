// Watches one browser page while a smoke test runs and collects findings:
// PHP errors (new lines in the debug log), console errors, broken responses and
// accessibility violations. A finding that the bare shop (no Noxpress plugin)
// also has is part of WordPress, WooCommerce or the theme and is left out.
'use strict';

const fs = require('fs');
const path = require('path');

const TMP = process.env.NOX_E2E_TMP || '/tmp/noxpress-e2e';
const LOG = path.join(TMP, 'debug.log');
const BASELINE_FILE = path.join(TMP, 'baseline.json');
const IS_BASELINE = process.env.NOX_E2E_BASELINE === '1';

function readJson(file, fallback) {
  try {
    return JSON.parse(fs.readFileSync(file, 'utf8'));
  } catch (e) {
    return fallback;
  }
}

const site = readJson(path.join(TMP, 'site.json'), {});
const baseline = IS_BASELINE ? { php: [], console: [], a11y: [], menu: [] } : readJson(BASELINE_FILE, null);
if (!baseline) {
  throw new Error(`No ${BASELINE_FILE}: run the baseline (no plugin) first, see tests/e2e/README.md`);
}

// Dates, ids, nonces, ports and query strings change between runs: drop them,
// so one message means the same thing in the baseline and in a plugin run.
function normalize(text) {
  return String(text)
    .replace(/^\[[^\]]+\]\s*/, '')
    .replace(/https?:\/\/[^/\s"']+/g, '')
    .replace(/([?&])(_wpnonce|ver|_|nonce|t)=[^&\s"']+/g, '$1$2=*')
    .replace(/\b\d{2,}\b/g, 'N')
    .replace(/\s+/g, ' ')
    .trim()
    .slice(0, 400);
}

function logSize() {
  try {
    return fs.statSync(LOG).size;
  } catch (e) {
    return 0;
  }
}

function readLogFrom(offset) {
  const size = logSize();
  if (size <= offset) return { lines: [], offset: size };
  const fd = fs.openSync(LOG, 'r');
  const buf = Buffer.alloc(size - offset);
  fs.readSync(fd, buf, 0, buf.length, offset);
  fs.closeSync(fd);
  // A PHP log entry starts with "[date]"; stack traces continue on the next lines.
  const entries = [];
  for (const line of buf.toString('utf8').split('\n')) {
    if (/^\[[^\]]+\]/.test(line)) entries.push(line);
    else if (entries.length && line.trim()) entries[entries.length - 1] += ' ' + line.trim();
  }
  return { lines: entries, offset: size };
}

// Browser noise that is no page's fault: a view transition cut short by the next
// navigation of the test itself.
const NOISE = [/Transition was aborted because of invalid state/];

class Watch {
  constructor(label) {
    this.label = label;
    this.findings = [];
    this.offset = logSize();
    this.where = 'start';
    this.seen = new Set();
  }

  add(type, message, where) {
    if (type === 'console' && NOISE.some((re) => re.test(message))) return;
    const page = where || this.where;
    const key = `${type}|${page}|${normalize(message)}`;
    if (this.seen.has(key)) return;
    this.seen.add(key);
    this.findings.push({ type, page, message: String(message).slice(0, 600) });
  }

  // Console errors and uncaught exceptions of one browser page.
  attach(page) {
    // Nothing outside the test shop is fetched: the same in CI and locally.
    const base = process.env.NOX_E2E_URL || 'http://127.0.0.1:8881';
    page.route((url) => !url.href.startsWith(base) && !url.href.startsWith('data:'), (route) => route.abort());
    page.on('console', (msg) => {
      if (msg.type() !== 'error') return;
      const loc = msg.location();
      const text = msg.text() + (loc && loc.url ? ` (${loc.url.replace(/^https?:\/\/[^/]+/, '')})` : '');
      if (!baseline.console.includes(normalize(text))) this.add('console', text);
    });
    page.on('pageerror', (err) => {
      const text = `Uncaught ${err.name}: ${err.message}`;
      if (!baseline.console.includes(normalize(text))) this.add('console', text);
    });
    page.on('response', (res) => {
      const url = res.url();
      if (res.status() >= 500 && url.startsWith(process.env.NOX_E2E_URL || 'http://127.0.0.1')) {
        this.add('http', `${res.status()} ${url.replace(/^https?:\/\/[^/]+/, '')}`);
      }
    });
    return this;
  }

  // New PHP log lines since the last call, charged to the page just visited.
  php() {
    const { lines, offset } = readLogFrom(this.offset);
    this.offset = offset;
    for (const line of lines) {
      if (!baseline.php.includes(normalize(line))) this.add('php', line.replace(/^\[[^\]]+\]\s*/, ''));
    }
  }

  // The HTML WordPress sends for a fatal error, even with WP_DEBUG_DISPLAY off.
  async page(page, where) {
    this.where = where;
    const html = await page.content().catch(() => '');
    if (/There has been a critical error on this website|wp-die-message.*critical error/i.test(html)) {
      this.add('php', 'WordPress critical error page');
    }
    if (/<b>(Fatal error|Parse error|Warning|Notice|Deprecated)<\/b>:/i.test(html)) {
      const m = html.match(/<b>(Fatal error|Parse error|Warning|Notice|Deprecated)<\/b>:([^<]{0,300})/i);
      this.add('php', `${m[1]} printed in the page:${m[2]}`);
    }
    this.php();
  }

  // axe-core on one visitor page (WCAG 2.1 A and AA).
  async a11y(page, where) {
    const { default: AxeBuilder } = require('@axe-core/playwright');
    const result = await new AxeBuilder({ page })
      .withTags(['wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa'])
      .analyze();
    for (const v of result.violations) {
      for (const node of v.nodes) {
        const html = node.html.replace(/\s+/g, ' ').slice(0, 160);
        const msg = `${v.id} [${v.impact}] ${html}`;
        if (!baseline.a11y.includes(`${where}|${normalize(msg)}`)) {
          this.add('a11y', msg, where);
        }
      }
    }
  }
}

module.exports = { Watch, normalize, site, baseline, readJson, TMP, BASELINE_FILE, IS_BASELINE };
