<?php
declare(strict_types=1);

require_once __DIR__ . '/preparation.php';

function chatTokenHash(?string $token): ?string
{
    return $token !== null && preg_match('/\A[0-9a-f]{64}\z/', $token) ? hash('sha256', $token) : null;
}

function chatDecodedAnswers(string $json): array
{
    $data = json_decode($json, true, 512, JSON_THROW_ON_ERROR);
    if (!is_array($data)) {
        throw new RuntimeException('Invalid stored chat answers.');
    }
    return $data;
}

function chatPreparation(PDO $database, array $session, DateTimeImmutable $today): array
{
    return evaluatePreparation($database, $session['subcategory_id'], $session['question_answers'], $session['document_answers'], $today);
}

function chatPruneAnswers(array &$session, array $preparation): bool
{
    $ready = [];
    foreach ($preparation['questions'] as $entry) {
        if ($entry['status'] === 'ready') {
            $ready[$entry['question']['question_id']] = true;
        }
    }
    $applicable = [];
    foreach ($preparation['documents'] as $entry) {
        if ($entry['applicability'] === 'applicable') {
            $applicable[$entry['document']['document_id']] = true;
        }
    }
    $questions = array_intersect_key($session['question_answers'], $ready);
    $documents = array_intersect_key($session['document_answers'], $applicable);
    $cleared = count($questions) !== count($session['question_answers']) || count($documents) !== count($session['document_answers']);
    $session['question_answers'] = $questions;
    $session['document_answers'] = $documents;
    return $cleared;
}

function chatCleanStoredAnswers(PDO $database, array &$session, DateTimeImmutable $today): bool
{
    $questions = subcategoryQuestions($database, $session['subcategory_id']);
    $documents = array_column(preparationRows($database, 'Documents', $session['subcategory_id']), null, 'document_id');
    $cleared = false;
    foreach ($session['question_answers'] as $id => $value) {
        try {
            validateQuestionAnswers($questions, [$id => $value], $today);
        } catch (InvalidArgumentException $error) {
            unset($session['question_answers'][$id]);
            $cleared = true;
        }
    }
    foreach ($session['document_answers'] as $id => $value) {
        if (!isset($documents[$id]) || !in_array($value, ['have', 'missing', 'unsure'], true)) {
            unset($session['document_answers'][$id]);
            $cleared = true;
        }
    }
    return $cleared;
}

function chatUpdate(PDO $database, ?string $token, array $request, DateTimeImmutable $today): array
{
    $action = $request['action'] ?? null;
    $allowed = [
        'state' => ['action'],
        'start' => ['action', 'subcategory_id'],
        'answer' => ['action', 'question_id', 'value'],
        'document' => ['action', 'document_id', 'value'],
        'message' => ['action', 'text'],
        'reset' => ['action'],
    ];
    if (!is_string($action) || !isset($allowed[$action]) || array_diff(array_keys($request), $allowed[$action])) {
        throw new InvalidArgumentException('Invalid chat request.');
    }
    if ($action === 'start' && (!isset($request['subcategory_id']) || !is_string($request['subcategory_id']))) {
        throw new InvalidArgumentException('Choose a pathway.');
    }
    if (in_array($action, ['answer', 'document'], true)) {
        $idField = $action === 'answer' ? 'question_id' : 'document_id';
        if (!isset($request[$idField], $request['value']) || !is_string($request[$idField]) || !is_string($request['value'])) {
            throw new InvalidArgumentException('Invalid chat answer.');
        }
    }
    if ($action === 'message' && (!isset($request['text']) || !is_string($request['text']) || strlen(trim($request['text'])) === 0)) {
        throw new InvalidArgumentException('Message cannot be empty.');
    }

    $hash = chatTokenHash($token);
    $database->beginTransaction();
    try {
        $session = false;
        $expired = false;
        $conversation = [];
        if ($hash !== null) {
            $query = $database->prepare('SELECT subcategory_id, question_answers, document_answers, conversation_history, last_active_at <= UTC_TIMESTAMP() - INTERVAL 24 HOUR AS expired FROM chat_sessions WHERE token_hash = ? FOR UPDATE');
            $query->execute([$hash]);
            $session = $query->fetch();
            if ($session !== false && (int) $session['expired'] === 1) {
                $delete = $database->prepare('DELETE FROM chat_sessions WHERE token_hash = ?');
                $delete->execute([$hash]);
                $session = false;
                $expired = true;
            } elseif ($session !== false && isset($session['conversation_history'])) {
                $conversation = json_decode($session['conversation_history'], true, 128, JSON_THROW_ON_ERROR) ?? [];
            }
        }
        if ($action === 'start') {
            $newSession = [
                'subcategory_id' => $request['subcategory_id'],
                'question_answers' => [],
                'document_answers' => [],
            ];
            $preparation = chatPreparation($database, $newSession, $today);
            if ($session !== false) {
                $delete = $database->prepare('DELETE FROM chat_sessions WHERE token_hash = ?');
                $delete->execute([$hash]);
            }
            $newToken = bin2hex(random_bytes(32));
            $insert = $database->prepare("INSERT INTO chat_sessions (token_hash, subcategory_id, question_answers, document_answers, conversation_history, last_active_at) VALUES (?, ?, '[]', '[]', '[]', UTC_TIMESTAMP())");
            $insert->execute([chatTokenHash($newToken), $newSession['subcategory_id']]);
            $database->commit();
            return ['token' => $newToken, 'session' => $newSession, 'preparation' => $preparation, 'conversation' => [], 'expired' => false];
        }
        if ($action === 'reset') {
            if ($session !== false) {
                $delete = $database->prepare('DELETE FROM chat_sessions WHERE token_hash = ?');
                $delete->execute([$hash]);
            }
            $database->commit();
            return ['token' => null, 'session' => null, 'preparation' => null, 'conversation' => [], 'expired' => $expired];
        }
        if ($session === false) {
            $database->commit();
            return ['token' => null, 'session' => null, 'preparation' => null, 'conversation' => [], 'expired' => $expired || $hash !== null];
        }
        unset($session['expired']);
        $session['question_answers'] = chatDecodedAnswers($session['question_answers']);
        $session['document_answers'] = chatDecodedAnswers($session['document_answers']);
        $cleared = chatCleanStoredAnswers($database, $session, $today);
        $preparation = chatPreparation($database, $session, $today);
        $cleared = chatPruneAnswers($session, $preparation) || $cleared;

        if ($action === 'message') {
            if (!is_array($conversation)) $conversation = [];
            $conversation[] = ['role' => 'user', 'text' => trim($request['text'])];
            $cleared = false;
        } elseif ($action === 'answer' || $action === 'document') {
            $kind = $action === 'answer' ? 'question' : 'document';
            $id = $request[$kind . '_id'];
            $found = false;
            foreach ($preparation[$kind === 'question' ? 'questions' : 'documents'] as $entry) {
                if ($entry[$kind][$kind . '_id'] === $id
                    && ($kind === 'question' ? $entry['status'] === 'ready' : $entry['applicability'] === 'applicable')) {
                    if ($kind === 'question' && !in_array($entry['question']['answer_type'], ['Date', 'Yes/No', 'Dropdown', 'Multiple choice'], true)) {
                        throw new InvalidArgumentException('This question type is not supported by the assistant.');
                    }
                    $found = true;
                    break;
                }
            }
            if (!$found) {
                throw new InvalidArgumentException('This item is not currently available to answer.');
            }
            $field = $kind === 'question' ? 'question_answers' : 'document_answers';
            if ($request['value'] === '') {
                unset($session[$field][$id]);
            } else {
                $session[$field][$id] = $request['value'];
            }
        }
        $preparation = chatPreparation($database, $session, $today);
        $cleared = chatPruneAnswers($session, $preparation) || $cleared;
        $preparation = chatPreparation($database, $session, $today);
        $update = $database->prepare('UPDATE chat_sessions SET question_answers = ?, document_answers = ?, conversation_history = ?, last_active_at = UTC_TIMESTAMP() WHERE token_hash = ?');
        $update->execute([
            json_encode($session['question_answers'], JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
            json_encode($session['document_answers'], JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
            json_encode($conversation, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
            $hash,
        ]);
        $database->commit();
        return ['token' => $token, 'session' => $session, 'preparation' => $preparation, 'conversation' => $conversation, 'expired' => false, 'answers_cleared' => $cleared];
    } finally {
        if ($database->inTransaction()) {
            $database->rollBack();
        }
    }
}
