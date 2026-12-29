<?php
// Synthetic player markup for solution_controls.cjs. No database or session required.
if (PHP_SAPI !== 'cli') exit(2);
define('SIM_NAME', 'sagecell');
require __DIR__ . '/sim_engine.php';
$_SESSION['mathdisp'] = $_SESSION['userprefs']['mathdisp'] = 6;

$questions = [];
foreach ([6, 7, 8, 9] as $qn) {
    $engine = new AssessStandalone($DBH);
    $engine->setState(['seeds' => [$qn => 11], 'qsid' => [$qn => 1]]);
    $engine->setQuestionData(1, [
        'id' => 1, 'qtype' => 'number', 'control' => '$answer=246801', 'qtext' => 'Test $answerbox',
        'qcontrol' => '', 'answer' => '', 'solution' => 'Worked example `1+1`',
        'solutionopts' => $qn === 9 ? 1 : 5, 'extref' => '', 'hasimg' => 0, 'ownerid' => 1,
        'license' => 1, 'userights' => 0, 'deleted' => 0, 'a11yalt' => 0, 'a11yalttype' => 0,
        'avgtime' => 0, 'broken' => 0, 'lastmoddate' => 0
    ]);
    $result = $engine->displayQuestion($qn, ['showans' => $qn !== 8]);
    if ($result['errors']) throw new RuntimeException(json_encode($result['errors']));
    $payload = json_encode($result, JSON_THROW_ON_ERROR);
    // Check the whole response, including script parameters, before JavaScript runs.
    if (($qn === 8 && str_contains($payload, '246801')) ||
        str_contains($payload, 'Worked example') !== ($qn < 8) ||
        str_contains($payload, 'dsbtn') !== ($qn < 8) ||
        str_contains($payload, 'sabtn') !== ($qn !== 8)) {
        throw new RuntimeException("Unexpected answer availability on question $qn");
    }
    $questions[$qn] = $result['html'];
}
echo json_encode($questions, JSON_THROW_ON_ERROR);
