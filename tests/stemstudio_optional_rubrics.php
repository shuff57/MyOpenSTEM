<?php
// Exercise rubric discovery without a live assessment database or model calls.
if (PHP_SAPI!=='cli') exit;
require_once __DIR__.'/../includes/sanitize.php';
require_once __DIR__.'/../includes/stemstudio.php';
require_once __DIR__.'/../includes/stemstudiorubrics.php';
require_once __DIR__.'/../assess2/AssessInfo.php';
require_once __DIR__.'/../assess2/questions/models/QuestionParams.php';
require_once __DIR__.'/../assess2/questions/answerboxes/AnswerBoxParams.php';
require_once __DIR__.'/../assess2/questions/answerboxes/AnswerBoxFactory.php';
require_once __DIR__.'/../assess2/questions/answerboxhelpers.php';
$DBH=new PDO('sqlite::memory:');
$myrights=40;
$_SESSION=['graphdisp'=>1,'mathdisp'=>9,'userprefs'=>['graphdisp'=>1,'drawentry'=>1]];
$_SERVER['HTTP_HOST']='localhost';
$_SERVER['REMOTE_ADDR']='127.0.0.1';
$imasroot='';
$checks=0;
function rubricCheck(bool $ok,string $label): void {
    global $checks;
    if (!$ok) throw new RuntimeException($label);
    ++$checks;
}
function rubricRow(array $item): array {
    $q=stemStudioCompileQuestion($item,true);
    return ['id'=>1,'description'=>$q['description'],'qtype'=>$q['type'],'control'=>$q['control'],'qtext'=>$q['text'],
        'qcontrol'=>'','answer'=>'','a11yalt'=>0,'a11yalttype'=>0,'solution'=>'','solutionopts'=>0,'solnopts'=>0,
        'extref'=>'','hasimg'=>0,'lastmoddate'=>0];
}
$info=new class extends AssessInfo {
    public array $rows=[];
    public array $order=[];
    public function __construct() {}
    public function getSetting($key) {return $this->order;}
    public function getQuestionSettings($id) {return ['points_possible'=>4,'questionsetid'=>$id,'withdrawn'=>false];}
    public function getQuestionSetting($id,$field) {return null;}
    public function getQuestionSetData($qsid) {return $this->rows[$qsid];}
};
$item=['type'=>'multipart','points'=>4,'prompt'=>'Choose any two.','parts'=>[]];
foreach (['-3','0','1.13e-5','5.96e23','1','42'] as $i=>$key) {
    $item['parts'][]=['type'=>'number','prompt'=>'Part '.($i+1),'number'=>$key,'tolerance'=>'0.05'];
    if (!$i) continue;
    for ($required=1;$required<=$i;$required++) {
        $row=rubricRow(['bestOf'=>$required]+$item);
        rubricCheck(stemStudioIsNumericBestOf($row),'Generated scoring rule should be recognized');
    }
}
$item['bestOf']=2;
$pinned=$item;
$pinned['diagram']=['id'=>'cell-diagram','alt'=>'Plant cell'];
foreach ($pinned['parts'] as $i=>&$part) $part['pin']=['x'=>10+10*$i,'y'=>50];
unset($part);
rubricCheck(stemStudioIsNumericBestOf(rubricRow($pinned)),'Pinned numeric fields');
$numeric=rubricRow($item);
$essay=rubricRow(['type'=>'essay','points'=>4,'prompt'=>'Explain your reasoning.']);
$written=['qtype'=>'conditional','control'=>'$anstypes = "number,essay"'."\n".'$answer = -2',
    'qtext'=>'Calculate $answerbox[0] and explain $answerbox[1].']+$essay;
$info->order=[1,2,3];
$info->rows=[1=>$numeric,2=>$essay,3=>$written];
$questions=stemStudioRubricQuestions($DBH,$info);
rubricCheck(array_keys($questions)===[2,3],'Only written responses require rubrics');
rubricCheck($questions[2]['responseParts']===[0], 'A written question offers a student checklist');
$info->order[] = 4;
$info->rows[4] = rubricRow(['type' => 'multipart', 'points' => 4, 'prompt' => 'Find a value and explain it.', 'parts' => [
    ['type' => 'number', 'prompt' => 'State the value.', 'number' => '4', 'points' => 1],
    ['type' => 'essay', 'prompt' => 'Explain how you found it.', 'points' => 3],
]]);
$mixed = stemStudioRubricQuestions($DBH, $info)[4] ?? [];
rubricCheck(($mixed['responseParts'] ?? []) === [1], 'Only the essay part of a mixed question offers a checklist');
$info->order = [1,2,3];
$separate = stemStudioValidateRubricOverrides([2 => [
    'questionSetId' => 2, 'rubric' => 'Private scoring detail | 2',
    'checklist' => " Show your reasoning.\r\n\r\nUse evidence. ",
]], $questions);
rubricCheck($separate[2]['checklist'] === "Show your reasoning.\nUse evidence." &&
    $separate[2]['rubric'] === 'Private scoring detail | 2', 'Public checklist and private rubric are saved independently');
$guidanceOnly = stemStudioValidateRubricOverrides([2 => [
    'questionSetId' => 2, 'checklist' => 'Show your reasoning.',
]], $questions);
rubricCheck($guidanceOnly[2]['rubric'] === '' && $guidanceOnly[2]['checklist'] === 'Show your reasoning.',
    'A student checklist works without an AI grading rubric');
$strictOnly = stemStudioValidateRubricOverrides([2 => [
    'questionSetId' => 2, 'strictness' => 'strict', 'gradingGuidance' => 'Accept equivalent steps.',
]], $questions);
rubricCheck($strictOnly[2]['strictness'] === 'strict' && $strictOnly[2]['rubric'] === '' &&
    stemStudioQuestionGrading(['rubricOverrides' => $strictOnly], 2, 3) === [],
    'A question can tune the assignment rubric, and a replacement does not inherit its grading settings');
try {
    stemStudioValidateRubricOverrides([2 => ['questionSetId' => 2, 'strictness' => 'invalid']], $questions);
    throw new RuntimeException('An unsupported strictness was accepted');
} catch (InvalidArgumentException) {
    ++$checks;
}
$DBH->exec('CREATE TABLE imas_stemstudio (assessmentid INTEGER, ownerid INTEGER, kind TEXT, revision INTEGER, document TEXT, modified INTEGER)');
$saved = ['rubric' => 'Claim | 1', 'grading' => true, 'rubricOverrides' => [2 => [
    'questionSetId' => 2, 'rubric' => 'Private scoring detail | 2', 'parts' => [], 'checklist' => 'Use evidence.',
]]];
$DBH->prepare('INSERT INTO imas_stemstudio VALUES (50, 0, ?, 1, ?, 0)')->execute(['settings', json_encode($saved)]);
$frqSettings = stemStudioSettings($DBH, 50);
stemStudioSaveFrqQuestionGradeSettings($DBH, 50, 2, $questions[2],
    ['questionSetId' => 2, 'strictness' => 'lenient', 'gradingGuidance' => 'Accept an equivalent equation.'], $frqSettings, 1);
$reloaded = stemStudioSettings($DBH, 50);
rubricCheck($reloaded['revision'] === 2 && $reloaded['document']['grading'] &&
    $reloaded['document']['rubricOverrides'][2]['rubric'] === 'Private scoring detail | 2' &&
    $reloaded['document']['rubricOverrides'][2]['checklist'] === 'Use evidence.' &&
    $reloaded['document']['rubricOverrides'][2]['strictness'] === 'lenient',
    'Saving Question Settings updates the shared revision and keeps the rubric, checklist, and grading switch');
try {
    stemStudioSaveFrqQuestionGradeSettings($DBH, 50, 2, $questions[2],
        ['questionSetId' => 2, 'strictness' => 'strict'], $frqSettings, 1);
    throw new RuntimeException('A stale Question Settings form overwrote the newer choice');
} catch (StemStudioConflict) {
    ++$checks;
}
$grouped = stemStudioRubric("Mean | 3\nSpread | 4\n  - Interpret spread\n  - Compare consistency\nConclusion | 3\n  - State the result | 2\n  - Explain the implication | 1");
rubricCheck(array_column($grouped, 'criterion') === ['Mean', 'Spread — Interpret spread', 'Spread — Compare consistency',
    'Conclusion — State the result', 'Conclusion — Explain the implication'] &&
    array_column($grouped, 'max') == [3, 2, 2, 2, 1], 'Grouped rubric items preserve category points and explicit relative weights');
try {
    stemStudioRubric("Spread | 4\n  - Interpret spread | 2\n  - Compare consistency");
    throw new RuntimeException('A partially weighted group was accepted');
} catch (InvalidArgumentException) {
    ++$checks;
}
$partQuestion = [4 => ['questionSetId' => 4, 'label' => 'Mixed question', 'parts' => [1, 2], 'responseParts' => [1]]];
$partGuidance = stemStudioValidateRubricOverrides([4 => [
    'questionSetId' => 4, 'checklist' => 'Explain your reasoning.', 'partChecklists' => [1 => 'Use the chart.'],
]], $partQuestion);
$params = new IMathAS\assess2\questions\models\QuestionParams();
rubricCheck($params->getResponseChecklist(0) === null, 'Standalone rendering omits the student checklist');
$params->setResponseChecklistSource(static fn() => $partGuidance[4]);
rubricCheck($params->getResponseChecklist(1) === 'Use the chart.' &&
    $params->getResponseChecklist(0) === 'Explain your reasoning.', 'A part checklist takes precedence');
try {
    stemStudioValidateRubricOverrides([4 => ['questionSetId' => 4, 'partChecklists' => [2 => 'Explain.']]], $partQuestion);
    throw new RuntimeException('An unsupported drawing part accepted a written checklist');
} catch (InvalidArgumentException) {
    ++$checks;
}
$essayParams = (new IMathAS\assess2\questions\answerboxes\AnswerBoxParams())
    ->setAnswerType('essay')->setQuestionNumber(2)->setIsMultiPartQuestion(false)
    ->setQuestionWriterVars([])->setStudentLastAnswers('')->setVarsForAnswerBoxGenerator(['responseChecklist' => 'Explain < or >.']);
$box = IMathAS\assess2\questions\answerboxes\AnswerBoxFactory::getAnswerBoxGenerator($essayParams);
$box->generate();
$html = $box->getAnswerBox();
rubricCheck(str_contains($html, '<li>Explain &lt; or &gt;.</li>') &&
    str_contains($html, 'aria-describedby="qnchecklist2"'), 'The checklist is escaped and associated with the essay input');
$essayParams->setVarsForAnswerBoxGenerator(['responseChecklist' => '']);
$box->generate();
rubricCheck(str_contains($box->getAnswerBox(), 'Answer what this part asks.'), 'Existing responses receive a short default checklist');
$draft = stemStudioFormatRubricDrafts([['part' => 1, 'criteria' => [['criterion' => 'Uses evidence', 'points' => 2]],
    'checklist' => "Make a claim.\nSupport it with an observation."]], [1], [1]);
rubricCheck($draft === [['part' => 0, 'text' => 'Uses evidence | 2',
    'checklist' => "Make a claim.\nSupport it with an observation."]], 'The model drafts an independently reviewable checklist');
rubricCheck(stemStudioRubricQuestions($DBH,$info,1)===[],'No request to draft a numeric rubric');
$settings=['rubric'=>'','rubricOverrides'=>[]];
foreach ([2,3] as $id) {
    try {
        stemStudioValidateGradingRubrics($settings,$questions);
        throw new RuntimeException('Accepted missing written rubric');
    } catch (InvalidArgumentException $e) {
        rubricCheck(str_contains($e->getMessage(),'Question '.$id),'Correct written response identified');
    }
    $settings['rubricOverrides'][$id]=['questionSetId'=>$id,'rubric'=>'Uses evidence | 1'];
}
stemStudioValidateGradingRubrics($settings,$questions);

// A generated header or a numeric result at a few seeds must not exempt custom logic.
$info->order=[1];
$control=$numeric['control'];
// Older controls with an embedded comparison remain recognized. Check
// changed operands and hit counting in both control formats.
$legacy=$item;
foreach ($legacy['parts'] as &$part) unset($part['tolerance']);
unset($part);
$relative=rubricRow($legacy);
rubricCheck(stemStudioIsNumericBestOf($relative),'Generated relative-tolerance pool should be recognized');
foreach (['"not-numeric"','"relative"+1','"numbers"'] as $replacement) {
    $modified=str_replace('"relative"',$replacement,$relative['control']);
    rubricCheck($modified!==$relative['control'] && !stemStudioIsNumericBestOf(['control'=>$modified]+$relative),
        'Unrecognized score mode accepted');
}
// Keep the published layout here so the test exercises an older control
// even after the compiler starts generating a different layout.
$old=['control'=><<<'LEGACY'
$anstypes = "number,number"
$hits = 0
if (stuansready($stuanswers,$thisq,0,$anstypes,"checknumeric")) {
    if (abs(getstuans($stuanswers,$thisq,0) - (-3)) < 0.004500000003001501) {
        $hits = $hits + 1
    }
}
if (stuansready($stuanswers,$thisq,1,$anstypes,"checknumeric")) {
    if (abs(getstuans($stuanswers,$thisq,1) - (0)) < 1.500001e-6) {
        $hits = $hits + 1
    }
}
$answer = min(1,$hits/1)
$showanswer = "1. -3 · 2. 0"
LEGACY
]+$relative;
rubricCheck(stemStudioIsNumericBestOf($old),'Older conditional rule requires no rubric');
foreach ([['$hits = $hits + 1','$hits = $hits + 2'],['(-3)','(rand(1,2))']] as [$find,$replace]) {
    $modified=str_replace($find,$replace,$old['control']);
    rubricCheck($modified!==$old['control'] && !stemStudioIsNumericBestOf(['control'=>$modified]+$old),
        'Changed legacy control accepted');
}
foreach ([
    ['control'=>'$anstypes = "number,number"'."\n".'$answer = 1'],
    ['control'=>str_replace('number,number','number,essay',$control)],
    ['control'=>$control."\n".'$answer = -2'],
    ['control'=>str_replace('$hits = $hits + stemstudioquantityscore','$hits = $hits + 2*stemstudioquantityscore',$control)],
    ['control'=>str_replace('"-3"','rand(1,2)',$control)],
    ['control'=>str_replace('"0.05"','"-1"',$control)],
    ['control'=>str_replace('"number"','"expression"',$control)],
    ['control'=>str_replace('"0.05"','"0.05"+1',$control)],
    ['control'=>str_replace('min(1,$hits/2)','min(1,$hits/9)',$control)],
    ['control'=>substr($control,0,-2)],
    ['qcontrol'=>'$anstypes = "essay"'],
    ['answer'=>'$answer = -2'],
    ['a11yalt'=>2],
    ['a11yalt'=>3]
] as $patch) {
    $info->rows[1]=$patch+$numeric;
    rubricCheck(isset(stemStudioRubricQuestions($DBH,$info)[1]),'A custom or written alternate still needs a rubric');
}
echo "$checks optional grading and rubric checks passed\n";
