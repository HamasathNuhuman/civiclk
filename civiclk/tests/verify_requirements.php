<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require __DIR__ . '/../lib/requirements.php';

try {
    $json = file_get_contents(__DIR__ . '/../data/requirements.json');
    if ($json === false) {
        throw new RuntimeException('Could not read the workbook-derived JSON.');
    }
    $expected = json_decode($json, true, 512, JSON_THROW_ON_ERROR);
    $actual = loadRequirements(requirementsDatabase());
    foreach (requirementSheets() as $sheet => [, $fields]) {
        if (!isset($expected[$sheet]) || count($expected[$sheet]) !== count($actual[$sheet])) {
            throw new RuntimeException("Row count mismatch in {$sheet}.");
        }
        foreach ($expected[$sheet] as $index => $row) {
            foreach ($fields as $field) {
                if ($row[$field] !== $actual[$sheet][$index][$field]) {
                    throw new RuntimeException("Value mismatch in {$sheet}, row {$index}, field {$field}.");
                }
            }
        }
        echo $sheet . ': ' . count($actual[$sheet]) . " rows match\n";
    }
} catch (JsonException | RuntimeException $error) {
    fwrite(STDERR, 'Verification failed: ' . $error->getMessage() . PHP_EOL);
    exit(1);
}
