<?php
if (PHP_SAPI!=='cli') exit(2);
// Real native scoring and explicit local checks. No input records, provider access or persisted questions.
define('SIM_NAME','figuregrid');
require __DIR__.'/sim_engine.php';
require_once __DIR__.'/../includes/stemstudiotrial.php';
require_once __DIR__.'/../includes/stemstudioconversion.php';
$CFG['GEN']['filesigsecret']=[random_bytes(32)];
$n=0;
function contract(bool $ok,string $why): void {
    global $n;
    if (!$ok) throw new LogicException($why);
    $n++;
}
function inventoryFixture(string $prompt,string $kind,array $box=[]): array {
    $row=['label'=>'3','directions'=>'','prompt'=>$prompt,'kind'=>'none','parts'=>[],
        'settings'=>'','owner'=>0,'box'=>[],'responses'=>[['kind'=>$kind,'box'=>$box]]];
    $q=stemStudioInventoryQuestion($row,4,'Private origin',null);
    $q['sourceCheck']=['version'=>1,'pageHash'=>str_repeat('1',64)];
    if ($box) {
        $q['diagram']=['id'=>'cell-diagram','alt'=>'Cell'];
        $q['responseLayout']['figureBox']=[100,100,900,900];
    }
    return $q;
}
foreach (['Speed ___ m/s'=>'m/s','Acceleration ___ m/s²'=>'m/s²','Volume [blank] cm³'=>'cm³',
    'Temperature ___ °C'=>'°C','Angle ___°'=>'°','Mass ___ kg'=>'kg','Rate ___%'=>'%'] as $line=>$unit)
    contract(stemStudioPrintedRequirements($line)===['printedUnit'=>$unit],'Printed unit '.$unit);
foreach (['two decimal places'=>['decimalPlaces'=>2],'12 s.f.'=>['significantFigures'=>12],
    '3 significant figures'=>['significantFigures'=>3],'1 d.p.'=>['decimalPlaces'=>1],
    'absolute tolerance of 0.25'=>['absoluteTolerance'=>'0.25'],'in scientific notation'=>['notation'=>'scientific'],
    'include the SI unit'=>['supplyUnits'=>true],'show all work'=>['work'=>true]] as $line=>$expect) {
    contract(stemStudioPrintedRequirements($line)===$expect,'Requested notation '.$line);
    contract(!stemStudioBareNumberAllowed($line),'Bare numeric bypass '.$line);
}
contract(stemStudioPrintedRequirements('Speed ___ to the nearest 0.5.')===[],'Prose cannot be a unit');
contract(stemStudioPrintedRequirements('Speed ___ m/s. Do not include units.')===['printedUnit'=>'m/s'],'Already printed unit');
contract(stemStudioPrintedRequirements('The error decreased by 0.05.')===[],'Unrequested tolerance');
$single=inventoryFixture('Identify the indicated cell structure ___','label',[180,240,420,400]);
$request=stemStudioKeyRequest($single,5);
contract($request['response']===['field'=>1,'kind'=>'label','figureBlank'=>[100,175,400,375]],'Uncropped position');
$q=$single;
stemStudioApplySingleResponse($q,'label','Nucleus');
contract($q['type']==='string' && $q['blankanswer']==='Nucleus','Single label key');
contract($q['pin']==['x'=>25,'y'=>27.5,'width'=>30] && !$q['verified'] && !isset($q['sourceCheck']),'Pin geometry and review');
$html=stemStudioCheckDraft($DBH,['questions'=>[['approved'=>true]+$q]],true)[0]['html']??'';
contract(substr_count($html,'studio-answer-pin')===1 && !str_contains($html,'Nucleus'),'Pinned field or private answer');
foreach (['Nucleus'=>1,'Wall'=>0,''=>0] as $typed=>$expected) {
    $trial=stemStudioTrial($DBH,$q,['qn0'=>(string)$typed],true);
    contract($trial['parts'][0]['credit']==$expected,'Single diagram score');
}
foreach (['value','written','label','drawing'] as $kind) {
    $d=['questions'=>[inventoryFixture('Use the given information. Result ___',$kind)],'reviewNotes'=>''];
    $q=$d['questions'][0];
    stemStudioApplySingleResponse($q,'number','12');
    contract($q['type']===($kind==='value'?'number':'essay'),'Inferred numeric grade for '.$kind);
    if ($kind==='value') {
        contract($q['tolerance']==='0' && $q['number']==='12','Missing zero tolerance');
        contract(stemStudioTrial($DBH,$q,['qn0'=>'12.001'],true)['parts'][0]['credit']===0.0,'Default tolerance leaked');
        $number=$q;
    }
}
$label=inventoryFixture('Name this chemical element. Write its chemical symbol ___','label');
stemStudioApplySingleResponse($label,'label','Co');
contract($label['type']==='string' && $label['casesensitive'],'Chemical symbol case');
contract(stemStudioTrial($DBH,$label,['qn0'=>'CO'],true)['parts'][0]['credit']===0.0,'Different chemical symbol accepted');
foreach ([['000','-0.000',false],['12.00','+12',false],['1.000000000000001','1.000000000000002',true],
    ['0','-1',true],['−9.5','-9.50',false]] as [$x,$y,$bad])
    contract(stemStudioFieldContradicts(['type'=>'number','answer'=>$x],$y)===$bad,'Decimal comparison');
$prompts=['a. 7 + 5 = ___','b. -3 × 4 = ___','c. 0 ÷ 2 = ___','d. 7 − 3 = ___'];
$fields=array_fill(0,4,['kind'=>'value','box'=>[]]);
$base=stemStudioInventoryQuestion(['label'=>'5','prompt'=>'Calculate each.','directions'=>'','kind'=>'none','owner'=>0,
    'box'=>[],'settings'=>'','parts'=>$prompts,'responses'=>$fields],1,'Arithmetic',null);
$base['sourceCheck']=['version'=>1,'pageHash'=>str_repeat('a',64)];
$arithmetic=$base;
contract(stemStudioFillArithmeticFields($arithmetic) && $arithmetic['verified'],'Eligible arithmetic batch');
contract(array_column($arithmetic['parts'],'number')===['12','-12','0','4'],'Exact results');
contract(stemStudioCheckableFields($arithmetic)!==null && stemStudioProposedKey($arithmetic)!==null,'Missing local audit');
$attempt=stemStudioTrial($DBH,$arithmetic,['qn1000'=>'12','qn1001'=>'12','qn1002'=>'0','qn1003'=>'4'],true);
contract(array_column($attempt['parts'],'credit')===[1.0,0.0,1.0,1.0],'Independent scoring');
$changed=$arithmetic;
$changed['parts'][1]['number']='12';
contract(!stemStudioVerification($changed) && !stemStudioCheckableFields($changed),'Local error overruled');
foreach (['reference','partial','mixed','text','unchecked','art','scale','dup','noninteger','missing','teacher'] as $case) {
    $q=$base;
    if ($case==='reference') $q['referenceKey']='provided';
    if ($case==='partial') $q['parts'][0]['referenceKey']='12';
    if ($case==='mixed') $q['responseLayout']['fields'][0]['kind']='label';
    if ($case==='text') $q['prompt']='Multiply every answer by 2.';
    if ($case==='unchecked') unset($q['sourceCheck']);
    if ($case==='art') $q['diagram']=['id'=>'cell-diagram'];
    if ($case==='scale') $q['parts'][1]['prompt']='b. 2 x 3 cm';
    if ($case==='dup') $q['parts'][1]['prompt']='a. 2 + 3';
    if ($case==='noninteger') $q['parts'][3]['prompt']='d. 1 ÷ 3';
    if ($case==='missing') $q['parts'][3]['prompt']='d. 0 ÷ 0';
    if ($case==='teacher') $q['approved']=true;
    $original=$q;
    contract(!stemStudioFillArithmeticFields($q) && $q===$original,'Unsafe local shortcut '.$case);
}
echo "$n format, source, arithmetic, individual answer and native grading checks passed\n";
