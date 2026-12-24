<?php
// An exact symbol request is checked against a printed, full element name.
// No model, learner records or persistent database are used.
if (PHP_SAPI!=='cli') exit(2);
define('SIM_NAME','chemistry');
require __DIR__.'/sim_engine.php';
require_once __DIR__.'/../includes/stemstudiotrial.php';
require_once __DIR__.'/../includes/stemstudioconversion.php';
require_once __DIR__.'/../includes/stemstudioimportstatus.php';
$CFG['GEN']['filesigsecret']=[random_bytes(32)];
$checks=0;
function elementCheck(bool $ok,string $reason): void {
    global $checks;
    if (!$ok) throw new LogicException($reason);
    ++$checks;
}
function elementImport(string $heading,array $keys,bool $hold): array {
    global $DBH;
    $source=['stem'=>"Complete the table.\n$heading\nCobalt | ___\nNobelium | ___",'kind'=>['Short'=>['sample'=>'']]];
    $page=['page'=>1,'warnings'=>[],'questions'=>[$source]];
    $draft=stemStudioConvertTrace('/unused',['pages'=>[$page]],'Symbols');
    stemStudioPlanWorksheet($draft);
    $q=&$draft['questions'][0];
    $request=stemStudioKeyRequest($q,0);
    elementCheck($request['cellOrder']===[[1,2],[2,2]],'Original field positions changed.');
    stemStudioApplyCellKeys($q,$request,json_encode([[2,2,$keys[1]],[1,2,$keys[0]]],JSON_THROW_ON_ERROR));
    $why=$heading.' '.implode(', ',$keys);
    elementCheck((stemStudioCheckableFields($q)===null)===$hold,'Wrong eligibility for '.$why);
    if ($hold) {
        // Simulate a previously issued seal and stale display flags. Even
        // valid signatures cannot override a conflict on the original grid.
        $old=$q;
        stemStudioRecordCheck($old,'fields');
        $old['verified']=$old['answerVerified']=true;
        elementCheck(isset($old['answerSeal']) && !stemStudioVerifiedArithmetic($old),'Trusted old source seal');
        elementCheck(!isset($q['answerSeal']),'A new rejected table received a seal.');
    } else {
        $plan=[stemStudioBlindProblem($q,0)+['requestedFields'=>stemStudioFieldRequests($q)]];
        $calls=0;
        stemStudioCheckFieldGroups($draft['questions'],$plan,[],static function($unused) use (&$calls,$keys) {
            return [0=>++$calls===1?[2=>$keys[1],1=>$keys[0]]:[2=>true,1=>true]];
        });
        elementCheck($calls===2 && isset($q['answerSeal']),'Correct source lost its check.');
    }
    unset($q);
    $draft=stemStudioNormalizeDraft(stemStudioRecoverWorksheetFields($draft));
    $copy=json_decode(json_encode($draft,JSON_THROW_ON_ERROR),true);
    $saved=stemStudioNormalizeDraft(stemStudioRecoverWorksheetFields($copy));
    elementCheck($saved===$draft,'Reload changed the decision for '.$why);
    $item=$saved['questions'][0];
    elementCheck($item['type']==='table' && array_column(array_column(array_slice($item['table']['rows'],1),1),'answer')===$keys,
        'Lost or replaced the proposed answer.');
    $report=stemStudioCheckDraft($DBH,$saved,true)[0];
    elementCheck(empty($item['approved']) && $item['verified']!==$hold && isset($item['answerSeal'])!==$hold &&
        ($hold ? str_contains($report['error']??'','approve') : ($report['scoredParts']??0)===2),
        'Wrong assignment decision for '.$why);
    if ($hold) {
        $old=$item;
        unset($old['sourceWarning']);
        stemStudioRecordCheck($old,'fields');
        $old['verified']=$old['answerVerified']=true;
        elementCheck(isset($old['answerSeal']) && !stemStudioVerifiedArithmetic($old),
            'A previously signed native table bypassed the element check.');
        try {
            stemStudioCompileQuestion($old,true);
            throw new LogicException('A stale native question reached assignment.');
        } catch (InvalidArgumentException $e) {
            elementCheck(str_contains($e->getMessage(),'approve'),'Unexpected rejection');
        }
        $restored=stemStudioNormalizeDraft(stemStudioRecoverWorksheetFields(['questions'=>[$old]]))['questions'][0];
        elementCheck(!$restored['verified'] && $restored['table']===$item['table'],'Reopen revived the old decision.');
    }
    return $item;
}
function elementGrade(array $item): void {
    global $DBH;
    $compiled=stemStudioCompileQuestion($item,true);
    foreach ([['Co','No',1],['CO','NO',0],['No','Co',0]] as [$first,$second,$credit]) {
        $post=['qn1000'=>$first,'qn1001'=>$second];
        $trial=stemStudioTrial($DBH,$item,$post,true);
        $_POST=$post;
        $result=stemStudioStandalone($DBH,$compiled,9,true)->scoreQuestion(0);
        $_POST=[];
        elementCheck(empty($result['errors']) && $result['raw']==[$credit,$credit] &&
            array_column($trial['parts'],'credit')==[$credit,$credit],'Wrong native or trial credit.');
    }
}
foreach (['Element name | Symbol','Name | Chemical symbol','Element | Atomic symbol'] as $heading) {
    elementGrade(elementImport($heading,['Co','No'],false));
    foreach ([['CO','No'],['Co','NO'],['Ni','No']] as $keys) {
        $held=elementImport($heading,$keys,true);
        $held['table']['rows'][1][1]['answer']='Co';
        $held['table']['rows'][2][1]['answer']='No';
        $held['approved']=true;
        elementGrade($held);
    }
}
foreach ($GLOBALS['chem_periodic_table'] as [$symbol,$name]) {
    $table=[['Name','Chemical symbol'],[strtoupper($name),['answer'=>$symbol]]];
    elementCheck(!stemStudioElementSymbolConflict($table),'Held correct '.$name);
    $table[1][1]['answer']=strtolower($symbol);
    elementCheck(stemStudioElementSymbolConflict($table),'Accepted lower case '.$symbol);
}
foreach ([
    [['Name','Formula'],['Cobalt',['answer'=>'CO']]],
    [['Name','Symbol'],['Cobalt',['answer'=>'CO']]],
    [['Name','Chemical notation'],['Cobalt',['answer'=>'CO']]],
    [['Name','Symbol or formula'],['Cobalt',['answer'=>'CO']]],
    [['Name','Co or CO'],['Cobalt',['answer'=>'CO']]],
    [['Element','Symbol'],['Carbon monoxide',['answer'=>'Co']]],
    [['Element','Symbol'],['Co',['answer'=>'CO']]],
    [['Element','Symbol'],[['answer'=>'Cobalt'],['answer'=>'CO']]],
    [['Element','Symbol'],['Cobalt',['answer'=>'CO','options'=>['CO','Co']]]],
    [['Element','Symbol'],['Cobalt',['answer'=>'CO','grading'=>'written']]],
    [['Element','Symbol'],['Cobalt',['answer'=>'Co²⁺']]],
    [['Element name','Element name','Symbol'],['Cobalt','Nickel',['answer'=>'Ni']]],
    [['First choice','Second choice','Symbol'],['Cobalt','Nickel',['answer'=>'Ni']]],
    [['Element','Alternative','Symbol'],['Cobalt','Nickel',['answer'=>'Ni']]],
    [['Element name','Symbol','Symbol'],['Cobalt',['answer'=>'CO'],['answer'=>'Ni']]],
    [['Name','Chemical symbol'],['Cobalt','CO']],
] as $table) elementCheck(!stemStudioElementSymbolConflict($table),'Overreached '.json_encode($table));
elementCheck(stemStudioElementSymbolConflict([['Symbol','Atomic number','Element'],[['answer'=>'CO'],'27','Cobalt']]),
    'A different column order lost its meaning.');
elementCheck($engineNoise==='','Unexpected native diagnostic');
echo "$checks element symbol, assignment, reopen and scoring checks passed\n";
