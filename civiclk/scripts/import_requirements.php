<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require __DIR__ . '/../lib/requirements.php';

try {
    $path = __DIR__ . '/../data/requirements.json';
    $json = file_get_contents($path);
    if ($json === false) {
        throw new RuntimeException('Could not read the workbook-derived JSON.');
    }
    $data = json_decode($json, true, 512, JSON_THROW_ON_ERROR);
    $sheets = requirementSheets();
    if (!is_array($data) || count($data) !== count($sheets)) {
        throw new RuntimeException('The import must contain exactly the six expected worksheets.');
    }

    foreach ($sheets as $sheet => [, $fields]) {
        if (!isset($data[$sheet]) || !is_array($data[$sheet]) || !array_is_list($data[$sheet]) || count($data[$sheet]) === 0) {
            throw new RuntimeException("Missing or empty worksheet: {$sheet}");
        }
        foreach ($data[$sheet] as $row) {
            if (!is_array($row) || array_diff(array_keys($row), $fields) || array_diff($fields, array_keys($row))) {
                throw new RuntimeException("Unexpected fields in worksheet: {$sheet}");
            }
            foreach ($fields as $field) {
                if (!is_string($row[$field])) {
                    throw new RuntimeException("Non-string value in {$sheet}.{$field}");
                }
            }
        }
    }

    $database = requirementsDatabase();
    $lockName = 'civiclk-import-' . substr(hash('sha256', (string) getenv('DB_NAME')), 0, 40);
    $lock = $database->prepare('SELECT GET_LOCK(?, 0)');
    $lock->execute([$lockName]);
    if ((int) $lock->fetchColumn() !== 1) {
        throw new RuntimeException('Another import is in progress or the import lock could not be acquired.');
    }

    try {
        $schema = file_get_contents(__DIR__ . '/../database/schema.sql');
        if ($schema === false) {
            throw new RuntimeException('Could not read database schema.');
        }
        foreach (array_filter(array_map('trim', explode(';', $schema))) as $statement) {
            $database->exec($statement);
        }

        $database->beginTransaction();
        foreach ($sheets as $sheet => [$table, $fields]) {
            if ((int) $database->query("SELECT COUNT(*) FROM `{$table}`")->fetchColumn() !== 0) {
                throw new RuntimeException("Import refused: table {$table} is not empty. No records were replaced.");
            }
            $columns = array_merge(['sort_order'], $fields);
            $quoted = implode(', ', array_map(static fn(string $field): string => "`{$field}`", $columns));
            $placeholders = implode(', ', array_fill(0, count($columns), '?'));
            $insert = $database->prepare("INSERT INTO `{$table}` ({$quoted}) VALUES ({$placeholders})");
            foreach ($data[$sheet] as $position => $row) {
                $values = [$position];
                foreach ($fields as $field) {
                    $values[] = $row[$field];
                }
                $insert->execute($values);
            }
        }
        $database->commit();
    } finally {
        if ($database->inTransaction()) {
            $database->rollBack();
        }
        $release = $database->prepare('SELECT RELEASE_LOCK(?)');
        $release->execute([$lockName]);
    }

    foreach ($sheets as $sheet => $_) {
        echo $sheet . ': ' . count($data[$sheet]) . " imported\n";
    }
} catch (JsonException | RuntimeException $error) {
    fwrite(STDERR, 'Import failed: ' . $error->getMessage() . PHP_EOL);
    exit(1);
}
