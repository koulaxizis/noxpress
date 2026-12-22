#!/usr/bin/env node
// Summary of an e2e smoke run (Markdown, for the GitHub step summary) and
// new-known.json: the run's new findings in the shape of known-issues.json,
// for a reviewed update of the known list (Bible §13 «Δοκιμές e2e»).
//
//   node bin/report.js <results dir> <env>
'use strict';

const fs = require('fs');
const path = require('path');

const [dir, env] = process.argv.slice(2);
const files = fs.readdirSync(dir).filter((f) => f.endsWith(`-${env}.jsonl`) && !f.startsWith('baseline-'));
const out = [`### E2E smoke: ${env}`, '', '| Plugin | New | Known |', '| --- | --- | --- |'];
const details = [];
const proposal = {};
for (const file of files.sort()) {
  const label = file.slice(0, -(`-${env}.jsonl`.length));
  const rows = fs.readFileSync(path.join(dir, file), 'utf8').split('\n').filter(Boolean).map((l) => JSON.parse(l));
  const fresh = rows.filter((r) => !r.known);
  out.push(`| ${label} | ${fresh.length ? `**${fresh.length}**` : 0} | ${rows.length - fresh.length} |`);
  for (const r of fresh) {
    details.push(`- **${label}** · ${r.step} · ${r.type} · ${r.page}: ${r.message.replace(/\|/g, '\\|').replace(/\s+/g, ' ').slice(0, 300)}`);
    for (const slug of label.split('+')) {
      (proposal[slug] = proposal[slug] || []).push({
        type: r.type,
        env,
        page: r.page,
        match: r.type === 'a11y' ? r.message.replace(/ \[[a-z]+\] /, ' ').slice(0, 120) : r.message.replace(/ in \/\S+ on line \d+.*$/, '').slice(0, 160),
        note: 'Existing finding recorded by the first e2e run (2026-12-22).',
      });
    }
  }
}
// Files that list no finding at all are plugins that passed cleanly.
const listed = new Set(files.map((f) => f.slice(0, -(`-${env}.jsonl`.length))));
if (!files.length) out.push('| (no findings in any plugin) | 0 | 0 |');
console.log([...out, '', ...(details.length ? ['New findings:', '', ...details] : ['No new findings.'])].join('\n'));
fs.writeFileSync(path.join(dir, `new-known-${env}.json`), JSON.stringify(proposal, null, 2));
void listed;
