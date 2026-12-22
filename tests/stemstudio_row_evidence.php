<?php
// Synthetic printed tables using the real addressed writer, field checks,
// draft recovery, teacher trial and in-memory native scorer. No providers.
if (PHP_SAPI!=='cli') exit(2);
define('SIM_NAME','units');
require __DIR__.'/sim_engine.php';
require_once __DIR__.'/../includes/stemstudiotrial.php';
require_once __DIR__.'/../includes/stemstudioconversion.php';
require_once __DIR__.'/../includes/stemstudioimportstatus.php';
$CFG['GEN']['filesigsecret']=[random_bytes(32)];
$checks=0;
function rowEvidenceCheck(bool $ok,string $why): void {
    global $checks;
    if (!$ok) throw new LogicException($why);
    ++$checks;
}
function rowEvidenceImport(string $heading,array $names,array $keys,array $solutions,bool $hold=false): array {
    global $DBH;
    $lines=["Complete the table.","Name | $heading"];
    foreach ($names as $name) $lines[]="$name | ___";
    $source=['stem'=>implode("\n",$lines),'kind'=>['Short'=>['sample'=>'']]];
    $page=['page'=>1,'warnings'=>[],'questions'=>[$source]];
    $draft=stemStudioConvertTrace('/unused',['pages'=>[$page]],'Row evidence');
    stemStudioPlanWorksheet($draft);
    $q=&$draft['questions'][0];
    $request=stemStudioKeyRequest($q,0);
    rowEvidenceCheck(count($request['cellOrder'])===count($keys),'Lost original row or field');
    $answers=$blind=$comparison=[];
    foreach ($request['cellOrder'] as $i=>[$r,$c]) {
        $answers[]=[$r,$c,$keys[$i]];
        $blind[]=['field'=>$i+1,'solution'=>$solutions[$i]];
        $comparison[]=['field'=>$i+1,'verdict'=>'agree','check'=>'The row and the requested value agree.'];
    }
    stemStudioApplyCellKeys($q,$request,json_encode(array_reverse($answers),JSON_THROW_ON_ERROR));
    $plan=[stemStudioBlindProblem($q,0)+['requestedFields'=>stemStudioFieldRequests($q)]];
    $calls=0;
    // Even an optimistic final comparison cannot erase contradictory evidence.
    stemStudioCheckFieldGroups($draft['questions'],$plan,[],static function($unused) use (&$calls,$plan,$blind,$comparison) {
        $fields=++$calls===1?$blind:$comparison;
        return stemStudioFieldResults(['results'=>[['index'=>0,'fields'=>array_reverse($fields)]]],$plan,$calls===2);
    });
    rowEvidenceCheck($calls===($hold?1:2) && isset($q['answerSeal'])!==$hold,
        'Wrong field check for '.json_encode([$heading,$keys,$solutions]));
    unset($q);
    $draft=stemStudioNormalizeDraft(stemStudioRecoverWorksheetFields($draft));
    $copy=json_decode(json_encode($draft,JSON_THROW_ON_ERROR),true);
    rowEvidenceCheck(stemStudioRecoverWorksheetFields($copy)===$draft,'Recovery changed on reopen');
    $item=$draft['questions'][0];
    $rows=array_slice($item['table']['rows'],1);
    rowEvidenceCheck(array_column($rows,0)===$names && array_column(array_column($rows,1),'answer')===
        array_map(fn($v)=>is_array($v)?$v['answer']:$v,$keys),'The check rewrote the grid');
    $report=stemStudioCheckDraft($DBH,$draft,true)[0];
    rowEvidenceCheck(empty($item['approved']) && $item['verified']!==$hold &&
        ($hold ? str_contains($report['error']??'','approve') : ($report['scoredParts']??0)===count($keys)),
        'Incorrect assignment decision for '.json_encode([$heading,$solutions,$report['error']??'']));
    return $item;
}
function rowEvidenceGrade(array $item,array $values,array $expected): void {
    global $DBH;
    $post=[];
    foreach ($values as $i=>$answer) $post['qn'.(1000+$i)]=$answer;
    $compiled=stemStudioCompileQuestion($item,true);
    $trial=stemStudioTrial($DBH,$item,$post,true);
    $_POST=$post;
    $native=stemStudioStandalone($DBH,$compiled,73,true)->scoreQuestion(0);
    $_POST=[];
    rowEvidenceCheck(empty($native['errors']) && $native['raw']==$expected &&
        array_column($trial['parts'],'credit')==$expected,'Native or trial scores differ for '.json_encode($values));
}

$names=['Cobalt','Carbon monoxide','Nobelium','Nitrogen monoxide'];
$right=['Co','CO','No','NO'];
$wrong=['CO','Co','NO','No'];
$labels=['Cobalt: Co','Carbon monoxide = CO','Nobelium: No','Nitrogen monoxide: NO'];
foreach (['Chemical notation','Formula'] as $heading) {
    $valid=rowEvidenceImport($heading,$names,$right,$labels);
    rowEvidenceGrade($valid,$right,[1,1,1,1]);
    rowEvidenceGrade($valid,$wrong,[0,0,0,0]);
    foreach ($wrong as $i=>$value) {
        $bad=$right;
        $bad[$i]=$value;
        $held=rowEvidenceImport($heading,$names,$bad,$labels,true);
        $held['table']['rows'][$i+1][1]['answer']=$right[$i];
        $held['approved']=true;
        rowEvidenceGrade($held,$right,[1,1,1,1]);
    }
}
$reverse=rowEvidenceImport('Chemical notation',array_reverse($names),array_reverse($right),array_reverse($labels));
rowEvidenceGrade($reverse,array_reverse($wrong),[0,0,0,0]);
rowEvidenceImport('Co or CO',['Carbon monoxide','Cobalt'],['CO','CO'],['CO','Cobalt: Co'],true);
rowEvidenceImport('No or NO',['Nitrogen monoxide','Nobelium'],['NO','No'],['Nitrogen monoxide: No','No'],true);
rowEvidenceImport('Formula',['Cobalt','Nickel'],['Co','Ni'],['**Cobalt**: **CO**','Ni'],true);
rowEvidenceImport('Formula',['Cobalt','Nickel'],['Co','Ni'],['Cobalt: unknown','Ni'],true);
rowEvidenceImport('Formula',['Cobalt','Carbon monoxide'],['CO','Co'],['Carbon monoxide: CO','Cobalt: Co'],true);
rowEvidenceImport('Formula',['Cobalt','Nickel'],['Co','Ni'],['Cobalt: Co is the symbol for cobalt.','Ni']);
rowEvidenceImport('Depth (cm)',['Tank east','Tank west'],['8','12'],['Depth (cm): 8','Depth (cm): 12']);
$ions=rowEvidenceImport('Formula',['Acetate','Nitrate'],[['answer'=>'C2H3O2-','accept'=>['CH3COO-']],'NO3-'],
    ['Acetate: CH3COO-','Nitrate: NO3-']);
rowEvidenceGrade($ions,['CH3COO-','NO3-'],[1,1]);
rowEvidenceImport('Depth (cm)',['Tank east','Tank west'],['8','12'],['Tank east: 80 mm','Tank west: 0.12 m']);
rowEvidenceImport('Depth (cm)',['Tank east','Tank west'],['8','12'],['Tank east: 8 m','Tank west: 0.12 m'],true);
rowEvidenceCheck($engineNoise==='','Unexpected native diagnostic');
echo "$checks addressed row evidence and grading checks passed\n";
