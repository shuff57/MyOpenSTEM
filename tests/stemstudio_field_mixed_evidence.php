<?php
// No providers. Deliver scripted blind replies to the production field
// checker. A deliberately agreeable comparison cannot excuse swapped data.
if (PHP_SAPI!=='cli') exit(2);
define('SIM_NAME','units');
require __DIR__.'/sim_engine.php';
require_once __DIR__.'/../includes/stemstudiotrial.php';
require_once __DIR__.'/../includes/stemstudioconversion.php';
$CFG['GEN']['filesigsecret']=[random_bytes(32)];
$count=0;
function mixedEvidenceCheck(bool $ok,string $label): void {
    global $count;
    if (!$ok) throw new RuntimeException($label);
    ++$count;
}
function mixedEvidence(array $question,array $solutions,bool $pass): array {
    global $DBH;
    $problem=stemStudioBlindProblem($question,0);
    $problem['requestedFields']=stemStudioFieldRequests($question);
    $questions=[$question];
    $calls=0;
    stemStudioCheckFieldGroups($questions,[$problem],[],static function ($unused) use ($solutions,$problem,&$calls) {
        $compare=++$calls===2;
        $rows=[];
        foreach ($solutions as $i=>$value) $rows[]=['field'=>$i+1]+($compare?
            ['verdict'=>'agree','check'=>'The supplied result matches the stated numbers and the requested operation.']:
            ['solution'=>$value]);
        return stemStudioFieldResults(['results'=>[['index'=>0,'fields'=>array_reverse($rows)]]],[$problem],$compare);
    });
    $saved=stemStudioNormalizeDraft(stemStudioRecoverWorksheetFields(['questions'=>$questions]));
    $again=stemStudioNormalizeDraft(json_decode(json_encode($saved,JSON_THROW_ON_ERROR),true));
    $item=$again['questions'][0];
    $check=stemStudioCheckDraft($DBH,$again,true)[0];
    mixedEvidenceCheck($calls===($pass?2:1),'Unexpected comparison after '.json_encode($solutions));
    mixedEvidenceCheck(!empty($item['verified'])===$pass && isset($item['answerSeal'])===$pass &&
        !isset($check['error'])===$pass && empty($item['approved']),'Review or assignment gate changed');
    return $item;
}
$source=['type'=>'essay','worksheetImport'=>true,'points'=>4,'prompt'=>
    "Complete the table for y = 1/(x + 2). If no value exists, write undefined.\nx | y\n-3 | ___\n-2 | ___\n-1 | ___"];
stemStudioApplyCellKeys($source,stemStudioKeyRequest($source,0),'[[3,2,"1"],[1,2,"-1"],[2,2,"undefined"]]');
mixedEvidence($source,['-1','undefined','1'],true);
$held=mixedEvidence($source,['undefined','−1','1'],false);
mixedEvidence($source,['-1','0','1'],false);
mixedEvidence($source,['y = undefined','undefined','1'],false);
mixedEvidenceCheck($held['table']['rows'][2][1]['answer']==='undefined','Replaced legitimate undefined key');
$held['approved']=true;
$trial=stemStudioTrial($DBH,$held,['qn1000'=>'-1','qn1001'=>'undefined','qn1002'=>'1'],true);
mixedEvidenceCheck(array_column($trial['parts'],'credit')===[1.,1.,1.],'Teacher could not approve and score');
foreach (['undefined','DNE','Slope = undefined.','not defined','does not exist','no real solution','No solutions.'] as $text) {
    foreach (['-2','4.5 cm','+2/3','0'] as $number) {
        mixedEvidenceCheck(stemStudioFieldContradicts(['type'=>'cell','answer'=>$number],$text),'Missing contradiction '.$text);
        mixedEvidenceCheck(stemStudioFieldContradicts(['type'=>'cell','answer'=>$text],$number),'Missing reverse contradiction '.$text);
    }
}
foreach (['1/0','undefined','No value exists because the divisor is zero.'] as $value)
    mixedEvidenceCheck(!stemStudioFieldContradicts(['type'=>'essay','answer'=>'undefined'],$value),'Valid underdetermined work held');
foreach (['200 cm','The slope is undefined in the separate vertical example, so the length here is 2 m.','2.0 m'] as $value)
    mixedEvidenceCheck(!stemStudioFieldContradicts(['type'=>'number','answer'=>'2'],$value,'m'),'Valid unit or prose held');
mixedEvidenceCheck(!stemStudioFieldContradicts(['type'=>'cell','answer'=>'0','accept'=>['undefined']],'undefined'),
    'Ignored an explicit alternative');

$parts=['Calculate average acceleration: ___ m/s²','In one sentence, explain what the sign means for the motion.'];
$source=stemStudioInventoryQuestion(['label'=>'Q','settings'=>'','owner'=>0,'parts'=>$parts,'directions'=>'','kind'=>'none',
    'prompt'=>'A cart moving forward slows from 8 m/s to 2 m/s in 3 s. Forward is positive.','box'=>[],
    'responses'=>[['kind'=>'value','box'=>[]],['kind'=>'written','box'=>[]]]],1,'Synthetic',null);
stemStudioApplyFieldKeys($source,['type'=>'multipart','answer'=>'','fields'=>[
    ['field'=>2,'type'=>'essay','answer'=>'Acceleration is opposite the positive direction.'],
    ['field'=>1,'type'=>'number','answer'=>'-2']]],stemStudioPendingFields($source));
$explanation='The sign indicates the acceleration acts opposite the motion of the cart.';
$ok=mixedEvidence($source,['−2 m/s²',$explanation],true);
mixedEvidence($source,[$explanation,'−2 m/s²'],false);
mixedEvidence($source,['-2','-2'],false);
mixedEvidence($source,['-2','Acceleration = −200 cm/s²'],false);
mixedEvidence($source,['-2','−2 m/s² indicates acceleration opposite to motion.'],true);
mixedEvidenceCheck(array_column($ok['parts'],'type')===['number','essay'],'Lost teacher-graded answer');
$source['parts'][1]['prompt']='Record a possible magnitude of a deceleration.';
$source['parts'][1]['referenceKey']='Two metres per second squared';
mixedEvidence($source,['-2','2 m/s²'],true);
echo "$count mixed numeric, undefined and explanation evidence checks passed\n";
