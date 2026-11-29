<?php
// Temporary test config: a provider with a key but enabled=false, plus an
// unreachable endpoint to exercise provider error handling.
return [
    'ai' => ['token_store_path' => __DIR__ . '/ai-token-store-test2'],
    'providers' => [
        'gemini' => [
            'api_key' => 'test-fake-key',
            'enabled' => false,
            'model' => 'gemini-3.8-flash',
            'endpoint' => 'http://127.0.0.1:9/nope',
        ],
    ],
];
