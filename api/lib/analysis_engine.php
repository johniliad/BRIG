<?php
declare(strict_types=1);

require_once __DIR__ . '/bootstrap.php';
require_once __DIR__ . '/data.php';

/**
 * Server-side deterministic evidence analysis for POST /api/analyse.php.
 * No AI provider is called and nothing is persisted. The implementation mirrors
 * the public client methodology for movement, directionality, relationships,
 * contradictions, observed-signal materiality and evidence confidence.
 */

function brig_an_fail(string $message): void
{
    throw new InvalidArgumentException($message);
}

function brig_an_text($value, string $field, int $max = 500): string
{
    if ($value === null) return '';
    if (!is_string($value)) brig_an_fail($field . ' must be a string.');
    $value = trim($value);
    if (strlen($value) > $max) brig_an_fail($field . ' is too long.');
    return $value;
}

function brig_an_num($value, string $field): ?float
{
    if ($value === null) return null;
    if (!is_int($value) && !is_float($value)) brig_an_fail($field . ' must be numeric or null.');
    $n = (float) $value;
    if (!is_finite($n) || abs($n) > 1.0e15) brig_an_fail($field . ' is outside the supported numeric range.');
    return $n;
}

function brig_an_normalise_observation(array $row, array $library, int $index): array
{
    $allowed = ['metric_key','dataStatus','applicable','current','previous','history','target','threshold','lowerThreshold','upperThreshold','comparisonMissingReason','benchmark','benchmarkSource','note','dataQuality','sourceSystem','reportingOwner','extractionDate','methodologyNote','provenanceConfidence'];
    foreach (array_keys($row) as $key) {
        if (!in_array($key, $allowed, true)) brig_an_fail('Unsupported observation field: ' . $key);
    }
    $key = brig_an_text($row['metric_key'] ?? null, "observations[$index].metric_key", 120);
    if ($key === '' || !isset($library[$key])) brig_an_fail('Unknown metric_key: ' . ($key === '' ? '(empty)' : $key));

    $statuses = ['not_set','available','temporarily_unavailable','not_measured','not_applicable'];
    $status = $row['dataStatus'] ?? null;
    if ($status !== null && !in_array($status, $statuses, true)) brig_an_fail('Invalid dataStatus for ' . $key);
    $applicable = array_key_exists('applicable', $row) ? $row['applicable'] === true : $status !== 'not_applicable';
    $current = brig_an_num($row['current'] ?? null, 'current');
    if ($status === null) $status = !$applicable ? 'not_applicable' : ($current !== null ? 'available' : 'not_set');

    $history = [];
    if (array_key_exists('history', $row)) {
        if (!is_array($row['history']) || count($row['history']) > 24) brig_an_fail('history must be an array of at most 24 numbers.');
        foreach ($row['history'] as $i => $v) {
            $n = brig_an_num($v, "history[$i]");
            if ($n !== null) $history[] = $n;
        }
    }
    $quality = $row['dataQuality'] ?? 'medium';
    if (!in_array($quality, ['high','medium','low'], true)) brig_an_fail('Invalid dataQuality for ' . $key);
    $provenanceConfidence = $row['provenanceConfidence'] ?? $quality;
    if (!in_array($provenanceConfidence, ['high','medium','low'], true)) brig_an_fail('Invalid provenanceConfidence for ' . $key);

    return [
        'metric_key' => $key, 'dataStatus' => $status, 'applicable' => $applicable,
        'current' => $current,
        'previous' => brig_an_num($row['previous'] ?? null, 'previous'),
        'history' => $history,
        'target' => brig_an_num($row['target'] ?? null, 'target'),
        'threshold' => brig_an_num($row['threshold'] ?? null, 'threshold'),
        'lowerThreshold' => brig_an_num($row['lowerThreshold'] ?? null, 'lowerThreshold'),
        'upperThreshold' => brig_an_num($row['upperThreshold'] ?? null, 'upperThreshold'),
        'comparisonMissingReason' => brig_an_text($row['comparisonMissingReason'] ?? null, 'comparisonMissingReason', 300),
        'benchmark' => brig_an_num($row['benchmark'] ?? null, 'benchmark'),
        'benchmarkSource' => brig_an_text($row['benchmarkSource'] ?? null, 'benchmarkSource', 200),
        'note' => brig_an_text($row['note'] ?? null, 'note', 1000),
        'dataQuality' => $quality,
        'sourceSystem' => brig_an_text($row['sourceSystem'] ?? null, 'sourceSystem', 200),
        'reportingOwner' => brig_an_text($row['reportingOwner'] ?? null, 'reportingOwner', 200),
        'extractionDate' => brig_an_text($row['extractionDate'] ?? null, 'extractionDate', 40),
        'methodologyNote' => brig_an_text($row['methodologyNote'] ?? null, 'methodologyNote', 1000),
        'provenanceConfidence' => $provenanceConfidence,
    ];
}

function brig_an_is_percent_metric(array $metric): bool
{
    return in_array($metric['data_type'] ?? '', ['percentage','percentage_point'], true);
}

function brig_an_band(float $absPercent): string
{
    if ($absPercent <= 2) return 'negligible';
    if ($absPercent <= 5) return 'minor';
    if ($absPercent <= 15) return 'moderate';
    if ($absPercent <= 30) return 'significant';
    return 'material';
}

function brig_an_interpret_movement(array $metric, ?float $current, ?float $previous, ?float $target, ?float $lower, ?float $upper): string
{
    if ($current === null || $previous === null) return 'unknown';
    $delta = $current - $previous;
    if (abs($delta) < 1e-9) return 'stable';
    $dir = $metric['directionality'] ?? '';
    if ($dir === 'higher_is_better') return $delta > 0 ? 'improving' : 'deteriorating';
    if ($dir === 'lower_is_better') return $delta < 0 ? 'improving' : 'deteriorating';
    if ($dir === 'target_value') {
        if ($target === null) return 'mixed';
        $before = abs($previous - $target); $after = abs($current - $target);
        return abs($after - $before) < 1e-9 ? 'stable' : ($after < $before ? 'improving' : 'deteriorating');
    }
    if ($dir === 'target_range') {
        if (($lower === null || $upper === null) && is_array($metric['target_range'] ?? null) && count($metric['target_range']) === 2) {
            [$lower, $upper] = [(float) $metric['target_range'][0], (float) $metric['target_range'][1]];
        }
        if ($lower === null || $upper === null) return 'mixed';
        $distance = static fn(float $v): float => $v < $lower ? $lower - $v : ($v > $upper ? $v - $upper : 0.0);
        $before = $distance($previous); $after = $distance($current);
        return abs($after - $before) < 1e-9 ? 'stable' : ($after < $before ? 'improving' : 'deteriorating');
    }
    return 'mixed';
}

function brig_an_threshold_breached(array $metric, ?float $current, ?float $threshold, ?float $lower, ?float $upper): bool
{
    if ($current === null) return false;
    $dir = $metric['directionality'] ?? '';
    if ($dir === 'target_value' || $dir === 'target_range') return $lower !== null && $upper !== null && ($current < $lower || $current > $upper);
    if ($threshold === null) return false;
    if ($dir === 'lower_is_better') return $current > $threshold;
    if ($dir === 'higher_is_better') return $current < $threshold;
    return false;
}

function brig_an_target_missed(array $metric, ?float $current, ?float $target): bool
{
    if ($current === null || $target === null) return false;
    $dir = $metric['directionality'] ?? '';
    if ($dir === 'higher_is_better') return $current < $target;
    if ($dir === 'lower_is_better') return $current > $target;
    if ($dir === 'target_value') return abs($current - $target) > 1e-9;
    return false;
}

function brig_an_persistence(array $series): int
{
    $count = 0;
    for ($i = count($series) - 1; $i > 0; $i--) {
        $delta = $series[$i] - $series[$i - 1];
        $prevDelta = $i - 1 > 0 ? $series[$i - 1] - $series[$i - 2] : ($delta <=> 0);
        if (($delta <=> 0) === ($prevDelta <=> 0) && abs($delta) > 1e-12) $count++;
        else break;
    }
    return $count;
}

function brig_an_compute_trend(array $metric, array $obs): array
{
    $current = $obs['current']; $previous = $obs['previous'];
    $hasComparison = $current !== null && $previous !== null;
    $absoluteDelta = $hasComparison ? $current - $previous : null;
    $direction = !$hasComparison ? 'unknown' : ($absoluteDelta > 0 ? 'up' : ($absoluteDelta < 0 ? 'down' : 'flat'));
    $percentageDelta = $hasComparison && abs((float) $previous) > 1e-12 ? ($current - $previous) / abs($previous) * 100 : null;
    $percentagePointDelta = $hasComparison && brig_an_is_percent_metric($metric) ? $absoluteDelta : null;
    $magnitudeBasis = null;
    if ($hasComparison) $magnitudeBasis = brig_an_is_percent_metric($metric) ? ($percentagePointDelta === null ? null : abs($percentagePointDelta)) : ($percentageDelta === null ? null : abs($percentageDelta));
    $band = 'unknown';
    if ($hasComparison) $band = $magnitudeBasis !== null ? brig_an_band($magnitudeBasis) : (abs((float) $absoluteDelta) < 1e-12 ? 'negligible' : 'moderate');
    $outsideTolerance = brig_an_threshold_breached($metric, $current, null, $obs['lowerThreshold'], $obs['upperThreshold']);
    $targetBreached = ($metric['directionality'] ?? '') === 'target_value' ? $outsideTolerance : (brig_an_target_missed($metric, $current, $obs['target']) || (($metric['directionality'] ?? '') === 'target_range' && $outsideTolerance));
    $series = array_merge($obs['history'], array_values(array_filter([$previous, $current], static fn($v) => $v !== null)));
    $magnitudeScores = ['negligible'=>0.1,'minor'=>0.3,'moderate'=>0.6,'significant'=>0.8,'material'=>1.0];
    return [
        'metric_key' => $metric['metric_key'], 'hasComparison' => $hasComparison, 'current' => $current, 'previous' => $previous,
        'absoluteDelta' => $absoluteDelta, 'percentageDelta' => $percentageDelta, 'percentagePointDelta' => $percentagePointDelta,
        'direction' => $direction, 'band' => $band,
        'interpretation' => brig_an_interpret_movement($metric, $current, $previous, $obs['target'], $obs['lowerThreshold'], $obs['upperThreshold']),
        'targetGap' => $current !== null && $obs['target'] !== null ? $current - $obs['target'] : null,
        'hasTargetEvidence' => $obs['target'] !== null || (($metric['directionality'] ?? '') === 'target_range' && $obs['lowerThreshold'] !== null && $obs['upperThreshold'] !== null),
        'targetBreached' => $targetBreached,
        'hasThresholdEvidence' => in_array($metric['directionality'] ?? '', ['target_value','target_range'], true) ? $obs['lowerThreshold'] !== null && $obs['upperThreshold'] !== null : $obs['threshold'] !== null,
        'thresholdBreached' => brig_an_threshold_breached($metric, $current, $obs['threshold'], $obs['lowerThreshold'], $obs['upperThreshold']),
        'persistencePeriods' => $hasComparison ? brig_an_persistence($series) : 0,
        'magnitudeScore' => $magnitudeScores[$band] ?? 0.0,
    ];
}

function brig_an_match_pattern(string $pattern, array $a, array $b): bool
{
    if (!$a['hasComparison'] || !$b['hasComparison']) return false;
    $ai = $a['interpretation']; $bi = $b['interpretation'];
    return match ($pattern) {
        'BOTH_IMPROVE' => $ai === 'improving' && $bi === 'improving',
        'BOTH_DETERIORATE' => $ai === 'deteriorating' && $bi === 'deteriorating',
        'A_IMP_B_DET' => $ai === 'improving' && $bi === 'deteriorating',
        'A_DET_B_IMP' => $ai === 'deteriorating' && $bi === 'improving',
        'A_UP_B_UP' => $a['direction'] === 'up' && $b['direction'] === 'up',
        'A_UP_B_DOWN' => $a['direction'] === 'up' && $b['direction'] === 'down',
        'A_DOWN_B_UP' => $a['direction'] === 'down' && $b['direction'] === 'up',
        'A_DOWN_B_DOWN' => $a['direction'] === 'down' && $b['direction'] === 'down',
        'EITHER_DET' => $ai === 'deteriorating' || $bi === 'deteriorating',
        default => false,
    };
}

function brig_an_evaluate_relationships(array $trends): array
{
    $rules = brig_read_data('relationships.json')['relationship_rules'] ?? [];
    $results = []; $strengthByMetric = []; $pairs = [];
    foreach ($rules as $rule) {
        if (!is_array($rule)) continue;
        $aKey = (string) ($rule['metricA'] ?? ''); $bKey = (string) ($rule['metricB'] ?? '');
        if (!isset($trends[$aKey], $trends[$bKey])) continue;
        $a = $trends[$aKey]; $b = $trends[$bKey];
        if (!$a['hasComparison'] || !$b['hasComparison']) continue;
        $triggered = brig_an_match_pattern((string) ($rule['pattern'] ?? ''), $a, $b);
        $strength = (float) ($rule['strength'] ?? 0);
        $results[] = ['rule_key'=>(string)($rule['rule_key'] ?? ''),'metricKeys'=>[$aKey,$bKey],'type'=>(string)($rule['type'] ?? ''),'triggered'=>$triggered,'interpretation'=>(string)($rule['interpretation'] ?? ''),'strength'=>$strength,'supportedBy'=>$triggered ? [$aKey,$bKey] : []];
        if ($triggered) {
            if (($rule['type'] ?? '') !== 'contradiction') { $pair = [$aKey,$bKey]; sort($pair); $pairs[implode('|',$pair)] = true; }
            foreach ([$aKey,$bKey] as $key) if ($strength > ($strengthByMetric[$key] ?? 0)) $strengthByMetric[$key] = $strength;
        }
    }
    return [$results, $strengthByMetric, count($pairs)];
}

function brig_an_evaluate_contradictions(array $trends, array $observations): array
{
    $defs = [
        'more_activity_less_material' => ['Higher incident volume, but fewer material incidents',['total_security_incidents','material_security_incidents'],'info','Total incident volume increased while material incidents fell. This can reflect stronger detection or better containment rather than a worsening security position; it should not automatically be read as deterioration.',['Cyber-related downtime rising','Material incidents rising in a later period']],
        'vulns_down_kev_up' => ['Vulnerability count fell, but known-exploited vulnerabilities rose',['total_open_vulnerabilities','kev_count'],'watch','The total vulnerability count decreased while known-exploited vulnerabilities increased, indicating a possible concentration of higher-risk exposure despite a lower headline count.',['Internet-facing critical vulnerabilities increasing']],
        'budget_up_outcome_flat' => ['Investment increased without evident outcome movement',['cyber_budget','control_testing_pass_rate'],'watch','Security investment increased while control-testing outcomes did not improve. This raises an investment-effectiveness question; it is not proof of poor management and may reflect lead time.',['Programme delivery slipping','Critical backlog increasing']],
        'risk_improves_appetite_breaches_up' => ['Residual risk score improved, but risk-appetite breaches rose',['residual_risk_score','risk_appetite_breaches'],'watch','The residual risk score improved while risk-appetite breaches increased, suggesting a possible methodology or aggregation inconsistency that warrants review.',['Residual risk metric definition changed','Appetite thresholds tightened']],
        'availability_up_recovery_down' => ['Availability improved, but recovery assurance weakened',['critical_service_availability','restore_test_success_rate'],'elevated','Availability improved while restore-test success fell. Strong day-to-day performance may be masking a resilience evidence gap: recovery is not proven when it matters most.',['DR exercise success also falling','Backup success rate falling']],
        'awareness_high_phishing_high' => ['Awareness completion is high, but phishing failure remains high',['awareness_completion','phishing_failure_rate'],'watch','Awareness completion is high while phishing-simulation failure remains high, highlighting the distinction between compliance activity and behavioural effectiveness.',['Repeat phishing-failure rate rising','High-risk user population growing']],
        'incidents_down_critical_up' => ['Incident volume fell, but critical incidents rose',['total_security_incidents','critical_security_incidents'],'elevated','Overall incident volume fell while critical incidents rose, indicating hidden severity deterioration behind a quieter headline number.',['Material incidents rising','Cyber-related downtime rising']],
    ];
    $t = static fn(string $k): ?array => $trends[$k] ?? null;
    $val = static fn(string $k): ?float => $observations[$k]['current'] ?? null;
    $up = static fn(?array $x): bool => $x && $x['hasComparison'] && $x['direction'] === 'up';
    $down = static fn(?array $x): bool => $x && $x['hasComparison'] && $x['direction'] === 'down';
    $imp = static fn(?array $x): bool => $x && $x['hasComparison'] && $x['interpretation'] === 'improving';
    $det = static fn(?array $x): bool => $x && $x['hasComparison'] && $x['interpretation'] === 'deteriorating';
    $flat = static fn(?array $x): bool => $x && $x['hasComparison'] && $x['direction'] === 'flat';
    $triggered = [
        'more_activity_less_material' => $up($t('total_security_incidents')) && $down($t('material_security_incidents')),
        'vulns_down_kev_up' => $down($t('total_open_vulnerabilities')) && $up($t('kev_count')),
        'budget_up_outcome_flat' => $up($t('cyber_budget')) && ($flat($t('control_testing_pass_rate')) || $det($t('control_testing_pass_rate'))),
        'risk_improves_appetite_breaches_up' => $imp($t('residual_risk_score')) && $up($t('risk_appetite_breaches')),
        'availability_up_recovery_down' => $up($t('critical_service_availability')) && $down($t('restore_test_success_rate')),
        'awareness_high_phishing_high' => $val('awareness_completion') !== null && $val('phishing_failure_rate') !== null && $val('awareness_completion') >= 95 && ($val('phishing_failure_rate') >= 8 || $up($t('phishing_failure_rate'))),
        'incidents_down_critical_up' => $down($t('total_security_incidents')) && $up($t('critical_security_incidents')),
    ];
    $out = [];
    foreach ($defs as $key => [$title,$keys,$severity,$explanation,$counterSignals]) {
        if (empty($triggered[$key])) continue;
        $out[] = ['rule_key'=>$key,'title'=>$title,'metricKeys'=>$keys,'triggered'=>true,'explanation'=>$explanation,'severity'=>$severity,'counterSignals'=>$counterSignals];
    }
    $order = ['elevated'=>0,'watch'=>1,'info'=>2];
    usort($out, static fn($a,$b) => ($order[$a['severity']] ?? 9) <=> ($order[$b['severity']] ?? 9));
    return $out;
}

function brig_an_clamp01(float $n): float { return is_finite($n) ? max(0.0, min(1.0, $n)) : 0.0; }

function brig_an_compute_materiality(array $metric, array $trend, float $relationshipStrength): array
{
    $relationship = brig_an_clamp01($relationshipStrength);
    $targetStrength = 0.0;
    if ($trend['hasTargetEvidence'] && $trend['targetBreached']) {
        if ($trend['thresholdBreached']) $targetStrength = 1.0;
        elseif ($trend['targetGap'] === null || $trend['current'] === null) $targetStrength = 0.4;
        else {
            $gap = abs($trend['targetGap']);
            $ratio = ($metric['unit'] ?? '') === 'percent' ? $gap : $gap / max(abs($trend['current'] - $trend['targetGap']), 1) * 100;
            $targetStrength = $ratio <= 2 ? 0.2 : ($ratio <= 5 ? 0.4 : ($ratio <= 15 ? 0.6 : ($ratio <= 30 ? 0.8 : 1.0)));
        }
    }
    $hasMovement = $trend['hasComparison'] && !in_array($trend['band'], ['negligible','unknown'], true);
    $assessable = $hasMovement || $trend['targetBreached'] || $trend['thresholdBreached'] || $relationship > 0;
    $weights = ['magnitude'=>0.3,'target_gap'=>0.2,'tolerance_breach'=>0.25,'persistence'=>0.15,'relationship_strength'=>0.1];
    $values = ['magnitude'=>$hasMovement ? brig_an_clamp01((float)$trend['magnitudeScore']) : 0.0,'target_gap'=>$targetStrength,'tolerance_breach'=>$trend['thresholdBreached'] ? 1.0 : 0.0,'persistence'=>$trend['hasComparison'] ? brig_an_clamp01($trend['persistencePeriods']/3) : 0.0,'relationship_strength'=>$relationship];
    $contributions = []; $raw = 0.0;
    foreach ($weights as $factor=>$weight) { $weighted = $weight*$values[$factor]; $raw += $weighted; $contributions[] = ['factor'=>$factor,'weight'=>$weight,'value'=>$values[$factor],'weighted'=>$weighted]; }
    $order = ['Not assessable','Low','Moderate','Significant','Material'];
    if (!$assessable) $label = 'Not assessable';
    else {
        $label = ['moderate'=>'Moderate','significant'=>'Significant','material'=>'Material'][$trend['band']] ?? 'Low';
        $stronger = static fn(string $a,string $b): string => array_search($a,$order,true) >= array_search($b,$order,true) ? $a : $b;
        if ($trend['targetBreached']) $label = $stronger($label,'Moderate');
        if ($trend['thresholdBreached']) $label = $stronger($label,'Significant');
        if ($trend['persistencePeriods'] >= 2 && $label !== 'Material') $label = $order[array_search($label,$order,true)+1];
        if ($relationship >= 0.7 && $label !== 'Material') $label = $order[array_search($label,$order,true)+1];
    }
    $tags = is_array($metric['story_tags'] ?? null) ? $metric['story_tags'] : [];
    $business = array_intersect($tags,['business_impact','availability','resilience','breach','ransomware']) ? 0.85 : brig_an_clamp01(((float)($metric['board_relevance'] ?? 0)+(float)($metric['risk_relevance'] ?? 0))/10*0.8);
    $regulatory = array_intersect($tags,['regulatory','compliance','breach']) ? 0.9 : (($metric['category'] ?? '') === 'governance_risk_assurance' ? 0.6 : 0.2);
    $importance = brig_an_clamp01((float)($metric['board_relevance'] ?? 0)/5)*0.35 + brig_an_clamp01((float)($metric['risk_relevance'] ?? 0)/5)*0.35 + $business*0.2 + $regulatory*0.1;
    return ['metric_key'=>$metric['metric_key'],'score'=>$assessable ? round(brig_an_clamp01($raw)*1000)/10 : 0,'signalStrength'=>$label,'assessable'=>$assessable,'inherentImportance'=>round($importance*1000)/10,'contributions'=>$contributions,'band'=>['Low'=>'minor','Moderate'=>'moderate','Significant'=>'significant','Material'=>'material'][$label] ?? 'unknown'];
}

function brig_an_quality_weight(string $q): float { return $q === 'high' ? 1.0 : ($q === 'medium' ? 0.7 : 0.4); }

function brig_an_confidence(int $selectedCount,int $currentCount,int $comparableCount,int $medianPeriods,int $relationshipSupport,int $contradictionCount,float $qualityScore,float $provenanceShare): array
{
    $completeness = $selectedCount > 0 ? $currentCount/$selectedCount : 0;
    $coverage = $selectedCount > 0 ? $comparableCount/$selectedCount : 0;
    $score = $completeness*25 + $coverage*25 + min(max($medianPeriods-1,0)/3,1)*15 + $qualityScore*20 + $provenanceShare*10 + min($relationshipSupport/4,1)*5;
    if ($contradictionCount > 0) $score -= min($contradictionCount*5,20);
    $score = max(0,min(100,$score));
    $level = $score >= 75 ? 'High' : ($score >= 50 ? 'Medium' : ($score >= 25 ? 'Low' : 'Insufficient evidence'));
    if ($contradictionCount >= 2 && ($level === 'High' || $level === 'Medium')) $level = 'Medium';
    if ($currentCount === 0) $level = 'Insufficient evidence';
    elseif ($comparableCount === 0 && $level !== 'Insufficient evidence') $level = 'Low';
    $drivers = ["$currentCount of $selectedCount selected applicable metrics have a current value","$comparableCount of $selectedCount selected applicable metrics have a comparison period","Median history depth is $medianPeriods period(s)",'Data-quality score is '.round($qualityScore*100).'% across entered metrics'];
    if ($provenanceShare > 0) $drivers[] = round($provenanceShare*100).'% of entered metrics include core provenance';
    if ($relationshipSupport > 0) $drivers[] = "$relationshipSupport supporting cross-metric relationship signal(s)";
    if ($contradictionCount > 0) $drivers[] = "$contradictionCount contradictory signal(s) reduce confidence";
    return ['level'=>$level,'boardNarrativeConfidence'=>$level,'score'=>(int)round($score),'drivers'=>$drivers,'note'=>'Confidence is '.strtolower($level).' based on current-value completeness, comparison coverage, median history depth, data quality and provenance; no external benchmark is assumed.','comparablePeriods'=>$medianPeriods,'metricCount'=>$currentCount,'selectedMetricCount'=>$selectedCount,'currentValueCount'=>$currentCount,'relationshipSupport'=>$relationshipSupport,'dataCompleteness'=>round($completeness*100)/100,'comparisonCoverage'=>round($coverage*100)/100,'dataQualityScore'=>round($qualityScore*100)/100,'contradictionCount'=>$contradictionCount];
}

function brig_an_format_metric(?float $value, string $unit, string $currency): string
{
    if ($value === null || !is_finite($value)) return '—';
    if ($unit === 'percent') return rtrim(rtrim(number_format($value,1,'.',''),'0'),'.') . '%';
    if ($unit === 'currency') {
        $sym = ['EUR'=>'€','USD'=>'$','GBP'=>'£','CHF'=>'CHF '][$currency] ?? ($currency.' ');
        $abs = abs($value); $sign = $value < 0 ? '-' : '';
        if ($abs >= 1000000000) return $sign.$sym.round($abs/1000000000,2).'B';
        if ($abs >= 1000000) return $sign.$sym.round($abs/1000000,2).'M';
        if ($abs >= 1000) return $sign.$sym.round($abs/1000,1).'k';
        return $sign.$sym.number_format($abs,0,'.',',');
    }
    if (in_array($unit,['hours','days'],true)) return rtrim(rtrim(number_format($value,1,'.',''),'0'),'.').' '.($unit === 'hours' ? 'hrs' : 'days');
    if (in_array($unit,['score','index'],true)) return rtrim(rtrim(number_format($value,1,'.',''),'0'),'.');
    if ($unit === 'ratio') return rtrim(rtrim(number_format($value,2,'.',''),'0'),'.');
    return number_format($value,0,'.',',');
}


function brig_an_format_delta(?float $value, string $unit, string $currency): string
{
    if ($value === null || !is_finite($value)) return '—';
    $sign = $value > 0 ? '+' : ($value < 0 ? '−' : '±');
    $abs = abs($value);
    if ($unit === 'percent') return $sign . rtrim(rtrim(number_format($abs,1,'.',''),'0'),'.') . ' pp';
    if ($unit === 'currency') return $sign . brig_an_format_metric($abs,'currency',$currency);
    if ($unit === 'hours') return $sign . rtrim(rtrim(number_format($abs,1,'.',''),'0'),'.') . ' hrs';
    if ($unit === 'days') return $sign . rtrim(rtrim(number_format($abs,1,'.',''),'0'),'.') . ' days';
    if ($unit === 'score' || $unit === 'index') return $sign . rtrim(rtrim(number_format($abs,1,'.',''),'0'),'.');
    if ($unit === 'ratio') return $sign . rtrim(rtrim(number_format($abs,2,'.',''),'0'),'.');
    return $sign . number_format($abs,0,'.',',');
}

function brig_an_describe_change(array $trend, array $metric, string $currency): string
{
    $unit = (string) ($metric['unit'] ?? 'count');
    if (!$trend['hasComparison']) {
        $current = brig_an_format_metric($trend['current'],$unit,$currency);
        if ($trend['thresholdBreached']) return $current . '; supplied tolerance breached (current-position assessment only).';
        if ($trend['targetBreached']) return $current . '; supplied target missed (current-position assessment only).';
        return $current . '; current position only — no comparison period provided.';
    }
    $cur = brig_an_format_metric($trend['current'],$unit,$currency);
    $prev = brig_an_format_metric($trend['previous'],$unit,$currency);
    $delta = brig_an_format_delta($trend['absoluteDelta'],$unit,$currency);
    if ($trend['percentagePointDelta'] !== null) $pct = ' (' . $delta . ')';
    elseif ($trend['percentageDelta'] !== null) $pct = ' (' . ($trend['percentageDelta'] > 0 ? '+' : '') . number_format($trend['percentageDelta'],1,'.','') . '%)';
    else $pct = ' (' . $delta . ')';
    return $prev . ' → ' . $cur . $pct;
}

/** Validate input and run the deterministic evidence analysis. */
function brig_analyse_payload(array $body): array
{
    $raw = $body['observations'] ?? null;
    if (!is_array($raw)) brig_an_fail('observations must be an array.');
    if (count($raw) === 0) brig_an_fail('At least one observation is required.');
    if (count($raw) > 200) brig_an_fail('At most 200 observations are accepted per request.');
    $profile = is_array($body['profile'] ?? null) ? $body['profile'] : [];
    $currency = strtoupper(brig_an_text($profile['currency'] ?? 'EUR','profile.currency',12) ?: 'EUR');
    if (!in_array($currency,['EUR','USD','GBP','CHF'],true)) brig_an_fail('Unsupported currency.');

    $library = [];
    foreach (brig_metric_definitions() as $metric) if (is_array($metric) && is_string($metric['metric_key'] ?? null)) $library[$metric['metric_key']] = $metric;
    if (!$library) brig_an_fail('Metric library is unavailable.');
    $observations = [];
    foreach (array_values($raw) as $i => $row) {
        if (!is_array($row)) brig_an_fail('Each observation must be an object.');
        $obs = brig_an_normalise_observation($row,$library,$i);
        if (isset($observations[$obs['metric_key']])) brig_an_fail('Duplicate metric_key: '.$obs['metric_key']);
        $observations[$obs['metric_key']] = $obs;
    }

    $selected = [];
    foreach ($observations as $key=>$obs) {
        if ($obs['applicable'] && $obs['dataStatus'] === 'available' && $obs['current'] !== null && isset($library[$key])) $selected[$key] = ['def'=>$library[$key],'obs'=>$obs];
    }
    $trends = [];
    foreach ($selected as $key=>$pair) $trends[$key] = brig_an_compute_trend($pair['def'],$pair['obs']);
    [$relationshipResults,$strengthByMetric,$relationshipSupport] = brig_an_evaluate_relationships($trends);
    $materiality = [];
    foreach ($selected as $key=>$pair) $materiality[$key] = brig_an_compute_materiality($pair['def'],$trends[$key],(float)($strengthByMetric[$key] ?? 0));
    $contradictions = brig_an_evaluate_contradictions($trends,$observations);

    $findings = [];
    foreach ($trends as $key=>$trend) {
        $mat = $materiality[$key]; $metric = $library[$key]; $obs = $observations[$key];
        if (!$mat['assessable'] || !in_array($mat['signalStrength'],['Moderate','Significant','Material'],true)) continue;
        $kind = $trend['thresholdBreached'] || $trend['targetBreached'] || $trend['interpretation'] === 'deteriorating' ? 'concern' : ($trend['interpretation'] === 'improving' ? 'positive' : 'neutral');
        $targetPart = $obs['target'] !== null && $trend['targetGap'] !== null
            ? ' Target ' . brig_an_format_metric($obs['target'],(string)($metric['unit'] ?? 'count'),$currency) . '; gap ' . brig_an_format_delta($trend['targetGap'],(string)($metric['unit'] ?? 'count'),$currency) . '.'
            : '';
        $thresholdPart = $trend['thresholdBreached'] ? ' Tolerance breached.' : '';
        $trajectoryPart = ($trend['targetBreached'] || $trend['thresholdBreached']) && $trend['hasComparison'] && $trend['interpretation'] === 'improving'
            ? ' The trajectory is improving, but the current position remains outside the supplied target or tolerance.' : '';
        $caveat = is_array($metric['caveats'] ?? null) && isset($metric['caveats'][0]) ? (string) $metric['caveats'][0] : '';
        $findings[] = ['metric_key'=>$key,'kind'=>$kind,'direction'=>$trend['direction'],'magnitude'=>$trend['band'],'materiality'=>$mat['score'],'signalStrength'=>$mat['signalStrength'],'inherentImportance'=>$mat['inherentImportance'],'headline'=>($metric['name'] ?? $key).': '.brig_an_describe_change($trend,$metric,$currency),'evidence'=>trim((string)($metric['executive_meaning'] ?? '').' '.$caveat.$targetPart.$thresholdPart.$trajectoryPart),'dataQuality'=>$obs['dataQuality']];
    }
    $rank = ['Moderate'=>2,'Significant'=>3,'Material'=>4];
    usort($findings,static fn($a,$b) => (($rank[$b['signalStrength']] ?? 0) <=> ($rank[$a['signalStrength']] ?? 0)) ?: (($b['materiality'] <=> $a['materiality']) ?: ($b['inherentImportance'] <=> $a['inherentImportance'])));

    $periodCounts = [];
    foreach ($selected as $pair) $periodCounts[] = count(array_merge($pair['obs']['history'],array_values(array_filter([$pair['obs']['previous'],$pair['obs']['current']],static fn($v) => $v !== null))));
    sort($periodCounts);
    $medianPeriods = $periodCounts ? (int)$periodCounts[intdiv(count($periodCounts)-1,2)] : 0;
    $qualityScore = $selected ? array_sum(array_map(static fn($p) => brig_an_quality_weight($p['obs']['dataQuality']),$selected))/count($selected) : 0;
    $withProvenance = 0;
    foreach ($selected as $pair) if ($pair['obs']['sourceSystem'] !== '' && $pair['obs']['reportingOwner'] !== '' && $pair['obs']['extractionDate'] !== '') $withProvenance++;
    $provenanceShare = $selected ? $withProvenance/count($selected) : 0;
    $comparableCount = count(array_filter($trends,static fn($t) => $t['hasComparison']));
    $selectedApplicable = count(array_filter($observations,static fn($o) => $o['applicable'] && $o['dataStatus'] !== 'not_applicable'));
    $confidence = brig_an_confidence($selectedApplicable,count($selected),$comparableCount,$medianPeriods,$relationshipSupport,count($contradictions),$qualityScore,$provenanceShare);

    $observedMetrics = []; $approvedNumbers = []; $provenance = [];
    foreach ($selected as $key=>$pair) {
        $def = $pair['def']; $obs = $pair['obs'];
        $observedMetrics[] = ['metric_key'=>$key,'name'=>$def['name'] ?? $key,'unit'=>$def['unit'] ?? 'count','current'=>$obs['current'],'previous'=>$obs['previous'],'target'=>$obs['target']];
        $approvedNumbers[] = ['metric_key'=>$key,'label'=>$def['name'] ?? $key,'value'=>brig_an_format_metric($obs['current'],(string)($def['unit'] ?? 'count'),$currency)];
        $provenance[] = ['metric_key'=>$key,'sourceSystem'=>$obs['sourceSystem'],'reportingOwner'=>$obs['reportingOwner'],'extractionDate'=>$obs['extractionDate'],'methodologyNote'=>$obs['methodologyNote'],'confidence'=>$obs['provenanceConfidence'],'benchmark'=>$obs['benchmark'],'benchmarkSource'=>$obs['benchmarkSource']];
    }
    $statusCounts = array_fill_keys(['not_set','available','temporarily_unavailable','not_measured','not_applicable'],0);
    foreach ($observations as $obs) $statusCounts[$obs['dataStatus']]++;

    return [
        'mode'=>'server_side_deterministic','methodology_version'=>'2.0.0','metric_library_version'=>brig_read_data('metric-library.json')['library_version'] ?? null,'rule_version'=>'1.0.0',
        'input_summary'=>['received_metrics'=>count($observations),'selected_applicable'=>$selectedApplicable,'analysed'=>count($selected),'with_comparison'=>$comparableCount,'status_counts'=>$statusCounts],
        'observed_metrics'=>$observedMetrics,'trend_results'=>array_values($trends),'relationship_results'=>$relationshipResults,'triggered_relationships'=>array_values(array_filter($relationshipResults,static fn($r) => $r['triggered'])),'contradictions'=>$contradictions,'materiality'=>array_values($materiality),'findings'=>$findings,'confidence'=>$confidence,'approved_numbers'=>$approvedNumbers,'approved_metric_keys'=>array_keys($selected),'provenance'=>$provenance,'unsupported_inferences'=>[],
    ];
}
