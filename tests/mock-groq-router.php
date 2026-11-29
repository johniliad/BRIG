<?php
// Mock Groq-compatible endpoint for testing provider selection.
function brig_mock_prompt_facts(): array
{
    $request = json_decode((string) file_get_contents('php://input'), true);
    $content = '';
    if (is_array($request)) {
        $content = (string) ($request['messages'][1]['content'] ?? $request['messages'][0]['content'] ?? '');
        if ($content === '' && isset($request['contents'][0]['parts'][0]['text'])) {
            $content = (string) $request['contents'][0]['parts'][0]['text'];
        }
    }
    $start = strpos($content, '{');
    $end = strrpos($content, '}');
    if ($start === false || $end === false || $end <= $start) {
        return [];
    }
    $facts = json_decode(substr($content, $start, $end - $start + 1), true);
    return is_array($facts) ? $facts : [];
}

function brig_mock_board_actions(array $facts): array
{
    $out = [];
    foreach ((array) ($facts['board_actions'] ?? []) as $action) {
        if (!is_array($action)) {
            continue;
        }
        $category = (string) ($action['category'] ?? '');
        $source = (string) ($action['source_title'] ?? $action['title'] ?? '');
        if ($category === '' || $source === '') {
            continue;
        }
        $out[] = [
            'category' => $category,
            'source_title' => $source,
            'title' => $source,
            'rationale' => (string) ($action['rationale'] ?? 'Maintain board oversight.'),
        ];
    }
    return $out;
}

$facts = brig_mock_prompt_facts();
$inner = json_encode([
    'executive_headline' => 'Mock Groq headline',
    'executive_summary' => 'Mock Groq summary with no numbers.',
    'key_risks' => [],
    'key_achievements' => [],
    'strategic_priorities' => [],
    'board_actions' => brig_mock_board_actions($facts),
]);
header('Content-Type: application/json');
echo json_encode(['choices' => [['message' => ['content' => $inner]]]]);
