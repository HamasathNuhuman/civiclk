<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require __DIR__ . '/../lib/evaluation.php';

function assertRule(array $result, string $ruleId, string $status, string $reason): void
{
    foreach ($result['rules'] as $entry) {
        if ($entry['rule']['rule_id'] === $ruleId) {
            if ($entry['status'] !== $status || $entry['reason'] !== $reason) {
                throw new RuntimeException("Unexpected result for {$ruleId}.");
            }
            return;
        }
    }
    throw new RuntimeException("Missing rule {$ruleId}.");
}

try {
    $database = requirementsDatabase();
    $timezone = new DateTimeZone('Asia/Colombo');
    $today = new DateTimeImmutable('2026-12-04', $timezone);
    $result = evaluateRules($database, 'DL-01', ['Q-001' => '2009-12-04', 'Q-002' => 'B', 'Q-003' => 'Yes'], $today);
    assertRule($result, 'ER-001', 'met', 'evaluated');
    assertRule($result, 'ER-002', 'met', 'evaluated');
    assertRule($result, 'ER-003', 'not_met', 'evaluated');
    if ($result['overall_status'] !== 'unknown') {
        throw new RuntimeException('Overall eligibility must remain unknown.');
    }
    $result = evaluateRules($database, 'DL-01', ['Q-001' => '2009-12-05'], $today);
    assertRule($result, 'ER-001', 'not_met', 'evaluated');
    assertRule($result, 'ER-002', 'unknown', 'insufficient_information');
    $result = evaluateRules($database, 'DL-01', ['Q-001' => '2000-01-01'], $today);
    assertRule($result, 'ER-003', 'unknown', 'insufficient_information');

    $april = new DateTimeImmutable('2026-04-30', $timezone);
    $result = evaluateRules($database, 'DL-01', ['Q-001' => '2000-01-01', 'Q-002' => 'B', 'Q-003' => 'Yes', 'Q-004' => 'Yes', 'Q-005' => '2026-01-31'], $april);
    assertRule($result, 'ER-003', 'met', 'evaluated');
    $result = evaluateRules($database, 'DL-01', ['Q-001' => '2000-01-01', 'Q-002' => 'B', 'Q-003' => 'Yes', 'Q-004' => 'Yes', 'Q-005' => '2026-01-31'], $april->modify('-1 day'));
    assertRule($result, 'ER-003', 'not_met', 'evaluated');

    assertRule(evaluateRules($database, 'DL-04', ['Q-012' => 'No'], $today), 'ER-007', 'not_met', 'evaluated');
    assertRule(evaluateRules($database, 'PP-04', ['Q-035' => '2010-12-05'], $today), 'ER-015', 'met', 'evaluated');
    assertRule(evaluateRules($database, 'PP-04', ['Q-035' => '2010-12-04'], $today), 'ER-015', 'not_met', 'evaluated');
    assertRule(evaluateRules($database, 'DL-05', [], $today), 'ER-008', 'unknown', 'not_mapped');
    assertRule(evaluateRules($database, 'PP-07', ['Q-039' => 'Yes'], $today), 'ER-017', 'unknown', 'not_mapped');
    assertRule(evaluateRules($database, 'PP-04', ['Q-035' => '2012-02-29'], new DateTimeImmutable('2025-02-28', $timezone)), 'ER-015', 'unknown', 'insufficient_information');

    foreach ([['DL-01', ['Q-001' => '2027-01-01']], ['DL-01', ['Q-003' => 'maybe']], ['DL-01', ['Q-035' => '2010-01-01']]] as [$subcategory, $answers]) {
        try {
            evaluateRules($database, $subcategory, $answers, $today);
            throw new RuntimeException('Invalid answer was accepted.');
        } catch (InvalidArgumentException $expected) {
            // Expected validation failure.
        }
    }

    $database->beginTransaction();
    try {
        $database->exec("UPDATE questions SET question_text = CONCAT(question_text, ' changed') WHERE question_id = 'Q-001'");
        assertRule(evaluateRules($database, 'DL-01', ['Q-001' => '2000-01-01'], $today), 'ER-001', 'unknown', 'source_changed');
    } finally {
        $database->rollBack();
    }
    echo "Evaluation tests passed.\n";
} catch (JsonException | RuntimeException $error) {
    fwrite(STDERR, 'Evaluation test failed: ' . $error->getMessage() . PHP_EOL);
    exit(1);
}
