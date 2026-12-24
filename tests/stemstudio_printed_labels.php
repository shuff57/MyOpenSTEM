<?php
// Synthetic word-bank layouts exercise the cached import and native scorer offline.
if (PHP_SAPI!=='cli') exit(2);
require_once __DIR__.'/../includes/sanitize.php';
require_once __DIR__.'/../includes/stemstudio.php';
require_once __DIR__.'/../includes/stemstudioauthor.php';
require_once __DIR__.'/../includes/stemstudioconversion.php';
$GLOBALS['CFG']['GEN']['filesigsecret']=[str_repeat('t',32)];
$DBH=new PDO('sqlite::memory:');
$myrights=40;
$_SESSION=['graphdisp'=>1,'mathdisp'=>9,'userprefs'=>['graphdisp'=>1,'drawentry'=>1]];
$_SERVER['HTTP_HOST']='localhost';
$_SERVER['REMOTE_ADDR']='127.0.0.1';
$imasroot='';
$checks=0;
function bankCheck(bool $ok,string $label): void {
    global $checks;
    if (!$ok) throw new RuntimeException($label);
    ++$checks;
}
$rows=[];
foreach ([3,1,2] as $n) {
    $q=['title'=>"Page 2 · $n",'sourcePage'=>2,'sourceLabel'=>'Synthetic · Page 2','worksheetImport'=>true,
        'prompt'=>"Use the word bank below to label the parts of the plant.\nWord Bank: Leaf, Root, Stem\n___",
        'type'=>'essay','points'=>$n,'referenceKey'=>"Private key $n",'diagram'=>['id'=>'cell-diagram','alt'=>'Drawing'],
        'sourceWarning'=>'Earlier note.'];
    stemStudioRecordCheck($q,'blind');
    bankCheck(!stemStudioVerification($q),'Ambiguous label cannot be verified from a teacher title');
    $rows[]=$q;
}
$draft=stemStudioRecoverWorksheetFields(['questions'=>$rows]);
bankCheck($draft===stemStudioRecoverWorksheetFields($draft),'Recovery is idempotent');
$rendered=[];
foreach ($draft['questions'] as $i=>$q) {
    $n=[3,1,2][$i];
    bankCheck($q['referenceKey']===$rows[$i]['referenceKey'] && $q['points']===$n &&
        str_starts_with($q['sourceWarning'],'Earlier note.') && str_ends_with($q['prompt'],"Label $n: ___"),
        'Follow the printed number instead of the output index');
    bankCheck(!$q['verified'] && !$q['answerVerified'] && !isset($q['answerSeal']) &&
        !empty(stemStudioCheckDraft($DBH,['questions'=>[$q]],true)[0]['error']),'Teacher review required');
    $q['approved']=true;
    $result=stemStudioRender($DBH,stemStudioCompileQuestion($q,true),7,true,false);
    bankCheck(empty($result['errors']) && str_contains($result['html'],"Label $n:") &&
        !str_contains($result['html'],'Private key') && !str_contains($result['html'],'Earlier note.'),'Student sees the task, not the private key');
    $rendered[]=$result['html'];
}
bankCheck(count(array_unique($rendered))===3,'Distinct student exercises');
foreach ([['title'=>'Page 2 · 1'],['title'=>'Page 2 · 4'],['title'=>'Question 1'],['sourcePage'=>3],
    ['sourceLabel'=>'Another file'],['diagram'=>['id'=>'different']],['approved'=>true],['rubric'=>'Preserve'],
    ['prompt'=>str_replace('Leaf','Stem',$rows[0]['prompt'])]] as $bad) {
    $input=$rows;
    $input[0]=$bad+$input[0];
    $after=stemStudioRecoverWorksheetFields(['questions'=>$input]);
    bankCheck(array_column($after['questions'],'prompt')===array_column($input,'prompt') &&
        !$after['questions'][1]['verified'],'Leave ambiguous groups intact and unverified');
    bankCheck($after===stemStudioRecoverWorksheetFields($after),'No repeated warning');
}
echo "$checks printed label checks passed\n";
