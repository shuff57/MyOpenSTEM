<?php
// A heading is evidence of a total only. Neither an angle sketch nor a
// compatible answer should grant approval or verify a grade on its own.
if (PHP_SAPI!=='cli') exit(2);
require_once __DIR__.'/../includes/sanitize.php';
require_once __DIR__.'/../includes/stemstudio.php';
require_once __DIR__.'/../includes/stemstudioauthor.php';
require_once __DIR__.'/../includes/stemstudioconversion.php';
require_once __DIR__.'/../includes/stemstudioimportstatus.php';
$GLOBALS['CFG']['GEN']['filesigsecret']=[str_repeat('a',32)];
$DBH=new PDO('sqlite::memory:');
$myrights=40;
$_SESSION=['graphdisp'=>1,'mathdisp'=>9,'userprefs'=>['graphdisp'=>1,'drawentry'=>1]];
$_SERVER['HTTP_HOST']='localhost';
$_SERVER['REMOTE_ADDR']='127.0.0.1';
$imasroot='';
$checks=0;
function directionCheck(bool $ok,string $detail): void {
    global $checks;
    if (!$ok) throw new RuntimeException($detail);
    ++$checks;
}
function directionReject(array $q): void {
    try {stemStudioCompileQuestion($q,true);}
    catch (InvalidArgumentException $e) {directionCheck(true,'Held');return;}
    throw new RuntimeException('Invalid direction or approval accepted');
}
$base=['type'=>'essay','points'=>4,'title'=>'Question 3','worksheetImport'=>true,'approved'=>false,
    'sourcePage'=>2,'sourceLabel'=>'Example page','diagram'=>['id'=>'cell-diagram','alt'=>'One angle exercise'],
    'prompt'=>'Find the missing angle y.','referenceKey'=>'y = 58°'];
directionCheck(stemStudioBareAngleCrop($base),'Missing crop check');
directionReject($base);
foreach (['The outer angle is a right angle.'=>90,'The two angles form a right angle.'=>90,
    'The three angles lie on a straight line.'=>180,'The 4 angles form a straight line.'=>180,
    'The angles meet around a point.'=>360] as $heading=>$total) {
    $prompt=$heading." Exam question: Calculate the value of \\(y\\).";
    $written=['prompt'=>$prompt]+$base;
    $numeric=['type'=>'number','number'=>'58','tolerance'=>'0',
        'prompt'=>$prompt."\nGive the angle in degrees as a number without the degree sign."]+
        array_diff_key($base,['referenceKey'=>true]);
    foreach ([$written,$numeric] as $q) {
        directionCheck(stemStudioAnglePrompt($q['prompt'])[1]===$total,'Incorrect total');
        $draft=stemStudioNormalizeDraft(['questions'=>[$q]]);
        $item=$draft['questions'][0];
        directionCheck(empty($item['verified']) && empty($item['approved']) && empty($item['answerVerified']),
            'Adding a direction granted verification');
        directionCheck(empty($item['answerSeal']) && empty($item['sourceCheck']),'Fabricated verification state');
        directionReject($item);
        $item['approved']=true;
        $compiled=stemStudioCompileQuestion($item,true);
        $view=stemStudioRender($DBH,$compiled,3,true,false);
        directionCheck($compiled['points']===4 && str_contains($view['html'],$heading) &&
            !str_contains($view['html'],'58°') && !str_contains($view['html'],'Example page'),'Heading or privacy lost');
        $field=$q['type']==='essay'?'referenceKey':'number';
        foreach ([-1,0,$total,$total+0.1] as $value) {
            $bad=[$field=>$field==='number'?(string)$value:'y = '.$value.'°']+$item;
            directionCheck(stemStudioAngleDirectionConflict($bad),'Impossible angle accepted');
            directionReject($bad);
            stemStudioUpdateVerification($bad);
            directionCheck(!$bad['approved'] && !$bad['verified'],'Conflict kept approval');
        }
        directionReject(['prompt'=>'The outer angle is a right angle. '.$q['prompt']]+$item);
    }
    directionReject(['approved'=>true,'referenceKey'=>'x = 58°']+$written);
    directionReject(['approved'=>true,'referenceKey'=>$total.' degrees']+$written);
    directionReject(['approved'=>true,'referenceKey'=>'y = 54°']+$numeric);
    directionCheck(!stemStudioAngleDirectionConflict(['referenceKey'=>'y = 58.0 degrees']+$numeric),
        'Equivalent scalar answers should agree');
}
foreach (['The outer angle seems to be a right angle.','These triangles lie on a straight line.',
    'The five angles form a right angle.','Only some angles are right.'] as $other)
    directionCheck(stemStudioAnglePrompt($other.' Find x.')===null,'Unsupported heading recognized');
directionCheck(!stemStudioAngleDirectionConflict(['prompt'=>'Find x from this picture.']+$base),
    'Unrelated question was reinterpreted');
// Cached import results can reach the review queue before a normal draft save.
foreach ([false,true] as $approved) {
    $bad=['prompt'=>'The outer angle is a right angle. Find y.','referenceKey'=>'y = 112°',
        'approved'=>$approved,'verified'=>true,'answerVerified'=>true,'answerCheck'=>'blind']+$base;
    $bad['answerSeal']=stemStudioAnswerSeal($bad);
    $draft=['questions'=>[$bad]];
    $job=['state'=>'ready','draft'=>$draft];
    $latest=stemStudioLatestImport($job,null)['conversion']['draft'];
    directionCheck($job['draft']===$draft && $latest===stemStudioRecoverWorksheetFields($latest),
        'Reading cached angle evidence changed the job or was not stable');
    foreach ([stemStudioNormalizeDraft($draft),stemStudioRecoverWorksheetFields($draft),$latest] as $document) {
        $q=$document['questions'][0];
        directionCheck(empty($q['approved']) && empty($q['verified']) && empty($q['answerVerified']) &&
            !isset($q['answerCheck']) && !isset($q['answerSeal']),'Cached incompatible angle retained approval');
        directionCheck($q['prompt']===$bad['prompt'] && $q['referenceKey']===$bad['referenceKey'] &&
            $q['points']===$bad['points'],'Conflict was silently edited');
    }
}
echo "$checks explicit angle direction and native verification checks passed\n";
