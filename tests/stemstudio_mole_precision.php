<?php
// Written references stay manual. Precision alerts must not change the key
// or the numeric scorer, including when the stored draft was once sealed.
if (PHP_SAPI!=='cli') exit(2);
require_once __DIR__.'/../includes/sanitize.php';
require_once __DIR__.'/../includes/stemstudio.php';
require_once __DIR__.'/../includes/stemstudioauthor.php';
require_once __DIR__.'/../includes/stemstudioconversion.php';
$GLOBALS['CFG']['GEN']['filesigsecret']=[str_repeat('t',32)];
$checks=0;
function precisionCheck(bool $ok): void {
    global $checks;
    if (!$ok) throw new RuntimeException('Precision review check failed');
    ++$checks;
}
$base=['type'=>'essay','worksheetImport'=>true,'prompt'=>'How many moles are present?',
    'points'=>1,'referenceKey'=>'2.1 mol','sourceWarning'=>'Earlier note.'];
foreach (['2.1 mol','32 g Fe','0.45 mol CO','2.0 × 10⁻¹⁴ mol','2.3 × 10²⁴ chlorine atoms','3.5 x 10^22 molecules CO','50 g'] as $key) {
    $q=['referenceKey'=>$key]+$base;
    stemStudioRecordCheck($q,'blind');
    precisionCheck(!$q['verified'] && !$q['answerVerified'] && str_contains($q['sourceWarning'],'significant figures'));
    $draft=stemStudioRecoverWorksheetFields(['questions'=>[$q]]);
    precisionCheck($draft===stemStudioRecoverWorksheetFields($draft) && $draft['questions'][0]['referenceKey']===$key);
    try { stemStudioCompileQuestion($q,true);throw new RuntimeException('Accepted without review'); }
    catch (InvalidArgumentException $e) { precisionCheck(str_contains($e->getMessage(),'approve')); }
    $q['rubric']='Use two significant figures. Accept equivalent values.';
    stemStudioUpdateVerification($q);
    precisionCheck($q['sourceWarning']==='Earlier note.' && !$q['verified']);
    $q['approved']=true;
    $compiled=stemStudioCompileQuestion($q,true);
    precisionCheck(!str_contains($compiled['text'],$key));
}
foreach ([['referenceKey'=>'0.516 mol'],['referenceKey'=>'1.80 × 10²⁴ molecules'],['referenceKey'=>'51 g'],
    ['prompt'=>'How many moles? Use two significant figures.'],['prompt'=>'How many grams of sand?'],
    ['worksheetImport'=>false],['type'=>'number'],['referenceKey'=>'Use 1.8 mol'],['referenceKey'=>'1.8 mL']] as $case)
    precisionCheck(!stemStudioMolePrecision($case+$base));
echo "$checks written precision checks passed\n";
