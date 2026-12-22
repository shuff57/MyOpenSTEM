<?php
// Synthetic source rows and scrambled, addressed keys. Use the real native
// compiler, teacher trial and grader with an in-memory DB and no model calls.
if (PHP_SAPI!=='cli') exit(2);
define('SIM_NAME','units');
require __DIR__.'/sim_engine.php';
require_once __DIR__.'/../includes/stemstudiotrial.php';
require_once __DIR__.'/../includes/stemstudioconversion.php';
$CFG['GEN']['filesigsecret']=[random_bytes(32)];
$checks=0;
function alleleCheck(bool $pass,string $label): void {
    global $checks;
    if (!$pass) throw new RuntimeException($label);
    ++$checks;
}
function alleleSource(string $directions,array $values): array {
    $row=['type'=>'essay','worksheetImport'=>true,'points'=>4,'prompt'=>
        "Complete the Punnett square for a Tt × Tt cross. $directions\nGamete | T | t\nT | ___ | ___\nt | ___ | ___"];
    $request=stemStudioKeyRequest($row,0);
    alleleCheck($request['cellOrder']===[[1,2],[1,3],[2,2],[2,3]],'Missing printed cell addresses');
    $keys=[];
    foreach ([3,0,2,1] as $i) $keys[]=[...$request['cellOrder'][$i],$values[$i]];
    stemStudioApplyCellKeys($row,$request,json_encode($keys,JSON_THROW_ON_ERROR));
    alleleCheck($row['tableCells']===$values,'Changed source key');
    return $row;
}
function alleleNative(array $source): array {
    $d=['questions'=>[$source]];
    stemStudioApplyTableKeys($d);
    $d=stemStudioNormalizeDraft(stemStudioRecoverWorksheetFields($d));
    $next=json_decode(json_encode($d,JSON_THROW_ON_ERROR),true,64,JSON_THROW_ON_ERROR);
    stemStudioApplyTableKeys($next);
    $next=stemStudioNormalizeDraft(stemStudioRecoverWorksheetFields($next));
    alleleCheck($next===$d && $next['questions'][0]['type']==='table','Changed on reopening');
    return $next['questions'][0];
}
function alleleScore(array $item,array $values,array $expected): void {
    global $DBH;
    $post=[];
    foreach ($values as $i=>$value) $post['qn'.(1000+$i)]=$value;
    $trial=stemStudioTrial($DBH,$item,$post,true);
    $compiled=stemStudioCompileQuestion($item,true);
    $_POST=$post;
    try { $score=stemStudioStandalone($DBH,$compiled,7,true)->scoreQuestion(0); }
    finally { $_POST=[]; }
    alleleCheck(empty($score['errors']) && count($score['raw'])===count($expected),'Native scorer error');
    foreach ($expected as $i=>$credit) {
        $actual=$trial['parts'][$i]['credit'];
        alleleCheck(($credit===null?$actual===null:$actual===(float)$credit) &&
            (float)$score['raw'][$i]===(float)($credit??-2),'Unexpected credit for '.json_encode($values).' at field '.($i+1));
    }
}

$keys=['TT','Tt','Tt','tt'];
$ordered='Write uppercase alleles first.';
$source=alleleSource($ordered,$keys);
alleleCheck(stemStudioCheckableFields($source)!==null,'A valid ordered cross was held');
// Simulate an existing signed result, including on older stored imports.
stemStudioRecordCheck($source,'fields');
$native=alleleNative($source);
alleleCheck($native['verified'] && !array_column(stemStudioTableAnswerCells($native),'review'),'Clear source lost verification');
alleleScore($native,$keys,[1,1,1,1]);
foreach (['TT','Tt','tT','tt'] as $v) {
    alleleScore($native,array_fill(0,4,$v),array_map(fn($key)=>(int)($v===$key),$keys));
}
$compiled=stemStudioCompileQuestion($native,true);
$student=stemStudioRender($DBH,$compiled,99,true,false);
alleleCheck(!str_contains($compiled['control'],'$stemmeaning') && !isset($student['jsparams']['ans']) &&
    !str_contains($student['html'],'>tt<') && !str_contains($student['html'],'>TT<'),'Meaning check or private key exposed');
alleleCheck(stemStudioTableModes(['questions'=>[$native]])[0]===
    ['1.1'=>'genotype','1.2'=>'genotype','2.1'=>'genotype','2.2'=>'genotype'],'Teacher grading hint');
foreach ([[3,'TT'],[3,'Tt'],[0,'tt'],[1,'tT'],[2,'RR'],[3,'tt.'],[3,'t/t']] as [$at,$wrong]) {
    $values=$keys;
    $values[$at]=$wrong;
    $bad=alleleSource($ordered,$values);
    alleleCheck(stemStudioCheckableFields($bad)===null,'Mixed up alleles eligible for comparison');
    stemStudioRecordCheck($bad,'fields');
    alleleCheck(empty($bad['answerVerified']),'Legacy source result overrode allele conflict');
    $saved=alleleNative($bad);
    $check=stemStudioCheckDraft($DBH,['questions'=>[$saved]],true)[0];
    alleleCheck(empty($saved['verified']) && !empty($saved['sourceWarning']) && isset($check['error']) &&
        array_column(stemStudioTableAnswerCells($saved),'answer')===$values,'Contradiction automatically accepted or key rewritten');
    stemStudioRecordCheck($saved,'fields');
    alleleCheck(empty($saved['answerVerified']),'Native seal overrode allele conflict');
}
$open=alleleNative(alleleSource('',$keys));
alleleCheck(str_contains($open['sourceWarning']??'','Also accept') && empty($open['approved']),'Review both allele orders');
$open['table']['rows'][1][2]['accept']=['tT'];
$open['table']['rows'][2][1]['grading']='text';
$open['table']['rows'][2][1]['accept']=['tT'];
$open['table']['rows'][2][2]['grading']='written';
$open['approved']=true;
$teacher=alleleNative($open);
alleleCheck($teacher['table']===$open['table'] && stemStudioTableInstructionNotice($teacher)===null,'Lost teacher choices');
alleleScore($teacher,['TT','tT','tT','TT'],[1,1,1,null]);
alleleScore($teacher,['TT','Tt','TT','tt'],[1,1,0,null]);
$teacher['table']['rows'][1][2]=['grading'=>'text','answer'=>'tT'];
alleleScore($teacher,['TT','Tt','tT','tt'],[1,0,1,null]);
alleleScore($teacher,['TT','tT','tT','tt'],[1,1,1,null]);
$teacher['table']['rows'][1][2]=['options'=>['TT','Tt','tt'],'answer'=>'Tt'];
alleleCheck(stemStudioTableAnswerCells($teacher)[1]['options']===['TT','Tt','tt'],'Lost explicit dropdown');

$row=['type'=>'table','worksheetImport'=>true,'approved'=>true,'points'=>2,'prompt'=>'Complete each row.',
    'table'=>['rows'=>[['Plant','Genotype','Colour'],['Red pea',['answer'=>'rr'],['answer'=>'red']]]]];
alleleScore($row,['rr','RED'],[1,1]);
alleleScore($row,['RR','RED'],[0,1]);
$row['table']['rows'][0][1]='Sound';
$row['table']['rows'][1][1]['answer']='tt';
alleleScore($row,['TT','RED'],[1,1]);
$row['table']['rows'][0][1]='Genotype';
unset($row['worksheetImport']);
alleleScore($row,['TT','RED'],[1,1]);
echo "Imported allele case, order, teacher rules, replay and native scoring: $checks checks passed.\n";
