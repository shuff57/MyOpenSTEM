<?php
// Synthetic inventory and signed draft checks. No provider or gradebook.
if (PHP_SAPI!=='cli') exit(2);
define('SIM_NAME','units');
require __DIR__.'/sim_engine.php';
require_once __DIR__.'/../includes/stemstudiotrial.php';
require_once __DIR__.'/../includes/stemstudioconversion.php';
$CFG['GEN']['filesigsecret']=[random_bytes(32)];
$checks=0;
function directionCheck(bool $ok,string $why): void {
    global $checks;
    if (!$ok) throw new RuntimeException($why);
    ++$checks;
}
$base=['label'=>'1','directions'=>'','kind'=>'none','owner'=>0,'settings'=>'','box'=>[],
    'parts'=>[],'responses'=>[['kind'=>'value','box'=>[]]]];
foreach ([
    'Type the units after each answer.', 'Type N after the number.', 'Add units to each answer.',
    'Add “N” after each answer.', 'Each answer must be followed by N.', 'End your answer with N.',
    'Each result must be followed by the correct SI unit.', 'Use SI units. Add units to each answer.',
    'Type the correct unit symbol.', 'Enter numbers only. Type units after each answer.',
    'Write N immediately after your answer.', 'Place the symbol N directly after each answer.',
    'Type “kg m/s” next to the number.', 'Append kg·m/s² to your final result.',
    'Include N·m with your answer.', 'Write kg ⋅ m / s^2 right after the number.',
    'Each answer must be immediately followed by N.', 'End each result with kg m s⁻¹.',
    'Put newtons after each number.', 'Write your answer followed by kg·m/s.',
    'Include N after each of your numeric results.',
] as $direction) {
    $text=$direction.' F = ___ N';
    $q=stemStudioInventoryQuestion(['prompt'=>$text]+$base,1,'Forces',null);
    $request=stemStudioKeyRequest($q,0);
    directionCheck($request['response']['format']===['printedUnit'=>'N','supplyUnits'=>true] &&
        !stemStudioBareNumberAllowed($text),'Lost an explicit unit requirement: '.$direction);
    stemStudioApplySingleResponse($q,'number','6');
    directionCheck($q['type']==='essay' && $q['referenceKey']==='6' && !stemStudioCheckableFields($q) &&
        stemStudioTrial($DBH,$q,['qn0'=>'6 N'],true)['parts'][0]['credit']===null,
        'A bare reply narrowed a written response: '.$direction);

    // A historical check must not validate an incompatible automatic field.
    $old=['worksheetImport'=>true,'type'=>'number','number'=>'6','points'=>1,'tolerance'=>'0','prompt'=>$text];
    stemStudioRecordCheck($old,'blind');
    $saved=stemStudioNormalizeDraft(['questions'=>[$old]])['questions'][0];
    directionCheck(!empty($saved['answerSeal']) && !$saved['verified'] && !stemStudioVerification($saved) &&
        isset(stemStudioCheckDraft($DBH,['questions'=>[$saved]],true)[0]['error']),
        'The historical check bypassed unit review: '.$direction);
}
directionCheck(stemStudioUnitInstruction('Enter numbers only. Type units after each answer.')==='conflict',
    'A prohibition cannot cancel a positive instruction');
foreach ([
    ['A mass of 5 kg accelerates at 3 m/s². Type N immediately after your answer. Net force = ___','15','15 N'],
    ['A cart of mass 5 kg moves at 12 m/s. Write kg·m/s after the number. Momentum = ___','60','60 kg·m/s'],
] as [$text,$key,$answer]) {
    $q=stemStudioInventoryQuestion(['prompt'=>$text]+$base,1,'Motion',null);
    directionCheck(stemStudioKeyRequest($q,0)['response']['format']===['supplyUnits'=>true],
        'The writer was not told to supply a suffix');
    stemStudioApplySingleResponse($q,'number',$key);
    directionCheck($q['type']==='essay' && $q['referenceKey']===$key && !stemStudioCheckableFields($q) &&
        isset(stemStudioCheckDraft($DBH,['questions'=>[$q]],true)[0]['error']),
        'An incomplete key passed review');
    foreach ([$key,$answer] as $value)
        directionCheck(stemStudioTrial($DBH,$q,['qn0'=>$value],true)['parts'][0]['credit']===null,
            'An unresolved response must not be automatically scored');
}
foreach (['Do not type the units.', 'Never add N after your answer.', 'Do not end your answer with N.',
    'Your answer must not be followed by N.', 'Numbers only.', 'Use SI units.',
    'Do not write N immediately after your answer.', 'Never add kg m/s after the number.'] as $direction) {
    $text=$direction.' F = [blank] N';
    directionCheck(stemStudioPrintedRequirements($text)===['printedUnit'=>'N'] &&
        stemStudioBareNumberAllowed($text),'A printed or excluded unit became mandatory: '.$direction);
}
foreach (['You may type units.', 'You may add N after each answer.', 'You may type N·m after the number.'] as $direction) {
    directionCheck(stemStudioUnitInstruction($direction)==='optional' &&
        !isset(stemStudioPrintedRequirements($direction)['supplyUnits']) && !stemStudioBareNumberAllowed($direction),
        'Optional units require both forms: '.$direction);
}
foreach (['N·m','kg·m/s²','kg m/s','kg m/s^2'] as $unit) {
    $text='Use SI units. Result = ___ '.$unit;
    directionCheck(stemStudioPrintedRequirements($text)===['printedUnit'=>$unit] &&
        stemStudioBareNumberAllowed($text),'The worksheet already supplied the unit: '.$unit);
}
// The general charge/notation safeguard can still hold a superscript minus.
directionCheck(stemStudioPrintedRequirements('Use SI units. Result = ___ kg m s⁻¹')===['printedUnit'=>'kg m s⁻¹'],
    'The printed negative exponent was mistaken for a required suffix');
foreach ([
    'Let N = 4. Add N to both sides of x − N = 5. x = ___',
    'Let m = 3. Add m to 7. Sum = ___',
    'A 5 kg cart has momentum 60 kg·m/s. Find its speed. v = ___ m/s',
    'A motor produces 3 N·m of torque. How many motors produce 15 N·m? ___',
    'Add 3 N to 8 N. F = ___ N',
    'Write n after solving n + 5 = 9. n = ___',
] as $text) {
    directionCheck(!isset(stemStudioPrintedRequirements($text)['supplyUnits']) &&
        stemStudioBareNumberAllowed($text),'Arithmetic or narrative became a suffix instruction: '.$text);
}
foreach (['A yes/no question follows. F = ___','Speed = ___ km/h','Time = ___ min','F = ___'] as $text) {
    $text='Use SI units. '.$text;
    directionCheck(!stemStudioBareNumberAllowed($text) && !empty(stemStudioPrintedRequirements($text)['supplyUnits']),
        'Missing or incompatible SI suffix: '.$text);
}
$choice='Use SI units. Is it greater? Yes / No';
directionCheck(stemStudioUnitInstruction($choice)==='' && stemStudioPrintedRequirements($choice)===[] &&
    !stemStudioBareNumberAllowed($choice),'Only a label can use the binary choice exception');

// Confirm the writer and subsequent field check see identical unit requests.
$parts=['Displacement = ___ m','Speed = ___ m/s','Does the cart speed up? Yes / No'];
$q=stemStudioInventoryQuestion(['directions'=>'The grid is marked in steps of 1. Use SI units.',
    'prompt'=>'Read the motion data.','parts'=>$parts,
    'responses'=>array_map(fn($kind)=>['kind'=>$kind,'box'=>[]],['value','value','label'])]+$base,
    1,'Motion',null);
$request=stemStudioKeyRequest($q,0)['requestedFields'];
directionCheck(array_column($request,'format')===[['printedUnit'=>'m'],['printedUnit'=>'m/s']] &&
    !isset($request[2]['format']),'The section heading leaked into the answer formats');
stemStudioApplyFieldKeys($q,['type'=>'multipart','answer'=>'','fields'=>[
    ['field'=>3,'type'=>'label','answer'=>'Yes'],['field'=>2,'type'=>'number','answer'=>'4'],
    ['field'=>1,'type'=>'number','answer'=>'8']]],$request);
directionCheck(array_column($q['parts'],'type')===['number','number','string'] &&
    stemStudioFieldRequests($q)===$request && count(stemStudioCheckableFields($q)??[])===3,
    'An SI suffix or the grid interval changed a neighboring field');
stemStudioRecordCheck($q,'fields');
directionCheck($q['verified'] && !isset(stemStudioCheckDraft($DBH,['questions'=>[$q]],true)[0]['error']),
    'A checked numeric and binary question could not compile');
$compiled=stemStudioCompileQuestion($q,true);
foreach ([['8.0','4','Yes',[1.,1.,1.]],['4','4','Yes',[0.,1.,1.]],['8','4 m/s','No',[1.,0.,0.]]] as [$x,$v,$choice,$want]) {
    $responses=['qn1000'=>$x,'qn1001'=>$v,'qn1002'=>$choice];
    $trial=stemStudioTrial($DBH,$q,$responses,true);
    $_POST=$responses;
    $grade=stemStudioStandalone($DBH,$compiled,7,true)->scoreQuestion(0);
    $_POST=[];
    directionCheck(empty($grade['errors']) && array_map('floatval',$grade['raw'])===$want &&
        array_column($trial['parts'],'credit')===$want,'Teacher and student grades must agree per field');
}
echo "$checks unit directions, verification and independent scoring checks passed\n";
