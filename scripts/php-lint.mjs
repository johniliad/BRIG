import { execFileSync } from 'node:child_process';
import { readdirSync, statSync } from 'node:fs';
import { join } from 'node:path';

const roots = ['api', 'tests'];
const excluded = new Set(['vendor', 'storage']);
const files = [];

function walk(dir) {
  for (const entry of readdirSync(dir)) {
    if (excluded.has(entry)) continue;
    const path = join(dir, entry);
    const stat = statSync(path);
    if (stat.isDirectory()) walk(path);
    else if (entry.endsWith('.php')) files.push(path);
  }
}

for (const root of roots) walk(root);
for (const file of files) {
  execFileSync('php', ['-l', file], { stdio: ['ignore', 'ignore', 'pipe'] });
}
console.log(`[php-lint] OK — ${files.length} PHP files`);
