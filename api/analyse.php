<?php
declare(strict_types=1);
require_once __DIR__ . '/lib/bootstrap.php';
require_once __DIR__ . '/lib/ratelimit.php';
require_once __DIR__ . '/lib/analysis_engine.php';

brig_apply_headers();
brig_require_method('POST');

$body = brig_read_json_input(brig_request_limit('analysis', 1048576));

// This endpoint performs deterministic computation but does not persist or
// transmit data. It is still bounded because it is public and CPU-bearing.
$analysisPerHour = (int) (brig_config()['governor']['analysis_per_ip_per_hour'] ?? 60);
if ($analysisPerHour <= 0 || !brig_counter_hit('analysis-hour:' . brig_client_ip(), $analysisPerHour, 3600)) {
    header('Retry-After: 3600');
    brig_error('Hourly analysis limit exceeded. Please try again later.', 429, 'rate_limited_analysis');
}

try {
    $analysis = brig_analyse_payload(is_array($body) ? $body : []);
} catch (InvalidArgumentException $e) {
    brig_error($e->getMessage(), 400, 'invalid_analysis_input');
}

brig_respond(['ok' => true] + $analysis);
