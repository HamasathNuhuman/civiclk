<?php
declare(strict_types=1);

require_once __DIR__ . '/evaluation.php';

function preparationMappingQuestions(array $mapping, array $questions, string $subcategoryId, ?string $questionId = null): array
{
    if (!isset($mapping['checks']) || !is_array($mapping['checks']) || !array_is_list($mapping['checks'])) {
        throw new RuntimeException('Invalid preparation mapping checks.');
    }
    $ordered = [];
    foreach ($mapping['checks'] as $check) {
        if (!is_array($check) || !isset($check['question_id'], $check['operator'])
            || !is_string($check['question_id']) || !is_string($check['operator'])
            || $check['question_id'] === $questionId) {
            throw new RuntimeException('Invalid preparation mapping check.');
        }
        $question = $questions[$check['question_id']] ?? null;
        if ($question === null || $question['subcategory_id'] !== $subcategoryId) {
            throw new RuntimeException('Preparation mapping references an invalid question.');
        }
        if ($check['operator'] === 'equals') {
            $options = array_map('trim', explode(';', $question['options']));
            if (!in_array($question['answer_type'], ['Yes/No', 'Dropdown', 'Multiple choice'], true)
                || !isset($check['value']) || !is_string($check['value']) || !in_array($check['value'], $options, true)) {
                throw new RuntimeException('Invalid preparation mapping option.');
            }
            $unknownValues = $check['unknown_values'] ?? [];
            if (!is_array($unknownValues) || !array_is_list($unknownValues)
                || array_diff($unknownValues, $options) || in_array($check['value'], $unknownValues, true)) {
                throw new RuntimeException('Invalid unknown option in preparation mapping.');
            }
        } elseif ($check['operator'] !== 'answered') {
            throw new RuntimeException('Unsupported preparation mapping operator.');
        }
        if (!isset($ordered[$check['question_id']])) {
            $ordered[$check['question_id']] = $question;
        }
    }
    return array_values($ordered);
}

function preparationCondition(array $mapping, array $answers): ?bool
{
    $result = true;
    foreach ($mapping['checks'] as $check) {
        $answer = $answers[$check['question_id']] ?? null;
        if ($answer === null || in_array($answer, $check['unknown_values'] ?? [], true)) {
            $result = null;
        } elseif ($check['operator'] === 'equals' && $answer !== $check['value']) {
            return false;
        }
    }
    return $result;
}

function preparationQuestions(PDO $database, array $questions, array $answers): array
{
    $query = $database->prepare('SELECT source_fingerprint, mapping_json FROM question_mappings WHERE question_id = ?');
    $usableAnswers = [];
    $results = [];
    foreach ($questions as $id => $question) {
        $stored = preparationMapping($query, $id, $question, $questions, $id);
        $status = 'unknown';
        $reason = $stored['reason'];
        if ($stored['mapping'] !== null) {
            $condition = preparationCondition($stored['mapping'], $usableAnswers);
            $status = $condition === true ? 'ready' : ($condition === false ? 'not_applicable' : 'unknown');
            $reason = $condition === null ? 'insufficient_information' : 'evaluated';
        }
        if ($status === 'ready' && isset($answers[$id])) {
            $usableAnswers[$id] = $answers[$id];
        }
        $results[] = ['question' => $question, 'status' => $status, 'reason' => $reason];
    }
    return [$results, $usableAnswers];
}

function preparationRows(PDO $database, string $sheet, string $subcategoryId): array
{
    [$table, $fields] = requirementSheets()[$sheet];
    $columns = implode(', ', array_map(static fn(string $field): string => "`{$field}`", $fields));
    $query = $database->prepare("SELECT {$columns} FROM `{$table}` WHERE subcategory_id = ? ORDER BY sort_order");
    $query->execute([$subcategoryId]);
    return $query->fetchAll();
}

function preparationMapping(PDOStatement $query, string $id, array $target, array $questions, ?string $questionId = null): array
{
    $query->execute([$id]);
    $stored = $query->fetch();
    if ($stored === false) {
        return ['status' => 'unknown', 'reason' => 'not_mapped', 'mapping' => null];
    }
    $mapping = json_decode($stored['mapping_json'], true, 512, JSON_THROW_ON_ERROR);
    if (!is_array($mapping)) {
        throw new RuntimeException('Invalid preparation mapping.');
    }
    if (!isset($mapping['checks']) || !is_array($mapping['checks']) || !array_is_list($mapping['checks'])) {
        throw new RuntimeException('Invalid preparation mapping checks.');
    }
    $related = [];
    foreach ($mapping['checks'] as $check) {
        if (!is_array($check) || !isset($check['question_id']) || !is_string($check['question_id'])) {
            throw new RuntimeException('Invalid preparation mapping check.');
        }
        $source = $questions[$check['question_id']] ?? null;
        if ($source === null || $source['subcategory_id'] !== $target['subcategory_id']) {
            return ['status' => 'unknown', 'reason' => 'source_changed', 'mapping' => null];
        }
        $related[$check['question_id']] = $source;
    }
    if (!hash_equals($stored['source_fingerprint'], ruleSourceFingerprint($target, array_values($related)))) {
        return ['status' => 'unknown', 'reason' => 'source_changed', 'mapping' => null];
    }
    preparationMappingQuestions($mapping, $questions, $target['subcategory_id'], $questionId);
    return ['status' => 'mapped', 'reason' => 'evaluated', 'mapping' => $mapping];
}

function evaluatePreparation(PDO $database, string $subcategoryId, array $answers, array $documentAnswers, DateTimeImmutable $today): array
{
    $today = $today->setTimezone(new DateTimeZone('Asia/Colombo'))->setTime(0, 0);
    $questions = subcategoryQuestions($database, $subcategoryId);
    validateQuestionAnswers($questions, $answers, $today);
    $documents = preparationRows($database, 'Documents', $subcategoryId);
    $documentsById = array_column($documents, null, 'document_id');
    foreach ($documentAnswers as $id => $answer) {
        if (!is_string($id) || !isset($documentsById[$id]) || !in_array($answer, ['have', 'missing', 'unsure'], true)) {
            throw new InvalidArgumentException('Invalid document answer for the selected subcategory.');
        }
    }

    [$questionResults, $usableAnswers] = preparationQuestions($database, $questions, $answers);

    $documentQuery = $database->prepare('SELECT source_fingerprint, mapping_json FROM document_mappings WHERE document_id = ?');
    $guidanceFields = requirementSheets()['Missing Guidance'][1];
    $guidanceColumns = implode(', ', array_map(static fn(string $field): string => "g.`{$field}`", $guidanceFields));
    $guidanceQuery = $database->prepare(
        "SELECT {$guidanceColumns}, m.source_fingerprint AS mapping_fingerprint
         FROM document_guidance_mappings m JOIN missing_guidance g ON g.guidance_id = m.guidance_id
         WHERE m.document_id = ? ORDER BY g.sort_order"
    );
    $documentResults = [];
    foreach ($documents as $document) {
        $id = $document['document_id'];
        $stored = preparationMapping($documentQuery, $id, $document, $questions);
        $applicability = 'unknown';
        $reason = $stored['reason'];
        if ($stored['mapping'] !== null) {
            $condition = preparationCondition($stored['mapping'], $usableAnswers);
            $applicability = $condition === true ? 'applicable' : ($condition === false ? 'not_applicable' : 'unknown');
            $reason = $condition === null ? 'insufficient_information' : 'evaluated';
        }

        $answer = $documentAnswers[$id] ?? null;
        $availability = 'clarification';
        if ($applicability === 'not_applicable') {
            $availability = 'not_applicable';
        } elseif ($applicability === 'applicable' && $answer === 'have') {
            $availability = 'available';
        } elseif ($applicability === 'applicable' && $answer === 'missing') {
            $availability = 'missing';
        }
        $guidance = [];
        $guidanceStatus = 'not_requested';
        if ($availability === 'missing') {
            $guidanceStatus = 'not_mapped';
            $guidanceQuery->execute([$id]);
            foreach ($guidanceQuery->fetchAll() as $row) {
                $fingerprint = $row['mapping_fingerprint'];
                unset($row['mapping_fingerprint']);
                if ($row['subcategory_id'] !== $subcategoryId
                    || !hash_equals($fingerprint, ruleSourceFingerprint($document, [$row]))) {
                    $guidanceStatus = 'source_changed';
                    continue;
                }
                $guidance[] = $row;
            }
            if ($guidance !== []) {
                $guidanceStatus = 'available';
            }
        }
        $documentResults[] = [
            'document' => $document,
            'applicability' => $applicability,
            'reason' => $reason,
            'availability' => $availability,
            'guidance' => $guidance,
            'guidance_status' => $guidanceStatus,
        ];
    }

    return [
        'questions' => $questionResults,
        'documents' => $documentResults,
        'eligibility' => evaluateRules($database, $subcategoryId, $answers, $today),
    ];
}
