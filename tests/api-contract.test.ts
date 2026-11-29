import { readFileSync } from 'node:fs';
import { describe, expect, it } from 'vitest';

describe('API contracts', () => {
  it('retrieves saved reports by JSON POST rather than URL credentials', () => {
    const php = readFileSync('api/reports/get.php', 'utf8');
    const client = readFileSync('src/services/reports.ts', 'utf8');
    expect(php).toContain("brig_require_method('POST')");
    expect(php).not.toContain('$_GET');
    expect(client).toContain("method: 'POST'");
    expect(client).not.toContain('get.php?id=');
  });

  it('enforces named application request limits on JSON endpoints', () => {
    for (const file of ['api/analyse.php', 'api/ai/unlock.php', 'api/llm/generate.php', 'api/reports/save.php', 'api/reports/get.php', 'api/reports/pdf.php']) {
      expect(readFileSync(file, 'utf8'), file).toContain('brig_request_limit(');
    }
  });

  it('passes configured AI output limits to every provider', () => {
    const providers = readFileSync('api/lib/providers.php', 'utf8');
    expect(providers).toContain("$body['generationConfig']['maxOutputTokens'] = $maxOutputTokens");
    expect(providers).toContain("$body['max_tokens'] = $maxOutputTokens");
  });

  it('allow-lists narrative tuning options server-side', () => {
    const generate = readFileSync('api/llm/generate.php', 'utf8');
    expect(generate).toContain('$allowedAudiences');
    expect(generate).toContain('$allowedStyles');
    expect(generate).toContain('in_array($audience, $allowedAudiences, true)');
    expect(generate).toContain('in_array($style, $allowedStyles, true)');
    expect(generate).toContain("$language !== 'en'");
  });

  it('wires analyse.php to the pure PHP deterministic analysis engine with a public quota', () => {
    const endpoint = readFileSync('api/analyse.php', 'utf8');
    expect(endpoint).toContain("require_once __DIR__ . '/lib/analysis_engine.php'");
    expect(endpoint).toContain('brig_analyse_payload');
    expect(endpoint).toContain('analysis_per_ip_per_hour');
    expect(endpoint).toContain("'rate_limited_analysis'");
    expect(readFileSync('api/lib/analysis_engine.php', 'utf8')).not.toContain('brig_call_provider');
  });

  it('uses configurable persistence and PDF rendering quotas', () => {
    expect(readFileSync('api/reports/save.php', 'utf8')).toContain('report_saves_per_ip_per_hour');
    expect(readFileSync('api/reports/pdf.php', 'utf8')).toContain('report_pdf_per_ip_per_hour');
  });

  it('does not expose CLI operator utilities as web entry points', () => {
    expect(readFileSync('api/.htaccess', 'utf8')).toContain('RedirectMatch 404 /api/tools(/|$)');
  });

  it('keeps provider model defaults consistent across runtime config and seed generation', () => {
    const phpModel = (source: string, provider: string) =>
      source.match(new RegExp(`'${provider}'\\s*=>\\s*\\[[\\s\\S]*?'model'\\s*=>\\s*'([^']+)'`))?.[1];
    const seedModel = (source: string, provider: string) =>
      source.match(new RegExp(`\\('${provider}', '[^']+', '([^']+)'`))?.[1];
    const config = readFileSync('api/lib/config.php', 'utf8');
    const example = readFileSync('private-config.example.php', 'utf8');
    const generator = readFileSync('scripts/export-seed.mjs', 'utf8');
    const seed = readFileSync('database/seed.sql', 'utf8');
    for (const provider of ['gemini', 'groq', 'cohere', 'openrouter']) {
      const expected = phpModel(config, provider);
      expect(expected, provider).toBeTruthy();
      expect(phpModel(example, provider), provider).toBe(expected);
      expect(seedModel(generator, provider), provider).toBe(expected);
      expect(seedModel(seed, provider), provider).toBe(expected);
    }
  });
});
