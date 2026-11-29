<?php
declare(strict_types=1);

require_once __DIR__ . '/../api/lib/analysis_engine.php';

function ok(bool $condition, string $message): void
{
    if (!$condition) {
        fwrite(STDERR, "FAIL — {$message}\n");
        exit(1);
    }
}

$input = [
    'profile' => ['currency' => 'EUR'],
    'observations' => [
        ['metric_key' => 'mttd', 'current' => 8, 'previous' => 12, 'history' => [16], 'dataQuality' => 'high'],
        ['metric_key' => 'critical_security_incidents', 'current' => 2, 'previous' => 4, 'dataQuality' => 'high'],
        ['metric_key' => 'total_security_incidents', 'current' => 240, 'previous' => 180, 'dataQuality' => 'high'],
        ['metric_key' => 'material_security_incidents', 'current' => 3, 'previous' => 6, 'dataQuality' => 'medium'],
    ],
];
$result = brig_analyse_payload($input);

ok($result['mode'] === 'server_side_deterministic', 'server deterministic mode missing');
ok($result['input_summary']['analysed'] === 4, 'four metrics should be analysed');
$trends = array_column($result['trend_results'], null, 'metric_key');
ok($trends['mttd']['direction'] === 'down' && $trends['mttd']['interpretation'] === 'improving', 'mttd directionality incorrect');
ok(abs($trends['mttd']['percentageDelta'] + 33.33333333333333) < 0.000001, 'mttd percentage delta incorrect');
ok($trends['mttd']['band'] === 'material', 'mttd magnitude band incorrect');
ok($trends['mttd']['persistencePeriods'] === 2, 'mttd persistence incorrect');
ok(count($result['triggered_relationships']) === 1 && $result['triggered_relationships'][0]['rule_key'] === 'det_to_severity', 'expected relationship not triggered');
ok(count($result['contradictions']) === 1 && $result['contradictions'][0]['rule_key'] === 'more_activity_less_material', 'expected contradiction not triggered');
ok(str_contains($result['contradictions'][0]['explanation'], 'stronger detection or better containment'), 'contradiction explanation missing');
ok($result['confidence']['currentValueCount'] === 4 && $result['confidence']['comparisonCoverage'] == 1, 'confidence inputs incorrect');
ok(count($result['findings']) === 4, 'material findings missing');
ok(count($result['approved_numbers']) === 4, 'approved numbers missing');
$encoded = json_encode($result);
ok(is_string($encoded) && !str_contains($encoded, 'UNTRUSTED_NOTE'), 'analysis output must not echo operational free text');

foreach ([
    'unknown metric' => [['metric_key' => 'not_a_metric', 'current' => 1]],
    'duplicate metric' => [['metric_key' => 'mttd', 'current' => 1], ['metric_key' => 'mttd', 'current' => 2]],
    'bad numeric' => [['metric_key' => 'mttd', 'current' => '8']],
    'unexpected field' => [['metric_key' => 'mttd', 'current' => 8, 'unexpected' => true]],
] as $name => $rows) {
    try {
        brig_analyse_payload(['observations' => $rows]);
        ok(false, $name . ' accepted');
    } catch (InvalidArgumentException $e) {
        ok(true, $name);
    }
}

echo "OK — server analysis engine validates input and computes deterministic evidence\n";
