<?php
// Offline inventory, shuffled writer keys, blind field checks, cached
// signatures, native and trial scoring. No live model callback is invoked.
if (PHP_SAPI!=='cli') exit(2);
define('SIM_NAME','figurepoints');
require __DIR__.'/sim_engine.php';
require_once __DIR__.'/../includes/stemstudioconversion.php';
require_once __DIR__.'/../includes/stemstudiotrial.php';
require_once __DIR__.'/../includes/stemstudioworksheet.php';
$CFG['GEN']=['filesigsecret'=>[random_bytes(32)],'stem_worksheet_parallel'=>false];
$checks=0;
function chartLabelCheck(bool $ok,string $reason): void {
    global $checks;
    if (!$ok) throw new LogicException($reason);
    ++$checks;
}
function chartLabelInventory(string $grid,string $task,string $label='Open',bool $single=false): array {
    $credit=$single?['total'=>'1','parts'=>[]]:['total'=>'3','parts'=>['2','1']];
    $fields=[['kind'=>'label','box'=>[]]];
    if (!$single) $fields[]=['kind'=>'value','box'=>[]];
    $row=['prompt'=>$single?$task:$grid,'directions'=>'','label'=>'1','kind'=>'none','owner'=>0,'box'=>[],
        'settings'=>'','responses'=>$fields,'credit'=>$credit,'parts'=>$single?[]:[$task,'Give the pulses for Rear.']];
    $q=stemStudioInventoryQuestion(stemStudioPlanInventoryRequests($row),1,'Lab',null);
    chartLabelCheck($q && !stemStudioExternalPageReference($q),'Inventory rejected a complete data source');
    stemStudioApplyPrintedCredit($q,$row,$row);
    $q['sourceCheck']=['version'=>1,'pageHash'=>hash('sha256',$q['prompt'])];
    if ($single) stemStudioApplySingleResponse($q,'label',$label);
    else stemStudioApplyFieldKeys($q,['type'=>'multipart','answer'=>'','fields'=>[
        ['field'=>2,'type'=>'number','answer'=>'14'],['field'=>1,'type'=>'label','answer'=>$label]
    ]],stemStudioFieldRequests($q));
    chartLabelCheck(!stemStudioVerifiedArithmetic($q),'A lookup alone allowed assignment');
    return $q;
}
function chartLabelReview(array $q,string $report,bool $expected): array {
    $problem=stemStudioBlindProblem($q,0)+['requestedFields'=>stemStudioFieldRequests($q)];
    $answers=isset($q['parts'])?[1=>$report,2=>'14']:[1=>$report];
    $items=[$q];
    $step=0;
    stemStudioCheckFieldGroups($items,[$problem],[],static function(callable $unused) use (&$step,$answers,$problem) {
        $compare=++$step===2;
        $fields=[];
        foreach ($answers as $id=>$answer)
            $fields[]=['field'=>$id]+($compare?['verdict'=>'agree','check'=>'The stated result matches this printed row.']:['solution'=>$answer]);
        return stemStudioFieldResults(['results'=>[['index'=>0,'fields'=>array_reverse($fields)]]],[$problem],$compare);
    });
    $saved=json_decode(json_encode($items[0],JSON_THROW_ON_ERROR),true);
    chartLabelCheck(stemStudioVerifiedArithmetic($saved)===$expected,'Wrong release for '.$report.' / '.$q['prompt']);
    chartLabelCheck(isset($saved['answerSeal'])===$expected,'Unexpected field evidence');
    return $saved;
}
function chartLabelGate(array $q,bool $expected): void {
    // A valid signature from an older build must not overrule a visible contradiction.
    $q['answerCheck']='fields';
    $q['answerSeal']=stemStudioAnswerSeal($q);
    $q['verified']=$q['answerVerified']=true;
    chartLabelCheck(is_string($q['answerSeal']) && $q['answerSeal']===stemStudioAnswerSeal($q),'Invalid test signature');
    try {stemStudioCompileQuestion($q,true);$accepted=true;}
    catch (InvalidArgumentException $e) {$accepted=false;}
    chartLabelCheck($accepted===$expected,'Stale approval: '.$q['prompt']);
    stemStudioUpdateVerification($q);
    chartLabelCheck($q['verified']===$expected && $q['answerVerified']===$expected,'Reopened approval changed');
    $q['approved']=true;
    chartLabelCheck(!empty(stemStudioCompileQuestion($q,true)),'Explicit teacher decision lost');
}
$grid="Pad | Switch | Pulses\nRear | Closed | 14\nFront | Open | 27";
$ask='From the chart, give the switch for Front.';
$direct='Give the switch for Front.';
$ok=chartLabelInventory($grid,$ask);
foreach (['Use the table to answer both parts.','Use the chart to answer the following questions.'] as $shared) {
    $two=chartLabelInventory($shared."\n".$grid,$direct);
    chartLabelGate($two,true);
    chartLabelReview($two,'Open',true);
    chartLabelReview($two,'Rear: Open',false);
    $two['parts'][1]['prompt']='Give the pulses for a missing pad.';
    chartLabelCheck(stemStudioExternalPageReference($two),'Incomplete shared table was accepted');
    chartLabelGate($two,false);
}
chartLabelCheck(array_column($ok['parts'],'type')===['string','number'],'Lost one response');
chartLabelGate($ok,true);
foreach (['Open','Open.','Front: Open','The switch for Front is Open.','In the Front row, the switch is Open.'] as $claim)
    $saved=chartLabelReview($ok,$claim,true);
foreach (['Closed','Rear: Open','In the Rear row, the switch is Closed.','The pulses for Front is Open.','Open or Closed'] as $claim)
    chartLabelReview($ok,$claim,false);
$compiled=stemStudioCompileQuestion($saved,true);
foreach (['Open'=>1.0,'open'=>1.0,'Closed'=>0.0] as $label=>$mark) {
    $post=['qn1000'=>$label,'qn1001'=>'14'];
    $_POST=$post;
    try { $native=stemStudioStandalone($DBH,$compiled,7,true)->scoreQuestion(0); }
    finally { $_POST=[]; }
    $trial=stemStudioTrial($DBH,$saved,$post,true);
    chartLabelCheck(empty($native['errors']) && $native['raw']===[$mark,1.0] &&
        array_column($trial['parts'],'credit')===$native['raw'] &&
        array_map('floatval',array_column($trial['parts'],'points'))===[2.0,1.0],'Wrong native or Trial credit');
}
foreach (["$grid\n$ask","$ask\n$grid","$grid\n$ask ___"] as $prompt) {
    $single=chartLabelReview(chartLabelInventory('',$prompt,'Open',true),'Open',true);
    $student=stemStudioRender($DBH,stemStudioCompileQuestion($single,true),7,true,false);
    $paper=stemStudioWorksheetHtml($student['html']);
    chartLabelCheck(empty($student['errors']) && preg_match('~<td>Front</td><td>Open</td><td>27</td>.*</table>.*__________~s',$paper)
        && !str_contains($paper,'studio-paper-part'),'A given became an answer slot');
}
$spaced=chartLabelInventory($grid,$direct.' ___');
chartLabelReview($spaced,'Open',true);
$wrong=chartLabelInventory($grid,$direct,'Closed');
chartLabelReview($wrong,'Closed',false);
chartLabelGate($wrong,false);
foreach ([
    [str_replace('Rear | Closed','Front | Closed',$grid),$direct],
    [str_replace('Switch |','Switch | Switch |',str_replace(['Closed |','Open |'],['Closed | Open |','Open | Closed |'],$grid)),$direct],
    [str_replace('Front','Side',$grid),$direct],
    [str_replace('Closed','OPEN',$grid),$direct],
    [$grid,'What do you notice?'],
    [$grid,'Write the initial only. '.$direct],
    [$grid,'Give the switch at Rear.']
] as [$source,$request]) {
    $bad=chartLabelInventory($source,$request);
    chartLabelReview($bad,'Open',false);
    chartLabelGate($bad,false);
}
$plain=chartLabelInventory('Use the word bank.','Name the opposite of closed.', 'Open');
chartLabelCheck(stemStudioLabelReadings($plain)===[],'Non-table labels acquired a table requirement');
echo "$checks short label lookup checks passed.\n";
