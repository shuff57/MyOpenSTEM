<?php
// Synthetic inventory only. No model calls or worksheet assets.
if (PHP_SAPI!=='cli') exit(2);
require_once __DIR__.'/../includes/sanitize.php';
require_once __DIR__.'/../includes/stemstudiotrial.php';
require_once __DIR__.'/../includes/stemstudioconversion.php';
$GLOBALS['CFG']['GEN']['filesigsecret']=random_bytes(32);
$DBH=new PDO('sqlite::memory:');
$myrights=40;
$_SESSION=['graphdisp'=>1,'mathdisp'=>9,'userprefs'=>['graphdisp'=>1,'drawentry'=>1]];
$_SERVER['HTTP_HOST']='localhost';
$_SERVER['REMOTE_ADDR']='127.0.0.1';
$imasroot='';
$checks=0;
function labelPairCheck(bool $ok,string $why): void {
    global $checks;
    if (!$ok) throw new LogicException($why);
    ++$checks;
}
function labelPairCredits(array $q,array $answers): array {
    global $DBH;
    $responses=[];
    foreach ($answers as $i=>$v) $responses['qn'.(1000+$i)]=$v;
    return array_column(stemStudioTrial($DBH,$q,$responses,true)['parts'],'credit');
}
$base=['worksheetImport'=>true,'title'=>'Pairs','type'=>'multipart','points'=>3,
    'sourceCheck'=>['version'=>1,'pageHash'=>str_repeat('a',64)],
    'diagram'=>['id'=>'cell-diagram','alt'=>'Synthetic test image'],
    'prompt'=>'Name the two congruent angles in each shape.'];
$prompts=$answers=[];
foreach (['Red','Blue','Yellow','Green','Pink','Orange'] as $scope) {
    $prompts[]=$scope.' shape: first angle';
    $prompts[]=$scope.' shape: second angle';
    $answers[]='West corner';
    $answers[]='East corner';
}
$layout=['fields'=>array_fill(0,count($prompts),['kind'=>'label','box'=>[]]),'owner'=>0,'figureBox'=>[10,10,900,900]];
$input=$base+['parts'=>stemStudioPlanWrittenParts($prompts,3),'responseLayout'=>$layout];
$keys=['type'=>'multipart','answer'=>'','fields'=>[]];
foreach ($answers as $i=>$answer) $keys['fields'][]=['type'=>'label','field'=>$i+1,'answer'=>$answer];
$q=$input;
stemStudioApplyFieldKeys($q,$keys,stemStudioPendingFields($q));
labelPairCheck(array_column($q['parts'],'referenceKey')===$answers && array_column($q['parts'],'prompt')===$prompts &&
    array_column($q['parts'],'points')===array_column($input['parts'],'points') && $q['responseLayout']===$layout,
    'Lost prompts, keys, positions or weights');
labelPairCheck(stemStudioCheckableFields($q)===null && !stemStudioPendingFields($q),'Reissued ordered keys');
stemStudioRecordCheck($q,'fields');
labelPairCheck(!$q['verified'] && !$q['answerVerified'] && !stemStudioVerifiedArithmetic($q),'A matching receipt authorized a pair');
$q=stemStudioRecoverWorksheetFields(['questions'=>[$q]])['questions'][0];
labelPairCheck(str_contains($q['sourceWarning'],'either order') && !isset($q['answerSeal']),'Missing teacher review');
labelPairCheck(stemStudioRecoverWorksheetFields(['questions'=>[$q]])['questions'][0]===$q,'Unstable repeated recovery');
foreach ([true,false] as $axes) {
    try { stemStudioCompileQuestion($q,$axes); throw new LogicException('Unreviewed question compiled'); }
    catch (InvalidArgumentException $e) { labelPairCheck(str_contains($e->getMessage(),'approve'),'Unexpected block'); }
}
$q['approved']=true;
$check=stemStudioCheckDraft($DBH,['questions'=>[$q]],true)[0];
labelPairCheck(($check['scoredParts']??null)===0 && !preg_match('/West corner|East corner|either order/',$check['html']),
    $check['error']??'A private answer or warning was shown');
foreach ([$answers,array_reverse($answers),array_fill(0,12,'West corner'),array_fill(0,12,'')] as $attempt)
    labelPairCheck(labelPairCredits($q,$attempt)===array_fill(0,12,null),'Automatic grading for a pair');

// An explicit ordering directive keeps positional grading. Old drafts
// without it must be reviewed even if two solvers once agreed on the order.
$ordered=$input;
$ordered['prompt'].=' List them clockwise starting at the red dot.';
stemStudioApplyFieldKeys($ordered,$keys,stemStudioPendingFields($ordered));
labelPairCheck(array_column($ordered['parts'],'blankanswer')===$answers,'Explicit order lost');
labelPairCheck(labelPairCredits($ordered,$answers)===array_fill(0,12,1.) &&
    labelPairCredits($ordered,array_reverse($answers))===array_fill(0,12,0.),'Changed positional grading');
$old=$ordered;
$old['prompt']=$input['prompt'];
stemStudioRecordCheck($old,'fields');
labelPairCheck(!$old['verified'] && !stemStudioCheckableFields($old),'Old signed answer escaped');
$held=stemStudioRecoverWorksheetFields(['questions'=>[$old]])['questions'][0];
labelPairCheck($held['parts']===$old['parts'] && !isset($held['answerCheck']),'Rewrote a saved answer');
$old['approved']=true;
$old['parts'][1]['blankalt1']='East vertex';
$teacher=stemStudioRecoverWorksheetFields(['questions'=>[$old]])['questions'][0];
labelPairCheck($teacher['approved'] && $teacher['parts']===$old['parts'],'Teacher override lost');
foreach (['Write in order.','Begin at the top.','Go left to right.','List the left angle first.'] as $direction)
    labelPairCheck(!stemStudioUnorderedAngleSlots(['prompt'=>$base['prompt'].' '.$direction]+$input),'Ignored explicit order');
$loose=$input;
$loose['prompt'].=' Use either order.';
$loose['parts'][0]['prompt']='Different shape: first angle';
$loose['parts'][2]['pin']=['x'=>10,'y'=>20];
$loose['responseLayout']['fields'][5]['box']=[30,60,70,100];
labelPairCheck(array_keys(stemStudioUnorderedAngleSlots($loose))===range(6,11),'Mixed targets or positions');

$named=['prompt'=>'Look at the triangle.','responseLayout'=>['fields'=>array_slice($layout['fields'],0,2)]+$layout,
    'parts'=>stemStudioPlanWrittenParts(['(a) What kind of triangle is this?','(b) Name its vertex.'],3)]+$base;
foreach (['Equilateral','Scalene','Isosceles'] as $name) {
    $q=$named;
    $fields=[['field'=>1,'type'=>'label','answer'=>$name.' triangle'],['field'=>2,'type'=>'label','answer'=>'P']];
    stemStudioApplyFieldKeys($q,['fields'=>$fields]+$keys,stemStudioPendingFields($q));
    labelPairCheck($q['parts'][0]['blankalt1']===$name && $q['parts'][1]['blankalt1']==='','Missing or misplaced short form');
    foreach ([$name.' triangle',strtolower($name)] as $entry)
        labelPairCheck(labelPairCredits($q,[$entry,'P'])===[1.,1.],'Rejected a valid class name');
    foreach (['','triangle','acute','square'] as $entry)
        labelPairCheck(labelPairCredits($q,[$entry,'P'])===[0.,1.],'Accepted another class');
    $q['parts'][0]['blankalt1']='';
    stemStudioApplyFieldKeys($q,['fields'=>$fields]+$keys,stemStudioPendingFields($q));
    labelPairCheck($q['parts'][0]['blankalt1']==='','Restored a removed alternate');
}
foreach ([['prompt'=>'Write the complete name.'],['approved'=>true],['sourceCheck'=>[]],['answerSeal'=>'old']] as $patch)
    labelPairCheck(stemStudioTriangleShortName($patch+$named,0,['prompt'=>'Identify the type of triangle ___',
        'blankanswer'=>'Scalene triangle'])===null,'Broadened an edited or constrained key');
echo "$checks paired angle and triangle name checks passed\n";
