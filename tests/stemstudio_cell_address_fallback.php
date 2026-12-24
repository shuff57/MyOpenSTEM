<?php
// Synthetic worksheet, no providers. Exercise the writer, replay, approval and native grading.
if (PHP_SAPI!=='cli') exit(2);
define('SIM_NAME','figuregrid');
require __DIR__.'/sim_engine.php';
require_once __DIR__.'/../includes/stemstudioauthor.php';
require_once __DIR__.'/../includes/stemstudioconversion.php';
require_once __DIR__.'/../includes/stemstudiotrial.php';
$CFG['GEN']['filesigsecret']=[random_bytes(32)];
$checks=0;
function cellFallbackCheck(bool $ok,string $message): void {
    global $checks;
    if (!$ok) throw new LogicException($message);
    ++$checks;
}
function cellFallbackReplay(array $q): array {
    $d=['questions'=>[$q]];
    stemStudioApplyTableKeys($d);
    $d=stemStudioNormalizeDraft(stemStudioRecoverWorksheetFields($d));
    $copy=json_decode(json_encode($d,JSON_THROW_ON_ERROR),true,128,JSON_THROW_ON_ERROR);
    cellFallbackCheck(stemStudioNormalizeDraft(stemStudioRecoverWorksheetFields($copy))===$d,'A second save changed the import');
    return $d['questions'][0];
}
function cellFallbackKeys(array $q): array {
    return array_column(array_column($q['table']['rows']??[],3),'answer');
}
function cellFallbackScore(array $q): void {
    global $DBH;
    $q['approved']=true;
    $q=stemStudioNormalizeDraft(['questions'=>[$q]])['questions'][0];
    $compiled=stemStudioCompileQuestion($q,true);
    cellFallbackCheck($q['approved'] && $compiled['points']===5,'Approved correction or table credit lost');
    $view=stemStudioRender($DBH,$compiled,83,true,false);
    cellFallbackCheck(!preg_match('/tableCells|referenceKey|answerSeal|sourceCheck/',json_encode($view)),'Private key in learner view');
    foreach ([[['12','21','35'],[1,1,1]],[['35','12','21'],[0,0,0]],[['12','','35'],[1,0,1]]] as [$responses,$expected]) {
        $post=array_combine(['qn1000','qn1001','qn1002'],$responses);
        $_POST=$post;
        $score=quiet(fn()=>stemStudioStandalone($DBH,$compiled,83,true)->scoreQuestion(0));
        $_POST=[];
        $trial=quiet(fn()=>stemStudioTrial($DBH,$q,$post,true));
        cellFallbackCheck($score['raw']==$expected && array_column($trial['parts'],'credit')==$expected,
            'The approved cells did not score by row in native and trial');
    }
}
$source=['type'=>'essay','worksheetImport'=>true,'title'=>'Experiment 2','points'=>5,'sourceTablePoints'=>true,
    'sourcePage'=>1,'prompt'=>"Complete the table by subtracting each empty mass from its loaded mass.\n".
    "Sample | Empty (g) | Loaded (g) | Contents (g)\nE1 | 27 | 39 | ___\nE7 | 32 | 53 | ___\nE9 | 31 | 66 | ___"];
$request=stemStudioKeyRequest($source,0);
cellFallbackCheck($request['cellOrder']===[[1,4],[2,4],[3,4]],'Wrong blank addresses in the original');
$bad=[[3,4,'35'],[1,3,'12'],[2,4,'21']];
$encoded=array_map('json_encode',$bad);
$lines=implode("\n",$encoded);
$invalid=[
    'given column'=>$bad,
    'missing row'=>[[3,4,'35'],[9,4,'12'],[2,4,'21']],
    'string address'=>[[3,4,'35'],['1',4,'12'],[2,4,'21']],
    'short tuple'=>[[3,4,'35'],[1,'12'],[2,4,'21']],
    'wrong shape'=>[[3,4,'35'],'12',[2,4,'21']],
    'bare tuple'=>[3,4,'35'],
    'serialized rows'=>$encoded,
    'quoted rows'=>['["3","4","35"]','["1","3","12"]','["2","4","21"]'],
    'newline rows'=>$lines,
    'truncated'=>substr(json_encode($bad),0,-1),
    'object'=>['first'=>'35','second'=>'12','third'=>'21'],
    'numeric object'=>'{"0":"35","1":"12","2":"21"}',
];
foreach ($invalid as $case=>$reply) {
    $q=$source;
    $omitted=null;
    stemStudioApplyCellKeys($q,$request,is_string($reply)?$reply:json_encode($reply),$omitted);
    cellFallbackCheck(!stemStudioCheckableFields($q) && !stemStudioCellRetry($q,$request,$omitted),
        "$case became a checkable key or a new request");
    $q=cellFallbackReplay($q);
    cellFallbackCheck($q['type']==='table' && $q['points']===5 && cellFallbackKeys($q)===['','',''] &&
        !$q['verified'] && !$q['answerVerified'] && !empty($q['sourceWarning']),"$case supplied literal or shifted keys");
    $q['approved']=true;
    $reopened=stemStudioNormalizeDraft(['questions'=>[$q]])['questions'][0];
    cellFallbackCheck(!$reopened['approved'],"$case retained approval");
    foreach ([$q,$reopened] as $attempt) {
        try {
            stemStudioCompileQuestion($attempt,true);
            cellFallbackCheck(false,"$case compiled as a graded table");
        } catch (InvalidArgumentException $e) { cellFallbackCheck(true,$case); }
    }
    if ($case==='given column') {
        foreach (['12','21','35'] as $i=>$value) $q['table']['rows'][$i+1][3]['answer']=$value;
        cellFallbackScore($q);
    }
}
// A cached essay, or the wrong response type, bypasses the table writer.
// Keep the private reference for review without inventing graded strings.
foreach ([$lines,"12\nE7: [2,4,\"21\"]\n35","12\n[\"2\",4,\"21\"]\n35"] as $reference) {
    $q=$source+['referenceKey'=>$reference,'verified'=>true,'answerVerified'=>true,'answerCheck'=>'blind'];
    cellFallbackCheck(!stemStudioRecoverKeyedTable($q) && !$q['verified'] && !$q['answerVerified'] &&
        $q['referenceKey']===$reference && !isset($q['answerCheck']),'Legacy address recovered as an answer');
    $q=cellFallbackReplay($q);
    cellFallbackCheck($q['type']==='essay' && $q['referenceKey']===$reference && !$q['verified'],
        'Legacy replay lost the teacher reference or created automatic grading');
}
$right=['12','21','35'];
foreach ([json_encode([[2,4,'21'],[3,4,'35'],[1,4,'12']],JSON_PRETTY_PRINT),json_encode($right),implode("\n",$right),
    "E1: 12\nE7: 21\nE9: 35"] as $reply) {
    $q=$source;
    stemStudioApplyCellKeys($q,$request,$reply);
    $q=cellFallbackReplay($q);
    cellFallbackCheck(cellFallbackKeys($q)===$right,'A valid writer or legacy answer changed');
    cellFallbackScore($q);
}
foreach (['0','[Fe(CN)6]','[0,2]','[1,2,3]','[4,7)','small seed'] as $literal) {
    cellFallbackCheck(stemStudioCellKey($literal)===$literal,'Overbroad filter on '.$literal);
}
foreach ([['referenceKey'=>'Teacher comment'],['approved'=>true],['tableCells'=>['?','21','?']]] as $existing) {
    $q=$source+$existing;
    stemStudioApplyCellKeys($q,$request,json_encode($bad));
    cellFallbackCheck($q===$source+$existing,'A failed addressed reply overwrote review work');
}
$q=$source;
stemStudioApplyCellKeys($q,['sourceBlankCount'=>3]+$request,json_encode($bad));
cellFallbackCheck($q===$source,'A failed split reply wrote into its parent');
stemStudioApplyCellKeys($q,$request,'["12","21"]');
cellFallbackCheck($q['referenceKey']==="12\n21" && !isset($q['tableCells']),'Short plain vector lost');
echo "$checks table address fallback, replay, approval and native scoring checks passed\n";
