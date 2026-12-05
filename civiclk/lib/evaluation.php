<?php
declare(strict_types=1);

require_once __DIR__ . '/requirements.php';

function ruleSourceFingerprint(array $rule, array $questions): string
{
    return hash('sha256', json_encode(
        [$rule, $questions],
        JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR
    ));
}

function mappingQuestions(array $mapping, array $questionsById, string $subcategoryId): array
{
    if (!isset($mapping['checks']) || !is_array($mapping['checks']) || !array_is_list($mapping['checks']) || $mapping['checks'] === []) {
        throw new RuntimeException('Invalid rule mapping: checks must be a non-empty list.');
    }

    $ordered = [];
    foreach ($mapping['checks'] as $check) {
        if (!is_array($check) || !isset($check['question_id'], $check['operator'], $check['value'])
            || !is_string($check['question_id']) || !is_string($check['operator'])) {
            throw new RuntimeException('Invalid rule mapping check.');
        }
        $question = $questionsById[$check['question_id']] ?? null;
        if ($question === null || $question['subcategory_id'] !== $subcategoryId) {
            throw new RuntimeException('A rule mapping references an invalid question.');
        }
        $dateOperator = in_array($check['operator'], ['age_at_least', 'age_under', 'months_elapsed'], true);
        $equalsOperator = $check['operator'] === 'equals';
        if ($dateOperator && ($question['answer_type'] !== 'Date' || !is_int($check['value']) || $check['value'] < 0 || $check['value'] > 150)) {
            throw new RuntimeException('Invalid date check in rule mapping.');
        }
        if ($equalsOperator && ($question['answer_type'] !== 'Yes/No' || !in_array($check['value'], ['Yes', 'No'], true))) {
            throw new RuntimeException('Invalid yes/no check in rule mapping.');
        }
        if (!$dateOperator && !$equalsOperator) {
            throw new RuntimeException('Unsupported operator in rule mapping.');
        }
        if (!isset($ordered[$check['question_id']])) {
            $ordered[$check['question_id']] = $question;
        }
    }
    return array_values($ordered);
}

function validDateAnswer(string $value, DateTimeImmutable $today): ?DateTimeImmutable
{
    $date = DateTimeImmutable::createFromFormat('!Y-m-d', $value, $today->getTimezone());
    if ($date === false || $date->format('Y-m-d') !== $value || (int) $date->format('Y') < 1 || $date > $today) {
        return null;
    }
    return $date;
}

function addCalendarMonths(DateTimeImmutable $date, int $months): DateTimeImmutable
{
    $index = (int) $date->format('Y') * 12 + (int) $date->format('n') - 1 + $months;
    $year = intdiv($index, 12);
    $month = $index % 12 + 1;
    $first = $date->setDate($year, $month, 1);
    return $first->setDate($year, $month, min((int) $date->format('j'), (int) $first->format('t')));
}

function evaluateMappedCheck(array $check, ?string $answer, DateTimeImmutable $today): ?bool
{
    if ($answer === null) {
        return null;
    }
    if ($check['operator'] === 'equals') {
        return $answer === $check['value'];
    }

    $date = validDateAnswer($answer, $today);
    if ($date === null) {
        throw new InvalidArgumentException('A date answer is invalid or in the future.');
    }
    if ($check['operator'] === 'months_elapsed') {
        return addCalendarMonths($date, $check['value']) <= $today;
    }
    if ($date->format('m-d') === '02-29' && $today->format('m-d') === '02-28' && !$today->format('L')) {
        return null;
    }
    $age = $date->diff($today)->y;
    return $check['operator'] === 'age_at_least' ? $age >= $check['value'] : $age < $check['value'];
}

function subcategoryQuestions(PDO $database, string $subcategoryId): array
{
    $subcategory = $database->prepare('SELECT subcategory_id FROM subcategories WHERE subcategory_id = ?');
    $subcategory->execute([$subcategoryId]);
    if ($subcategory->fetchColumn() === false) {
        throw new InvalidArgumentException('Unknown subcategory.');
    }

    $questionFields = requirementSheets()['Questions'][1];
    $columns = static fn(array $fields): string => implode(', ', array_map(static fn(string $field): string => "`{$field}`", $fields));
    $query = $database->prepare('SELECT ' . $columns($questionFields) . ' FROM questions WHERE subcategory_id = ? ORDER BY sort_order');
    $query->execute([$subcategoryId]);
    $questionsById = [];
    foreach ($query->fetchAll() as $question) {
        $questionsById[$question['question_id']] = $question;
    }
    return $questionsById;
}

function validateQuestionAnswers(array $questionsById, array $answers, DateTimeImmutable $today): void
{
    foreach ($answers as $id => $answer) {
        if (!is_string($id) || !isset($questionsById[$id]) || ($answer !== null && !is_string($answer))) {
            throw new InvalidArgumentException('Answers must be strings or null for questions in the selected subcategory.');
        }
        if ($answer === null) {
            continue;
        }
        $question = $questionsById[$id];
        $type = $question['answer_type'];
        if ($type === 'Date' && validDateAnswer($answer, $today) === null) {
            throw new InvalidArgumentException("Invalid date for {$id}.");
        }
        if (in_array($type, ['Yes/No', 'Dropdown', 'Multiple choice'], true)
            && !in_array($answer, array_map('trim', explode(';', $question['options'])), true)) {
            throw new InvalidArgumentException("Invalid option for {$id}.");
        }
        if (str_starts_with($type, 'Number') && (!is_numeric($answer) || (float) $answer < 0 || !is_finite((float) $answer))) {
            throw new InvalidArgumentException("Invalid number for {$id}.");
        }
    }
}

function evaluateRules(PDO $database, string $subcategoryId, array $answers, DateTimeImmutable $today): array
{
    $today = $today->setTimezone(new DateTimeZone('Asia/Colombo'))->setTime(0, 0);
    $questionsById = subcategoryQuestions($database, $subcategoryId);
    validateQuestionAnswers($questionsById, $answers, $today);
    require_once __DIR__ . '/preparation.php';
    [, $answers] = preparationQuestions($database, $questionsById, $answers);

    $ruleFields = requirementSheets()['Eligibility Rules'][1];
    $columns = static fn(array $fields): string => implode(', ', array_map(static fn(string $field): string => "`{$field}`", $fields));
    $query = $database->prepare('SELECT ' . $columns($ruleFields) . ' FROM eligibility_rules WHERE subcategory_id = ? ORDER BY sort_order');
    $query->execute([$subcategoryId]);
    $rules = $query->fetchAll();
    $mappingQuery = $database->prepare('SELECT source_fingerprint, mapping_json FROM rule_mappings WHERE rule_id = ?');
    $results = [];
    foreach ($rules as $rule) {
        $mappingQuery->execute([$rule['rule_id']]);
        $stored = $mappingQuery->fetch();
        $status = 'unknown';
        $reason = 'not_mapped';
        if ($stored !== false) {
            $mapping = json_decode($stored['mapping_json'], true, 512, JSON_THROW_ON_ERROR);
            if (!is_array($mapping)) {
                throw new RuntimeException('Invalid rule mapping data.');
            }
            if (!isset($mapping['checks']) || !is_array($mapping['checks']) || !array_is_list($mapping['checks']) || $mapping['checks'] === []) {
                throw new RuntimeException('Invalid rule mapping: checks must be a non-empty list.');
            }
            $sourceQuestions = [];
            $sourceChanged = false;
            foreach ($mapping['checks'] as $check) {
                if (!is_array($check) || !isset($check['question_id']) || !is_string($check['question_id'])) {
                    throw new RuntimeException('Invalid rule mapping check.');
                }
                $source = $questionsById[$check['question_id']] ?? null;
                if ($source === null || $source['subcategory_id'] !== $subcategoryId) {
                    $sourceChanged = true;
                    break;
                }
                $sourceQuestions[$check['question_id']] = $source;
            }
            if ($sourceChanged || !hash_equals($stored['source_fingerprint'], ruleSourceFingerprint($rule, array_values($sourceQuestions)))) {
                $reason = 'source_changed';
            } else {
                mappingQuestions($mapping, $questionsById, $subcategoryId);
                $status = 'met';
                $reason = 'evaluated';
                foreach ($mapping['checks'] as $check) {
                    $value = evaluateMappedCheck($check, $answers[$check['question_id']] ?? null, $today);
                    if ($value === false) {
                        $status = 'not_met';
                        break;
                    }
                    if ($value === null) {
                        $status = 'unknown';
                        $reason = 'insufficient_information';
                    }
                }
                if ($status === 'not_met') {
                    $reason = 'evaluated';
                }
            }
        }
        $results[] = [
            'rule' => $rule,
            'status' => $status,
            'reason' => $reason,
        ];
    }
    return [
        'subcategory_id' => $subcategoryId,
        'as_of' => $today->format('Y-m-d'),
        'overall_status' => 'unknown',
        'overall_reason' => 'Rule coverage and other requirements are not certified complete.',
        'rules' => $results,
    ];
}
