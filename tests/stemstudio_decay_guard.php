<?php
if (PHP_SAPI!=='cli') exit(2);
require_once __DIR__.'/../includes/sanitize.php';
require_once __DIR__.'/../includes/stemstudio.php';
require_once __DIR__.'/../includes/stemstudioauthor.php';
require_once __DIR__.'/../includes/stemstudioconversion.php';
function checkDecayConflict(bool $ok): void {
    if (!$ok) throw new RuntimeException('Decay reference validation failed');
}
$base=['type'=>'essay','points'=>1,'prompt'=>'Write the decay equation.','worksheetImport'=>true,
    'referenceKey'=>'¹⁴₆C → ¹⁴₇O + ⁰₋₁e','approved'=>true,'answerVerified'=>true,'verified'=>true,
    'sourceWarning'=>'Check the source.'];
checkDecayConflict(stemStudioDecayElementConflict($base));
$q=stemStudioNormalizeDraft(['questions'=>[$base]])['questions'][0];
checkDecayConflict(!$q['approved'] && !$q['answerVerified'] && !$q['verified']);
checkDecayConflict(str_contains($q['sourceWarning'],'atomic number') && $q['referenceKey']===$base['referenceKey']);
checkDecayConflict($q===stemStudioNormalizeDraft(['questions'=>[$q]])['questions'][0]);
try { stemStudioCompileQuestion($base,true);throw new RuntimeException('Stale approval accepted'); }
catch (InvalidArgumentException $e) { checkDecayConflict(str_contains($e->getMessage(),'atomic number')); }
$q['referenceKey']='¹⁴₆C → ¹⁴₇N + ⁰₋₁e';
stemStudioUpdateVerification($q);
checkDecayConflict(!$q['approved'] && $q['sourceWarning']==='Check the source.');
$q['approved']=true;
$compiled=stemStudioCompileQuestion($q,true);
checkDecayConflict(!str_contains($compiled['text'],'₇N'));
checkDecayConflict(!stemStudioDecayElementConflict(['referenceKey'=>'²³⁸₉₂U -> ²³⁴₉₀Th + ⁴₂He']+$base));
checkDecayConflict(!stemStudioDecayElementConflict(['worksheetImport'=>false]+$base));
foreach (['¹⁴₆C \\rightarrow ¹⁴₇O + ⁰₋₁e','^{14}_{6}C → ^{14}_{7}O + ^{0}_{-1}e',
    '{}^{14}_{6}\\mathrm{C} \\to {}^{14}_{7}\\mathrm{O} + e','¹⁴₆N → ¹⁴₇N + ⁰₋₁e'] as $bad)
    checkDecayConflict(stemStudioDecayElementConflict(['referenceKey'=>$bad]+$base));
checkDecayConflict(!stemStudioDecayElementConflict(['referenceKey'=>'¹⁴₆C → ¹⁴₇N + ⁰₋₁e. Do not use ¹⁴₇O, which has the wrong atomic number.']+$base));
$gap=['prompt'=>"Balance the equation and state whether it is alpha or beta decay.\n¹⁴₆C → ___ + ⁰₋₁e",
    'referenceKey'=>'¹⁴₇O; beta decay']+$base;
checkDecayConflict(stemStudioDecayElementConflict($gap));
checkDecayConflict(!stemStudioNormalizeDraft(['questions'=>[$gap]])['questions'][0]['approved']);
$pair=['type'=>'multipart','parts'=>[['type'=>'essay','referenceKey'=>'¹⁴₇O'],['type'=>'essay','referenceKey'=>'beta decay']],
    'referenceKey'=>'¹⁴₇N; beta decay']+$gap;
checkDecayConflict(stemStudioDecayElementConflict($pair));
$pair['parts'][0]['referenceKey']='¹⁴₇N';
checkDecayConflict(!stemStudioDecayElementConflict($pair));
echo "18 equation conflict checks passed\n";
