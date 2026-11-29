import { execFileSync } from 'node:child_process';
import { describe, expect, it } from 'vitest';
import { METRICS } from '../src/data/library';
import { DEFAULT_PROFILE, demoObservations, emptyObservation } from '../src/data/demo';
import { analyze } from '../src/engine/analyze';

describe('report-model integration', () => {
  const php = `$m = json_decode(stream_get_contents(STDIN), true); require 'api/lib/report_model.php'; $e = brig_validate_report_analysis_model($m); if ($e !== null) { fwrite(STDERR, $e); exit(1); } require 'api/lib/llm_service.php'; brig_validate_reportfacts($m['facts']);`;
  const expectAccepted = (model: unknown) => {
    expect(() => execFileSync('php', ['-r', php], { input: JSON.stringify(model), encoding: 'utf8' })).not.toThrow();
  };

  it('PHP server validation accepts the generated demo analysis model', () => {
    expectAccepted(analyze({ profile: DEFAULT_PROFILE, observations: demoObservations(), library: METRICS }));
  });

  it('PHP server validation accepts a full-library analysis model within resource limits', () => {
    const observations = METRICS.map((metric, index) => ({
      ...emptyObservation(metric.metric_key),
      dataStatus: 'available' as const,
      current: 100 + index,
      previous: 90 + index,
      target: 110 + index,
      threshold: 120 + index,
      comparisonMissingReason: '',
      dataQuality: 'high' as const,
    }));
    expectAccepted(analyze({ profile: DEFAULT_PROFILE, observations, library: METRICS }));
  });
});
