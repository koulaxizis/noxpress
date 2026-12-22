// Known findings (tests/e2e/known-issues.json): problems that already existed
// when the smoke tests started (Bible §13 «Δοκιμές e2e»). A known finding is
// shown in the report but does not fail the run; a new one fails it.
'use strict';

const fs = require('fs');
const path = require('path');

const FILE = path.join(__dirname, '..', 'known-issues.json');
const known = JSON.parse(fs.readFileSync(FILE, 'utf8'));

// env is e.g. "php7.4-storefront"; an entry's env may be "*", "storefront",
// "twentytwentyfive", "php7.4" or "php8.4".
function envMatches(entryEnv, env) {
  if (!entryEnv || entryEnv === '*') return true;
  return env.split('-').includes(entryEnv) || entryEnv === env;
}

function matchKnown(finding, slugs, env) {
  for (const slug of slugs) {
    for (const entry of known[slug] || []) {
      if (entry.type !== finding.type) continue;
      if (!envMatches(entry.env, env)) continue;
      if (entry.page && entry.page !== finding.page) continue;
      if (entry.match && !finding.message.includes(entry.match)) continue;
      return entry;
    }
  }
  return null;
}

module.exports = { matchKnown, known };
