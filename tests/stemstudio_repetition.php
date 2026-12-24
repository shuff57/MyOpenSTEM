<?php
// Offline review of numbered extraction puzzles, including old signed drafts.
if (PHP_SAPI!=='cli') exit(2);
require_once __DIR__.'/../includes/sanitize.php';
require_once __DIR__.'/../includes/stemstudio.php';
require_once __DIR__.'/../includes/stemstudioauthor.php';
require_once __DIR__.'/../includes/stemstudioconversion.php';
$GLOBALS['CFG']['GEN']['filesigsecret']=[str_repeat('d',32)];
$checks=0;
function clueCheck(bool $ok,string $description): void {
    global $checks;
    if (!$ok) throw new RuntimeException($description);
    ++$checks;
}

$item=['worksheetImport'=>true,'type'=>'essay','points'=>3,'title'=>'Code breaker','sourcePage'=>2,
    'prompt'=>"1. _ _(2) _\n2. _(3) _ _\n3. _ _ _(1)\nDecode the message using the numbered blanks.\n_(1) _(2) _(3)",
    'referenceKey'=>'OWL','sourceWarning'=>'Check the source order.',
    'sourceCheck'=>['version'=>1,'pageHash'=>str_repeat('b',64)]];
stemStudioRecordCheck($item,'blind');
clueCheck($item['verified'],'Start from an authenticated cached question');

foreach ([$item,['prompt'=>str_replace("\n","\r\n",$item['prompt'])]+$item,
    ['referenceKey'=>"1. test\n2. sample\n3. example\nMessage: OWL"]+$item] as $original) {
    $q=stemStudioRecoverWorksheetFields(['questions'=>[$original]])['questions'][0];
    foreach (['prompt','referenceKey','points','sourcePage','type'] as $field)
        clueCheck($q[$field]===$original[$field],'Do not rewrite '.$field);
    clueCheck(str_contains($q['sourceWarning'],$original['sourceWarning']) &&
        str_contains($q['sourceWarning'],'decoded message'),'Explain the review and retain earlier warnings');
    clueCheck(!$q['verified'] && !$q['answerVerified'] && !isset($q['answerSeal']) &&
        !isset($q['answerCheck']) && !isset($q['sourceCheck']),'Discard stale checks');
    $again=stemStudioRecoverWorksheetFields(['questions'=>[$q]])['questions'][0];
    clueCheck($again===$q,'Repeated recovery is stable');
    $saved=stemStudioNormalizeDraft(['questions'=>[$q]])['questions'][0];
    $blocked=false;
    try { stemStudioCompileQuestion($saved,true); }
    catch (InvalidArgumentException $e) { $blocked=str_contains($e->getMessage(),'approve'); }
    clueCheck($blocked,'Teacher approval is required after reload');
    $compiled=stemStudioCompileQuestion(['approved'=>true]+$saved,true);
    clueCheck(!str_contains($compiled['text'],'OWL') && !str_contains($compiled['text'],'decoded message') &&
        str_contains($compiled['text'],'_(2)'),'Students see the map without the key or teacher warning');
}

foreach ([
    ['approved'=>true],['worksheetImport'=>false],['type'=>'number'],['parts'=>[['type'=>'essay']]],
    ['variants'=>'a,1'],['prompt'=>null],['prompt'=>str_replace('Decode','Solve',$item['prompt'])],
    ['prompt'=>"1. _(2) _ _(1)\nDecode the numbered blanks.\n_(1) _(2)"],
    ['prompt'=>"1. _(4) _\n2. _(3) _\nDecode the numbered blanks.\n_(1) _(2)"],
    ['prompt'=>"1. _ _\n2. _ _\nDecode the numbered blanks.\n_(1) _(2)"],
    ['prompt'=>"1. _(1) _\n2. _(2) _\nDecode the numbered blanks."]
] as $change) {
    $q=$before=$change+$item;
    stemStudioReviewRepeatedClues($q);
    clueCheck($q===$before,'Leave unrelated questions and approved edits intact');
}
$phase=['worksheetImport'=>true,'type'=>'essay','points'=>1,'sourcePage'=>1,'sourceLabel'=>'Moon worksheet',
    'prompt'=>'Label each phase of the moon. Use the word bank.', 'referenceKey'=>'full moon',
    'diagram'=>['id'=>'block-diagram','alt'=>'First picture']];
$another=['diagram'=>['id'=>'cell-diagram','alt'=>'Second picture']]+$phase;
foreach ([&$phase,&$another] as &$one) stemStudioRecordCheck($one,'blind');
unset($one);
clueCheck($phase['verified'] && $another['verified'],'Each item previously cleared alone');
$held=stemStudioRecoverWorksheetFields(['questions'=>[$phase,$another]]);
foreach ($held['questions'] as $q) {
    clueCheck(!$q['verified'] && !$q['answerVerified'] && !isset($q['answerSeal']),'Different images share a phase');
    clueCheck($q['referenceKey']==='full moon' && str_contains($q['sourceWarning'],'Different moon pictures'),'Keep key for review');
}
clueCheck($held===stemStudioRecoverWorksheetFields($held),'Moon review is stable');
foreach ([['sourcePage'=>2],['sourceLabel'=>'Other sheet'],['referenceKey'=>'new moon'],['diagram'=>$phase['diagram']]] as $change) {
    $pair=[$phase,$change+$another];
    $before=$pair;
    stemStudioCheckPhaseKeys($pair);
    clueCheck($pair===$before,'Separate pages, sets, answers or repeated picture');
}
$angle=['prompt'=>'Name an angle complementary to ∠ABC.', 'verified'=>true, 'answerVerified'=>true]+$phase;
unset($angle['referenceKey']);
$missing=stemStudioRecoverWorksheetFields(['questions'=>[$angle]]);
$q=$missing['questions'][0];
clueCheck(empty($q['verified']) && empty($q['answerVerified']) && !isset($q['answerSeal']) &&
    str_contains($q['sourceWarning'],'No answer was supplied.'),'Missing angle key held without invention');
clueCheck($missing===stemStudioRecoverWorksheetFields($missing),'Stable missing angle warning');
foreach ([['approved'=>true],['referenceKey'=>'∠CBD'],['rubric'=>'Teacher checks the angle']] as $change) {
    $before=['questions'=>[$change+$angle]];
    clueCheck(stemStudioRecoverWorksheetFields($before)===$before,'Preserve teacher angle decisions');
}
echo "$checks puzzle, angle and phase checks passed.\n";
