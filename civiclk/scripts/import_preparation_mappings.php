<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require __DIR__ . '/../lib/preparation.php';

try {
    $json = file_get_contents(__DIR__ . '/../data/preparation-mappings.json');
    if ($json === false) {
        throw new RuntimeException('Could not read preparation mapping seed.');
    }
    $mappings = json_decode($json, true, 512, JSON_THROW_ON_ERROR);
    if (!is_array($mappings) || count($mappings) !== 3) {
        throw new RuntimeException('Invalid preparation mapping seed.');
    }
    foreach (['questions', 'documents', 'guidance'] as $group) {
        if (!isset($mappings[$group]) || !is_array($mappings[$group]) || !array_is_list($mappings[$group]) || $mappings[$group] === []) {
            throw new RuntimeException("Invalid {$group} mappings.");
        }
    }
    $database = requirementsDatabase();
    $requirements = loadRequirements($database);
    $questions = array_column($requirements['Questions'], null, 'question_id');
    $documents = array_column($requirements['Documents'], null, 'document_id');
    $guidance = array_column($requirements['Missing Guidance'], null, 'guidance_id');

    foreach (['questions' => $questions, 'documents' => $documents] as $group => $records) {
        $seen = [];
        foreach ($mappings[$group] as $mapping) {
            if (!is_array($mapping) || !isset($mapping['id'], $mapping['source_fingerprint'])
                || !is_string($mapping['id']) || !is_string($mapping['source_fingerprint'])
                || !preg_match('/\A[0-9a-f]{64}\z/', $mapping['source_fingerprint'])
                || isset($seen[$mapping['id']]) || !isset($records[$mapping['id']])) {
                throw new RuntimeException("Invalid, duplicate, or unknown {$group} mapping.");
            }
            $seen[$mapping['id']] = true;
            $record = $records[$mapping['id']];
            $related = preparationMappingQuestions($mapping, $questions, $record['subcategory_id'], $group === 'questions' ? $mapping['id'] : null);
            if (!hash_equals($mapping['source_fingerprint'], ruleSourceFingerprint($record, $related))) {
                throw new RuntimeException("Source records changed for {$mapping['id']}; review the mapping before import.");
            }
        }
    }

    $seen = [];
    foreach ($mappings['guidance'] as $mapping) {
        if (!is_array($mapping) || !isset($mapping['document_id'], $mapping['guidance_id'], $mapping['source_fingerprint'])
            || !is_string($mapping['document_id']) || !is_string($mapping['guidance_id']) || !is_string($mapping['source_fingerprint'])
            || !preg_match('/\A[0-9a-f]{64}\z/', $mapping['source_fingerprint'])
            || !isset($documents[$mapping['document_id']], $guidance[$mapping['guidance_id']])) {
            throw new RuntimeException('Invalid guidance mapping.');
        }
        $key = $mapping['document_id'] . ':' . $mapping['guidance_id'];
        $document = $documents[$mapping['document_id']];
        $item = $guidance[$mapping['guidance_id']];
        if (isset($seen[$key]) || $document['subcategory_id'] !== $item['subcategory_id']
            || !hash_equals($mapping['source_fingerprint'], ruleSourceFingerprint($document, [$item]))) {
            throw new RuntimeException("Invalid or changed source records for guidance mapping {$key}.");
        }
        $seen[$key] = true;
    }

    $lockName = 'civiclk-prep-' . substr(hash('sha256', (string) getenv('DB_NAME')), 0, 40);
    $lock = $database->prepare('SELECT GET_LOCK(?, 0)');
    $lock->execute([$lockName]);
    if ((int) $lock->fetchColumn() !== 1) {
        throw new RuntimeException('Another preparation import is in progress or the lock could not be acquired.');
    }
    try {
        $schema = file_get_contents(__DIR__ . '/../database/preparation-schema.sql');
        if ($schema === false) {
            throw new RuntimeException('Could not read preparation schema.');
        }
        foreach (array_filter(array_map('trim', explode(';', $schema))) as $statement) {
            $database->exec($statement);
        }
        $database->beginTransaction();
        foreach (['question_mappings', 'document_mappings', 'document_guidance_mappings'] as $table) {
            if ((int) $database->query("SELECT COUNT(*) FROM `{$table}`")->fetchColumn() !== 0) {
                throw new RuntimeException("Import refused: table {$table} is not empty. No mappings were replaced.");
            }
        }
        foreach (['questions' => ['question_mappings', 'question_id'], 'documents' => ['document_mappings', 'document_id']] as $group => [$table, $idField]) {
            $insert = $database->prepare("INSERT INTO `{$table}` (`{$idField}`, source_fingerprint, mapping_json) VALUES (?, ?, ?)");
            foreach ($mappings[$group] as $mapping) {
                $insert->execute([
                    $mapping['id'],
                    $mapping['source_fingerprint'],
                    json_encode(['checks' => $mapping['checks']], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR),
                ]);
            }
        }
        $insert = $database->prepare('INSERT INTO document_guidance_mappings (document_id, guidance_id, source_fingerprint) VALUES (?, ?, ?)');
        foreach ($mappings['guidance'] as $mapping) {
            $insert->execute([$mapping['document_id'], $mapping['guidance_id'], $mapping['source_fingerprint']]);
        }
        $database->commit();
    } finally {
        if ($database->inTransaction()) {
            $database->rollBack();
        }
        $release = $database->prepare('SELECT RELEASE_LOCK(?)');
        $release->execute([$lockName]);
    }
    foreach (['questions', 'documents', 'guidance'] as $group) {
        echo $group . ': ' . count($mappings[$group]) . " mappings imported.\n";
    }
} catch (JsonException | RuntimeException $error) {
    fwrite(STDERR, 'Preparation mapping import failed: ' . $error->getMessage() . PHP_EOL);
    exit(1);
}
