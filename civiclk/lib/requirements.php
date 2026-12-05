<?php
declare(strict_types=1);

function requirementsDatabase(): PDO
{
    $values = [];
    foreach (['DB_HOST', 'DB_PORT', 'DB_NAME', 'DB_USER', 'DB_PASSWORD'] as $name) {
        $value = getenv($name);
        if ($value === false || ($name !== 'DB_PASSWORD' && $value === '')) {
            throw new RuntimeException("Missing database configuration: {$name}");
        }
        $values[$name] = $value;
    }

    if (!ctype_digit($values['DB_PORT']) || (int) $values['DB_PORT'] < 1 || (int) $values['DB_PORT'] > 65535) {
        throw new RuntimeException('DB_PORT must be a valid TCP port.');
    }
    if (!preg_match('/\A[a-zA-Z0-9_]+\z/', $values['DB_NAME'])) {
        throw new RuntimeException('DB_NAME must contain only letters, numbers, and underscores.');
    }

    $dsn = sprintf(
        'mysql:host=%s;port=%s;dbname=%s;charset=utf8mb4',
        $values['DB_HOST'],
        $values['DB_PORT'],
        $values['DB_NAME']
    );

    return new PDO($dsn, $values['DB_USER'], $values['DB_PASSWORD'], [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_EMULATE_PREPARES => false,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    ]);
}

function requirementSheets(): array
{
    return [
        'Services' => ['services', ['service_id', 'service_name', 'responsible_department', 'description', 'official_homepage_url', 'source_type', 'verification_notes', 'last_verified_date']],
        'Subcategories' => ['subcategories', ['subcategory_id', 'service_id', 'subcategory_name', 'description', 'eligibility_summary', 'source_reference', 'verification_status', 'verification_notes', 'last_verified_date', 'source_url']],
        'Documents' => ['documents', ['document_id', 'subcategory_id', 'document_name', 'mandatory_status', 'applies_when', 'instructions_and_conditions', 'source_reference', 'verification_status', 'last_verified_date', 'source_url']],
        'Eligibility Rules' => ['eligibility_rules', ['rule_id', 'subcategory_id', 'rule_name', 'condition_logic', 'positive_outcome', 'limitations_or_follow_up', 'source_reference', 'verification_status', 'last_verified_date', 'source_url']],
        'Questions' => ['questions', ['question_id', 'subcategory_id', 'question_text', 'answer_type', 'options', 'required', 'display_condition', 'purpose', 'source_reference', 'last_verified_date', 'source_url']],
        'Missing Guidance' => ['missing_guidance', ['guidance_id', 'subcategory_id', 'missing_item_or_scenario', 'customer_guidance', 'where_to_obtain_or_next_step', 'source_reference', 'verification_status', 'last_verified_date', 'source_url']],
    ];
}

function loadRequirements(PDO $database): array
{
    $requirements = [];
    foreach (requirementSheets() as $sheet => [$table, $fields]) {
        $columns = implode(', ', array_map(static fn(string $field): string => "`{$field}`", $fields));
        $requirements[$sheet] = $database->query("SELECT {$columns} FROM `{$table}` ORDER BY `sort_order`")->fetchAll();
        if ($requirements[$sheet] === []) {
            throw new RuntimeException("Requirements table is empty: {$table}");
        }
    }
    return $requirements;
}

function portalRequirements(): array
{
    $storage = getenv('REQUIREMENTS_STORAGE');
    if ($storage === false || $storage === 'snapshot') {
        $json = file_get_contents(__DIR__ . '/../data/requirements.json');
        if ($json === false) {
            throw new RuntimeException('Could not read the workbook-derived snapshot.');
        }
        $requirements = json_decode($json, true, 512, JSON_THROW_ON_ERROR);
        if (!is_array($requirements)) {
            throw new RuntimeException('The workbook-derived snapshot is invalid.');
        }
        return $requirements;
    }
    if ($storage !== 'mysql') {
        throw new RuntimeException('REQUIREMENTS_STORAGE must be snapshot or mysql.');
    }
    return loadRequirements(requirementsDatabase());
}
