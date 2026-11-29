<?php
declare(strict_types=1);

$root = sys_get_temp_dir() . '/brig-provider-governance-' . bin2hex(random_bytes(6));
@mkdir($root, 0700, true);
$config = $root . '/config.php';
file_put_contents($config, '<?php return ' . var_export([
    'providers' => [
        'gemini' => [
            'enabled' => false,
            'api_key' => 'AIzaTestKey',
            'model' => 'gemini-3.8-flash',
            'endpoint' => 'http://127.0.0.1:9',
        ],
        'groq' => [
            'enabled' => true,
            'api_key' => 'gsk_test',
            'model' => 'openai/gpt-oss-20b',
            'endpoint' => 'http://127.0.0.1:9',
        ],
    ],
], true) . ';');
putenv('BRIG_CONFIG_PATH=' . $config);

require_once __DIR__ . '/../api/lib/providers.php';

$public = brig_providers_public();
$byKey = [];
foreach ($public as $provider) {
    $byKey[$provider['provider_key']] = $provider;
}
if (($byKey['gemini']['enabled'] ?? true) !== false || ($byKey['gemini']['has_key'] ?? false) !== true) {
    fwrite(STDERR, "FAIL — disabled provider with a key was not represented correctly\n");
    exit(1);
}
if (($byKey['groq']['enabled'] ?? false) !== true) {
    fwrite(STDERR, "FAIL — enabled provider with a key was not usable\n");
    exit(1);
}

$res = brig_call_provider('gemini', 'system', 'user');
if (($res['error'] ?? '') !== 'Provider disabled') {
    fwrite(STDERR, "FAIL — disabled provider was called or returned the wrong error\n");
    exit(1);
}

echo "OK — provider enabled flags govern public metadata and provider invocation\n";
