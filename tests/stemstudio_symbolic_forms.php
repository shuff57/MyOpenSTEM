<?php
// Run with the native engine. Synthetic answer agreement cannot certify a
// requested algebraic form. A teacher can still review and mark it by hand.
if (PHP_SAPI!=='cli') exit(2);
define('SIM_NAME','figuregrid');
require __DIR__.'/sim_engine.php';
require_once __DIR__.'/../includes/stemstudiotrial.php';
require_once __DIR__.'/../includes/stemstudioconversion.php';
$CFG['GEN']=['filesigsecret'=>[random_bytes(32)]];
$checks=0;
function symbolicCheck(bool $ok,string $why): void {
    global $checks;
    ++$checks;
    if (!$ok) throw new LogicException($why);
}
function formBlock(array $q): void {
    $original=$q;
    stemStudioRecordCheck($q,'blind');
    symbolicCheck(stemStudioResponseFormatWarning($q)!=='','Missing form warning for '.$q['prompt']);
    symbolicCheck(empty($q['verified']) && empty($q['answerVerified']),'An answer agreement certified the notation');
    $q['answerVerified']=$q['verified']=true;
    $draft=stemStudioRecoverWorksheetFields(['questions'=>[$q]]);
    $saved=stemStudioNormalizeDraft($draft)['questions'][0];
    symbolicCheck(empty($saved['verified']) && empty($saved['approved']),'Stale draft passed');
    symbolicCheck(($saved['sourceWarning']??'')!=='','No instructions for teacher');
    symbolicCheck(($saved['expression']??null)===($original['expression']??null),'Lost the key');
    symbolicCheck(($saved['points']??null)===$original['points'],'Changed the total');
    foreach ([$q,$saved] as $checked) {
        try { stemStudioCompileQuestion($checked,true); }
        catch (InvalidArgumentException $e) { ++$GLOBALS['checks']; continue; }
        throw new LogicException('Form-sensitive question assigned without review');
    }
}
$base=['worksheetImport'=>true,'type'=>'numfunc','variables'=>'x','points'=>2,
    'sourceCheck'=>['version'=>1,'pageHash'=>hash('sha256','public arithmetic worksheet')]];
foreach ([
    ['Simplify 1/2 + 1/3','5/6'],
    ['Reduce the fraction to simplest form.','2/3'],
    ['Write the exact length in radical form.','sqrt(5)'],
    ['Give the answer in simplest radical form.','2*sqrt(3)'],
    ['Express the circumference in terms of π.','4*pi'],
    ['Write your angle in terms of pi.','pi/4'],
    ['Give the value in terms of \pi.','pi/2'],
    ['Find the exact value of sin(60°).','sqrt(3)/2'],
    ['Evaluate exactly.','sqrt(7)'],
    ['Write an expression. Do not use decimals.','2/3'],
    ['Rationalize the denominator.','sqrt(11)/11'],
    ['Combine like terms.','3*x'],
    ['Write the quadratic in vertex form.','(x+1)^2+3'],
    ['Factor x² − 4.','(x-2)*(x+2)'],
] as [$prompt,$key]) formBlock(['prompt'=>$prompt,'expression'=>$key]+$base);
formBlock(['type'=>'multipart','prompt'=>'Write both values in terms of π.','parts'=>[
    ['type'=>'numfunc','prompt'=>'a) First arc','variables'=>'x','expression'=>'pi/3','points'=>1],
    ['type'=>'numfunc','prompt'=>'b) Second arc','variables'=>'x','expression'=>'pi/4','points'=>1]]]+$base);

$row=['label'=>'A','prompt'=>'Simplify 1/2 + 1/3','parts'=>[],'directions'=>'','owner'=>0,
    'responses'=>[['kind'=>'value','box'=>[]]],'kind'=>'none','box'=>[],'settings'=>''];
$draft=['questions'=>[stemStudioInventoryQuestion($row,1,'Fractions',null)]];
stemStudioCompleteKeys($draft);
$import=stemStudioRecoverWorksheetFields($draft)['questions'][0];
symbolicCheck(($import['expression']??'')==='5/6' && empty($import['verified']) &&
    str_contains($import['sourceWarning']??'','reduced fraction'),'The first automatic pass ignored the simplification request');
foreach ([$import,['prompt'=>'Expand (x-3)^2.','expression'=>'x^2-6*x+9']+$base] as $staged) {
    $option=stemStudioExpressionOptions($staged);
    symbolicCheck(!empty($option['suggestion']) && $option['notice']!=='','Missing grading option');
    $edited=['prompt'=>$option['suggestion']['prompt']]+$staged;
    symbolicCheck(!stemStudioExpressionOptions($edited)['suggestion'] && stemStudioResponseFormatWarning($edited)==='',
        'A resolved prompt still suggests changing the directions');
    $edited['approved']=true;
    $native=stemStudioCompileQuestion($edited,true);
    symbolicCheck(str_contains($native['control'],'sameform'),'The option did not enable the requested grading');
    foreach ([['expression'=>'4/7'],['domainmax'=>'7'],['variables'=>'t'],['tolerance'=>'1'],['variants'=>'2,5']] as $change)
        symbolicCheck(!stemStudioExpressionOptions($change+$staged)['suggestion'],'Suggested changing a conflicting key or setting');
}
$manual=$base+['prompt'=>'Give the exact length in radical form.','expression'=>'sqrt(13)'];
$manual['approved']=true;
symbolicCheck(stemStudioCompileQuestion($manual,true)['type']==='numfunc','Replaced teacher grading');
$manual['type']='essay';
$manual['referenceKey']=$manual['expression'];
$compiled=stemStudioCompileQuestion($manual,true);
$view=stemStudioRender($DBH,$compiled,7,true,false);
symbolicCheck(!str_contains($view['html'],'sqrt(13)'),'The private reference was shown');
foreach (['Write an equivalent expression.','Find an expression equivalent to 2x+x.'] as $prompt) {
    $item=$base+['prompt'=>$prompt,'expression'=>'3*x'];
    stemStudioRecordCheck($item,'blind');
    symbolicCheck(!empty($item['verified']),'Ordinary equivalence held');
    foreach ([false,true] as $approved) {
        $item['approved']=$approved;
        $q=stemStudioCompileQuestion($item,true);
        foreach (['3*x'=>1,'x+x+x'=>1,'3.00x'=>1,'3.001*x'=>0,'3*x+0.001'=>0,'4*x'=>0,''=>0] as $response=>$expected) {
            $_POST=['qn0'=>$response];
            $score=stemStudioStandalone($DBH,$q,7,true)->scoreQuestion(0);
            $trial=stemStudioTrial($DBH,$item,$_POST,true);
            $_POST=[];
            symbolicCheck(empty($score['errors']) && (float)$score['raw'][0]===$expected*1.0,'Unexpected native grade for '.$response);
            symbolicCheck(($trial['parts'][0]['credit']??null)===$expected*1.0,'Unexpected trial grade for '.$response);
        }
    }
    $item['worksheetImport']=false;
    symbolicCheck(!str_contains(stemStudioCompileQuestion($item,true)['control'],'abstolerance'),'Changed a teacher-authored rule');
}
echo "$checks symbolic form, first-pass, native and teacher review checks passed.\n";
