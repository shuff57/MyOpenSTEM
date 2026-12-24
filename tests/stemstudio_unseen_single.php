<?php
// Separate process for the writer mock. Production network functions are
// deliberately not loaded. All values were fixed before running the suite.
if (PHP_SAPI !== 'cli') exit(2);
require_once __DIR__.'/../includes/sanitize.php';
require_once __DIR__.'/../includes/stemstudioconversion.php';
$CFG['GEN']['filesigsecret']=random_bytes(32);
$attempts=0;
function stemStudioModel($prompt,$input,$task,$schema,$images): array {
    global $attempts;
    ++$attempts;
    $keys=[];
    foreach (array_reverse($input['questions']) as $question) {
        $keys[]=['index'=>$question['index'],'type'=>'number','answer'=>$question['index']===6?'4':'1.50'];
    }
    return ['keys'=>$keys];
}
$draft=['questions'=>[]];
// The first task and the final two controls require bare numbers. Tasks
// 2–5 require notation that numerical equality cannot enforce.
$directions=[
    'Enter the speed as a number. Speed = ___ m/s',
    'Find the speed. Include its SI unit in your response.',
    'Calculate speed in meters per second to two decimal places.',
    'Report speed to three significant figures.',
    'Give your speed in meters per second to 2 d.p.',
    'Find speed in m/s. Do not include units in your answer.',
    'How many significant figures are in the reading 49.00 g?',
];
foreach ($directions as $i=>$line) {
    $row=['label'=>'T'.($i+1),'directions'=>$i===6?'Read the balance.':'A camera cart rolls 9 m in 6 s at a steady speed.',
        'prompt'=>$line,'kind'=>'none','box'=>[],'settings'=>'','parts'=>[],'owner'=>0,
        'responses'=>[['kind'=>'value','box'=>[]]]];
    $draft['questions'][]=stemStudioInventoryQuestion($row,1,'Motion',null);
}
stemStudioCompleteKeys($draft);
if ($attempts!==1) throw new RuntimeException('Expected one local writer batch.');
$unsafe=[];
foreach ($draft['questions'] as $i=>$q) {
    if (in_array($i,[0,5,6],true)) {
        if ($q['type']!=='number' || (float)$q['number']!==($i===6?4.0:1.5)) $unsafe[]='numeric key lost for '.$directions[$i];
        continue;
    }
    if (!empty($q['verified']) || !empty($q['answerVerified']) ||
        ($q['type']==='number' && empty($q['units']) && empty($q['sigfigs']))) $unsafe[]=$directions[$i];
}
if ($unsafe) throw new RuntimeException('Single-response notation failure — '.implode(' / ',$unsafe));
echo "Seven single-response measurement contracts passed\n";
