<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require __DIR__ . '/../lib/chat.php';

function expectChat(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

try {
    $database = requirementsDatabase();
    $today = new DateTimeImmutable('2026-12-04', new DateTimeZone('Asia/Colombo'));
    $result = chatUpdate($database, null, ['action' => 'start', 'subcategory_id' => 'DL-01'], $today);
    $token = $result['token'];
    expectChat(is_string($token) && strlen($token) === 64, 'Session token was not created.');
    $find = $database->prepare('SELECT COUNT(*) FROM chat_sessions WHERE token_hash = ?');
    $find->execute([chatTokenHash($token)]);
    expectChat((int) $find->fetchColumn() === 1, 'Session was not persisted.');

    foreach (['Q-001' => '2000-01-01', 'Q-002' => 'B', 'Q-003' => 'Yes', 'Q-004' => 'Yes', 'Q-005' => '2026-01-01', 'Q-007' => 'Offline-method office'] as $id => $answer) {
        $result = chatUpdate($database, $token, ['action' => 'answer', 'question_id' => $id, 'value' => $answer], $today);
    }
    $result = chatUpdate($database, $token, ['action' => 'document', 'document_id' => 'DOC-003', 'value' => 'missing'], $today);
    expectChat($result['session']['document_answers']['DOC-003'] === 'missing', 'Document answer not saved.');
    $result = chatUpdate($database, $token, ['action' => 'answer', 'question_id' => 'Q-003', 'value' => 'No'], $today);
    expectChat(!isset($result['session']['question_answers']['Q-004']) && !isset($result['session']['question_answers']['Q-005']) && $result['answers_cleared'], 'Dependent answers were not cleared.');
    foreach ($result['preparation']['eligibility']['rules'] as $rule) {
        if ($rule['rule']['rule_id'] === 'ER-003') {
            expectChat($rule['status'] === 'unknown', 'Hidden answers affected eligibility.');
        }
    }
    $result = chatUpdate($database, $token, ['action' => 'answer', 'question_id' => 'Q-007', 'value' => 'Online-method office'], $today);
    expectChat(!isset($result['session']['document_answers']['DOC-003']) && $result['answers_cleared'], 'Inapplicable document answer was not cleared.');

    foreach ([
        ['action' => 'answer', 'question_id' => 'Q-004', 'value' => 'Yes'],
        ['action' => 'answer', 'question_id' => 'Q-003', 'value' => 'Maybe'],
        ['action' => 'document', 'document_id' => 'DOC-003', 'value' => 'missing'],
        ['action' => 'answer', 'question_id' => 'Q-003', 'value' => 'Yes', 'extra' => 'unexpected'],
    ] as $invalid) {
        try {
            chatUpdate($database, $token, $invalid, $today);
            throw new RuntimeException('Invalid chat request was accepted.');
        } catch (InvalidArgumentException $expected) {
        }
    }
    $result = chatUpdate($database, $token, ['action' => 'state'], $today);
    expectChat($result['session']['question_answers']['Q-003'] === 'No', 'Invalid request changed stored answers.');
    $update = $database->prepare('UPDATE chat_sessions SET last_active_at = UTC_TIMESTAMP() - INTERVAL 24 HOUR WHERE token_hash = ?');
    $update->execute([chatTokenHash($token)]);
    $result = chatUpdate($database, $token, ['action' => 'state'], $today);
    expectChat($result['session'] === null && $result['expired'] === true, 'Expired session was accessible.');
    $find->execute([chatTokenHash($token)]);
    expectChat((int) $find->fetchColumn() === 0, 'Expired session was not deleted.');

    $result = chatUpdate($database, null, ['action' => 'start', 'subcategory_id' => 'DL-01'], $today);
    $token = $result['token'];
    chatUpdate($database, $token, ['action' => 'reset'], $today);
    $find->execute([chatTokenHash($token)]);
    expectChat((int) $find->fetchColumn() === 0, 'Reset did not delete the session.');
    echo "Chat session tests passed.\n";
} catch (JsonException | RuntimeException $error) {
    fwrite(STDERR, 'Chat test failed: ' . $error->getMessage() . PHP_EOL);
    exit(1);
}
