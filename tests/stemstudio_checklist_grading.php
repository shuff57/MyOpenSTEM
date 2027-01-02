<?php

if (PHP_SAPI !== 'cli') {
    exit;
}

require_once __DIR__ . '/../includes/stemstudiochecklistgrading.php';
require_once __DIR__ . '/../includes/stemstudiochecklistbatch.php';

class StemStudioBadReply extends RuntimeException {}

function checklistCheck(bool $condition, string $message): void {
    global $checks;
    ++$checks;
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

function stemStudioModel(string $instruction, array $input, string $task, array $schema): array {
    global $replies, $requests;
    $requests[] = ['instruction' => $instruction, 'input' => $input, 'task' => $task, 'schema' => $schema];
    $next = array_shift($replies);
    if ($next instanceof RuntimeException) {
        throw $next;
    }
    return $next;
}

function stemStudioUseModelBudget(string $key, int $limit): void {
    global $budgets;
    ++$budgets;
}

function checklistReply(array $verdicts, array $invalid = [], array $follow = [], bool $attempted = true): array {
    $entries = [];
    foreach ($verdicts as $i => $verdict) {
        $entries[] = ['index' => $i + 1, 'verdict' => $verdict,
            'evidence' => 'The work shows the horizontal positions.', 'nextStep' => 'Show their difference.'];
    }
    return ['check' => 'Use horizontal separation.', 'attempted' => $attempted,
        'invalidMethod' => $invalid, 'followThrough' => $follow, 'requirements' => $entries];
}

$checks = 0;
$budgets = 0;
$requests = [];
$rubric = [
    ['criterion' => 'Identifies horizontal positions', 'max' => 2],
    ['criterion' => 'Uses a valid method', 'max' => 4],
    ['criterion' => 'Interprets the resulting distance', 'max' => 4],
];
$input = ['part' => 1, 'question' => 'Explain the distance. [Written answer for part 1]', 'workedAnswer' => '4 m.',
    'response' => 'Subtract the first horizontal position from the second.', 'rubric' => $rubric];

$all = stemStudioChecklistScore($rubric, checklistReply(['C', 'C', 'C']), 2.45, false);
checklistCheck($all['points'] === 2.45 && array_column($all['criteria'], 'score') === [2.0, 4.0, 4.0],
    'All requirements earn the exact part maximum');
checklistCheck(!str_contains($all['feedback'], 'To improve'), 'Correct work does not receive a deduction');
$split = stemStudioChecklistScore($rubric, checklistReply(['C', 'S', 'P']), 14, false);
checklistCheck($split['points'] === 11.0 && array_column($split['criteria'], 'score') === [2.0, 3.4, 2.4],
    'OGRE partial-credit weights are calculated locally and scaled to the actual points');
checklistCheck(str_contains($split['feedback'], 'To improve: Show their difference.'), 'Deductions explain the next step');
$strict = stemStudioChecklistScore($rubric, checklistReply(['C', 'S', 'P']), 14, false, 'strict');
$lenient = stemStudioChecklistScore($rubric, checklistReply(['C', 'S', 'P']), 14, false, 'lenient');
checklistCheck($strict['points'] === 9.5 && $lenient['points'] === 12.5,
    'Strictness changes credit for slips and incomplete work while keeping correct evidence intact');
$invalid = stemStudioChecklistScore($rubric, checklistReply(['C', 'C', 'C'], [2], [3]), 10, false);
checklistCheck($invalid['points'] === 4.0 && array_column($invalid['criteria'], 'score') === [2.0, 0.0, 2.0],
    'The inapplicable method earns zero, its follow-through earns half, and independent evidence keeps its credit');
checklistCheck(stemStudioChecklistScore($rubric, checklistReply(['C', 'C', 'C'], [2], [3]), 10, false, 'lenient')['points'] === 4.0,
    'Strictness cannot raise invalid-method or follow-through credit');
$wrong = checklistReply(['W', 'W', 'W']);
checklistCheck(stemStudioChecklistScore($rubric, $wrong, 14, false)['points'] === 0.0 &&
    stemStudioChecklistScore($rubric, $wrong, 14, true)['points'] === 8.5,
    'The OGRE attempt minimum is an assignment option');
checklistCheck(stemStudioChecklistScore($rubric, checklistReply(['M', 'M', 'M']), 14, true)['points'] === 0.0,
    'Missing work cannot earn the minimum');
checklistCheck(stemStudioChecklistGrade(array_replace($input, ['response' => 'Explain the distance.']), 10, true, true)['points'] === 0.0 &&
    !$requests, 'An exact copy of the prompt is recognized before a request');
$almost = stemStudioChecklistScore([['criterion' => 'Reason', 'max' => 1], ['criterion' => 'Result', 'max' => 99]],
    checklistReply(['M', 'C']), 10, false);
checklistCheck($almost['points'] === 9.5, 'An unmet requirement cannot round up to full credit');

$broken = checklistReply(['C', 'C', 'C']);
$broken['requirements'][1]['index'] = 1;
checklistCheck(stemStudioChecklistScore($rubric, $broken, 10, false) === null, 'Duplicate requirement indices fail validation');
$unexplained = checklistReply(['C', 'W', 'C']);
$unexplained['requirements'][1]['nextStep'] = '';
checklistCheck(stemStudioChecklistScore($rubric, $unexplained, 10, false) === null, 'Deductions require a specific next step');
checklistCheck(stemStudioChecklistScore($rubric, checklistReply(['C', 'M', 'M'], [], [], false), 10, false) === null,
    'A contradictory model verdict is retried');
checklistCheck(stemStudioChecklistScore($rubric, checklistReply(['C', 'P', 'M'], [0]), 10, false) === null,
    'Out-of-range dependency indices fail validation');

$replies = [$broken, checklistReply(['C', 'C', 'M'])];
$review = stemStudioChecklistGrade($input, 10, false, true);
checklistCheck($review['points'] === 6.0 && count($requests) === 2 && $budgets === 2 &&
    !isset($requests[1]['schema']['properties']['requirements']['items']['properties']['score']) &&
    $requests[1]['input']['workedAnswer'] === '4 m.',
    'A bad checklist retries once, and the grading request sends the worked answer without asking for points');
$weak = checklistReply(['P', 'M', 'M']);
$replies = [$weak, ['attempted' => false]];
$review = stemStudioChecklistGrade($input, 10, true, true);
checklistCheck($review['points'] === 0.0 && count($requests) === 4 && $budgets === 4 &&
    !isset($requests[3]['input']['workedAnswer']), 'An independent attempt check prevents weak evidence from getting the minimum');
$replies = [$weak, ['attempted' => true]];
checklistCheck(stemStudioChecklistGrade($input, 10, false, false)['points'] === 1.0,
    'Confirmed reasoning receives its rubric credit when the floor is off');
$replies = [$broken, $unexplained];
try {
    stemStudioChecklistGrade($input, 10, false, false);
    throw new RuntimeException('An invalid result must not suggest a grade');
} catch (StemStudioBadReply) {
    ++$checks;
}

$inputs = [];
foreach ([5002, 4017, 931] as $key) {
    $inputs[$key] = ['input' => $input + ['calibration' => 'Teacher anchor: clear method, partial conclusion.'],
        'possible' => 10.0, 'rubricSource' => 'Part rubric'];
}
$inputs[4017]['input']['question'] = 'Explain the distance for a different seed.';
$inputs[4017]['input']['workedAnswer'] = '7 m.';
$inputs[931]['input']['response'] = 'Explain the distance.';
$requests = [];
$replies = [
    ['results' => [checklistReply(['W', 'W', 'W']) + ['id' => 1], checklistReply(['C', 'C', 'C']) + ['id' => 1],
        checklistReply(['C', 'C', 'M']) + ['id' => 2], checklistReply(['C', 'C', 'C']) + ['id' => 9]]],
    ['results' => [checklistReply(['C', 'C', 'C']) + ['id' => 1]]],
];
$batch = stemStudioChecklistBatchGrade($inputs, false);
checklistCheck($batch[5002]['points'] === 10.0 && $batch[4017]['points'] === 6.0 && $batch[931]['points'] === 0.0,
    'Batch IDs keep grades aligned, duplicate IDs retry, and copied prompts score zero');
checklistCheck(array_column($requests[0]['input']['responses'], 'id') === [1, 2] &&
    array_column($requests[1]['input']['responses'], 'id') === [1] &&
    $requests[0]['input']['responses'][1]['workedAnswer'] === '7 m.' &&
    $requests[0]['input']['calibration'] === 'Teacher anchor: clear method, partial conclusion.' &&
    !isset($requests[0]['input']['responses'][0]['rubric']),
    'One request shares the rubric and calibration, keeps seed-specific context, and retries only the missing reply');

$replies = [['results' => [checklistReply(['P', 'M', 'M']) + ['id' => 1]]], ['results' => [['id' => 1, 'attempted' => false]]]];
$weakBatch = stemStudioChecklistBatchGrade([5002 => $inputs[5002]], true);
checklistCheck($weakBatch[5002]['points'] === 0.0 && !isset($requests[3]['input']['responses'][0]['workedAnswer']),
    'The batch independently confirms weak attempts before granting credit');

$reviewInputs = array_fill(1, 5, $inputs[5002]);
$first = ['points' => 6.0, 'criteria' => $batch[4017]['criteria'], 'feedback' => $batch[4017]['feedback']];
$firstGrades = array_fill(1, 5, $first);
$requests = [];
$replies = [
    ['results' => [['id' => 3, 'reason' => 'The same evidence received less credit.']]],
    ['results' => [checklistReply(['C', 'C', 'C']) + ['id' => 1]]],
];
$second = stemStudioChecklistConsistency($reviewInputs, $firstGrades, false);
checklistCheck(array_keys($second) === [3] && $second[3]['points'] === 10.0 && $firstGrades[3]['points'] === 6.0 &&
    $second[3]['reason'] === 'The same evidence received less credit.',
    'A consistency review returns only a separate second opinion for a flagged response');
checklistCheck(count($requests[0]['input']['responses']) === 5 && $requests[0]['input']['responses'][0]['points'] === 6.0 &&
    count($requests[1]['input']['responses']) === 1 && !isset($requests[1]['input']['responses'][0]['points']),
    'The comparison sees initial grades while the independent second grading pass sees only the response and rubric');
$strictInput = $input + ['strictness' => 'strict', 'gradingGuidance' => 'Accept a number line.'];
$requests = [];
$replies = [['results' => [checklistReply(['C', 'S', 'P']) + ['id' => 1]]]];
$strictBatch = stemStudioChecklistBatchGrade([17 => ['input' => $strictInput, 'possible' => 14.0]], false);
checklistCheck($strictBatch[17]['points'] === $strict['points'] &&
    $requests[0]['input']['gradingGuidance'] === 'Accept a number line.' && !isset($requests[0]['input']['strictness']),
    'Batched scoring applies question strictness locally and sends the shared teacher guidance');
try {
    stemStudioChecklistBatchGrade([
        1 => ['input' => $input, 'possible' => 14.0],
        2 => ['input' => $strictInput, 'possible' => 14.0],
    ], false);
    throw new RuntimeException('The batch accepted two grading policies');
} catch (InvalidArgumentException) {
    ++$checks;
}
echo "$checks OGRE checklist grading checks passed\n";
