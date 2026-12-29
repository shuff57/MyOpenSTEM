<?php
// php tests/stemworksheet_scoring.php [--json]
// Native render, score and worksheet snapshot without a configured site.
// The browser test uses the very same snapshots for the document writers.
if (PHP_SAPI !== 'cli') exit;
chdir(dirname(__DIR__));
require_once 'includes/sanitize.php';
require_once 'includes/stemstudio.php';
require_once 'includes/stemstudioconversion.php';
require_once 'includes/stemstudioworksheet.php';

$DBH = new class extends PDO { public function __construct() {} };
$myrights = 40;
$imasroot = '';
$_SERVER['HTTP_HOST'] = '127.0.0.1';
$_SERVER['REMOTE_ADDR'] = '127.0.0.1';
$_SESSION = ['graphdisp' => 1, 'mathdisp' => 9, 'userprefs' => ['graphdisp' => 1, 'drawentry' => 1]];

function checkPaper(bool $ok, string $why): void {
    if (!$ok) throw new RuntimeException($why);
}

$spec = ['type' => 'multipart', 'description' => 'Fixture',
    'control' => '$anstypes = array("number","number","number")' . "\n" . '$answer = array(77231,77232,77233)',
    'text' => '<strong>Part 1</strong> FIRST $answerbox[0] <strong>Part 2</strong> SECOND $answerbox[1] ' .
        '<strong>Part 3</strong> THIRD $answerbox[2]'];
$override = [2, 3, 5];
$thirds = [3.3333, 3.3333, 3.3333];
$expectedKey = "Part 1. 77231\nPart 2. 77232\nPart 3. 77233";
$cases = [
    '' => [.3333, .3333, 0],
    '$scoremethod[0] = "allornothing"' => [.3333, .3333, 0],
];
foreach (['allornothing' => 0, 'acct' => .667, 'singlescore' => .667] as $method => $score) {
    $cases['$scoremethod = "' . $method . '"'] = [$score];
    $cases['$scoremethod["whole"] = "' . $method . '"'] = [$score];
}
foreach ($cases as $rule => $scores) {
    $question = $spec;
    $question['control'] .= "\n" . $rule;
    $whole = count($scores) === 1;
    $_POST = ['qn1000' => '77231', 'qn1001' => '77232', 'qn1002' => '0'];
    $result = stemStudioStandalone($DBH, $question, 7, true)->scoreQuestion(0, [true, true, true]);
    $_POST = [];
    checkPaper(!$result['errors'] && $result['raw'] == [1, 1, 0] && $result['scores'] == $scores, "Scoring $rule");
    foreach ([null, $override] as $weights) {
        $item = stemWorksheetRenderItem($DBH, $question, 7, 0, true, 10, $weights);
        checkPaper(!$item['issue'] && $item['points'] === 10.0 && $item['key'] === $expectedKey &&
            substr_count($item['html'], '__________') === 3, "Lost a key, blank or total $rule");
        checkPaper($item['parts'] == ($whole ? [] : ($weights ?? $thirds)) &&
            ($item['wholeScoreParts'] ?? null) === ($whole ? 3 : null), "Incorrect worksheet awards $rule");
        if ($rule === '' && !$weights) $equal = $item;
        if ($rule === '' && $weights) $unequal = $item;
        if ($rule === '$scoremethod = "singlescore"' && $weights) $combined = $item;
    }
}
$weighted = $spec;
$weighted['control'] .= "\n" . '$answeights = array(1,3,6)';
checkPaper(stemWorksheetRenderItem($DBH, $weighted, 7, 0, true, 10)['parts'] == [1, 3, 6], 'Native weights');
checkPaper(stemWorksheetRenderItem($DBH, $weighted, 7, 0, true, 10, [5, 5])['parts'] == [1, 3, 6], 'Stale override');

// Exercise the assessment shape and an unheaded prompt with a freestanding
// last blank. Work lines must not replace any of the three responses.
$native = ['id' => 17, 'qtype' => 'multipart', 'qtext' => 'FIRST $answerbox[0] SECOND $answerbox[1] THIRD<p>$answerbox[2]</p>',
    'control' => $weighted['control'] . "\n" . '$scoremethod["whole"] = "allornothing"',
    'qcontrol' => '', 'answer' => '', 'description' => 'Fixture', 'solution' => '', 'solnopts' => 0,
    'hasimg' => 0, 'a11yalttype' => 0, 'a11yalt' => 0, 'solutionopts' => 0, 'lastmoddate' => 0];
$unheaded = stemWorksheetRenderItem($DBH, $native, 7, 0, false, 10, $override);
checkPaper($unheaded['parts'] === [] && $unheaded['wholeScoreParts'] === 3 &&
    $unheaded['key'] === $expectedKey, 'Assessment override cannot split a single score');

$choice = $spec;
$choice['control'] = <<<'CONTROL'
$anstypes = array("number","multans","number")
$answer[0] = 77231
$questions[1] = array("ALPHA","BETA","GAMMA")
$noshuffle[1] = "all"
$answers[1] = "0,2"
$answer[2] = 77233
$scoremethod = "acct"
CONTROL;
$mixed = stemWorksheetRenderItem($DBH, $choice, 7, 0, true, 10);
checkPaper($mixed['parts'] === [] && $mixed['choiceSets'] === [1 => ['AC']] &&
    $mixed['key'] === "Part 1. 77231\nPart 2. A: ALPHA\nC: GAMMA\nPart 3. 77233", 'Mixed response key');

// A single native key must survive even when part one has its own
// checkbox metadata. A conditional may only have the default explanation.
$firstChoice = ['type' => 'conditional', 'description' => 'Fixture', 'text' => 'FIRST $answerbox[0] SECOND $answerbox[1]',
    'control' => '$anstypes = "multans,number"' . "\n" . '$questions[0] = array("ALPHA","BETA","GAMMA")' . "\n" . '$answer = 0'];
$varies = stemWorksheetRenderItem($DBH, $firstChoice, 7, 0, true, 10);
checkPaper($varies['key'] === _('Answers may vary') && !isset($varies['choiceSets']), 'Conditional combined key');
$firstChoice['type'] = 'multipart';
$firstChoice['control'] = str_replace('$answer = 0', <<<'CONTROL'
$answers[0] = "0,2"
$answer[1] = 77232
$scoremethod = "singlescore"
$showanswer = "Select ALPHA and GAMMA. Then enter 77232."
CONTROL, $firstChoice['control']);
$explained = stemWorksheetRenderItem($DBH, $firstChoice, 7, 0, true, 10);
checkPaper($explained['key'] === 'Select ALPHA and GAMMA. Then enter 77232.' && !isset($explained['choiceSets']),
    'Preserve the combined explanation instead of matching it to the first option list');
$text = "Part 1. A: ALPHA\nB: or\nC: GAMMA\nPart 2. 77232";
$firstChoice['control'] = str_replace(['"BETA"', $explained['key']], ['"or"', str_replace("\n", '<br>', $text)],
    $firstChoice['control']);
$numbered = stemWorksheetRenderItem($DBH, $firstChoice, 7, 0, true, 10);
$manual = stemStudioValidateWorksheet(['title' => 'Fixture', 'questions' => [
    $numbered + stemWorksheetItem(0, 'Fixture', 10, 0, 7),
]]);
foreach (['key', 'vershion'] as $format) {
    checkPaper(stemWorksheetOutput($manual, $format, 0)['questions'][0]['key'] === $text,
        'Keep a literal or inside a numbered combined explanation');
}
unset($numbered['wholeScoreParts']);
$numbered['parts'] = [5, 5];
checkPaper(str_contains(stemWorksheetTeacherKey($numbered), 'Teacher review'), 'Keep the legacy checkbox safeguard');

// All standalone fixtures reuse the same question number.
unset($_SESSION['choicemap']);
$conditional = stemStudioCompileQuestion(['type' => 'multipart', 'points' => 10, 'prompt' => 'Fixture', 'bestOf' => 2,
    'parts' => array_map(fn($i) => ['type' => 'number', 'prompt' => 'Input ' . $i, 'number' => '7723' . $i], [1, 2, 3])], true);
$_POST = ['qn1000' => '77231', 'qn1001' => '0'];
$result = stemStudioStandalone($DBH, $conditional, 7, true)->scoreQuestion(0);
$_POST = [];
$optional = stemWorksheetRenderItem($DBH, $conditional, 7, 0, true, 10, $override);
checkPaper($result['scores'] == [.5] && !$result['errors'] && $optional['parts'] === [] &&
    $optional['wholeScoreParts'] === 3 && str_contains($optional['html'], 'any 2 of 3'), 'Best-of scoring');

checkPaper($optional['key'] === '1. 77231 · 2. 77232 · 3. 77233', 'One combined answer has no Part 1 prefix');
$large = ['type' => 'conditional', 'description' => 'Fixture',
    'control' => '$anstypes = "' . implode(',', array_fill(0, 101, 'number')) . '"' . "\n" . '$answer = 0',
    'text' => 'Inputs ' . implode(' ', array_map(fn($i) => '$answerbox[' . $i . ']', range(0, 100)))];
$largeItem = stemWorksheetContent(stemWorksheetRenderItem($DBH, $large, 7, 0, true, 10));
checkPaper($largeItem['wholeScoreParts'] === 101 && substr_count($largeItem['html'], '__________') === 101,
    'The part allocation limit does not apply to conditional input counts');
$large['type'] = 'multipart';
$large['control'] = '$anstypes = "' . str_repeat('number,', 100) . 'multans"' . "\n" . <<<'CONTROL'
$scoremethod = "singlescore"
$questions[100] = array("ALPHA","BETA","GAMMA")
$noshuffle[100] = "all"
$answers[100] = "0,2"
CONTROL;
$lateChoice = stemWorksheetContent(stemWorksheetRenderItem($DBH, $large, 7, 0, true, 10));
checkPaper($lateChoice['choiceSets'] === [100 => ['AC']], 'Late choices follow the native response count');

$sheet = ['title' => 'Fixture', 'questions' => []];
foreach ([$combined, $unheaded, $mixed, $optional, $equal, $unequal] as $i => $item) {
    $sheet['questions'][] = ['lines' => 2] + $item + stemWorksheetItem($i, 'PRIVATE_FIXTURE_MARKER', 10, 0, 7);
}
$saved = stemStudioValidateWorksheet($sheet);
$reopened = stemStudioValidateWorksheet(json_decode(json_encode($saved), true));
checkPaper($reopened == $saved, 'Private JSON round trip');
foreach ([['wholeScoreParts' => 3, 'parts' => $override], ['wholeScoreParts' => 1],
    ['wholeScoreParts' => 1001], ['wholeScoreParts' => '3']] as $invalid) {
    try {
        stemWorksheetContent($invalid + $combined);
        throw new RuntimeException('Accepted invalid whole-score data');
    } catch (InvalidArgumentException $expected) {}
}
$legacy = ['parts' => [3, 3, 3], 'points' => 9] + $sheet['questions'][0];
unset($legacy['wholeScoreParts']);
$legacySheet = stemStudioValidateWorksheet(['title' => 'Fixture', 'questions' => [$legacy]]);
$exact = stemWorksheetOutput($legacySheet, 'print', 0)['questions'][0];
checkPaper($exact['parts'] == [3, 3, 3] && !isset($exact['wholeScoreParts']) &&
    !isset($exact['roundedParts']), 'Keep legacy allocations and exact equal shares');
$versioned = $sheet['questions'][5];
$versioned['versions'] = [$combined];
$versions = stemStudioValidateWorksheet(['title' => 'Fixture', 'versionCount' => 2, 'questions' => [$versioned]]);
checkPaper(stemWorksheetOutput($versions, 'print', 0)['questions'][0]['parts'] == $override &&
    stemWorksheetOutput($versions, 'print', 1)['questions'][0]['wholeScoreParts'] === 3, 'Per-version scoring');
foreach (['print', 'docx'] as $format) {
    $out = stemWorksheetOutput($reopened, $format, 0);
    checkPaper(!preg_match('/7723[123]|choiceSets|"key"|PRIVATE_FIXTURE/', json_encode($out)), "Private data in $format");
    checkPaper(array_column($out['questions'], 'roundedParts') === [true] &&
        $out['questions'][4]['parts'] === $thirds && $out['questions'][4]['roundedParts'], 'Only label rounded shares');
}
if (in_array('--json', $argv, true)) echo json_encode($reopened, JSON_THROW_ON_ERROR);
else echo "Worksheet scoring and snapshot checks passed\n";
