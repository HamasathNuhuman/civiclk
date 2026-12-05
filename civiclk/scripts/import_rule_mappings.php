<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require __DIR__ . '/../lib/evaluation.php';

try {
    $json = file_get_contents(__DIR__ . '/../data/rule-mappings.json');
    if ($json === false) {
        throw new RuntimeException('Could not read rule mapping seed.');
    }
    $mappings = json_decode($json, true, 512, JSON_THROW_ON_ERROR);
    if (!is_array($mappings) || !array_is_list($mappings) || $mappings === []) {
        throw new RuntimeException('Rule mapping seed must be a non-empty list.');
    }
    $database = requirementsDatabase();
    $requirements = loadRequirements($database);
    $rules = array_column($requirements['Eligibility Rules'], null, 'rule_id');
    $questions = array_column($requirements['Questions'], null, 'question_id');
    $seen = [];
    foreach ($mappings as $mapping) {
        if (!is_array($mapping) || !isset($mapping['rule_id'], $mapping['source_fingerprint'])
            || !is_string($mapping['rule_id']) || !is_string($mapping['source_fingerprint'])
            || !preg_match('/\A[0-9a-f]{64}\z/', $mapping['source_fingerprint'])
            || isset($seen[$mapping['rule_id']]) || !isset($rules[$mapping['rule_id']])) {
            throw new RuntimeException('Invalid, duplicate, or unknown rule mapping.');
        }
        $seen[$mapping['rule_id']] = true;
        $rule = $rules[$mapping['rule_id']];
        $sourceQuestions = mappingQuestions($mapping, $questions, $rule['subcategory_id']);
        if (!hash_equals($mapping['source_fingerprint'], ruleSourceFingerprint($rule, $sourceQuestions))) {
            throw new RuntimeException("Source records changed for {$mapping['rule_id']}; review the mapping before import.");
        }
    }

    $lockName = 'civiclk-mapping-' . substr(hash('sha256', (string) getenv('DB_NAME')), 0, 40);
    $lock = $database->prepare('SELECT GET_LOCK(?, 0)');
    $lock->execute([$lockName]);
    if ((int) $lock->fetchColumn() !== 1) {
        throw new RuntimeException('Another mapping import is in progress or the lock could not be acquired.');
    }

    try {
        $schema = file_get_contents(__DIR__ . '/../database/evaluation-schema.sql');
        if ($schema === false) {
            throw new RuntimeException('Could not read evaluation schema.');
        }
        $database->exec($schema);
        $database->beginTransaction();
        if ((int) $database->query('SELECT COUNT(*) FROM rule_mappings')->fetchColumn() !== 0) {
            throw new RuntimeException('Mapping import refused: rule_mappings is not empty. No records were replaced.');
        }
        $insert = $database->prepare('INSERT INTO rule_mappings (rule_id, source_fingerprint, mapping_json) VALUES (?, ?, ?)');
        foreach ($mappings as $mapping) {
            $insert->execute([
                $mapping['rule_id'],
                $mapping['source_fingerprint'],
                json_encode(['checks' => $mapping['checks']], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR),
            ]);
        }
        $database->commit();
    } finally {
        if ($database->inTransaction()) {
            $database->rollBack();
        }
        $release = $database->prepare('SELECT RELEASE_LOCK(?)');
        $release->execute([$lockName]);
    }
    echo count($mappings) . " rule mappings imported.\n";
} catch (JsonException | RuntimeException $error) {
    fwrite(STDERR, 'Rule mapping import failed: ' . $error->getMessage() . PHP_EOL);
    exit(1);
}
