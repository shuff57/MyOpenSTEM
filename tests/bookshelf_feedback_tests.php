<?php

require_once __DIR__ . '/../includes/bookshelffeedback.php';

function expectFeedback($expected, $actual, string $message): void {
    if ($actual !== $expected) {
        throw new RuntimeException($message . ': ' . json_encode($actual));
    }
}

$now = time();
$secret = str_repeat('a', 32);
$hash = hash('sha256', 'bookshelf-myopenstem-subject-v1:linked-test-student');
$body = json_encode(['v' => 1, 'issuedAt' => $now, 'subjectHash' => $hash]);
$signature = hash_hmac('sha256', "bookshelf-myopenstem-feedback-v1\n" . $body, $secret);
expectFeedback($hash, bookshelfFeedbackRequest($body, $signature, $secret, $now)['subjectHash'] ?? null, 'Valid request');
expectFeedback(null, bookshelfFeedbackRequest($body . ' ', $signature, $secret, $now), 'Modified body');
expectFeedback(null, bookshelfFeedbackRequest($body, $signature, $secret, $now + 91), 'Expired request');
expectFeedback(null, bookshelfFeedbackRequest($body, $signature, '', $now), 'Unconfigured service');
$classRequest = ['v' => 2, 'action' => 'profile', 'issuedAt' => $now, 'subjectHash' => $hash, 'courseId' => 1, 'studentId' => 2];
$classBody = json_encode($classRequest);
$classSignature = hash_hmac('sha256', "bookshelf-myopenstem-feedback-v1\n" . $classBody, $secret);
expectFeedback($classRequest, bookshelfFeedbackRequest($classBody, $classSignature, $secret, $now), 'Valid class request');
$classBody = json_encode(array_replace($classRequest, ['studentId' => '2']));
$classSignature = hash_hmac('sha256', "bookshelf-myopenstem-feedback-v1\n" . $classBody, $secret);
expectFeedback(null, bookshelfFeedbackRequest($classBody, $classSignature, $secret, $now), 'Invalid class selection');

$wrong = ['sub' => 0, 'raw' => 0, 'stuans' => 'private test work'];
$almost = ['sub' => 1, 'raw' => 0.5];
$right = ['sub' => 2, 'raw' => 1];
$pending = ['sub' => 3, 'raw' => -2];
$practice = gzcompress(json_encode(['assess_versions' => [['questions' => [
    ['question_versions' => [
        ['qid' => 11, 'answeights' => [0.5, 0.5, 0], 'tries' => [[$wrong, $almost, $right], [$wrong, $right], [$pending]]],
        ['qid' => 11, 'tries' => []],
    ]],
    ['question_versions' => [['qid' => 12, 'tries' => [[$right]]]]],
    ['question_versions' => [['qid' => 13, 'tries' => [[$pending]]]]],
    ['question_versions' => [['qid' => 14, 'tries' => [[$wrong]]]]],
]]]]));
expectFeedback(
    [11 => ['outcome' => 'improved', 'wrongAttempts' => 2], 14 => ['outcome' => 'missed', 'wrongAttempts' => 1]],
    bookshelfPracticeQuestions($practice),
    'Practice outcome and wrong attempts across weighted parts'
);
expectFeedback([], bookshelfPracticeQuestions('invalid compressed record'), 'Malformed practice record');
echo "bookSHelf feedback tests passed\n";
