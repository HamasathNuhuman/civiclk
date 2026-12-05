<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require __DIR__ . '/../lib/requirements.php';
require __DIR__ . '/../lib/gemini.php';

$data = portalRequirements();
$path = null;
foreach ($data['Subcategories'] as $entry) {
    if ($entry['subcategory_id'] === 'NIC-01') {
        $path = $entry;
        break;
    }
}
if ($path === null) {
    throw new RuntimeException('NIC pathway is missing.');
}
$context = geminiServiceContext($data, $path);
foreach ($data['Documents'] as $document) {
    if ($document['subcategory_id'] === 'NIC-01' && !str_contains($context, $document['document_name'])) {
        throw new RuntimeException('A pathway document is missing from the context.');
    }
}
if (!str_contains($context, $path['subcategory_name']) || !str_contains($context, 'Questions')) {
    throw new RuntimeException('Service context is incomplete.');
}
$payload = geminiConversationPayload([
    ['role' => 'user', 'text' => 'First question'],
    ['role' => 'assistant', 'text' => 'First answer'],
    ['role' => 'user', 'text' => 'Follow-up'],
], $context);
if (array_column($payload['contents'], 'role') !== ['user', 'model', 'user']
    || $payload['contents'][1]['parts'][0]['text'] !== 'First answer') {
    throw new RuntimeException('Gemini conversation history is incorrect.');
}
echo "Conversation context and history tests passed.\n";
