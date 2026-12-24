<?php
// Offline inventory rows, adversarial writer/solver replies and the native student scorer.
// Only a request for a rounded value can use the exact numeric control. A requirement
// to display a given number of digits, a tie or an additional answer stays in review.
if (PHP_SAPI!=='cli') exit(2);
define('SIM_NAME','figuregrid');
require __DIR__.'/sim_engine.php';
require_once __DIR__.'/../includes/stemstudio.php';
require_once __DIR__.'/../includes/stemstudioauthor.php';
require_once __DIR__.'/../includes/stemstudioconversion.php';
$CFG['GEN']['filesigsecret']=[random_bytes(32)];
$checks=0;
function roundedCheck(bool $ok,string $message): void {
    global $checks;
    if (!$ok) throw new LogicException($message);
    ++$checks;
}
function roundedQuestion(string $prompt,array $answers,array $parts=[],bool $checked=true): array {
    $row=compact('prompt','parts')+['label'=>'7','directions'=>'','kind'=>'none','box'=>[],'owner'=>0,'settings'=>'',
        'responses'=>array_fill(0,count($answers),['kind'=>'value','box'=>[]]),
        'credit'=>$parts?['total'=>'3','parts'=>['2','1']]:['total'=>'1','parts'=>[]]];
    $q=stemStudioInventoryQuestion($row,1,'Synthetic readings',null);
    stemStudioApplyPrintedCredit($q,$row,$row);
    if ($checked) $q['sourceCheck']=['version'=>1,'pageHash'=>str_repeat('d',64)];
    if ($parts) {
        $fields=[];
        foreach ($answers as $i=>$answer) $fields[]=['field'=>$i+1,'type'=>'number','answer'=>$answer];
        stemStudioApplyFieldKeys($q,['type'=>'multipart','answer'=>'','fields'=>array_reverse($fields)],stemStudioPendingFields($q));
    } else stemStudioApplySingleResponse($q,'number',$answers[0]);
    return $q;
}
function roundedVerify(array $q,array $solutions,bool $expected): array {
    $plan=stemStudioBlindProblem($q,0);
    $plan['requestedFields']=stemStudioFieldRequests($q);
    roundedCheck(stemStudioCheckableFields($q)!==null && !str_contains(json_encode($plan),'sourceRoundPlaces'),
        'Uncheckable field or disclosed key metadata for '.$q['prompt']);
    $calls=0;
    $reply=static function(callable $unused) use ($plan,$solutions,&$calls): array {
        $compare=++$calls>1;
        $fields=[];
        foreach ($plan['requestedFields'] as $request) {
            $field=$request['field'];
            // A comparison that always agrees must not override a non-answer or a near miss.
            $fields[]=compact('field')+($compare?['verdict'=>'agree','check'=>'The digit in the next place confirms this rounded value.']:
                ['solution'=>$solutions[$field-1]]);
        }
        return stemStudioFieldResults(['results'=>[['index'=>0,'fields'=>array_reverse($fields)]]],[$plan],$compare);
    };
    $questions=[$q];
    stemStudioCheckFieldGroups($questions,[$plan],[],$reply);
    $draft=json_decode(json_encode(compact('questions'),JSON_THROW_ON_ERROR),true,32,JSON_THROW_ON_ERROR);
    $saved=stemStudioNormalizeDraft(stemStudioRecoverWorksheetFields($draft))['questions'][0];
    roundedCheck($calls===($expected?2:1) && $saved['verified']===$expected && $saved['answerVerified']===$expected &&
        empty($saved['approved']) && isset($saved['answerSeal'])===$expected,
        'Unexpected field verification for '.implode(' / ',$solutions));
    return $saved;
}
function roundedGrade(array $q,array $responses,array $marks): array {
    global $DBH;
    $compiled=stemStudioCompileQuestion($q,true);
    foreach ($responses as $i=>$response) $_POST['qn'.(count($responses)===1?0:1000+$i)]=$response;
    try { $grade=stemStudioStandalone($DBH,$compiled,17,true)->scoreQuestion(0); }
    finally { $_POST=[]; }
    roundedCheck(empty($grade['errors']) && array_map('floatval',$grade['raw'])===array_map('floatval',$marks),
        'Unexpected student mark for '.implode(' / ',$responses));
    return $grade['scores'];
}
function roundedHeld(array $q,string $key): void {
    $part=$q['parts'][0]??$q;
    roundedCheck($part['type']==='essay' && ($part['referenceKey']??null)===$key &&
        !isset($part['sourceRoundPlaces']) && stemStudioCheckableFields($q)===null && empty($q['verified']),
        'A held instruction changed key or became eligible: '.$part['prompt'].' / '.$key);
    try { stemStudioCompileQuestion($q,true); }
    catch (InvalidArgumentException $e) {
        roundedCheck(str_contains($e->getMessage(),'approve'),'Unexpected compilation failure: '.$e->getMessage());
        return;
    }
    throw new LogicException('Unreviewed question reached native assignment');
}

$stem='A data logger displays 8.34 on a scale that starts at 0.';
$digit='b) Which digit is in the hundredths place?';
$parts=['a) Round the reading to the nearest tenth only.',$digit];
$multi=roundedQuestion($stem,['8.3','4'],$parts);
$saved=roundedVerify($multi,['8.30','4'],true);
roundedCheck(json_encode($saved['parts'])===json_encode($multi['parts']) && array_column($saved['parts'],'prompt')===$parts &&
    $saved['parts'][0]['sourceRoundPlaces']===1 && !isset($saved['parts'][1]['sourceRoundPlaces']),
    'Lost source order or inherited a sibling rounding rule');
$check=stemStudioCheckDraft($DBH,['questions'=>[$saved]],true)[0];
roundedCheck(($check['scoredParts']??0)===2 && $check['points']===3,'Native Check failed for rounded multipart');
$shares=roundedGrade($saved,['8.300','4.0'],[1,1]);
roundedCheck(abs($shares[0]-2/3)<0.0001 && abs($shares[1]-1/3)<0.0001,'Lost printed weights');
foreach (['','8','8.34','8.300000000000000000001','8.299999999999999999999','8.3 m'] as $bad)
    roundedGrade($saved,[$bad,'4'],[0,1]);
roundedGrade($saved,['8.3','3'],[1,0]);
foreach (['8.34','8.300000000000000000001','8.3 cm','8.3 or 8.4','about 8.3','8.34 rounds to 8.3'] as $bad)
    roundedVerify($multi,[$bad,'4'],false);
roundedHeld(roundedQuestion($stem,['8','4'],['a) Round the reading to the nearest integer and to the nearest tenth.',$digit]),'8');

foreach ([
    ['Round 629.91 to the nearest integer.','630',0,'630.0','629.91'],
    ['Round 4.46 to nearest whole number.','4',0,'4.00','4.5'],
    ['Round −0.049 to the nearest tenth only.','0',1,'-0.0','-0.049'],
    ['Round -3.246 to the nearest hundredth: ___','-3.25',2,'-3.250','-3.24'],
    ['Round .99999 to the nearest thousandth.','1.000',3,'1','0.999'],
    ['A meter reads 1.2499999999999999. Round this reading to the nearest tenth.','1.2',1,'1.20','1.3'],
    ['The value is 1.2500000000000001. Round the value to nearest tenth.','1.3',1,'1.30','1.2'],
] as [$prompt,$key,$places,$equivalent,$wrong]) {
    $single=roundedVerify(roundedQuestion($prompt,[$key]),[$key],true);
    roundedCheck($single['sourceRoundPlaces']===$places && $single['tolerance']==='0' && $single['number']===$key,
        'Changed grade or discarded decimal digits: '.$key);
    roundedGrade($single,[$equivalent],[1]);
    roundedGrade($single,[$wrong],[0]);
}
$prompt='Round 8.34 to the nearest tenth.';
foreach (['8','8.34','8.31','8.4','8.3000000000000001','8.3 or 8.4','8.3 kg','about 8.3'] as $bad)
    roundedHeld(roundedQuestion($prompt,[$bad]),$bad);
foreach ([
    'Round 8.3500 to the nearest tenth.','Round -8.35 to the nearest tenth.',
    'Round 8.34 to the nearest tenth or hundredth.','Round 8.34 to the nearest tenth if desired.',
    'Do not round 8.34 to the nearest tenth.','Round to the nearest tenth.',
    'Round 8.34 and 3.49 to the nearest tenth.','Round 8.34 to the nearest tenth of a percent.',
    $prompt.' Use exactly one decimal place.',$prompt.' Give two significant figures.',
    $prompt.' Use scientific notation.',$prompt.' Include units.',$prompt.' Explain your answer.',
    'Round 8.34 to 1 decimal place.','Round 8.34 to the nearest 0.05.',
    'No gauge displays 8.34. Round the reading to the nearest tenth.',
    'A meter no longer reads 8.34. Round the reading to the nearest tenth.',
] as $bad) {
    roundedHeld(roundedQuestion($bad,['8.3']),'8.3');
    roundedHeld(roundedQuestion($bad,['8.3 or 8.4']),'8.3 or 8.4');
}
roundedHeld(roundedQuestion($prompt,['8.3'],[],false),'8.3');

// An old imported number with no live rounding evidence must not gain approval,
// and a deliberate teacher tolerance must continue to grade as configured.
$old=$saved;
unset($old['parts'][0]['sourceRoundPlaces']);
stemStudioRecordCheck($old,'fields');
roundedCheck(empty($old['verified']) && !stemStudioCheckableFields($old),'Unmarked historical key inherited the new exception');
foreach (['number'=>'8.34','sourceRoundPlaces'=>2,'tolerance'=>'0.1','prompt'=>$parts[0].' Include units.'] as $field=>$change) {
    $edited=$saved;
    $edited['parts'][0][$field]=$change;
    stemStudioUpdateVerification($edited);
    roundedCheck(empty($edited['verified']) && !stemStudioCheckableFields($edited),'Stale edit retained the rounded check: '.$field);
}
// The dot in a printed decimal can hide the rest of the instruction from
// sentence-level checks. Reject a stale rounding marker even if re-sealed.
$direct=roundedQuestion($prompt,['8.3']);
foreach ([['number'=>'8.4'],['sourceRoundPlaces'=>2],['sourceCheck'=>[]],['prompt'=>'Round 8.34 to 1 decimal place.']] as $change) {
    $edited=$change+$direct;
    stemStudioRecordCheck($edited,'fields');
    roundedCheck(empty($edited['verified']) && !stemStudioCheckableFields($edited),'Stale rounding evidence survived a fresh seal');
}
$teacher=['type'=>'number','prompt'=>$prompt,'number'=>'8.3','points'=>1,'tolerance'=>'0.1','approved'=>true];
$teacher=stemStudioNormalizeDraft(['questions'=>[$teacher]])['questions'][0];
roundedCheck(!isset($teacher['sourceRoundPlaces']) && $teacher['tolerance']==='0.1','Altered teacher settings');
roundedGrade($teacher,['8.34'],[1]);
echo $checks." exact rounded value checks passed\n";
