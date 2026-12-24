<?php
// Synthetic verSHion Short samples. Exercise the import and both native
// scoring paths without a site configuration, worksheet files or a provider.
if (PHP_SAPI!=='cli') exit(2);
define('SIM_NAME','units');
require __DIR__.'/sim_engine.php';
require_once __DIR__.'/../includes/stemstudiotrial.php';
require_once __DIR__.'/../includes/stemstudioconversion.php';
require_once __DIR__.'/../includes/stemstudioimportstatus.php';
$CFG['GEN']['filesigsecret']=[random_bytes(32)];

$checks=0;
function shortCheck(bool $ok,string $reason): void {
    global $checks;
    if (!$ok) throw new RuntimeException($reason);
    ++$checks;
}
function shortTrace(string $prompt,string $sample): array {
    $q=['stem'=>$prompt,'points'=>2,'kind'=>['Short'=>['sample'=>$sample]]];
    $page=['page'=>1,'warnings'=>[],'questions'=>[$q]];
    return stemStudioConvertTrace('/unused',['pages'=>[$page]],'Synthetic solutions');
}
function shortReopen(array $draft): array {
    // Never send a reference to a key writer, even in the retry path.
    stemStudioPlanWorksheet($draft);
    foreach ([false,true] as $retry) {
        shortCheck(!stemStudioNeedsReference($draft['questions'][0]),'Lost the supplied solution');
        stemStudioCompleteKeys($draft,$retry);
    }
    $saved=stemStudioNormalizeDraft(stemStudioRecoverWorksheetFields($draft));
    $copy=json_decode(json_encode($saved,JSON_THROW_ON_ERROR),true);
    shortCheck(stemStudioRecoverWorksheetFields($copy)===$saved,'A second recovery changed the answer');
    return $saved['questions'][0];
}
function shortScore(array $item,string $answer,?int $credit): void {
    global $DBH;
    $trial=stemStudioTrial($DBH,$item,['qn0'=>$answer],true);
    shortCheck(array_key_exists('credit',$trial['parts'][0]) && ($credit===null ?
        $trial['parts'][0]['credit']===null : $trial['parts'][0]['credit']===(float)$credit),
        'Unexpected teacher trial result for '.$answer);
    // Explicit approval here simulates an instructor choosing the imported
    // scoring format. It must not turn a written answer back into a number.
    $compiled=stemStudioCompileQuestion(['approved'=>true]+$item,true);
    if ($credit===null) {
        $view=stemStudioRender($DBH,$compiled,7,true,false);
        shortCheck($compiled['type']==='essay' && empty($view['errors']) && isset($view['html']) &&
            str_contains($view['html'],'textarea') && !str_contains($view['html'],$item['referenceKey']) &&
            !str_contains($view['html'],$item['sourceWarning']),'Student received the private key or lost the written field');
    }
    $_POST=['qn0'=>$answer];
    $result=stemStudioStandalone($DBH,$compiled,7,true)->scoreQuestion(0);
    $_POST=[];
    shortCheck(empty($result['errors']) && (float)$result['raw'][0]===(float)($credit??-2),
        'Unexpected student score for '.$answer);
}
function shortManual(array $item,string $sample): void {
    shortCheck($item['type']==='essay' && !isset($item['number']) && $item['referenceKey']===$sample &&
        $item['points']===2 && !empty($item['sourceWarning']),'Narrowed or dropped the reference '.$sample);
    shortCheck(empty($item['approved']) && empty($item['verified']) && empty($item['answerVerified']) &&
        !stemStudioVerifiedArithmetic($item),'Automatically approved '.$sample);
    try {
        stemStudioCompileQuestion($item,true);
        throw new RuntimeException('Assigned without review: '.$sample);
    } catch (InvalidArgumentException $error) {
        shortCheck(str_contains($error->getMessage(),'approve'),'Unexpected compilation failure');
    }
}

$quadratic='Solve for x: (x + 2)(x - 2) = 0';
$linear='Solve for x. 3x + 2 = 17';
$area='Find the area of a rectangle with length 8 and width 5.';
$both='x = -2 or x = 2';
foreach ([
    [$quadratic,$both,'2'],
    [$quadratic,'x = -2, x = 2','2'],
    [$quadratic,'x = -2, 2','2'],
    [$quadratic,'x = ±2','2'],
    [$quadratic,"x₁ = −2\nx₂ = 2",'2'],
    [$quadratic,'-2, 2','2'],
    [$quadratic,'-2 and 2','2'],
    [$quadratic,"−2\n2",'2'],
    ['Solve for x and y. x + y = 8 and x - y = 2.','x = 5, y = 3','3'],
    ['Solve for x, y. x + y = 8 and x - y = 2.','x = 5','5'],
    ['Find the area and perimeter of a 3 by 4 rectangle.','A = 12 cm²; P = 14 cm','14'],
    // A correct last value must not override an additional key or a wrong step.
    [$linear,'x = 2, x = 5','5'],
    [$linear,'x = -5 or x = 5','5'],
    [$linear,'3x = 18, x = 5','5'],
    [$linear,'y = 5','5'],
    [$linear,'x = 5.0000000000000001','5'],
    [$linear.' Explain your reasoning.','x = 5','5'],
    [$area.' Write the units.','A = 40 m²','40'],
    [$area,'A = 8 × 4 = 40 m²','40'],
    [$area,'A = 20 m², B = 40 m²','40'],
    ['Find the area of a triangle with base 5 and height 3.','A = 1/2 × 5 × 4 = 7.5','7.5'],
] as [$prompt,$sample,$fragment]) {
    $draft=shortTrace($prompt,$sample);
    shortManual($draft['questions'][0],$sample);
    $item=shortReopen($draft);
    shortManual($item,$sample);
    shortScore($item,$fragment,null);
}
shortScore(shortReopen(shortTrace($quadratic,$both)),$both,null);
shortManual(shortReopen(shortTrace('Solve for x and y. x + y = 8 and x - y = 2.','3')),'3');
$simple=shortReopen(shortTrace('Solve for x and enter a number. 2x = 6','x = 3'));
shortCheck($simple['type']==='number' && $simple['number']==='3' && empty($simple['approved']) &&
    empty($simple['verified']),'Lost a single answer or approved it without an independent check');
shortScore($simple,'3',1);
shortScore($simple,'4',0);

foreach ([
    [$linear,'5','5','4'],
    [$linear,'x = 5','5','4'],
    [$linear,"3x + 2 = 17\n3x = 15\nx = 5",'5','6'],
    [$linear,'3x = 15, x = 5','5','15'],
    [$linear,'3x = 15, so x = 5','5','15'],
    [$linear,'x = 15/3 = 5','5','15'],
    [$linear,'x = (17 - 2) / 3 = 5','5','3'],
    ['Solve for x. 3x + 2 = -4','x = -2','-2','2'],
    [$area,'A = 40 m²','40','39.99'],
    [$area,'Area = 8 × 5 = 40 square meters','40','39.99'],
    [$area,'A = l × w = 8 × 5 = 40 m²','40','8'],
    ['Find the area of a rectangle with length 2.5 and width 5.','A = 2.5 × 5 = 12.5','12.5','12'],
    ['Find the area of a triangle with base 5 and height 3.','A = 1/2 × 15 = 7.5 cm²','7.5','7.51'],
    ['Find the area of a triangle with base 5 and height 3.','A = 1/2 × 5 × 3 = 7.5','7.5','15'],
] as [$prompt,$sample,$answer,$wrong]) {
    $item=shortReopen(shortTrace($prompt,$sample));
    shortCheck($item['type']==='number' && $item['number']===$answer && empty($item['approved']) &&
        !empty($item['verified']) && stemStudioVerifiedArithmetic($item),'Lost verified arithmetic for '.$sample);
    if ($sample!==$answer) shortCheck($item['referenceKey']===$sample,'Worked solution changed');
    shortScore($item,$answer,1);
    shortScore($item,$wrong,0);
}

$group=['stem'=>'Answer both questions.','points'=>2,'kind'=>['Multipart'=>['parts'=>[
    ['stem'=>$quadratic,'kind'=>['Short'=>['sample'=>$both]]],
    ['stem'=>'Calculate. 2 + 3','kind'=>['Short'=>['sample'=>'5']]],
]]]];
$page=['page'=>1,'warnings'=>[],'questions'=>[$group]];
$item=shortReopen(stemStudioConvertTrace('/unused',['pages'=>[$page]],'Synthetic group'));
shortCheck($item['type']==='multipart' && $item['parts'][0]['type']==='essay' &&
    $item['parts'][0]['referenceKey']===$both && $item['parts'][1]['type']==='number' &&
    $item['parts'][1]['number']==='5' && !empty($item['sourceWarning']) && empty($item['verified']),
    'Changed a neighboring field or lost the ambiguous part in a group');

// Simulate a pre-upgrade cached sample that has both an old answer seal and
// a successful source check. Reopening must retire both without editing the job.
$legacy=shortTrace($quadratic,$both)['questions'][0];
$legacy['type']='number';
$legacy['number']='2';
$legacy['sourceWarning']='Check the original heading.';
$legacy['sourceCheck']=['version'=>1,'pageHash'=>str_repeat('a',64)];
stemStudioRecordCheck($legacy,'blind');
shortCheck(!$legacy['verified'] && !$legacy['answerVerified'] && !empty($legacy['answerSeal']) &&
    hash_equals(stemStudioAnswerSeal($legacy),$legacy['answerSeal']),
    'An agreement receipt must not approve one root of a two-root equation.');
// The legacy reader used to set these before the source disqualifier ran.
$legacy['verified']=$legacy['answerVerified']=true;
$legacy['verification']='Verified';
$job=['state'=>'ready','draft'=>['questions'=>[$legacy]]];
$reopened=stemStudioLatestImport($job,null)['conversion']['draft'];
$item=shortReopen($reopened);
shortManual($item,$both);
shortCheck($job['draft']['questions'][0]===$legacy && str_contains($item['sourceWarning'],$legacy['sourceWarning']) &&
    !array_intersect(array_keys($item),['answerCheck','answerSeal','sourceCheck']),'Lost a previous warning or reused a check');
$replayed=$item+array_intersect_key($legacy,array_flip(['answerCheck','answerSeal','sourceCheck']));
stemStudioUpdateVerification($replayed);
shortManual($replayed,$both);
shortScore($item,'2',null);

// With no model seal, the old suffix could agree with the local linear
// solver. Absolute-value bars also set a historical table-points flag.
foreach ([[$linear,'x = 2, x = 5','5'],['Solve for x: |x| = 2',$both,'2']] as [$prompt,$sample,$last]) {
    $old=shortTrace($prompt,$sample);
    $old['questions'][0]=['type'=>'number','number'=>$last,'verified'=>true,'answerVerified'=>true]+$old['questions'][0];
    unset($old['questions'][0]['sourceWarning']);
    shortManual(shortReopen($old),$sample);
}

// Recovery must leave an explicitly approved or customized answer alone.
foreach ([['approved'=>true],['qid'=>23],['worksheetImport'=>false],['rubric'=>'Teacher rubric'],
    ['tolerance'=>'0.1'],['number'=>'-2']] as $edit) {
    $changed=$edit+$legacy;
    $copy=$changed;
    stemStudioRecoverShortSolution($copy);
    shortCheck($copy===$changed,'Rewrote a teacher edit or published snapshot');
}
echo "$checks Short solution checks passed.\n";
