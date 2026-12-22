<?php
// Supplied samples and answer-writer fields must follow the same directions.
// Synthetic traces, SQLite memory and the real teacher preview scorer only.
if (PHP_SAPI!=='cli') exit(2);
define('SIM_NAME','figurepoints');
require __DIR__.'/sim_engine.php';
require_once __DIR__.'/../includes/stemstudiotrial.php';
require_once __DIR__.'/../includes/stemstudioconversion.php';
$CFG['GEN']['filesigsecret']=[random_bytes(32)];
$checks=0;
function measurementCheck(bool $ok,string $why): void {
    global $checks;
    ++$checks;
    if (!$ok) throw new RuntimeException($why);
}
function measurementRecover(array $q): array {
    $d=stemStudioRecoverWorksheetFields(['questions'=>[$q]]);
    return $d['questions'][0];
}
function measurementImport(string $route,string $shared,string $first='a. Length AB',string $second='b. Length BC'): array {
    $parts=[$first,$second];
    $numbers=['5','12'];
    if ($route==='supplied') {
        $kind=['Multipart'=>['parts'=>array_map(static fn($s,$x)=>['stem'=>$s,'kind'=>['Short'=>['sample'=>$x]]],$parts,$numbers)]];
        $q=stemStudioConvertKind($shared,$kind,2)+['title'=>'Page 1 · 1','worksheetImport'=>true,'sourcePage'=>1];
    } else {
        $row=['label'=>'1','directions'=>$shared,'prompt'=>'Measure the two sides.','parts'=>$parts,'kind'=>'none','owner'=>0,
            'settings'=>'','box'=>[],'responses'=>[['kind'=>'value','box'=>[]],['kind'=>'value','box'=>[]]]];
        $q=stemStudioInventoryQuestion($row,1,'Practice',null);
        $keys=['type'=>'multipart','answer'=>'','fields'=>[
            ['field'=>2,'type'=>'number','answer'=>$numbers[1]],['field'=>1,'type'=>'number','answer'=>$numbers[0]]]];
        stemStudioApplyFieldKeys($q,$keys,stemStudioPendingFields($q));
    }
    $out=measurementRecover($q);
    measurementCheck($out===measurementRecover($out),'A repeat read changed this draft: '.$shared);
    measurementCheck(array_column($out['parts'],'prompt')===$parts && str_contains($out['prompt'],$shared),
        'A conversion lost an instruction: '.$shared);
    return $out;
}
function measurementScore(array $q,string $a,string $b): array {
    global $DBH;
    $q['approved']=true;
    return array_column(stemStudioTrial($DBH,$q,['qn1000'=>$a,'qn1001'=>$b],true)['parts'],'credit');
}

foreach (['supplied','inventory'] as $route) {
    foreach ([
        'Show your work. Give your answers in cm and include units.',
        'Include the correct SI unit for each length.',
        'Units are required.',
        'Write cm after each answer.',
        'Include “cm” after the number.',
        'Include cm.',
        'Append kg to each mass.',
        'All answers must have units.',
        'Each response needs units.',
        'Each result must end with cm.',
        'Show all your work.',
        'Explain your reasoning.',
        'Report each answer to two significant figures.',
        'Round each length to the nearest tenth.',
        'Write all results to two decimal places.',
    ] as $prompt) {
        $q=measurementImport($route,$prompt);
        measurementCheck(array_column($q['parts'],'type')===['essay','essay'] &&
            array_column($q['parts'],'referenceKey')===['5','12'] && !array_column($q['parts'],'number'),
            "$route lost the written requirement or changed the key: $prompt");
        measurementCheck(empty($q['verified']) && empty($q['approved']),"$route approved a bare key: $prompt");
        measurementCheck(measurementScore($q,'5','12')===[null,null] && measurementScore($q,'5 cm','12 cm')===[null,null],
            "$route automatically accepted or rejected a written answer: $prompt");
    }
    foreach (['Units are optional.','Units (optional).','Optional units.','Units are not required.','Enter answers with or without units.',
        'You may include the units.','Units may be omitted.'] as $prompt) {
        $q=measurementImport($route,$prompt);
        measurementCheck(str_contains($q['sourceWarning']??'','optional') && measurementScore($q,'5','12 cm')===[null,null],
            "$route should permit both forms without assigning a false zero: $prompt");
    }
    foreach (['Do not include units.','Do not write any units.','Don’t include the units.','Numbers only.',
        'Use cm. Omit the unit.','Enter answers without units.','No units.','Find the lengths in centimetres.',
        'Do not write cm after your number.','Do not include the degree symbol.','Enter a number without writing units.'] as $prompt) {
        $q=measurementImport($route,$prompt);
        measurementCheck(array_column($q['parts'],'type')===['number','number'] &&
            array_column($q['parts'],'number')===['5','12'] && empty($q['sourceWarning']),
            "$route lost the numeric grade: $prompt");
        measurementCheck(measurementScore($q,'5','12')==[1,1] && measurementScore($q,'5 cm','13')==[0,0],
            "$route disagrees with the native number scorer: $prompt");
    }
    foreach (['Enter only the number in the indicated units.','Enter a number only in the indicated units.',
        'Use the printed units. Enter numbers only in each box.','Write all answers as numbers only in the indicated units.'] as $printed) {
        $q=measurementImport($route,$printed,'a. Length AB = ___ cm','b. Length BC = ___ cm');
        measurementCheck(array_column($q['parts'],'type')===['number','number'] && empty($q['sourceWarning']),
            "A unit is already supplied: $printed");
    }
    $q=measurementImport($route,'Measure both sides.','a. Length AB. Include units.','b. Length BC = ___ cm');
    measurementCheck(array_column($q['parts'],'type')===['essay','number'] &&
        measurementScore($q,'5 cm','12')===[null,1.0],"$route applied one part's requirement to another");
    foreach ([
        ['Do not include units.','a. Length AB. Include units.'],
        ['Do not include units.','a. Length AB. Write cm after the number.'],
        ['Do not include units.','a. Length AB. Include cm.'],
        ['Numbers only.','a. Length AB. Units are optional.'],
        ['Give answers with units.','a. Length AB. Enter the number only.']
    ] as [$shared,$first]) {
        $q=measurementImport($route,$shared,$first);
        measurementCheck(str_contains($q['sourceWarning']??'','conflict') && $q['parts'][0]['type']==='essay' &&
            !isset($q['parts'][0]['number']) && empty($q['verified']),"$route missed a conflict: $shared $first");
    }
}
foreach (['Write the number of square units in this rectangle.','Enter a number for this unit rate.',
    'Use each unit square to determine the area.','Give the number of formula units.',
    'Enter the number in formula units.'] as $question) {
    measurementCheck(stemStudioBareNumberAllowed($question),'A counted quantity was mistaken for a suffix: '.$question);
}

// The lettered chemistry converter appends these instructions after
// validating each quantity. A second read must preserve the source check.
$chemistry=['type'=>'multipart','prompt'=>'Calculate the number of particles in each sample.',
    'points'=>2,'worksheetImport'=>true,'sourcePage'=>1,'sourceCheck'=>['version'=>1,'pageHash'=>str_repeat('c',64)],
    'parts'=>[
        ['type'=>'number','points'=>1,'prompt'=>'a. 58.44 g of NaCl. Enter the number in formula units.','number'=>'6.022e23'],
        ['type'=>'number','points'=>1,'prompt'=>'b. 18.015 g of H₂O. Enter the number in molecules.','number'=>'6.022e23'],
    ]];
$recovered=measurementRecover($chemistry);
measurementCheck(($recovered['sourceCheck']??null)===$chemistry['sourceCheck'] && empty($recovered['sourceWarning']) &&
    $recovered['parts']===$chemistry['parts'],'A formula-unit instruction caused a spurious source review');
measurementCheck(measurementScore($recovered,'6.022e23','0')==[1,0],'A count of formula units did not grade as a number');
measurementCheck(!stemStudioBareNumberAllowed('Enter the number in formula units. Include units with your answer.'),
    'An actual unit instruction after the formula-unit count was ignored');

// Nested verSHion groups can have their own directions and point shares.
// Both numeric samples in group A inherit its instructions, never group B.
$nested=[['stem'=>'Group A. Include units in both answers.','points'=>1.25,'kind'=>['Multipart'=>['parts'=>[
    ['stem'=>'Length AB','points'=>0.45,'kind'=>['Short'=>['sample'=>'0']]],
    ['stem'=>'Length BC','points'=>0.8,'kind'=>['Short'=>['sample'=>'12']]],
]]]],['stem'=>'Group B. How many sides?','points'=>0.75,'kind'=>['Short'=>['sample'=>'3']]]];
$q=stemStudioConvertKind('Use the triangle.',['Multipart'=>['parts'=>$nested]],2)+['worksheetImport'=>true,'sourcePage'=>1];
measurementCheck(array_column($q['parts'],'type')===['essay','essay','number'] &&
    array_column($q['parts'],'referenceKey')===['0','12'] && array_column($q['parts'],'points')===[0.45,0.8,0.75] &&
    substr_count($q['sourceWarning'],'teacher reference')===1,'Nested scoring lost context, zero, fractional shares or a warning');
$q['approved']=true;
$trial=stemStudioTrial($DBH,$q,['qn1000'=>'0 cm','qn1001'=>'12 cm','qn1002'=>'3'],true);
measurementCheck(array_column($trial['parts'],'credit')===[null,null,1.0] &&
    array_column($trial['parts'],'points')===[0.45,0.8,0.75],'Nested written and numeric trial grading disagreed with the prompt');

foreach (['999999999.00000001','9007199254740993','1e400','0.000000001'] as $sample) {
    $q=stemStudioConvertKind('Find the decimal result.',['Short'=>['sample'=>$sample]],1)+['worksheetImport'=>true,'sourcePage'=>1];
    measurementCheck($q['type']==='essay' && $q['referenceKey']===$sample && str_contains($q['sourceWarning'],'precision'),
        'A supplied value would lose precision on conversion: '.$sample);
    $q['approved']=true;
    $html=stemStudioRender($DBH,stemStudioCompileQuestion($q,true),7,true,false)['html'];
    measurementCheck(!str_contains($html,$sample) &&
        stemStudioTrial($DBH,$q,['qn0'=>'999999999'],true)['parts'][0]['credit']===null,
        'Do not expose or silently round a supplied decimal');
}
foreach (['0','-5.20','.25','2.4e-6','10000.1000'] as $sample) {
    $q=stemStudioConvertKind('Find the decimal result.',['Short'=>['sample'=>$sample]],1)+['worksheetImport'=>true,'sourcePage'=>1];
    measurementCheck($q['type']==='number' && $q['number']===$sample &&
        stemStudioTrial($DBH,$q,['qn0'=>$sample],true)['parts'][0]['credit']==1,
        'An exactly representable supplied decimal lost its grade: '.$sample);
}
$zero=stemStudioConvertKind('State the displacement. Include units.',['Short'=>['sample'=>'0']],1);
measurementCheck($zero['type']==='essay' && $zero['referenceKey']==='0' && str_contains($zero['sourceWarning'],'units'),
    'A zero measurement needs the same private reference and review as any other number');

$old=measurementImport('inventory','Find the lengths in cm.');
$old['prompt']='Give your answers in cm. Include units.';
$old['verified']=$old['answerVerified']=true;
$held=measurementRecover($old);
measurementCheck($old['parts']===$held['parts'] && empty($held['verified']) && empty($held['answerVerified']) &&
    !stemStudioCheckableFields($held) && str_contains($held['sourceWarning'],'number field'),
    'Reopening an older unqualified numeric draft must preserve keys and require review');
$blocked=false;
try {stemStudioCompileQuestion($held,true);} catch (InvalidArgumentException $e) {$blocked=true;}
measurementCheck($blocked,'Older unqualified numeric draft was assignable');
foreach ([['approved'=>true],['worksheetImport'=>false]] as $teacher) {
    $copy=$teacher+$old;
    measurementCheck(measurementRecover($copy)===$copy,'A teacher-owned numeric field changed during recovery');
}
foreach ([['qid'=>31],['bestOf'=>1]] as $settings) {
    // These legacy imports are unapproved. Independent cache hygiene must
    // retire stale flags without rewriting a saved grading decision.
    $copy=$settings+$old;
    $copy['verified']=$copy['answerVerified']=false;
    measurementCheck(measurementRecover($settings+$old)===$copy,'Stale flags or modified stored numeric settings');
}
foreach ($old['parts'] as &$part) $part['units']='cm';
unset($part);
$old['approved']=true;
measurementCheck(measurementRecover($old)===$old && measurementScore($old,'5','12 cm')==[0,1],
    'Teacher-configured unit grading did not survive recovery and scoring');
echo "$checks shared measurement direction and scoring checks passed\n";
