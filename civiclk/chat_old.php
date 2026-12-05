<?php
declare(strict_types=1);

require __DIR__ . '/lib/chat.php';
require __DIR__ . '/lib/gemini.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');

function chatResponse(int $status, array $response): never
{
    http_response_code($status);
    echo json_encode($response, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
    exit;
}

// Support both MySQL and JSON snapshot modes
$storageMode = getenv('REQUIREMENTS_STORAGE') ?: 'snapshot';
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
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
    $body = file_get_contents('php://input', false, null, 0, 16385);
    if ($body === false || strlen($body) > 16384) {
        chatResponse(413, ['error' => 'Request is too large.']);
    }
    try {
        $request = json_decode($body, true, 32, JSON_THROW_ON_ERROR);
    } catch (JsonException $error) {
        throw new InvalidArgumentException('Invalid JSON request.', 0, $error);
    }
    if (!is_array($request) || array_is_list($request)) {
        throw new InvalidArgumentException('Invalid chat request.');
    }
    $geminiTopic = null;
    $conversationMessage = null;
    if (($request['action'] ?? null) === 'gemini') {
        if (array_diff(array_keys($request), ['action', 'topic'])
            || !isset($request['topic']) || !is_string($request['topic'])
            || !in_array($request['topic'], ['documents', 'eligibility'], true)) {
            throw new InvalidArgumentException('Choose a supported Gemini topic.');
        }
        $geminiTopic = $request['topic'];
        $request = ['action' => 'state'];
    } elseif (($request['action'] ?? null) === 'message') {
        $conversationMessage = $request['text'] ?? '';
    }
    $cookie = $_COOKIE['civiclk_chat'] ?? null;
    $result = chatUpdate(
        requirementsDatabase(),
        is_string($cookie) ? $cookie : null,
        $request,
        new DateTimeImmutable('now', new DateTimeZone('Asia/Colombo'))
    );
    if ($geminiTopic !== null && $result['session'] !== null) {
        $records = geminiPublicRecords($result['preparation'], $geminiTopic);
        $result['gemini'] = ['topic' => $geminiTopic, 'records' => geminiRequest($records, $geminiTopic)];
    }
    
    if ($conversationMessage !== null && $result['session'] !== null) {
        try {
            $requirements = portalRequirements();
            $systemContext = geminiConversationContext($result['preparation'], $result['session']['subcategory_id'], $requirements);
            $replyText = geminiChat($result['conversation'], $systemContext);
            if ($replyText) {
                $result['conversation'][] = ['role' => 'assistant', 'text' => $replyText];
            }
        } catch (GeminiConfigurationException $error) {
            error_log('Assistant error: ' . $error->getMessage());
            chatResponse(503, ['error' => 'Gemini is not configured correctly. Please ask the site administrator to check the API key and model.']);
        }
    }
    $cookiePath = rtrim(str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'])), '/') . '/';
    setcookie('civiclk_chat', $result['token'] ?? '', [
        'expires' => $result['token'] === null ? time() - 3600 : time() + 86400,
        'path' => $cookiePath,
        'secure' => $secure,
        'httponly' => true,
        'samesite' => 'Strict',
    ]);
    unset($result['token']);
    chatResponse(200, $result);
} catch (InvalidArgumentException $error) {
    chatResponse(400, ['error' => $error->getMessage()]);
} catch (GeminiConfigurationException $error) {
    error_log('Assistant error: ' . $error->getMessage());
    chatResponse(503, ['error' => 'Gemini is not configured correctly. Please ask the site administrator to check the API key and model.']);
} catch (RuntimeException | JsonException $error) {
    error_log('Assistant error: ' . $error->getMessage());
    chatResponse(503, ['error' => 'The assistant is temporarily unavailable. Please try again later.']);
}
