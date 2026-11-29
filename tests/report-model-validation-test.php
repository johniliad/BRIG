<?php
declare(strict_types=1);

require_once __DIR__ . '/../api/lib/report_model.php';

function brig_test_report_model(): array
{
    return [
        'profile' => [
            'organisationLabel' => 'Org',
            'reportingPeriod' => 'Q3 2026',
            'comparisonPeriod' => 'Q2 2026',
            'periodModel' => 'quarterly',
            'audience' => 'general_board',
            'industry' => '',
            'sizeBand' => '',
            'objective' => '',
            'currency' => 'EUR',
            'language' => 'en',
            'style' => 'strategic',
        ],
        'executivePosition' => ['status' => 'Stable', 'label' => 'Stable', 'summary' => 'Stable position.', 'score' => 50],
        'trends' => [],
        'findings' => [],
        'positives' => [],
        'concerns' => [],
        'relationships' => [],
        'contradictions' => [],
        'materiality' => [],
        'confidence' => [
            'level' => 'Medium',
            'boardNarrativeConfidence' => 'Medium',
            'score' => 50,
            'drivers' => ['Bounded test fixture'],
            'note' => 'Test confidence note.',
        ],
        'storylines' => [],
        'primaryStoryline' => [
            'storyline_key' => 'test_storyline',
            'title' => 'Test storyline',
            'primary' => true,
            'confidence' => 'Medium',
            'severity' => 'info',
            'supportingMetrics' => [],
            'counterSignals' => [],
            'executiveExplanation' => 'Test explanation.',
            'boardImplication' => 'Test implication.',
            'recommendedAction' => 'monitor',
            'preferredCharts' => ['line'],
            'variant' => 1,
        ],
        'boardActions' => [],
        'charts' => [],
        'narrative' => [
            'headline' => 'Headline',
            'executiveMessage' => 'Executive message.',
            'positiveDevelopments' => [],
            'keyRisks' => [],
            'priorities' => [],
            'boardActions' => [],
            'managementNote' => 'Management note.',
            'sections' => [],
        ],
        'facts' => [
            'methodology_version' => '2.0.0',
            'metric_library_version' => '1.0.0',
            'rule_version' => '1.0.0',
            'executive_status' => 'Stable',
            'confidence' => 'Medium',
            'headline' => 'Headline',
            'observed_metrics' => [],
            'calculated_metrics' => [],
            'trend_results' => [],
            'threshold_results' => [],
            'findings' => [],
            'relationships' => [],
            'contradictions' => [],
            'materiality' => [],
            'confidence_detail' => ['level' => 'Medium', 'board_narrative_confidence' => 'Medium', 'drivers' => [], 'note' => ''],
            'approved_numbers' => [],
            'approved_metric_keys' => [],
            'strategic_priorities' => [],
            'board_actions' => [],
            'unsupported_inferences' => [],
        ],
        'metadata' => [
            'schema_version' => 2,
            'application_version' => '1.1.2',
            'methodology_version' => '2.0.0',
            'metric_library_version' => '1.0.0',
            'rule_version' => '1.0.0',
            'generated_at' => gmdate('c'),
            'privacy_mode' => 'deterministic',
        ],
        'challenge' => [
            'primaryConclusion' => 'Test conclusion.',
            'counterSignals' => [],
            'softened' => false,
            'recommendation' => 'Test recommendation.',
        ],
        'provenance' => [],
    ];
}

$valid = brig_test_report_model();
$validError = brig_validate_report_analysis_model($valid);
if ($validError !== null) {
    fwrite(STDERR, "FAIL — valid fixture rejected: {$validError}\n");
    exit(1);
}

foreach (['Improving', 'Stable', 'Watch', 'Elevated', 'Critical', 'Insufficient evidence'] as $status) {
    $statusModel = brig_test_report_model();
    $statusModel['executivePosition']['status'] = $status;
    $statusModel['facts']['executive_status'] = $status;
    if (brig_validate_report_analysis_model($statusModel) !== null) {
        fwrite(STDERR, "FAIL — valid executive status rejected: {$status}\n");
        exit(1);
    }
}

$invalid = brig_validate_report_analysis_model(['foo' => 'bar']);
if ($invalid === null) {
    fwrite(STDERR, "FAIL — arbitrary JSON accepted as a report model\n");
    exit(1);
}

$badEnum = brig_test_report_model();
$badEnum['profile']['audience'] = 'attacker_controlled';
if (brig_validate_report_analysis_model($badEnum) === null) {
    fwrite(STDERR, "FAIL — invalid profile enum accepted\n");
    exit(1);
}

$badActions = brig_test_report_model();
$badActions['narrative']['boardActions'] = [['category' => 'shell', 'title' => 'x', 'rationale' => '', 'priority' => 'primary', 'relatedMetrics' => []]];
if (brig_validate_report_analysis_model($badActions) === null) {
    fwrite(STDERR, "FAIL — invalid board-action category accepted\n");
    exit(1);
}

$badCurrency = brig_test_report_model();
$badCurrency['profile']['currency'] = 'BTC';
if (brig_validate_report_analysis_model($badCurrency) === null) {
    fwrite(STDERR, "FAIL — unsupported currency accepted\n");
    exit(1);
}

$validAi = brig_test_report_model();
$validAi['ai'] = ['enabled' => true, 'provider' => 'Groq', 'model' => 'openai/gpt-oss-20b', 'generated' => true, 'validated' => true];
if (brig_validate_report_analysis_model($validAi) !== null) {
    fwrite(STDERR, "FAIL — valid AI disclosure rejected\n");
    exit(1);
}

$badAi = brig_test_report_model();
$badAi['ai'] = ['enabled' => true, 'payload' => str_repeat('x', 1000)];
if (brig_validate_report_analysis_model($badAi) === null) {
    fwrite(STDERR, "FAIL — arbitrary AI metadata accepted\n");
    exit(1);
}

$badNested = brig_test_report_model();
$badNested['charts'] = [[
    'id' => 'chart_one',
    'type' => 'line',
    'title' => 'Chart',
    'subtitle' => '',
    'unit' => 'count',
    'period' => 'Q3',
    'metricKeys' => [],
    'data' => [],
    'accessibilityText' => '',
    'score' => 1,
    'attacker_payload' => str_repeat('x', 1000),
]];
if (brig_validate_report_analysis_model($badNested) === null) {
    fwrite(STDERR, "FAIL — arbitrary nested report content accepted\n");
    exit(1);
}

echo "OK — report model validation accepts the bounded schema and rejects arbitrary input\n";
