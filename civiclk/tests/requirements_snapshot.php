<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require __DIR__ . '/../lib/requirements.php';

$data = portalRequirements();
foreach (requirementSheets() as $sheet => [, $fields]) {
    if (!isset($data[$sheet]) || !is_array($data[$sheet]) || !$data[$sheet]) {
        throw new RuntimeException("Missing or empty requirements sheet: {$sheet}");
    }
    foreach ($data[$sheet] as $row) {
        foreach ($fields as $field) {
            if (!array_key_exists($field, $row) || !is_string($row[$field])) {
                throw new RuntimeException("Missing or invalid field {$sheet}.{$field}");
            }
        }
    }
}

$paths = array_column($data['Subcategories'], null, 'subcategory_id');
foreach ($data['Eligibility Rules'] as $rule) {
    if (!isset($paths[$rule['subcategory_id']])) {
        throw new RuntimeException("Eligibility rule {$rule['rule_id']} has no matching pathway.");
    }
}
echo "Requirements sheets and eligibility links are valid.\n";
