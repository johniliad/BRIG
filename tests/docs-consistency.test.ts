import { describe, expect, it } from 'vitest';
import { readFileSync } from 'node:fs';
import { dirname, join } from 'node:path';
import { fileURLToPath } from 'node:url';
import { METRICS } from '../src/data/library';
import { RELATIONSHIP_RULES } from '../src/data/relationships';
import { STORY_RULES } from '../src/engine/storyline';
import { APP_BUILD } from '../src/data/demo';
import { stepFromParts } from '../src/services/routing';
import pkg from '../package.json';

const root = dirname(dirname(fileURLToPath(import.meta.url)));
const read = (path: string) => readFileSync(join(root, path), 'utf8');

describe('documentation consistency with the implementation', () => {
  it('documents the actual knowledge-base and rule counts', () => {
    const readme = read('README.md');
    const metricDoc = read('docs/metric-library.md');
    expect(METRICS.length).toBe(120);
    expect(RELATIONSHIP_RULES.length).toBe(53);
    expect(STORY_RULES.length).toBe(31);
    expect(readme).toContain(`${METRICS.length}-metric knowledge base`);
    expect(readme).toContain(`${RELATIONSHIP_RULES.length} relationship heuristics`);
    expect(readme).toContain(`${STORY_RULES.length} story rules`);
    expect(metricDoc).toContain(`**${METRICS.length} metrics** across 12 categories`);
  });

  it('documents the implemented AI evidence and numeric-validation boundary', () => {
    const combined = [
      read('README.md'),
      read('SECURITY.md'),
      read('docs/deployment.md'),
      read('docs/methodology.md'),
      read('src/pages/AboutPage.tsx'),
      read('src/pages/MethodologyPage.tsx'),
    ].join('\n');
    expect(combined).toContain('deterministic evidence sent to the provider');
    expect(combined).not.toContain('numeric fact-checking against the approved numbers');
    expect(combined).not.toContain('numbers must match approved numbers');
    expect(combined).not.toContain('every significant number must match an approved number');
    expect(combined).not.toContain('fact-checked against the approved numbers');
    expect(combined).not.toContain('confidence requirements');
  });

  it('keeps the README scripts table aligned with package.json', () => {
    const readme = read('README.md');
    for (const script of ['dev', 'build', 'test', 'typecheck', 'test:php:core', 'test:php:syntax', 'check:secrets', 'build:library', 'export:seed', 'secret:new', 'deploy:package']) {
      expect(pkg.scripts[script], script).toBeTruthy();
      const documented = script === 'test' ? 'npm test' : `npm run ${script}`;
      expect(readme, script).toContain(`\`${documented}\``);
    }
  });

  it('documents the complete deployment package shape', () => {
    const guide = read('docs/deployment.md');
    for (const required of ['├── img/', 'ai/  llm/  reports/  lib/  tools/', 'analyse.php', 'THIRD-PARTY-NOTICES.txt']) {
      expect(guide).toContain(required);
    }
    expect(guide).not.toContain('8.1+ minimum');
    expect(guide).not.toContain('400 tokens were issued to you');
  });

  it('documents nuanced private-mode transmission and local-draft behaviour', () => {
    const readme = read('README.md');
    const security = read('SECURITY.md');
    const deployment = read('docs/deployment.md');
    const about = read('src/pages/AboutPage.tsx');
    const combined = [readme, security, deployment, about, read('src/pages/Landing.tsx'), read('src/pages/MethodologyPage.tsx'), read('src/App.tsx')].join('\n');

    expect(readme).toContain('no metric values are transmitted automatically');
    expect(readme).toContain('A resumable working draft is stored locally');
    expect(security).toContain('Server save/PDF remains a separately disclosed explicit action');
    expect(deployment).toContain('no metric data is transmitted automatically');
    expect(about).toContain('no metric values are transmitted automatically');
    for (const overbroad of [
      'never leaves your browser',
      'never leave your browser',
      'nothing transmitted',
      'no metric values transmitted.',
      'no metric data transmitted.',
      'stores nothing',
    ]) {
      expect(combined).not.toContain(overbroad);
    }
  });

  it('keeps web-access blocking rules aligned with the documented policy', () => {
    const htaccess = read('.htaccess');
    expect(htaccess).toContain('RedirectMatch 404 ^/(database|data|scripts|tests|private-config)(/|$)');
    expect(htaccess).toContain(String.raw`<FilesMatch "\.(sql|example\.php)$">`);
    expect(htaccess).toContain('non-CSP security headers');
    expect(read('api/.htaccess')).toContain('non-CSP security headers');
  });

  it('keeps legal notice links on branded error documents root-absolute', () => {
    for (const file of ['public/403.html', 'public/404.html', 'public/500.html']) {
      const html = read(file);
      expect(html).toContain('href="/LICENSE.txt"');
      expect(html).toContain('href="/THIRD-PARTY-NOTICES.txt"');
      expect(html).not.toContain('href="LICENSE.txt"');
      expect(html).not.toContain('href="THIRD-PARTY-NOTICES.txt"');
    }
  });

  it('keeps the /about compatibility path coherent between Apache and routing', () => {
    expect(read('.htaccess')).toContain('RewriteRule ^about/?$ index.html [L]');
    expect(stepFromParts('', '/about')).toBe('about');
    expect(stepFromParts('', '/about/')).toBe('about');
    expect(stepFromParts('#/methodology', '/')).toBe('methodology');
    expect(stepFromParts('', '/methodology')).toBe('landing'); // hash-routed; no server rewrite
  });

  it('keeps sitemap freshness aligned with the visible build date', () => {
    const buildDate = APP_BUILD.split('.')[0];
    expect(read('sitemap.xml')).toContain(`<lastmod>${buildDate}</lastmod>`);
  });
});
