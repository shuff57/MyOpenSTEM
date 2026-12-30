<?php
if (PHP_SAPI!=='cli') exit(2);
define('SIM_NAME','figurepoints');
require __DIR__.'/sim_engine.php';
require_once __DIR__.'/../includes/stemstudioconversion.php';
require_once __DIR__.'/../includes/stemstudiotrial.php';
$CFG['GEN']['filesigsecret']=[random_bytes(32)];
$checks=0;
function evidenceGuard(bool $ok,string $case): void {
    global $checks;
    if (!$ok) throw new RuntimeException($case);
    ++$checks;
}
$source=['version'=>1,'pageHash'=>hash('sha256','scan')];
$base=['worksheetImport'=>true,'type'=>'number','number'=>'3','tolerance'=>'0','points'=>1,
    'sourcePage'=>1,'sourceCheck'=>$source,'responseLayout'=>['owner'=>0,'figureBox'=>[],'fields'=>[['kind'=>'value','box'=>[]]]]];
$time=['prompt'=>'If the half-life of the sample is 45 minutes, how many hours did it take to decay from 3,200 atoms to 200 atoms?']+$base;
$steps=['prompt'=>'If you had a sample of 80 atoms, and you started with a sample of 640 atoms, how many half-lives have elapsed?']+$base;
foreach ([[$time,'3 hours'],[$time,'3 h'],[$steps,'3 half-lives'],[$steps,'3']] as [$q,$result]) {
    evidenceGuard(stemStudioHalfLifeAgreement($q,"Independent work.\nFinal answer: ".$result)===true,'Correct result '.$result);
    foreach (['3 minutes','3 or 4','2','4 h','Three',"Result: 4\nFinal answer: 3"] as $bad)
        evidenceGuard(stemStudioHalfLifeAgreement($q,$bad)===false,'Wrong final value '.$bad);
    foreach (['approved'=>true,'tolerance'=>'0.1','sourceCheck'=>[],'sourceWarning'=>'Review','diagram'=>[]]as $k=>$v)
        evidenceGuard(stemStudioHalfLifeAgreement([$k=>$v]+$q,$result)===null,'Unchecked field '.$k);
    evidenceGuard(stemStudioHalfLifeAgreement(['number'=>'4']+$q,'4')===false,'Agreed with an incorrect key');
}
foreach (['45 minutes'=>'46 minutes','3,200'=>'3,201','200 atoms?'=>'300 atoms?','hours did'=>'minutes did'] as $a=>$b) {
    $q=['prompt'=>str_replace($a,$b,$time['prompt'])]+$time;
    evidenceGuard(stemStudioHalfLifeAgreement($q,'3')===null,'Unexpected exact result for '.$b);
}
$key=['type'=>'number','answer'=>'3'];
$unit=stemStudioDestinationUnit($time['prompt']);
evidenceGuard($unit==='hours','Copied the given unit');
evidenceGuard(!stemStudioReviewerResultConflict($key,'4 × 45 min = 180 min = 3 h.',$unit,$time['prompt']),'Wrong time comparison');
evidenceGuard(stemStudioReviewerResultConflict($key,'4 × 45 min = 180 min = 3 min.',$unit,$time['prompt']),'Accepted wrong dimension');
$valence='Valence electrons per atom: ___';
evidenceGuard(!stemStudioReviewerResultConflict($key,'Group number minus ten = 3 valence electrons.',null,$valence),'Count with complete label');
evidenceGuard(stemStudioReviewerResultConflict($key,'Group number minus ten = 4 valence electrons.',null,$valence),'Wrong particle count');
evidenceGuard(stemStudioReviewerResultConflict($key,'Group number minus ten = 3 valence electrons.',null,'Electrons per atom: ___'),'Wrong quantity');
$q=['type'=>'multipart','prompt'=>'Resistance is measured in (blank) (symbol Ω).',
    'responseLayout'=>['fields'=>[['kind'=>'label','box'=>[]]]]]+$base;
$p=['type'=>'string','prompt'=>'First blank: Resistance is measured in ___ (symbol Ω).','blankanswer'=>'ohm'];
evidenceGuard(stemStudioUnitLabelAlternate($q,0,$p)==='ohms','Plural');
evidenceGuard(stemStudioUnitLabelAlternate($q,0,['blankanswer'=>'ohms']+$p)==='ohm','Singular');
foreach (['blankanswer'=>'watts','prompt'=>'Voltage is measured in ___ (symbol Ω).','casesensitive'=>true,'blankalt2'=>'V'] as $k=>$v)
    evidenceGuard(stemStudioUnitLabelAlternate($q,0,[$k=>$v]+$p)===null,'Changed unit '.$k);
evidenceGuard(stemStudioUnitLabelAlternate(['prompt'=>$q['prompt'].' Use the singular.']+$q,0,$p)===null,'Explicit grammar');
$energy=['prompt'=>'Read each segment on this graph.','parts'=>[['prompt'=>'Activation energy'],['prompt'=>'Heat of reaction'],
    ['prompt'=>'Sign of ΔH']],'sourceCheck'=>$source,'diagram'=>['id'=>'sample']];
$clean=$energy;
stemStudioConceptReview($energy,'The vertical axis title is Free energy and time is horizontal.');
evidenceGuard(array_keys($energy['sourceCheck']['conceptReview'])===[1,2] &&
    !stemStudioSourceReady($energy) && stemStudioCheckableFields($energy)===null,'Free energy was mistaken for enthalpy');
stemStudioConceptReview($clean,'The enthalpy axis is labelled in kJ.');
evidenceGuard(empty($clean['sourceWarning']),'Correctly labelled enthalpy figure held');
$life=['sourceCheck'=>$source,'prompt'=>'Classify by kingdom.',
    'parts'=>[['prompt'=>'a. Unicellular prokaryotes that live in water. ___'],
    ['prompt'=>'b. Unicellular eukaryotes that live in water and consume food. ___']]];
stemStudioConceptReview($life,'');
evidenceGuard(($life['sourceCheck']['conceptReview']??[])===[0=>'habitat'],'Lost the distinction between habitat and other traits');
$prompts=[['index'=>2,'requestedFields'=>[['field'=>1]]],['index'=>8,'requestedFields'=>[['field'=>1]]]];
$field=['field'=>1,'check'=>'Every position agrees with the printed label.','verdict'=>'agree'];
$one=['index'=>8,'fields'=>[$field]];
$mixed=[...$prompts,['index'=>11,'requestedFields'=>[['field'=>1],['field'=>2]]]];
$first=['index'=>2]+$one;
evidenceGuard(stemStudioFieldPrefix(['results'=>[$first]],$mixed,[],[])===[2=>[1=>true]],'Lost the first complete check');
evidenceGuard(stemStudioFieldPrefix(['results'=>[$first,$one]],$mixed,[],[])===[2=>[1=>true],8=>[1=>true]],
    'Lost the two complete checks');
foreach ([[],[$one],[$first,$first],[$one,$first],[['index'=>'2']+$first],[['index'=>13]+$first],
    [$first,['fields'=>[['verdict'=>'disagree']+$field]]+$one],[['fields'=>[['field'=>2]+$field]]+$first],
    [['fields'=>[['verdict'=>'uncertain']+$field]]+$first],[$first,$one,['index'=>11]+$first]] as $rows)
    evidenceGuard(!stemStudioFieldPrefix(['results'=>$rows],$mixed,[],[]),'Kept an invalid or disputed prefix');
evidenceGuard(!stemStudioFieldPrefix(['results'=>[$first],'issue'=>true],$mixed,[],[]),'Ignored an unexpected reply property');
evidenceGuard(stemStudioTruncatedFieldCheck(['results'=>[$one]],$prompts,[],[]),'Failed to catch a missing row');
foreach ([[],[$one,$one],[['index'=>3]+$one],[['index'=>'8']+$one],
    [['index'=>8,'fields'=>[['verdict'=>'disagree']+$field]]],[['index'=>2,'fields'=>[['field'=>2]+$field]]]] as $rows)
    evidenceGuard(!stemStudioTruncatedFieldCheck(['results'=>$rows],$prompts,[],[]),'Requested a second vote on an invalid row');
unset($field['field']);
$flat=[['index'=>8]+$field,['index'=>2]+$field];
evidenceGuard(stemStudioFlatFieldResults(['results'=>$flat],$prompts,[],[])===[2=>[1=>true],8=>[1=>true]],'Flat retry lost card IDs');
foreach ([[$flat[0]],[$flat[0],$flat[0]],[['index'=>1]+$field,$flat[1]],[['index'=>'8']+$field,$flat[1]]] as $rows)
    evidenceGuard(stemStudioFlatFieldResults(['results'=>$rows],$prompts,[],[])===[],'Trusted incomplete flat retry');
echo "$checks independent evidence checks passed\n";
