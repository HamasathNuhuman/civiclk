<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require __DIR__ . '/../lib/preparation.php';

function entryById(array $entries, string $kind, string $id): array
{
    foreach ($entries as $entry) {
        if ($entry[$kind][$kind . '_id'] === $id) {
            return $entry;
        }
    }
    throw new RuntimeException("Missing {$kind} {$id}.");
}

function expectFields(array $entry, array $expected): void
{
    foreach ($expected as $key => $value) {
        if (!array_key_exists($key, $entry) || $entry[$key] !== $value) {
            throw new RuntimeException("Unexpected {$key}: " . json_encode($entry));
        }
    }
}

try {
    $database = requirementsDatabase();
    $today = new DateTimeImmutable('2026-12-04', new DateTimeZone('Asia/Colombo'));
    $answers = ['Q-001' => '2000-01-01', 'Q-002' => 'B', 'Q-003' => 'Yes', 'Q-004' => 'Yes', 'Q-005' => '2026-01-01'];
    $result = evaluatePreparation($database, 'DL-01', $answers + ['Q-007' => 'Offline-method office'], ['DOC-002' => 'missing', 'DOC-003' => 'missing', 'DOC-004' => 'missing'], $today);
    expectFields(entryById($result['questions'], 'question', 'Q-005'), ['status' => 'ready']);
    $doc = entryById($result['documents'], 'document', 'DOC-002');
    expectFields($doc, ['applicability' => 'applicable', 'availability' => 'missing', 'guidance_status' => 'available']);
    if (count($doc['guidance']) !== 1 || $doc['guidance'][0]['guidance_id'] !== 'G-001') {
        throw new RuntimeException('Mapped missing-document guidance was not returned.');
    }
    expectFields(entryById($result['documents'], 'document', 'DOC-003'), ['applicability' => 'applicable', 'availability' => 'missing', 'guidance_status' => 'not_mapped']);
    expectFields(entryById($result['documents'], 'document', 'DOC-004'), ['applicability' => 'unknown', 'availability' => 'clarification', 'guidance' => []]);
    expectFields(entryById($result['eligibility']['rules'], 'rule', 'ER-003'), ['status' => 'met']);

    foreach ([
        ['Online-method office', 'not_applicable', 'not_applicable'],
        ['Not sure', 'unknown', 'clarification'],
        [null, 'unknown', 'clarification'],
    ] as [$method, $applicability, $availability]) {
        $result = evaluatePreparation($database, 'DL-01', ['Q-007' => $method], ['DOC-003' => 'missing', 'DOC-002' => 'unsure'], $today);
        expectFields(entryById($result['documents'], 'document', 'DOC-003'), ['applicability' => $applicability, 'availability' => $availability, 'guidance' => []]);
        expectFields(entryById($result['documents'], 'document', 'DOC-002'), ['availability' => 'clarification', 'guidance' => [], 'guidance_status' => 'not_requested']);
    }
    $result = evaluatePreparation($database, 'DL-01', [], ['DOC-002' => 'have'], $today);
    expectFields(entryById($result['documents'], 'document', 'DOC-002'), ['availability' => 'available', 'guidance' => []]);

    $answers['Q-003'] = 'No';
    $result = evaluatePreparation($database, 'DL-01', $answers, [], $today);
    expectFields(entryById($result['questions'], 'question', 'Q-004'), ['status' => 'not_applicable']);
    expectFields(entryById($result['questions'], 'question', 'Q-005'), ['status' => 'not_applicable']);
    expectFields(entryById($result['eligibility']['rules'], 'rule', 'ER-003'), ['status' => 'unknown']);
    expectFields(entryById(evaluateRules($database, 'DL-01', $answers, $today)['rules'], 'rule', 'ER-003'), ['status' => 'unknown']);
    $answers['Q-003'] = 'Yes';
    $answers['Q-004'] = 'No';
    $result = evaluatePreparation($database, 'DL-01', $answers, [], $today);
    expectFields(entryById($result['questions'], 'question', 'Q-005'), ['status' => 'not_applicable']);
    expectFields(entryById($result['eligibility']['rules'], 'rule', 'ER-003'), ['status' => 'not_met']);
    unset($answers['Q-002']);
    $result = evaluatePreparation($database, 'DL-01', $answers, [], $today);
    expectFields(entryById($result['questions'], 'question', 'Q-003'), ['status' => 'unknown']);
    expectFields(entryById($result['eligibility']['rules'], 'rule', 'ER-002'), ['status' => 'unknown']);

    foreach ([[['Q-007' => 'other'], []], [[], ['DOC-002' => 'maybe']], [[], ['DOC-999' => 'missing']]] as [$questionAnswers, $documentAnswers]) {
        try {
            evaluatePreparation($database, 'DL-01', $questionAnswers, $documentAnswers, $today);
            throw new RuntimeException('Invalid answer was accepted.');
        } catch (InvalidArgumentException $expected) {
        }
    }

    $database->beginTransaction();
    try {
        $database->exec("UPDATE questions SET `options` = 'Online-method office;Offline-method office' WHERE question_id = 'Q-007'");
        $result = evaluatePreparation($database, 'DL-01', ['Q-007' => 'Offline-method office'], ['DOC-003' => 'missing'], $today);
        expectFields(entryById($result['questions'], 'question', 'Q-007'), ['status' => 'unknown', 'reason' => 'source_changed']);
        expectFields(entryById($result['documents'], 'document', 'DOC-003'), ['applicability' => 'unknown', 'reason' => 'source_changed', 'availability' => 'clarification']);
        $database->exec("UPDATE missing_guidance SET customer_guidance = CONCAT(customer_guidance, ' changed') WHERE guidance_id = 'G-001'");
        $result = evaluatePreparation($database, 'DL-01', [], ['DOC-002' => 'missing'], $today);
        expectFields(entryById($result['documents'], 'document', 'DOC-002'), ['guidance' => [], 'guidance_status' => 'source_changed']);
        $database->exec("UPDATE documents SET document_name = CONCAT(document_name, ' changed') WHERE document_id = 'DOC-002'");
        $result = evaluatePreparation($database, 'DL-01', [], ['DOC-002' => 'missing'], $today);
        expectFields(entryById($result['documents'], 'document', 'DOC-002'), ['applicability' => 'unknown', 'reason' => 'source_changed', 'availability' => 'clarification', 'guidance' => []]);
    } finally {
        $database->rollBack();
    }
    echo "Preparation tests passed.\n";
} catch (JsonException | RuntimeException $error) {
    fwrite(STDERR, 'Preparation test failed: ' . $error->getMessage() . PHP_EOL);
    exit(1);
}
