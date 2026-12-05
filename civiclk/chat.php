<?php
declare(strict_types=1);

require __DIR__ . '/lib/requirements.php';
require __DIR__ . '/lib/gemini.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');
ini_set('display_errors', '0');

function chatResponse(int $status, array $response): never
{
    http_response_code($status);
    echo json_encode($response, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
    exit;
}

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    header('Allow: POST');
    chatResponse(405, ['error' => 'Use POST for assistant requests.']);
}
if (!preg_match('/\Aapplication\/json(?:\s*;|$)/i', $_SERVER['CONTENT_TYPE'] ?? '')) {
    chatResponse(415, ['error' => 'Expected a JSON request.']);
}
$secure = isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off';
$origin = $_SERVER['HTTP_ORIGIN'] ?? null;
if ($origin !== null && $origin !== ($secure ? 'https://' : 'http://') . ($_SERVER['HTTP_HOST'] ?? '')) {
    chatResponse(403, ['error' => 'Cross-origin assistant requests are not allowed.']);
}

try {
    $body = file_get_contents('php://input', false, null, 0, 262145);
    if ($body === false || strlen($body) > 262144) {
        chatResponse(413, ['error' => 'Conversation is too long. Please start a new conversation.']);
    }
    try {
        $request = json_decode($body, true, 32, JSON_THROW_ON_ERROR);
    } catch (JsonException $error) {
        throw new InvalidArgumentException('Invalid JSON request.', 0, $error);
    }
    if (!is_array($request) || array_is_list($request)) {
        throw new InvalidArgumentException('Invalid chat request.');
    }
    $action = $request['action'] ?? null;
    if ($action === 'state' || $action === 'reset') {
        chatResponse(200, ['session' => null, 'conversation' => []]);
    }
    if ($action !== 'service-select' && $action !== 'message') {
        throw new InvalidArgumentException('Invalid action.');
    }
    $id = $action === 'service-select'
        ? ($request['subcategory_id'] ?? null)
        : ($request['session']['subcategory_id'] ?? null);
    if (!is_string($id) || $id === '') {
        throw new InvalidArgumentException('Select a service first.');
    }
    $requirements = portalRequirements();
    $subcategory = null;
    foreach ($requirements['Subcategories'] as $entry) {
        if ($entry['subcategory_id'] === $id) {
            $subcategory = $entry;
            break;
        }
    }
    if ($subcategory === null) {
        throw new InvalidArgumentException('Service not found.');
    }
    $session = ['subcategory_id' => $id];
    if ($action === 'service-select') {
        chatResponse(200, ['session' => $session, 'conversation' => []]);
    }
    $text = $request['text'] ?? null;
    $conversation = $request['conversation'] ?? null;
    if (!is_string($text) || trim($text) === '' || strlen($text) > 4000) {
        throw new InvalidArgumentException('Enter a message of up to 4,000 bytes.');
    }
    if (!is_array($conversation) || !array_is_list($conversation) || count($conversation) > 100 || count($conversation) % 2 !== 0) {
        throw new InvalidArgumentException('Conversation is invalid or too long. Please start a new conversation.');
    }
    foreach ($conversation as $index => $item) {
        if (!is_array($item) || ($item['role'] ?? null) !== ($index % 2 === 0 ? 'user' : 'assistant')
            || !isset($item['text']) || !is_string($item['text']) || trim($item['text']) === ''
            || strlen($item['text']) > 16000) {
            throw new InvalidArgumentException('Invalid conversation history.');
        }
    }
    $conversation[] = ['role' => 'user', 'text' => trim($text)];
    $context = geminiServiceContext($requirements, $subcategory);
    $reply = geminiChat(array_slice($conversation, -21), $context);
    if ($reply === '') {
        throw new RuntimeException('Gemini returned an empty response.');
    }
    $conversation[] = ['role' => 'assistant', 'text' => $reply];
    chatResponse(200, ['session' => $session, 'conversation' => $conversation]);
} catch (InvalidArgumentException $error) {
    chatResponse(400, ['error' => $error->getMessage()]);
} catch (GeminiConfigurationException $error) {
    error_log('Chat configuration error: ' . $error->getMessage());
    chatResponse(503, ['error' => 'The AI assistant is not configured on this server. Please contact support.']);
} catch (Throwable $error) {
    error_log('Chat error: ' . $error->getMessage());
    chatResponse(503, ['error' => 'The AI assistant is temporarily unavailable. Please try again later.']);
}
