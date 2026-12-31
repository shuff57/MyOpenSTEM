<?php
// Exercise new field plans, exact printed units and native grading, without
// changing how old answers, codes or requests for a spelling are interpreted.
if (PHP_SAPI!=='cli') exit(2);
define('SIM_NAME','figurepoints');
require __DIR__.'/sim_engine.php';
require_once __DIR__.'/../includes/stemstudiotrial.php';
require_once __DIR__.'/../includes/stemstudioconversion.php';
$CFG['GEN']['filesigsecret']=[random_bytes(32)];
$count=0;
function decimalCheck(bool $ok,string $detail): void {
    global $count;
    if (!$ok) throw new LogicException($detail);
    ++$count;
}

function decimalSample(string $prompt='(ii) ___ m/s'): array {
    $row=['prompt'=>'The cart travels 180 cm in 3 s. Give its two speeds.','label'=>'4','directions'=>'',
        'kind'=>'none','parts'=>['(i) ___ cm/s',$prompt],'responses'=>array_fill(0,2,['kind'=>'value','box'=>[]]),
        'owner'=>0,'settings'=>'','box'=>[],'credit'=>['total'=>'3','parts'=>['2','1']]];
    $q=stemStudioInventoryQuestion($row,1,'Test readings',null);
    stemStudioApplyPrintedCredit($q,$row,$row);
    $q['sourceCheck']=['version'=>1,'pageHash'=>str_repeat('a',64)];
    return $q;
}

function decimalApply(array $q,string $value,string $writer='number'): array {
    $plan=stemStudioFieldRequests($q);
    $keys=['type'=>'multipart','answer'=>'','fields'=>[
        ['field'=>2,'type'=>$writer,'answer'=>$value],['field'=>1,'type'=>'number','answer'=>'60']]];
    stemStudioApplyFieldKeys($q,$keys,stemStudioPendingFields($q));
    decimalCheck($plan===stemStudioFieldRequests($q),'Changed response plan');
    return $q;
}
function decimalScore(array $q,string $input,int $expected): void {
    global $DBH;
    $inputs=['qn1000'=>'60','qn1001'=>$input];
    // Scoring here follows a simulated teacher review of this synthetic item.
    $q['approved']=true;
    $native=stemStudioCompileQuestion($q,true);
    $_POST=$inputs;
    try { $score=stemStudioStandalone($DBH,$native,17,true)->scoreQuestion(0); }
    finally { $_POST=[]; }
    $trial=stemStudioTrial($DBH,$q,$inputs,true);
    $target=[1.,(float)$expected];
    decimalCheck(!$score['errors'] && array_map('floatval',$score['raw'])===$target,
        'Incorrect V2 score for '.$input.' '.json_encode($score['raw']));
    decimalCheck(array_map('floatval',array_column($trial['parts'],'credit'))===$target,'Teacher preview differed');
}

$base=decimalSample();
foreach (['.6'=>'0.6','-.6'=>'-0.6','+.60'=>'0.60','+0.6'=>'0.6','−0.6'=>'-0.6','−.6'=>'-0.6',
          '.00000001'=>'0.00000001','-.00000000'=>'-0.00000000'] as $raw=>$normal) {
    $q=decimalApply($base,$raw);
    $part=$q['parts'][1];
    decimalCheck(!stemStudioLosslessNumber($raw) && $part['type']==='number' && $part['number']===$normal &&
        $part['points']==1 && $part['tolerance']==='0' && empty($part['units']),'Decimal conversion '.$raw);
    decimalCheck(empty($q['verified']) && empty($q['approved']) && empty($q['answerVerified']),'Conversion is not approval');
}
$q=decimalApply($base,'.6');
// The unit printed after the blank may be typed again; another unit may not.
foreach (['0.6','.6','0.60','0.6 m/s','0.6m/s'] as $good) decimalScore($q,$good,1);
foreach (['-0.6','0.5','6','','60','0.6 m','0.6 cm/s','0.6 kg','0.601'] as $bad) decimalScore($q,$bad,0);
$s=decimalSample('Enter a number followed by the unit symbol mL.');
$s['prompt']='Read the volumes in mL.';
$s['parts'][0]['prompt']='(i) ___ mL';
$q=decimalApply($s,'.6 mL');
decimalCheck(($q['parts'][1]['number']??null)==='0.6' && $q['parts'][1]['exactUnit'] &&
    $q['parts'][1]['units']==='mL','Exact symbol was lost');
decimalScore($q,'0.60 mL',1);
foreach (['0.6','0.6 ml','0.6 mg','0.5 mL',''] as $bad) decimalScore($q,$bad,0);

foreach (['00.6','.600000000','6e-1','0.','-.','+.6+1','.6 m/s','1/2','-.6 or .6','+.6%','+1.000000009'] as $bad) {
    $p=stemStudioKeyedPart($base['parts'][1],'value','number',$bad,$base,1);
    decimalCheck($p['type']==='essay' && ($p['referenceKey']??'')===$bad,'Bad grammar accepted '.$bad);
}
foreach (['Write to one decimal place.','Use two significant figures.','Show your work.',
    'Explain the result.','Enter a fraction.','Use scientific notation.','Enter the code.',
    'Use a leading zero.','Write a plus sign.','Include units.'] as $prompt) {
    $q=decimalSample($prompt);
    $p=stemStudioKeyedPart($q['parts'][1],'value','number','+.6',$q,1);
    decimalCheck($p['type']==='essay' && $p['referenceKey']==='+.6','Lost protected prompt '.$prompt);
}
foreach ([['sourceCheck'=>null],['qid'=>1],['approved'=>true],['answerCheck'=>'fields'],['answerSeal'=>'old'],
    ['responseLayout'=>['fields'=>[['kind'=>'value'],['kind'=>'label']]]]] as $prior) {
    $p=stemStudioKeyedPart($base['parts'][1],'value','number','.6',$prior+$base,1);
    decimalCheck($p['type']==='essay' && $p['referenceKey']==='.6','Unaudited or historical conversion');
}
$p=decimalApply($base,'.6','essay')['parts'][1];
decimalCheck($p['type']==='essay' && $p['referenceKey']==='.6','Written answer promoted');
echo $count." audited decimal, teacher trial, V2 and guard checks passed\n";
