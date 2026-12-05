<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require __DIR__ . '/../lib/preparation.php';
require __DIR__ . '/../lib/gemini.php';

try {
    $database = requirementsDatabase();
    $preparation = evaluatePreparation(
        $database,
        'DL-01',
        ['Q-001' => '2000-01-01', 'Q-002' => 'B', 'Q-003' => 'Yes'],
        ['DOC-002' => 'missing'],
        new DateTimeImmutable('2026-12-04', new DateTimeZone('Asia/Colombo'))
    );
    $records = geminiPublicRecords($preparation, 'documents');
    $payload = json_encode(geminiPayload($records, 'documents'), JSON_THROW_ON_ERROR);
    $emptyPreparation = evaluatePreparation($database, 'DL-01', [], [], new DateTimeImmutable('2026-12-04', new DateTimeZone('Asia/Colombo')));
    $emptyPayload = json_encode(geminiPayload(geminiPublicRecords($emptyPreparation, 'documents'), 'documents'), JSON_THROW_ON_ERROR);
    if ($payload !== $emptyPayload || str_contains($payload, '2000-01-01') || str_contains($payload, 'question_answers')) {
        throw new RuntimeException('Personal answers entered the Gemini payload.');
    }
    $rulesPayload = geminiPayload(geminiPublicRecords($preparation, 'eligibility'), 'eligibility');
    $emptyRulesPayload = geminiPayload(geminiPublicRecords($emptyPreparation, 'eligibility'), 'eligibility');
    if ($rulesPayload !== $emptyRulesPayload) {
        throw new RuntimeException('Eligibility answers affected the Gemini payload.');
    }
    $ids = array_reverse(array_keys($records));
    $selected = array_map(static fn(string $id): array => ['id' => $id, 'field' => 'name'], $ids);
    $makeResponse = static fn(array $items): string => json_encode([
        'candidates' => [[
            'finishReason' => 'STOP',
            'content' => ['parts' => [['text' => json_encode(['records' => $items], JSON_THROW_ON_ERROR)]]],
        ]],
    ], JSON_THROW_ON_ERROR);
    $ordered = geminiOrderRecords($makeResponse($selected), $records);
    $first = $records[$ids[0]];
    $first['highlight'] = $first['name'];
    if (array_column($ordered, 'id') !== $ids || $ordered[0] !== $first) {
        throw new RuntimeException('Gemini ordering changed original records.');
    }
    $unknown = $selected;
    $unknown[0]['id'] = 'DOC-999';
    $invalidField = $selected;
    $invalidField[0]['field'] = 'invented';
    $emptyField = $selected;
    $emptyField[0]['field'] = 'details';
    $emptyRecords = $records;
    $emptyRecords[$emptyField[0]['id']]['details'] = '';
    try {
        geminiOrderRecords($makeResponse($emptyField), $emptyRecords);
        throw new RuntimeException('An empty source field was accepted.');
    } catch (RuntimeException $error) {
        if ($error->getMessage() === 'An empty source field was accepted.') {
            throw $error;
        }
    }
    foreach ([array_fill(0, count($selected), $selected[0]), $unknown, array_slice($selected, 1), $invalidField] as $invalid) {
        try {
            geminiOrderRecords($makeResponse($invalid), $records);
            throw new RuntimeException('Invalid Gemini selection was accepted.');
        } catch (RuntimeException $error) {
            if ($error->getMessage() === 'Invalid Gemini selection was accepted.') {
                throw $error;
            }
            putenv('GEMINI_API_KEY=invalid key');
            try {
                geminiRequest($records, 'documents');
                throw new RuntimeException('An invalid Gemini key was accepted.');
            } catch (GeminiConfigurationException $expected) {
            } finally {
                putenv('GEMINI_API_KEY');
            }
        }
    }
    echo "Gemini payload and response tests passed.\n";
} catch (JsonException | RuntimeException $error) {
    fwrite(STDERR, 'Gemini test failed: ' . $error->getMessage() . PHP_EOL);
    exit(1);
}
