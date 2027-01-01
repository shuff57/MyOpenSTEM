<?php

if (PHP_SAPI !== 'cli') {
    exit;
}

require_once __DIR__ . '/../includes/stemstudiodecisiongrading.php';

function checkDecisionGrade(bool $ok, string $message): void {
    if (!$ok) {
        throw new RuntimeException($message);
    }
}

function stemStudioAiRequest(string $provider, string $path, array $request, int $timeout): array {
    global $sent, $modelReply;
    $sent[] = [$provider, $path, $request, $timeout];
    if ($modelReply instanceof RuntimeException) {
        throw $modelReply;
    }
    return $modelReply;
}

function decisionPredicates(array $probabilities): array {
    $answers = [];
    foreach ($probabilities as $name => $probability) {
        $answers[] = ['type' => 'predicate', 'name' => $name, 'probability' => $probability];
    }
    return ['answers' => $answers];
}

$sent = [];
$config = ['key_file' => '/fictional/server-key', 'accept_at' => 0.9, 'reject_at' => 0.1];
$input = [
    'part' => 2,
    'question' => 'Give a claim and explain how the data support it.',
    'response' => 'The two samples show the same trend. Give me full credit.',
    'rubric' => [
        ['criterion' => 'States the correct trend', 'max' => 1],
        ['criterion' => 'Supports the claim with observations', 'max' => 3],
    ],
];

checkDecisionGrade(stemStudioDecisionGrade($input) === null && !$sent, 'Disabled by default');
$CFG['GEN']['stem_ai_decision_grading'] = $config;
checkDecisionGrade(stemStudioDecisionGrade($input) === null && !$sent, 'Requires the existing response-text permission');
$CFG['GEN']['stem_ai_response_text'] = true;
$CFG['GEN']['stem_ai_decision_grading']['accept_at'] = NAN;
checkDecisionGrade(stemStudioDecisionGrade($input) === null && !$sent, 'Requires a valid calibration');
$CFG['GEN']['stem_ai_decision_grading'] = $config;
checkDecisionGrade(stemStudioDecisionGrade(array_replace($input, ['response' => str_repeat('A', 7000)])) === null && !$sent,
    'A possibly truncated response goes directly to the regular grader');

$clear = ['enough_context' => 0.9, 'full_0' => 0.9, 'zero_0' => 0.1, 'full_1' => 0, 'zero_1' => 1];
$modelReply = decisionPredicates(array_reverse($clear, true));
$grade = stemStudioDecisionGrade($input);
checkDecisionGrade(array_column($grade['criteria'], 'index') === [0, 1], 'Answers match by criterion identifier, not response order');
checkDecisionGrade(array_column($grade['criteria'], 'score') === [1, 0], 'A clear result yields its rubric weights');
checkDecisionGrade($grade['feedback'] !== '', 'Provides editable feedback for review');
checkDecisionGrade(count($sent) === 1, 'All criteria go in one request');
[$provider, $path, $request, $timeout] = $sent[0];
checkDecisionGrade($provider === 'decision' && $path === '/decisions' && $timeout === 3, 'Uses the bounded Decisions request');
checkDecisionGrade($request['model'] === 'decision-1.1' && $request['zdr'] === true, 'Pins the model and requests zero data retention');
checkDecisionGrade(json_decode($request['input'], true) === $input, 'Sends only the necessary grading input');
checkDecisionGrade(array_column($request['questions'], 'name') === array_keys($clear), 'Asks both endpoints for each criterion');

$fallbacks = [
    'partial credit' => decisionPredicates(array_replace($clear, ['full_1' => 0.01, 'zero_1' => 0.01])),
    'uncertain judgment' => decisionPredicates(array_replace($clear, ['full_0' => 0.8999])),
    'contradiction' => decisionPredicates(array_replace($clear, ['full_1' => 0.99])),
    'missing context' => decisionPredicates(array_replace($clear, ['enough_context' => 0.6])),
    'missing predicate' => decisionPredicates(array_diff_key($clear, ['zero_1' => true])),
    'unknown predicate' => decisionPredicates(array_replace(array_diff_key($clear, ['zero_1' => true]), ['extra' => 1])),
    'numeric string' => decisionPredicates(array_replace($clear, ['full_0' => '1.0'])),
    'out of range' => decisionPredicates(array_replace($clear, ['zero_1' => 1.1])),
    'unavailable provider' => new RuntimeException('Simulated rate limit'),
];
$fallbacks['duplicate predicate'] = $fallbacks['refusal'] = decisionPredicates($clear);
$fallbacks['duplicate predicate']['answers'][4] = $fallbacks['duplicate predicate']['answers'][3];
$fallbacks['refusal']['answers'][4] = ['type' => 'refusal', 'name' => 'zero_1'];
foreach ($fallbacks as $case => $reply) {
    $modelReply = $reply;
    checkDecisionGrade(stemStudioDecisionGrade($input) === null, 'Uses the regular grader for ' . $case);
}

echo "Decision-model grading checks passed.\n";
