<?php
// The reviewer says "matches" and gives the expected printed direction.
// Its own evidence can still put the exercise outside that direction.
if (PHP_SAPI!=='cli') exit(2);
define('SIM_NAME','figuregrid');
require __DIR__.'/sim_engine.php';
require_once __DIR__.'/../includes/stemstudio.php';
require_once __DIR__.'/../includes/stemstudioauthor.php';
require_once __DIR__.'/../includes/stemstudioconversion.php';
require_once __DIR__.'/../includes/stemstudioimportstatus.php';
$CFG['GEN']['filesigsecret']=[random_bytes(32)];

$direction='The two angles form a right angle.';
$row=['label'=>'3','directions'=>$direction,'kind'=>'none'];
$check=['matches'=>true,'clean'=>true,'supported'=>true,
    'angleSource'=>['label'=>'3','scope'=>'group','basis'=>'printed','direction'=>$direction]];
$base=['worksheetImport'=>true,'type'=>'number','title'=>'Question 3','sourcePage'=>1,'points'=>1,
    'prompt'=>$direction.' Find angle x.','number'=>'57','tolerance'=>'0',
    'diagram'=>['id'=>'cell-diagram','alt'=>'Two adjacent angles'],
    'sourceCheck'=>['version'=>1,'pageHash'=>str_repeat('b',64)]];
$cases=[
    'The heading applies only to #1 and #2.'=>false,
    'The heading applies only to Q1–Q2.'=>false,
    'Only nos. 1–2 have the stated property.'=>false,
    'The heading applies only to numbers 1 and 2.'=>false,
    'This direction applies to 1–2 only.'=>false,
    'The heading applies to Ex. 1 and 2 only.'=>false,
    'Question 3 is next to the direction for exercises 1–2.'=>false,
    'Q3 is directly beneath the heading for questions 4 through 6.'=>false,
    'The printed condition is for examples 1 and 2 only.'=>false,
    'Questions 1–5 skip question 3.'=>false,
    'This applies to exercises 1–5, omitting 3.'=>false,
    'Questions 1–5, with the exception of 3.'=>false,
    'The heading does not include Question 3.'=>false,
    'Q3 is excluded from this heading.'=>false,
    'Q3 has no printed direction.'=>false,
    'Question 3 is not in the listed range.'=>false,
    'Question 3 is not part of this group.'=>false,
    'Question 3 has no right angle symbol and lacks a premise.'=>false,
    'Questions 1–5, even numbers only.'=>false,
    'The printed condition applies to even-numbered questions 1–5.'=>false,
    'The direction is printed for Q3b only.'=>false,
    'The heading explicitly applies to exercises 1–3.'=>true,
    'The heading explicitly covers questions 1, 2 and 3.'=>true,
    'The heading explicitly covers exercises (1), (2), and (3).'=>true,
    'The heading explicitly covers Q1, Q2, and Q3.'=>true,
    'The heading applies to #1 & #3.'=>true,
    'The heading applies to Q. 1 through Q. 3.'=>true,
    'Question 3 is included in the direction for Q1–Q5.'=>true,
    'The heading applies to odd questions 1–5.'=>true,
    'For example, Q3 is under this direction. No labels or numbers are omitted.'=>true,
    'For #3, 33° and x fill the angle described in the direction.'=>true,
    'At Q3, 33.5 degrees and x appear under the printed heading.'=>true,
    'The printed condition and the two adjacent angles agree.'=>true,
];
foreach ($cases as $evidence=>$allow) {
    $q=$base;
    if (stemStudioApplyAngleAudit($q,$row,$check+compact('evidence'))!==$allow ||
        isset($q['sourceCheck']['angleBasis'])!==$allow || (!$allow && empty($q['sourceWarning'])))
        throw new LogicException('Angle scope audit: '.$evidence);
    // Even a fresh independent answer check must not supply the missing source.
    stemStudioRecordCheck($q,'blind');
    $draft=json_decode(json_encode(['questions'=>[$q]],JSON_THROW_ON_ERROR),true,32,JSON_THROW_ON_ERROR);
    $normal=stemStudioNormalizeDraft($draft);
    $latest=stemStudioLatestImport(['state'=>'ready','draft'=>$draft],null)['conversion']['draft'];
    foreach ([$draft,$normal,$latest] as $stage) {
        $item=$stage['questions'][0];
        if (!empty($item['verified'])!==$allow || !empty($item['approved']) || $item['number']!=='57' ||
            $item['prompt']!==$base['prompt']) throw new LogicException('Angle scope on reopen: '.$evidence);
    }
    $result=stemStudioCheckDraft($DBH,$normal,true)[0];
    if (!isset($result['error'])!==$allow) throw new LogicException('Native assignment check: '.$evidence);
}
// A confirmed square is independent of a printed direction.
$settings=['kind'=>'right','givens'=>[33],'variable'=>'x','position'=>1,'start'=>0,'clockwise'=>false,'evidence'=>'square'];
$square=['worksheetImport'=>true,'prompt'=>'Find angle x.','type'=>'essay',
    'responseLayout'=>['owner'=>0,'fields'=>[['kind'=>'value','box'=>[]]]]];
$square['diagram']=stemStudioInventoryAngles($settings,$square)+['id'=>'cell-diagram'];
$row=['label'=>'3','kind'=>'angles','settings'=>json_encode($settings,JSON_THROW_ON_ERROR)];
$check['angleSource']=['label'=>'3','scope'=>'item','basis'=>'square','direction'=>''];
foreach (['No heading is needed. The square spans both angles at Q3.'=>'square',
    'Q3 has no marked right angle.'=>null] as $evidence=>$expected) {
    if (stemStudioAngleBasis($square,$row,$check+compact('evidence'))!==$expected)
        throw new LogicException('Square evidence: '.$evidence);
}
echo count($cases)." angle source evidence roundtrips and two square checks passed.\n";
