import { execFileSync } from 'node:child_process';
import { describe, expect, it } from 'vitest';
import { METRICS } from '../src/data/library';
import { DEFAULT_PROFILE, demoObservations } from '../src/data/demo';
import { analyze } from '../src/engine/analyze';

const observations = demoObservations();

function phpAnalysis() {
  const php = `require 'api/lib/analysis_engine.php'; echo json_encode(brig_analyse_payload(json_decode(stream_get_contents(STDIN), true)));`;
  return JSON.parse(execFileSync('php', ['-r', php], { input: JSON.stringify({ profile: { currency: 'EUR' }, observations }), encoding: 'utf8' }));
}

describe('server analysis engine parity', () => {
  it('matches the TypeScript deterministic evidence layer for the complete demo fixture', () => {
    const ts = analyze({ profile: DEFAULT_PROFILE, observations, library: METRICS });
    const php = phpAnalysis();
    const phpTrends = new Map(php.trend_results.map((t: any) => [t.metric_key, t]));

    for (const expected of ts.trends) {
      const actual = phpTrends.get(expected.metric_key) as any;
      expect(actual, expected.metric_key).toBeTruthy();
      for (const key of ['hasComparison', 'current', 'previous', 'direction', 'band', 'interpretation', 'targetGap', 'hasTargetEvidence', 'targetBreached', 'hasThresholdEvidence', 'thresholdBreached', 'persistencePeriods'] as const) {
        expect(actual[key], `${expected.metric_key}.${key}`).toEqual(expected[key]);
      }
      if (expected.percentageDelta === null) expect(actual.percentageDelta).toBeNull();
      else expect(actual.percentageDelta).toBeCloseTo(expected.percentageDelta, 10);
      expect(actual.percentagePointDelta).toBe(expected.percentagePointDelta);
    }

    const tsRelationships = ts.relationships.filter((r) => r.triggered).map((r) => r.rule_key).sort();
    const phpRelationships = php.triggered_relationships.map((r: any) => r.rule_key).sort();
    expect(phpRelationships).toEqual(tsRelationships);
    expect(php.contradictions.map((c: any) => c.rule_key).sort()).toEqual(ts.contradictions.map((c) => c.rule_key).sort());

    const phpMateriality = new Map(php.materiality.map((m: any) => [m.metric_key, m]));
    for (const expected of ts.materiality) {
      const actual = phpMateriality.get(expected.metric_key) as any;
      expect(actual.signalStrength, expected.metric_key).toBe(expected.signalStrength);
      expect(actual.assessable, expected.metric_key).toBe(expected.assessable);
      expect(actual.score, expected.metric_key).toBeCloseTo(expected.score, 8);
      expect(actual.inherentImportance, expected.metric_key).toBeCloseTo(expected.inherentImportance, 8);
    }

    expect(php.findings.map((f: any) => [f.metric_key, f.kind, f.headline, f.evidence])).toEqual(
      ts.findings.map((f) => [f.metric_key, f.kind, f.headline, f.evidence]),
    );

    expect(php.approved_numbers).toEqual(ts.facts.approved_numbers);

    for (const key of ['level', 'boardNarrativeConfidence', 'score', 'comparablePeriods', 'metricCount', 'selectedMetricCount', 'currentValueCount', 'relationshipSupport', 'contradictionCount'] as const) {
      expect(php.confidence[key], `confidence.${key}`).toEqual(ts.confidence[key]);
    }
    expect(php.confidence.dataCompleteness).toBeCloseTo(ts.confidence.dataCompleteness, 8);
    expect(php.confidence.comparisonCoverage).toBeCloseTo(ts.confidence.comparisonCoverage, 8);
    expect(php.confidence.dataQualityScore).toBeCloseTo(ts.confidence.dataQualityScore, 8);
  });
});
