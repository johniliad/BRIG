import { execFileSync } from 'node:child_process';
import { readFileSync } from 'node:fs';

const patterns = [
  ['Google API key', /AIza[0-9A-Za-z_-]{35}/],
  ['Groq API key', /gsk_[A-Za-z0-9]{20,}/],
  ['OpenRouter API key', /sk-or-v1-[0-9a-f]{32,}/],
  ['private key block', /-----BEGIN (?:RSA |EC |OPENSSH |DSA )?PRIVATE KEY-----/],
];

let files;
try {
  files = execFileSync('git', ['ls-files', '-co', '--exclude-standard'], { encoding: 'utf8' }).split(/\r?\n/).filter(Boolean);
} catch {
  console.error('[check-secrets] unable to list tracked files with git');
  process.exit(1);
}

const failures = [];
for (const file of files) {
  let text;
  try {
    text = readFileSync(file, 'utf8');
  } catch {
    continue;
  }
  for (const [label, pattern] of patterns) {
    if (pattern.test(text)) failures.push(`${file}: possible ${label}`);
  }
}

if (failures.length) {
  console.error('[check-secrets] potential secrets committed:');
  for (const failure of failures) console.error(`  ${failure}`);
  process.exit(1);
}
console.log(`[check-secrets] OK — scanned ${files.length} tracked files`);
