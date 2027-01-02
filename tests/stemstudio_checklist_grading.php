<?php

if (PHP_SAPI !== 'cli') {
    exit;
}

require_once __DIR__ . '/../includes/stemstudiochecklistgrading.php';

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
$invalid = stemStudioChecklistScore($rubric, checklistReply(['C', 'C', 'C'], [2], [3]), 10, false);
checklistCheck($invalid['points'] === 4.0 && array_column($invalid['criteria'], 'score') === [2.0, 0.0, 2.0],
    'The inapplicable method earns zero, its follow-through earns half, and independent evidence keeps its credit');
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
echo "$checks OGRE checklist grading checks passed\n";
