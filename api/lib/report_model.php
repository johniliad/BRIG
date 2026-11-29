<?php
declare(strict_types=1);

/**
 * Structural validation for client-supplied report analysis models.
 *
 * The deterministic analysis is currently computed in the browser, so the API
 * cannot treat the model as authoritative merely because it is well formed.
 * These checks therefore do two narrower jobs: reject non-report JSON before
 * persistence/rendering, and bound the size/shape of data the server will
 * store or transform into PDF/HTML.
 */

function brig_rm_string($value, int $maxLength, bool $required = true): bool
{
    if (!is_string($value)) {
        return !$required;
    }
    return strlen($value) <= $maxLength && (!$required || trim($value) !== '');
}

function brig_rm_string_list($value, int $maxItems, int $maxLength): bool
{
    if (!is_array($value) || count($value) > $maxItems) {
        return false;
    }
    foreach ($value as $item) {
        if (!brig_rm_string($item, $maxLength)) {
            return false;
        }
    }
    return true;
}

function brig_rm_key($value): bool
{
    return is_string($value) && preg_match('/^[a-zA-Z0-9_\-]{1,100}$/', $value) === 1;
}

function brig_rm_number_or_null($value): bool
{
    return $value === null || is_int($value) || is_float($value);
}

function brig_rm_array_of_arrays($value, int $maxItems): bool
{
    if (!is_array($value) || count($value) > $maxItems) {
        return false;
    }
    foreach ($value as $item) {
        if (!is_array($item)) {
            return false;
        }
    }
    return true;
}

function brig_rm_resource_limits($value, int $depth = 0, int &$nodes = 0): bool
{
    $nodes++;
    if ($nodes > 20000 || $depth > 16) {
        return false;
    }
    if (is_string($value)) {
        return strlen($value) <= 10000;
    }
    if (is_array($value)) {
        if (count($value) > 1000) {
            return false;
        }
        foreach ($value as $key => $item) {
            if (is_string($key) && strlen($key) > 120) {
                return false;
            }
            if (!brig_rm_resource_limits($item, $depth + 1, $nodes)) {
                return false;
            }
        }
    }
    return true;
}

function brig_rm_valid_facts(array $facts): ?string
{
    if (!brig_rm_only_keys($facts, ['methodology_version', 'metric_library_version', 'rule_version', 'executive_status', 'confidence', 'headline', 'observed_metrics', 'calculated_metrics', 'trend_results', 'threshold_results', 'findings', 'relationships', 'contradictions', 'materiality', 'confidence_detail', 'approved_numbers', 'approved_metric_keys', 'strategic_priorities', 'board_actions', 'unsupported_inferences'])) {
        return 'facts contains an unexpected field';
    }
    $requiredArrays = [
        'observed_metrics', 'calculated_metrics', 'trend_results', 'threshold_results',
        'findings', 'relationships', 'contradictions', 'materiality', 'approved_numbers',
        'approved_metric_keys', 'strategic_priorities', 'board_actions', 'unsupported_inferences',
    ];
    if (!isset($facts['confidence_detail']) || !is_array($facts['confidence_detail'])) {
        return 'facts.confidence_detail must be an object';
    }
    foreach ($requiredArrays as $key) {
        if (!isset($facts[$key]) || !is_array($facts[$key])) {
            return 'facts.' . $key . ' must be an array';
        }
    }
    foreach (['methodology_version', 'metric_library_version', 'rule_version'] as $key) {
        if (!brig_rm_string($facts[$key] ?? null, 80)) {
            return 'facts.' . $key . ' is invalid';
        }
    }
    if (!in_array($facts['executive_status'] ?? null, ['Improving', 'Stable', 'Watch', 'Elevated', 'Critical', 'Insufficient evidence'], true)) {
        return 'facts.executive_status is invalid';
    }
    if (!in_array($facts['confidence'] ?? null, ['High', 'Medium', 'Low', 'Insufficient evidence'], true)) {
        return 'facts.confidence is invalid';
    }
    if (!brig_rm_string($facts['headline'] ?? null, 400)) {
        return 'facts.headline is invalid';
    }
    if (!brig_rm_array_of_arrays($facts['observed_metrics'], 150) || !brig_rm_array_of_arrays($facts['approved_numbers'], 150)) {
        return 'facts metric evidence is invalid';
    }
    foreach ($facts['observed_metrics'] as $row) {
        if (!brig_rm_only_keys($row, ['metric_key', 'name', 'unit', 'current', 'previous', 'target'])
            || !brig_rm_known_metric_key($row['metric_key'] ?? null) || !brig_rm_string($row['name'] ?? null, 200)
            || !in_array($row['unit'] ?? null, ['count', 'percent', 'percentage_points', 'hours', 'days', 'currency', 'score', 'ratio', 'per_employee', 'index'], true)) {
            return 'facts.observed_metrics contains an invalid row';
        }
        foreach (['current', 'previous', 'target'] as $field) {
            if (!brig_rm_number_or_null($row[$field] ?? null)) {
                return 'facts.observed_metrics contains a non-numeric value';
            }
        }
    }
    foreach ($facts['approved_numbers'] as $row) {
        if (!brig_rm_only_keys($row, ['metric_key', 'label', 'value'])
            || !brig_rm_known_metric_key($row['metric_key'] ?? null) || !brig_rm_string($row['label'] ?? null, 200) || !brig_rm_string($row['value'] ?? null, 120)) {
            return 'facts.approved_numbers contains an invalid row';
        }
    }
    $detail = $facts['confidence_detail'];
    if (!brig_rm_only_keys($detail, ['level', 'board_narrative_confidence', 'drivers', 'note'])
        || !in_array($detail['level'] ?? null, ['High', 'Medium', 'Low', 'Insufficient evidence'], true)
        || !in_array($detail['board_narrative_confidence'] ?? null, ['High', 'Medium', 'Low', 'Insufficient evidence'], true)
        || !brig_rm_string_list($detail['drivers'] ?? null, 30, 1000)
        || !brig_rm_string($detail['note'] ?? '', 4000, false)) {
        return 'facts.confidence_detail is invalid';
    }
    if (!brig_rm_valid_fact_rows($facts)) {
        return 'facts rows are invalid';
    }
    foreach ($facts['approved_metric_keys'] as $key) {
        if (!brig_rm_known_metric_key($key)) {
            return 'facts.approved_metric_keys contains an invalid key';
        }
    }
    if (!brig_rm_string_list($facts['strategic_priorities'], 20, 1000) || !brig_rm_string_list($facts['unsupported_inferences'], 50, 1000)) {
        return 'facts narrative lists are invalid';
    }
    return null;
}

function brig_rm_valid_narrative(array $narrative): ?string
{
    if (!brig_rm_only_keys($narrative, ['headline', 'executiveMessage', 'positiveDevelopments', 'keyRisks', 'priorities', 'boardActions', 'managementNote', 'sections'])) {
        return 'narrative contains an unexpected field';
    }
    if (!brig_rm_string($narrative['headline'] ?? null, 400, false)
        || !brig_rm_string($narrative['executiveMessage'] ?? null, 5000, false)
        || !brig_rm_string($narrative['managementNote'] ?? null, 5000, false)) {
        return 'narrative text fields are invalid';
    }
    foreach (['positiveDevelopments', 'keyRisks', 'priorities'] as $key) {
        if (!brig_rm_string_list($narrative[$key] ?? null, 20, 1000)) {
            return 'narrative.' . $key . ' must be a bounded string array';
        }
    }
    if (!brig_rm_array_of_arrays($narrative['boardActions'] ?? null, 20)) {
        return 'narrative.boardActions must be a bounded object array';
    }
    foreach ($narrative['boardActions'] as $action) {
        if (!brig_rm_valid_board_action_row($action)) {
            return 'narrative.boardActions contains an invalid action';
        }
    }
    if (!brig_rm_array_of_arrays($narrative['sections'] ?? null, 20)) {
        return 'narrative.sections must be a bounded object array';
    }
    foreach ($narrative['sections'] as $section) {
        if (!brig_rm_only_keys($section, ['key', 'heading', 'body'])
            || !brig_rm_string($section['key'] ?? null, 80) || !brig_rm_string($section['heading'] ?? null, 200) || !brig_rm_string($section['body'] ?? null, 5000)) {
            return 'narrative.sections contains an invalid section';
        }
    }
    return null;
}

function brig_rm_only_keys(array $row, array $allowed): bool
{
    foreach (array_keys($row) as $key) {
        if (!in_array($key, $allowed, true)) {
            return false;
        }
    }
    return true;
}


function brig_rm_known_metric_key($value): bool
{
    static $known = null;
    if ($known === null) {
        $known = [];
        $file = dirname(__DIR__, 2) . '/data/metric-library.json';
        $decoded = is_file($file) ? json_decode((string) file_get_contents($file), true) : null;
        foreach ((array) ($decoded['metrics'] ?? []) as $metric) {
            if (is_array($metric) && is_string($metric['metric_key'] ?? null)) {
                $known[$metric['metric_key']] = true;
            }
        }
    }
    return is_string($value) && isset($known[$value]);
}

function brig_rm_known_metric_key_list($value, int $maxItems = 100): bool
{
    if (!is_array($value) || count($value) > $maxItems) {
        return false;
    }
    foreach ($value as $item) {
        if (!brig_rm_known_metric_key($item)) {
            return false;
        }
    }
    return true;
}

function brig_rm_bool($value): bool
{
    return is_bool($value);
}

function brig_rm_num($value): bool
{
    return is_int($value) || is_float($value);
}

function brig_rm_key_list($value, int $maxItems = 100): bool
{
    if (!is_array($value) || count($value) > $maxItems) {
        return false;
    }
    foreach ($value as $item) {
        if (!brig_rm_key($item)) {
            return false;
        }
    }
    return true;
}

function brig_rm_magnitude($value): bool
{
    return in_array($value, ['negligible', 'minor', 'moderate', 'significant', 'material', 'unknown'], true);
}

function brig_rm_confidence_level($value): bool
{
    return in_array($value, ['High', 'Medium', 'Low', 'Insufficient evidence'], true);
}

function brig_rm_valid_trend_row(array $row): bool
{
    if (!brig_rm_only_keys($row, ['metric_key', 'hasComparison', 'current', 'previous', 'absoluteDelta', 'percentageDelta', 'percentagePointDelta', 'direction', 'band', 'interpretation', 'targetGap', 'hasTargetEvidence', 'targetBreached', 'hasThresholdEvidence', 'thresholdBreached', 'persistencePeriods', 'magnitudeScore'])) {
        return false;
    }
    foreach (['current', 'previous', 'absoluteDelta', 'percentageDelta', 'percentagePointDelta', 'targetGap'] as $field) {
        if (!brig_rm_number_or_null($row[$field] ?? null)) {
            return false;
        }
    }
    foreach (['hasComparison', 'hasTargetEvidence', 'targetBreached', 'hasThresholdEvidence', 'thresholdBreached'] as $field) {
        if (!brig_rm_bool($row[$field] ?? null)) {
            return false;
        }
    }
    return brig_rm_known_metric_key($row['metric_key'] ?? null)
        && in_array($row['direction'] ?? null, ['up', 'down', 'flat', 'unknown'], true)
        && brig_rm_magnitude($row['band'] ?? null)
        && in_array($row['interpretation'] ?? null, ['improving', 'deteriorating', 'stable', 'mixed', 'unknown'], true)
        && is_int($row['persistencePeriods'] ?? null)
        && brig_rm_num($row['magnitudeScore'] ?? null);
}

function brig_rm_valid_finding_row(array $row): bool
{
    if (!brig_rm_only_keys($row, ['metric_key', 'kind', 'direction', 'magnitude', 'materiality', 'signalStrength', 'inherentImportance', 'headline', 'evidence', 'dataQuality'])) {
        return false;
    }
    return brig_rm_known_metric_key($row['metric_key'] ?? null)
        && in_array($row['kind'] ?? null, ['positive', 'concern', 'neutral'], true)
        && in_array($row['direction'] ?? null, ['up', 'down', 'flat', 'unknown'], true)
        && brig_rm_magnitude($row['magnitude'] ?? null)
        && brig_rm_num($row['materiality'] ?? null)
        && in_array($row['signalStrength'] ?? null, ['Not assessable', 'Low', 'Moderate', 'Significant', 'Material'], true)
        && brig_rm_num($row['inherentImportance'] ?? null)
        && brig_rm_string($row['headline'] ?? null, 500)
        && brig_rm_string($row['evidence'] ?? null, 2500)
        && in_array($row['dataQuality'] ?? null, ['high', 'medium', 'low'], true);
}

function brig_rm_valid_relationship_row(array $row): bool
{
    return brig_rm_only_keys($row, ['rule_key', 'metricKeys', 'type', 'triggered', 'interpretation', 'strength', 'supportedBy'])
        && brig_rm_key($row['rule_key'] ?? null)
        && brig_rm_known_metric_key_list($row['metricKeys'] ?? null, 20)
        && brig_rm_string($row['type'] ?? null, 80)
        && brig_rm_bool($row['triggered'] ?? null)
        && brig_rm_string($row['interpretation'] ?? null, 1500)
        && brig_rm_num($row['strength'] ?? null)
        && brig_rm_known_metric_key_list($row['supportedBy'] ?? null, 20);
}

function brig_rm_valid_contradiction_row(array $row): bool
{
    return brig_rm_only_keys($row, ['rule_key', 'title', 'metricKeys', 'triggered', 'explanation', 'severity', 'counterSignals'])
        && brig_rm_key($row['rule_key'] ?? null)
        && brig_rm_string($row['title'] ?? null, 300)
        && brig_rm_known_metric_key_list($row['metricKeys'] ?? null, 20)
        && brig_rm_bool($row['triggered'] ?? null)
        && brig_rm_string($row['explanation'] ?? null, 2000)
        && in_array($row['severity'] ?? null, ['info', 'watch', 'elevated'], true)
        && brig_rm_string_list($row['counterSignals'] ?? null, 20, 500);
}

function brig_rm_valid_materiality_row(array $row): bool
{
    if (!brig_rm_only_keys($row, ['metric_key', 'score', 'signalStrength', 'assessable', 'inherentImportance', 'contributions', 'band'])) {
        return false;
    }
    if (!brig_rm_known_metric_key($row['metric_key'] ?? null) || !brig_rm_num($row['score'] ?? null)
        || !in_array($row['signalStrength'] ?? null, ['Not assessable', 'Low', 'Moderate', 'Significant', 'Material'], true)
        || !brig_rm_bool($row['assessable'] ?? null) || !brig_rm_num($row['inherentImportance'] ?? null)
        || !brig_rm_magnitude($row['band'] ?? null) || !brig_rm_array_of_arrays($row['contributions'] ?? null, 20)) {
        return false;
    }
    foreach ($row['contributions'] as $contribution) {
        if (!brig_rm_only_keys($contribution, ['factor', 'weight', 'value', 'weighted'])
            || !brig_rm_string($contribution['factor'] ?? null, 100)
            || !brig_rm_num($contribution['weight'] ?? null)
            || !brig_rm_num($contribution['value'] ?? null)
            || !brig_rm_num($contribution['weighted'] ?? null)) {
            return false;
        }
    }
    return true;
}

function brig_rm_board_action_categories(): array
{
    return ['maintain_course', 'redirect_investment', 'accelerate_remediation', 'increase_assurance', 'reduce_exposure', 'investigate_data_quality', 'review_risk_appetite', 'request_management_action', 'monitor'];
}

function brig_rm_valid_board_action_row(array $row): bool
{
    return brig_rm_only_keys($row, ['category', 'title', 'rationale', 'priority', 'relatedMetrics'])
        && in_array($row['category'] ?? null, brig_rm_board_action_categories(), true)
        && brig_rm_string($row['title'] ?? null, 300)
        && brig_rm_string($row['rationale'] ?? '', 1200, false)
        && in_array($row['priority'] ?? null, ['primary', 'supporting'], true)
        && brig_rm_known_metric_key_list($row['relatedMetrics'] ?? [], 50);
}

function brig_rm_valid_storyline_row(array $row): bool
{
    return brig_rm_only_keys($row, ['storyline_key', 'title', 'primary', 'confidence', 'severity', 'supportingMetrics', 'counterSignals', 'executiveExplanation', 'boardImplication', 'recommendedAction', 'preferredCharts', 'variant'])
        && brig_rm_key($row['storyline_key'] ?? null)
        && brig_rm_string($row['title'] ?? null, 500)
        && brig_rm_bool($row['primary'] ?? null)
        && brig_rm_confidence_level($row['confidence'] ?? null)
        && in_array($row['severity'] ?? null, ['positive', 'info', 'watch', 'elevated', 'critical'], true)
        && brig_rm_known_metric_key_list($row['supportingMetrics'] ?? null, 50)
        && brig_rm_string_list($row['counterSignals'] ?? null, 50, 300)
        && brig_rm_string($row['executiveExplanation'] ?? null, 2500)
        && brig_rm_string($row['boardImplication'] ?? null, 2500)
        && in_array($row['recommendedAction'] ?? null, brig_rm_board_action_categories(), true)
        && brig_rm_string_list($row['preferredCharts'] ?? null, 20, 80)
        && is_int($row['variant'] ?? null);
}

function brig_rm_valid_chart_row(array $row): bool
{
    if (!brig_rm_only_keys($row, ['id', 'type', 'title', 'subtitle', 'unit', 'period', 'metricKeys', 'data', 'accessibilityText', 'score'])) {
        return false;
    }
    if (!brig_rm_key($row['id'] ?? null)
        || !in_array($row['type'] ?? null, ['kpi', 'line', 'bar', 'grouped_bar', 'stacked_bar', 'horizontal_bar', 'area', 'donut', 'radar', 'quadrant', 'target_bar', 'before_after', 'sparkline', 'waterfall'], true)
        || !brig_rm_string($row['title'] ?? null, 300)
        || !brig_rm_string($row['subtitle'] ?? '', 800, false)
        || !in_array($row['unit'] ?? null, ['count', 'percent', 'percentage_points', 'hours', 'days', 'currency', 'score', 'ratio', 'per_employee', 'index'], true)
        || !brig_rm_string($row['period'] ?? '', 160, false)
        || !brig_rm_known_metric_key_list($row['metricKeys'] ?? null, 30)
        || !brig_rm_array_of_arrays($row['data'] ?? null, 100)
        || !brig_rm_string($row['accessibilityText'] ?? '', 2000, false)
        || !brig_rm_num($row['score'] ?? null)) {
        return false;
    }
    foreach ($row['data'] as $datum) {
        if (!brig_rm_only_keys($datum, ['label', 'value', 'previous', 'target'])
            || !brig_rm_string($datum['label'] ?? null, 160)
            || !brig_rm_num($datum['value'] ?? null)
            || !brig_rm_number_or_null($datum['previous'] ?? null)
            || !brig_rm_number_or_null($datum['target'] ?? null)) {
            return false;
        }
    }
    return true;
}

function brig_rm_valid_challenge(array $challenge): bool
{
    if (!brig_rm_only_keys($challenge, ['primaryConclusion', 'counterSignals', 'softened', 'recommendation'])
        || !brig_rm_string($challenge['primaryConclusion'] ?? null, 1000)
        || !brig_rm_array_of_arrays($challenge['counterSignals'] ?? null, 30)
        || !brig_rm_bool($challenge['softened'] ?? null)
        || !brig_rm_string($challenge['recommendation'] ?? null, 2000)) {
        return false;
    }
    foreach ($challenge['counterSignals'] as $signal) {
        if (!brig_rm_only_keys($signal, ['rule_key', 'signal', 'supportingMetrics', 'metricKeys'])
            || !brig_rm_key($signal['rule_key'] ?? null)
            || !brig_rm_string($signal['signal'] ?? null, 2000)
            || !brig_rm_string_list($signal['supportingMetrics'] ?? null, 30, 300)
            || !brig_rm_known_metric_key_list($signal['metricKeys'] ?? null, 30)) {
            return false;
        }
    }
    return true;
}

function brig_rm_valid_fact_rows(array $facts): bool
{
    foreach ($facts['calculated_metrics'] as $row) {
        if (!is_array($row) || !brig_rm_only_keys($row, ['metric_key', 'label', 'value', 'unit'])
            || !brig_rm_known_metric_key($row['metric_key'] ?? null) || !brig_rm_string($row['label'] ?? null, 200)
            || !brig_rm_number_or_null($row['value'] ?? null) || !brig_rm_string($row['unit'] ?? null, 40)) {
            return false;
        }
    }
    foreach ($facts['trend_results'] as $row) {
        if (!is_array($row) || !brig_rm_only_keys($row, ['metric_key', 'direction', 'band', 'interpretation', 'percentageDelta', 'percentagePointDelta'])
            || !brig_rm_known_metric_key($row['metric_key'] ?? null)
            || !in_array($row['direction'] ?? null, ['up', 'down', 'flat', 'unknown'], true)
            || !brig_rm_magnitude($row['band'] ?? null)
            || !brig_rm_string($row['interpretation'] ?? null, 80)
            || !brig_rm_number_or_null($row['percentageDelta'] ?? null)
            || !brig_rm_number_or_null($row['percentagePointDelta'] ?? null)) {
            return false;
        }
    }
    foreach ($facts['threshold_results'] as $row) {
        if (!is_array($row) || !brig_rm_only_keys($row, ['metric_key', 'breached', 'targetGap'])
            || !brig_rm_known_metric_key($row['metric_key'] ?? null) || !brig_rm_bool($row['breached'] ?? null)
            || !brig_rm_number_or_null($row['targetGap'] ?? null)) {
            return false;
        }
    }
    foreach ($facts['findings'] as $row) {
        if (!is_array($row) || !brig_rm_only_keys($row, ['metric_key', 'kind', 'headline'])
            || !brig_rm_known_metric_key($row['metric_key'] ?? null)
            || !in_array($row['kind'] ?? null, ['positive', 'concern', 'neutral'], true)
            || !brig_rm_string($row['headline'] ?? null, 500)) {
            return false;
        }
    }
    foreach ($facts['relationships'] as $row) {
        if (!is_array($row) || !brig_rm_only_keys($row, ['rule_key', 'interpretation'])
            || !brig_rm_key($row['rule_key'] ?? null) || !brig_rm_string($row['interpretation'] ?? null, 1500)) {
            return false;
        }
    }
    foreach ($facts['contradictions'] as $row) {
        if (!is_array($row) || !brig_rm_only_keys($row, ['rule_key', 'title', 'explanation'])
            || !brig_rm_key($row['rule_key'] ?? null) || !brig_rm_string($row['title'] ?? null, 300)
            || !brig_rm_string($row['explanation'] ?? null, 2000)) {
            return false;
        }
    }
    foreach ($facts['materiality'] as $row) {
        if (!is_array($row) || !brig_rm_only_keys($row, ['metric_key', 'score', 'band', 'signalStrength', 'inherentImportance'])
            || !brig_rm_known_metric_key($row['metric_key'] ?? null) || !brig_rm_num($row['score'] ?? null)
            || !brig_rm_magnitude($row['band'] ?? null)
            || !in_array($row['signalStrength'] ?? null, ['Not assessable', 'Low', 'Moderate', 'Significant', 'Material'], true)
            || !brig_rm_num($row['inherentImportance'] ?? null)) {
            return false;
        }
    }
    foreach ($facts['board_actions'] as $row) {
        if (!is_array($row) || !brig_rm_only_keys($row, ['category', 'title', 'rationale'])
            || !in_array($row['category'] ?? null, brig_rm_board_action_categories(), true)
            || !brig_rm_string($row['title'] ?? null, 300) || !brig_rm_string($row['rationale'] ?? '', 1200, false)) {
            return false;
        }
    }
    return true;
}

/** Return null when valid, otherwise a machine-usable validation error. */
function brig_validate_report_analysis_model(array $model): ?string
{
    $allowedTopLevel = array_flip([
        'profile', 'executivePosition', 'trends', 'findings', 'positives', 'concerns', 'relationships',
        'contradictions', 'materiality', 'confidence', 'storylines', 'primaryStoryline', 'boardActions',
        'charts', 'narrative', 'facts', 'metadata', 'challenge', 'provenance', 'ai',
    ]);
    foreach (array_keys($model) as $key) {
        if (!isset($allowedTopLevel[$key])) {
            return 'unexpected top-level field: ' . $key;
        }
    }

    $nodes = 0;
    if (!brig_rm_resource_limits($model, 0, $nodes)) {
        return 'report model exceeds structural resource limits';
    }

    foreach (['profile', 'executivePosition', 'confidence', 'narrative', 'facts', 'metadata', 'primaryStoryline', 'challenge'] as $key) {
        if (!isset($model[$key]) || !is_array($model[$key])) {
            return $key . ' is required';
        }
    }
    foreach (['trends', 'findings', 'positives', 'concerns', 'relationships', 'contradictions', 'materiality', 'storylines', 'boardActions', 'charts', 'provenance'] as $key) {
        if (!isset($model[$key]) || !is_array($model[$key]) || count($model[$key]) > 250) {
            return $key . ' must be a bounded array';
        }
    }

    $profile = $model['profile'];
    if (!brig_rm_only_keys($profile, ['organisationLabel', 'reportingPeriod', 'comparisonPeriod', 'periodModel', 'audience', 'industry', 'sizeBand', 'objective', 'currency', 'language', 'style'])) {
        return 'profile contains an unexpected field';
    }
    if (!brig_rm_string($profile['organisationLabel'] ?? '', 200, false)
        || !brig_rm_string($profile['reportingPeriod'] ?? null, 100)
        || !brig_rm_string($profile['comparisonPeriod'] ?? '', 100, false)
        || !in_array($profile['periodModel'] ?? null, ['point_in_time', 'monthly', 'quarterly', 'half_year', 'year_on_year', 'custom'], true)
        || !in_array($profile['audience'] ?? null, ['general_board', 'audit_committee', 'risk_committee', 'ceo_exec', 'cfo', 'technology_committee'], true)
        || !in_array($profile['style'] ?? null, ['concise', 'strategic', 'analytical', 'reassuring', 'candid'], true)
        || !brig_rm_string($profile['industry'] ?? '', 200, false)
        || !brig_rm_string($profile['sizeBand'] ?? '', 120, false)
        || !brig_rm_string($profile['objective'] ?? '', 300, false)
        || !in_array($profile['currency'] ?? null, ['EUR', 'USD', 'GBP', 'CHF'], true)
        || (($profile['language'] ?? 'en') !== 'en')) {
        return 'profile is invalid';
    }

    $position = $model['executivePosition'];
    if (!brig_rm_only_keys($position, ['status', 'label', 'summary', 'score'])) {
        return 'executivePosition contains an unexpected field';
    }
    if (!in_array($position['status'] ?? null, ['Improving', 'Stable', 'Watch', 'Elevated', 'Critical', 'Insufficient evidence'], true)
        || !brig_rm_string($position['label'] ?? null, 200)
        || !brig_rm_string($position['summary'] ?? null, 2000)
        || !brig_rm_num($position['score'] ?? null)) {
        return 'executivePosition is invalid';
    }

    $confidence = $model['confidence'];
    if (!brig_rm_only_keys($confidence, ['level', 'boardNarrativeConfidence', 'score', 'drivers', 'note', 'comparablePeriods', 'metricCount', 'selectedMetricCount', 'currentValueCount', 'relationshipSupport', 'dataCompleteness', 'comparisonCoverage', 'dataQualityScore', 'contradictionCount'])) {
        return 'confidence contains an unexpected field';
    }
    foreach (['level', 'boardNarrativeConfidence'] as $key) {
        if (!in_array($confidence[$key] ?? null, ['High', 'Medium', 'Low', 'Insufficient evidence'], true)) {
            return 'confidence.' . $key . ' is invalid';
        }
    }
    if (!brig_rm_num($confidence['score'] ?? null) || !brig_rm_string_list($confidence['drivers'] ?? null, 30, 1000) || !brig_rm_string($confidence['note'] ?? null, 4000)) {
        return 'confidence is invalid';
    }
    foreach (['comparablePeriods', 'metricCount', 'selectedMetricCount', 'currentValueCount', 'relationshipSupport', 'contradictionCount'] as $key) {
        if (array_key_exists($key, $confidence) && !is_int($confidence[$key])) {
            return 'confidence is invalid';
        }
    }
    foreach (['dataCompleteness', 'comparisonCoverage', 'dataQualityScore'] as $key) {
        if (array_key_exists($key, $confidence) && !brig_rm_num($confidence[$key])) {
            return 'confidence is invalid';
        }
    }

    $metadata = $model['metadata'];
    if (!brig_rm_only_keys($metadata, ['schema_version', 'application_version', 'methodology_version', 'metric_library_version', 'rule_version', 'generated_at', 'privacy_mode'])) {
        return 'metadata contains an unexpected field';
    }
    if (!is_int($metadata['schema_version'] ?? null) || $metadata['schema_version'] < 1 || $metadata['schema_version'] > 2
        || !brig_rm_string($metadata['application_version'] ?? null, 80)
        || !brig_rm_string($metadata['methodology_version'] ?? null, 80)
        || !brig_rm_string($metadata['metric_library_version'] ?? null, 80)
        || !brig_rm_string($metadata['rule_version'] ?? null, 80)
        || !brig_rm_string($metadata['generated_at'] ?? null, 80)
        || !in_array($metadata['privacy_mode'] ?? null, ['deterministic', 'ai_assisted', 'demo'], true)) {
        return 'metadata is invalid';
    }

    if (isset($model['ai'])) {
        if (!is_array($model['ai'])) {
            return 'ai is invalid';
        }
        foreach (array_keys($model['ai']) as $key) {
            if (!in_array($key, ['enabled', 'provider', 'model', 'generated', 'validated'], true)) {
                return 'ai contains an unexpected field';
            }
        }
        foreach (['enabled', 'generated', 'validated'] as $key) {
            if (array_key_exists($key, $model['ai']) && !is_bool($model['ai'][$key])) {
                return 'ai is invalid';
            }
        }
        foreach (['provider', 'model'] as $key) {
            if (array_key_exists($key, $model['ai']) && $model['ai'][$key] !== null
                && (!is_string($model['ai'][$key]) || strlen($model['ai'][$key]) > 160)) {
                return 'ai is invalid';
            }
        }
    }

    $factError = brig_rm_valid_facts($model['facts']);
    if ($factError !== null) {
        return $factError;
    }
    $narrativeError = brig_rm_valid_narrative($model['narrative']);
    if ($narrativeError !== null) {
        return $narrativeError;
    }

    foreach ($model['trends'] as $row) {
        if (!is_array($row) || !brig_rm_valid_trend_row($row)) {
            return 'trends contains an invalid row';
        }
    }
    foreach (['findings', 'positives', 'concerns'] as $collection) {
        foreach ($model[$collection] as $row) {
            if (!is_array($row) || !brig_rm_valid_finding_row($row)) {
                return $collection . ' contains an invalid row';
            }
        }
    }
    foreach ($model['relationships'] as $row) {
        if (!is_array($row) || !brig_rm_valid_relationship_row($row)) {
            return 'relationships contains an invalid row';
        }
    }
    foreach ($model['contradictions'] as $row) {
        if (!is_array($row) || !brig_rm_valid_contradiction_row($row)) {
            return 'contradictions contains an invalid row';
        }
    }
    foreach ($model['materiality'] as $row) {
        if (!is_array($row) || !brig_rm_valid_materiality_row($row)) {
            return 'materiality contains an invalid row';
        }
    }
    foreach ($model['storylines'] as $row) {
        if (!is_array($row) || !brig_rm_valid_storyline_row($row)) {
            return 'storylines contains an invalid row';
        }
    }
    if (!brig_rm_valid_storyline_row($model['primaryStoryline'])) {
        return 'primaryStoryline is invalid';
    }
    foreach ($model['boardActions'] as $row) {
        if (!is_array($row) || !brig_rm_valid_board_action_row($row)) {
            return 'boardActions contains an invalid row';
        }
    }
    foreach ($model['charts'] as $row) {
        if (!is_array($row) || !brig_rm_valid_chart_row($row)) {
            return 'charts contains an invalid row';
        }
    }
    if (!brig_rm_valid_challenge($model['challenge'])) {
        return 'challenge is invalid';
    }
    foreach ($model['provenance'] as $row) {
        if (!is_array($row) || !brig_rm_only_keys($row, ['metric_key', 'sourceSystem', 'reportingOwner', 'extractionDate', 'methodologyNote', 'confidence', 'benchmark', 'benchmarkSource'])
            || !brig_rm_known_metric_key($row['metric_key'] ?? null)
            || !brig_rm_string($row['sourceSystem'] ?? '', 200, false)
            || !brig_rm_string($row['reportingOwner'] ?? '', 200, false)
            || !brig_rm_string($row['extractionDate'] ?? '', 80, false)
            || !brig_rm_string($row['methodologyNote'] ?? '', 2000, false)
            || (isset($row['confidence']) && !in_array($row['confidence'], ['high', 'medium', 'low'], true))
            || !brig_rm_number_or_null($row['benchmark'] ?? null)
            || !brig_rm_string($row['benchmarkSource'] ?? '', 500, false)) {
            return 'provenance contains an invalid row';
        }
    }

    return null;
}
