<?php
// Synthetic mixed rules on one table through the native grader.
if (PHP_SAPI!=='cli') exit(2);
require_once __DIR__.'/../includes/sanitize.php';
require_once __DIR__.'/../includes/stemstudio.php';
require_once __DIR__.'/../includes/stemstudioauthor.php';
require_once __DIR__.'/../includes/stemstudioconversion.php';
$GLOBALS['CFG']['GEN']['filesigsecret']=[str_repeat('t',32)];
$DBH=new PDO('sqlite::memory:');
$myrights=40;
$_SESSION=['graphdisp'=>1,'mathdisp'=>9,'userprefs'=>['graphdisp'=>1,'drawentry'=>1]];
$_SERVER['HTTP_HOST']='localhost';
$_SERVER['REMOTE_ADDR']='127.0.0.1';
$imasroot='';
$checks=0;
function checkCellGrade(bool $ok,string $reason): void {
    if (!$ok) throw new RuntimeException($reason);
    ++$GLOBALS['checks'];
}
function scoreCellRules(array $q,array $inputs,array $expected): void {
    global $DBH;
    $_POST=[];
    foreach ($inputs as $i=>$input) $_POST['qn'.(1000+$i)]=$input;
    $score=stemStudioStandalone($DBH,$q,7,true)->scoreQuestion(0);
    $_POST=[];
    checkCellGrade(empty($score['errors']),'Native scoring error');
    foreach ($expected as $i=>$value)
        checkCellGrade((float)$score['raw'][$i]===(float)$value,'Unexpected credit for part '.($i+1));
}
$item=['type'=>'table','points'=>9,'prompt'=>'Read the measurements.','worksheetImport'=>true,
    'table'=>['rows'=>[
        ['Sample','Atomic mass','Change','Observation','Reason','Prediction','Other reading'],
        ['A',['answer'=>'9.0122','grading'=>'number','tolerance'=>'0','weight'=>2],
            ['answer'=>'−5.5','grading'=>'number','tolerance'=>'0.2','accept'=>['3.25']],
            ['answer'=>'Bright Green','grading'=>'text','accept'=>['Lime'],'weight'=>2],
            ['answer'=>'','grading'=>'written'],['answer'=>'private note','grading'=>'written','weight'=>2],
            ['answer'=>'1.59']]
    ]]];
$item['answerCheck']='blind';
$item['answerSeal']=stemStudioAnswerSeal($item);
$saved=stemStudioNormalizeDraft(json_decode(json_encode(['questions'=>[$item]]),true))['questions'][0];
checkCellGrade(!$saved['verified'] && !$saved['answerVerified'],'Teacher overrides need review even if a checker saw the draft');
checkCellGrade($saved['table']===$item['table'],'Rules did not survive saving');
try {
    stemStudioCompileQuestion($saved,true);
    throw new RuntimeException('Published without teacher approval');
} catch (InvalidArgumentException $expected) {}
$saved['approved']=true;
$q=stemStudioCompileQuestion($saved,true);
$view=stemStudioRender($DBH,$q,7,true,false);
checkCellGrade(empty($view['errors']) && array_map('intval',$view['weights'])===[2,1,2,1,2,1],'Incorrect shares');
checkCellGrade(!preg_match('/9\.0122|5\.5|3\.25|Bright Green|Lime|private note|1\.59/',$view['html']) &&
    !str_contains($q['control'],'private note') && !isset($view['jsparams']['ans']),'A key reached student content');
checkCellGrade(substr_count($view['html'],'<textarea')===2,'Written cells require native essay boxes');
checkCellGrade(!str_contains($q['control'],'$stemmeaning['),'Exact text must not use inferred synonyms');
checkCellGrade(stemStudioCheckScoring($DBH,$saved,$q)===4,'Incorrect number of automatically graded cells');
scoreCellRules($q,['9.0122','-5.31','Bright Green','because','prediction','1.59'],[0=>1,1=>1,2=>1,5=>1]);
// A cell with no stated tolerance is exact: no coarser rounding of 1.59.
scoreCellRules($q,['9.0122','-5.31','Bright Green','because','prediction','1.6'],[0=>1,1=>1,2=>1,5=>0]);
scoreCellRules($q,['9.01','-5.29','bright green','','','1.5'],[0=>0,1=>0,2=>0,5=>0]);
scoreCellRules($q,['9.012','3.1','Lime'],[0=>0,1=>1,2=>1]);
scoreCellRules($q,['9.0122','3.5','LIME'],[0=>1,1=>0,2=>0]);
$precise=$saved;
$precise['table']['rows'][1][1]['answer']='9007199254740993';
$precise['table']['rows'][1][2]=['answer'=>'0','grading'=>'number','tolerance'=>'0.09999999999999998'];
$preciseQuestion=stemStudioCompileQuestion($precise,true);
scoreCellRules($preciseQuestion,['9007199254740993','0.09999999999999998'],[0=>1,1=>1]);
scoreCellRules($preciseQuestion,['9007199254740992','0.1'],[0=>0,1=>0]);
foreach ([
    ['grading'=>'written','answer'=>'','accept'=>['3']],
    ['grading'=>'written','answer'=>'3','options'=>['3','7']],
    ['grading'=>'written','answer'=>null],['grading'=>'written','answer'=>['3']],
    ['grading'=>'number','answer'=>'9'],['grading'=>'number','answer'=>'9','tolerance'=>-1],
    ['grading'=>'number','answer'=>'9','tolerance'=>true],
    ['grading'=>'number','answer'=>'9','tolerance'=>'1e999'],
    ['grading'=>'number','answer'=>'9','tolerance'=>'','accept'=>[]],
    ['grading'=>'number','answer'=>'1+1','tolerance'=>0],
    ['grading'=>'number','answer'=>'9','tolerance'=>0,'accept'=>['word']],
    ['grading'=>'text','answer'=>'3','options'=>['3','7']],
    ['grading'=>'text','answer'=>'a *or* b'],['grading'=>'text','answer'=>'  '],
    ['grading'=>'text','answer'=>'a','accept'=>[[]]],['grading'=>'text','answer'=>'a','tolerance'=>1],
    ['grading'=>'invalid','answer'=>'9'],['answer'=>'9','tolerance'=>1]
] as $invalid) {
    $bad=$saved;
    $bad['table']['rows'][1][1]=$invalid;
    try {
        stemStudioCompileQuestion($bad,true);
        throw new RuntimeException('Invalid grading rule was ignored: '.json_encode($invalid));
    } catch (InvalidArgumentException $expected) {++$checks;}
}
$classification=['worksheetImport'=>true,'type'=>'table','prompt'=>'Classify each sample.','points'=>1,
    'table'=>['rows'=>[['Sample','Class'],['A',['answer'=>'unknown']]]],'approved'=>true];
$held=stemStudioNormalizeDraft(['questions'=>[$classification]])['questions'][0];
checkCellGrade(empty($held['approved']),'An unconfirmed placeholder was accepted');
$held['table']['rows'][1][1]['grading']='text';
$held['approved']=true;
$saved=stemStudioNormalizeDraft(['questions'=>[$held]])['questions'][0];
checkCellGrade($saved['approved']===true,'The teacher could not confirm a literal classification');
$literal=stemStudioCompileQuestion($saved,true);
scoreCellRules($literal,['unknown'],[1]);
scoreCellRules($literal,['Unknown'],[0]);
echo "$checks table grading checks passed.\n";
