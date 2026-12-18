<?php
// Drafted questions must pass the engine check for every kind of signed-in user.
// Site administrators (rights 100) see PHP warnings from question rendering that teachers do not,
// so a missing field in a draft question only surfaces for them.
if (PHP_SAPI !== 'cli') exit;
require __DIR__ . '/stemstudio_tests.php';
require_once 'includes/stemstudioconversion.php';

$draft = ['questions' => [
    ['title' => 'Sum', 'type' => 'number', 'prompt' => 'What is 2 + 3?', 'number' => '5', 'points' => 1],
    ['title' => 'Two part', 'type' => 'multipart', 'prompt' => 'Answer both parts.', 'points' => 2, 'parts' => [
        ['type' => 'number', 'prompt' => 'What is 4 × 3?', 'number' => '12', 'points' => 1],
        ['type' => 'number', 'prompt' => 'What is 20 ÷ 4?', 'number' => '5', 'points' => 1],
    ]],
]];
$original = $myrights;
try {
    foreach ([40, 100] as $rights) {
        $myrights = $rights;
        $GLOBALS['myrights'] = $rights;
        foreach (stemStudioCheckDraft($DBH, $draft, true, false) as $check) {
            verifyStudio(!isset($check['error']), "Draft check failed for rights $rights: " . ($check['error'] ?? ''));
        }
    }
} finally {
    $myrights = $original;
    $GLOBALS['myrights'] = $original;
}
fwrite(STDOUT, "stemstudio_admin_draft: $checks checks passed\n");
