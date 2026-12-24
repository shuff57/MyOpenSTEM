<?php
// Synthetic table keys and repeated illustrations through cached recovery.
if (PHP_SAPI!=='cli') exit(2);
require_once __DIR__.'/../includes/sanitize.php';
require_once __DIR__.'/../includes/stemstudio.php';
require_once __DIR__.'/../includes/stemstudioauthor.php';
require_once __DIR__.'/../includes/stemstudioconversion.php';
$GLOBALS['CFG']['GEN']['filesigsecret']=[str_repeat('k',32)];
$DBH=new PDO('sqlite::memory:');
$myrights=40;
$_SESSION=['graphdisp'=>1,'mathdisp'=>9,'userprefs'=>['graphdisp'=>1,'drawentry'=>1]];
$_SERVER['HTTP_HOST']='localhost';
$_SERVER['REMOTE_ADDR']='127.0.0.1';
$imasroot='';
$checks=0;
function keyedCheck(bool $ok,string $description): void {
    global $checks;
    if (!$ok) throw new RuntimeException($description);
    ++$checks;
}
function recoverKeyed(array $questions): array {
    $draft=stemStudioRecoverWorksheetFields(['questions'=>$questions]);
    keyedCheck($draft===stemStudioRecoverWorksheetFields($draft),'A second pass changed the result');
    return $draft['questions'];
}
$base=['type'=>'essay','worksheetImport'=>true,'points'=>2,'title'=>'Page 1 · 1','sourceLabel'=>'A','sourcePage'=>1];
$prompt="Name the substances.\nFormula | Name\nCO | ___\nCo | ___";
$correct=['prompt'=>$prompt,'referenceKey'=>"CO: carbon monoxide\nCo: cobalt"]+$base;
$marks="Place an X in the correct column.\nElement | Metal | Nonmetal\nSodium | ___ | ___\nOxygen | ___ | ___";
foreach ([
    [$prompt,"Co: cobalt\nCO: carbon monoxide"],
    [$prompt,"Co: cobalt\nCo: cobalt"],
    [$prompt,"CO: carbon monoxide\nCu: copper"],
    [$prompt,"Co:cobalt\nCO:carbon monoxide"],
    [$prompt."\nExplain your answer. ___",$correct['referenceKey']],
    ["Fill the table.\nElement | Symbol\nSodium | ___\nOxygen | ___","Oxygen: O\nSodium: Na"],
    ["Complete the table.\nMaterial | Number\nA | ___\nA | ___","A: 1\nA: 2"],
    ["Group the materials.\nSink | Float\n___ | ___\n___ | ___","Float: ice\nSink: stone\nFloat: wood\nSink: steel"],
    ["Fill each blank.\nProblem | x | y\nA | ___ | ___\nB | ___ | ___","x\n\n\nx"],
    ["Write one X in the correct column.\nElement | Metal | Nonmetal | Number\nSodium | ___ | ___ | ___\nOxygen | ___ | ___ | ___","X\n\n\n\nX\n"],
    [$marks,"X\n\nX\n"],[$marks,"X\nX\n\nX"],[$marks,"X\n\n\n"],
] as [$text,$key]) {
    $q=['prompt'=>$text,'referenceKey'=>$key]+$base;
    stemStudioRecordCheck($q,'blind');
    $recovered=recoverKeyed([$q])[0];
    keyedCheck($recovered['type']==='essay' && $recovered['referenceKey']===$key && $recovered['prompt']===$text,
        'Keep ambiguous or misaligned keys intact');
    keyedCheck(empty($recovered['verified']) && empty($recovered['answerVerified']) && !isset($recovered['answerSeal']),
        'Retire stale verification when an answer cannot be matched');
}
foreach ([['approved'=>true],['qid'=>123],['rubric'=>'Teacher grading'],['hintNotes'=>'Keep this']] as $patch) {
    $row=$patch+$correct;
    keyedCheck(recoverKeyed([$row])[0]===$row,'Preserve teacher changes');
}
$named=recoverKeyed([$correct])[0];
keyedCheck($named['type']==='table' && !$named['verified'],'Reconstruct aligned rows for review');
$named['approved']=true;
$compiled=stemStudioCompileQuestion($named,true);
foreach ([['carbon monoxide','cobalt',1],['cobalt','carbon monoxide',0]] as [$one,$two,$expected]) {
    $_POST=['qn1000'=>$one,'qn1001'=>$two];
    $result=stemStudioStandalone($DBH,$compiled,7,true)->scoreQuestion(0);
    $_POST=[];
    keyedCheck(empty($result['errors']) && array_map('intval',$result['raw'])===[$expected,$expected],'CO and Co have different names');
}
$grid=recoverKeyed([['prompt'=>$marks,'referenceKey'=>"X\n\n\nX"]+$base])[0];
keyedCheck($grid['type']==='table' && !$grid['verified'] && $grid['table']['rows'][1][2]===['answer'=>'—','options'=>['X','—']],
    'Honor explicit marks while retaining a teacher check');
$headings=recoverKeyed([['prompt'=>"Group the materials.\nThings that sink | Things that float\n___ | ___\n___ | ___",
    'referenceKey'=>"Sink: stone\nFloat: ice\nSink: steel\nFloat: wood"]+$base])[0];
keyedCheck($headings['table']['rows'][1][1]['answer']==='ice','A named column must match uniquely');
$diagram=['id'=>'block-diagram','alt'=>'Two structures'];
$left=['prompt'=>"Label the diagram.\n___",'diagram'=>$diagram,'referenceKey'=>'Top']+$base;
$right=['title'=>'Page 1 · 2','referenceKey'=>'Bottom']+$left;
foreach ([['sourceLabel'=>'B'],['sourcePage'=>2],['title'=>'Page 2 · 2'],['title'=>'Page 1 · A'],['title'=>'Page 1 · 1'],
    ['approved'=>true],['pin'=>['x'=>50,'y'=>50]],['rubric'=>'Careful penmanship'],['qid'=>5],['hintNotes'=>'Teacher note'],
    ['type'=>'number','number'=>'5'],['type'=>'string','blankanswer'=>'Bottom']] as $change) {
    $original=[$left,$change+$right];
    keyedCheck(recoverKeyed($original)===$original,'Do not rewrite unrelated or edited questions');
}
$old=[];
foreach ([$left,$right] as $row) $old[]=['prompt'=>'Name the part ___','type'=>'string','blankanswer'=>'Top']+$row;
keyedCheck(recoverKeyed($old)===$old,'Do not add a second blank to a typed response');
foreach (recoverKeyed($old) as $item) stemStudioCompileQuestion(['approved'=>true]+$item,true);
$recovered=recoverKeyed([$right,$left]);
keyedCheck(str_ends_with($recovered[0]['prompt'],"\n2. ___") && str_ends_with($recovered[1]['prompt'],"\n1. ___") &&
    !$recovered[0]['verified'],'Matching written labels follow their titles');
echo "$checks keyed table and diagram safeguards passed\n";
