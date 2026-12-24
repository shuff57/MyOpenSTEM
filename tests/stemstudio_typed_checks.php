<?php
// Exercise the native preview gate on the same answer boxes the learner
// submits. A key and an empty attempt alone cannot detect these defects.
if (PHP_SAPI!=='cli') exit(2);
define('SIM_NAME','units');
require __DIR__.'/sim_engine.php';
require_once __DIR__.'/../includes/stemstudiotrial.php';
$checks=0;
function typedCheck(bool $valid,string $message): void {
    global $checks;
    if (!$valid) throw new LogicException($message);
    ++$checks;
}
function typedBroken(array $item,string $change,string $location,string $cause=''): void {
    global $DBH;
    $q=stemStudioCompileQuestion($item,true);
    $q['control'].="\n".$change;
    $before=[$_POST,$_SESSION,serialize($GLOBALS['RND'])];
    try {
        stemStudioCheckScoring($DBH,$item,$q);
        throw new LogicException('The preview accepted a grading defect in '.$location);
    } catch (InvalidArgumentException $e) {
        typedCheck(str_contains($e->getMessage(),$location) && str_contains($e->getMessage(),$cause) &&
            !preg_match('/PRIVATE|Azure|2817|2001/',$e->getMessage()),'Expected actionable feedback for '.$location.' '.$e->getMessage());
        typedCheck($before===[$_POST,$_SESSION,serialize($GLOBALS['RND'])],'A failed check changed the live form');
    }
}
$word=['type'=>'string','prompt'=>'Enter the label ___','blankanswer'=>'Blue',
    'blankalt1'=>'Azure','blankalt2'=>'Sky blue','points'=>1];
$value=['type'=>'number','prompt'=>'Enter the value.','number'=>'2817','tolerance'=>'0','points'=>1];
$formula=['type'=>'numfunc','prompt'=>'Square x.','expression'=>'x^2','variables'=>'x','points'=>1];
$reaction=['type'=>'chemeqn','prompt'=>'Write the reaction.','equation'=>'2H2 + O2 -> 2H2O','points'=>1];
$mixed=['type'=>'multipart','prompt'=>'Complete each part.','parts'=>[$value,$word,
    ['type'=>'essay','prompt'=>'Explain the observation.','points'=>1],
    ['type'=>'choices','prompt'=>'Pick the higher reading.','correct'=>'3','wrong1'=>'1','points'=>1]],'points'=>4];
$table=['type'=>'table','prompt'=>'Complete the table.','points'=>5,'table'=>['rows'=>[
    ['Run','Word','Quantity','State','Work'],
    ['A',['answer'=>'Blue','grading'=>'text','accept'=>['Azure','Sky blue']],
        ['answer'=>'2001','grading'=>'number','tolerance'=>'0.1','accept'=>['2002','−2004']],
        ['answer'=>'Hot','options'=>['Cold','Hot','Warm','Freezing']],['answer'=>'','grading'=>'written']],
    ['B',['answer'=>'23Na','grading'=>'text'],['answer'=>'1.59'],'Low','Shown']
]]];
$alias=$word;
$alias['blankalt1']='0';
$_POST=['qn0'=>'PRIVATE','qn1003'=>'0'];
$_SESSION['choicemap'][0]=[[0,1]];
$before=[$_POST,$_SESSION];
$items=[$word,$value,$formula,$reaction,$mixed,$table,$alias];
$reports=stemStudioCheckDraft($DBH,['questions'=>$items],true);
foreach ([1,1,1,1,3,5,1] as $i=>$count) {
    $report=$reports[$i];
    typedCheck(($report['scoredParts']??-1)===$count,$i.' · '.($report['error']??'lost a response'));
    typedCheck(!preg_match('/PRIVATE|Azure|2817|2001|UnrelatedLabel/',$report['html']),'Private check in student form');
}
typedCheck($before===[$_POST,$_SESSION],'A successful check changed the live form');
typedBroken($word,'$answer = "Blue *or* Sky blue"','part 1','alternative');
typedBroken($word,'$scoremethod = "takeanything"','part 1','incorrect');
typedBroken($value,'$abstolerance = 100000','part 1','incorrect');
typedBroken($mixed,'$answer[1] = "Blue *or* Azure"','part 2','alternative');
typedBroken($mixed,'$abstolerance[0] = 100000','part 1','incorrect');
typedBroken($table,'$answer[0] = "Blue *or* Azure"','row 1, column 2','alternative');
typedBroken($table,'$answer[1] = "2001 or 2002"','row 1, column 3','alternative');
typedBroken($table,'$answer[2] = "1 or 3"','row 1, column 4');
typedBroken($table,'$abstolerance[5] = 100000','row 2, column 3','incorrect');
typedBroken($alias,'$answer = "Blue *or* Sky blue"','part 1','alternative');
echo "$checks native typed alternative, invalid answer, dropdown, isolation and feedback checks passed\n";
