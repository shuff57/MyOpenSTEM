<?php
// These are plain, unkeyed short-answer transcriptions. No part boundaries,
// response kinds, source images or provider calls are supplied to the planner.
if (PHP_SAPI!=='cli') exit(2);
define('SIM_NAME','units');
require __DIR__.'/sim_engine.php';
require_once __DIR__.'/../includes/stemstudiotrial.php';
require_once __DIR__.'/../includes/stemstudioconversion.php';
$CFG['GEN']['filesigsecret']=[random_bytes(32)];
$n=0;
function boundaryCheck(bool $ok,string $what):void {
    global $n;
    ++$n;
    if (!$ok) throw new RuntimeException($what);
}
function boundaryImport(string $stem,int $points):array {
    $source=['stem'=>$stem,'points'=>$points,'kind'=>['Short'=>['sample'=>'']]];
    $trace=['pages'=>[['page'=>3,'warnings'=>[],'questions'=>[$source]]]];
    $draft=stemStudioConvertTrace('/unused',$trace,'Synthetic exercise');
    boundaryCheck(count($draft['questions'])===1 && $draft['questions'][0]['type']==='essay' &&
        !isset($draft['questions'][0]['responseLayout']),'Unexpected input before planning');
    stemStudioPlanWorksheet($draft);
    $before=$draft;
    stemStudioPlanWorksheet($draft);
    boundaryCheck($draft===$before && count($draft['questions'])===1,'More than one split');
    return $draft['questions'][0];
}
function boundaryReopen(array $q):array {
    $copy=json_decode(json_encode(['questions'=>[$q]],JSON_THROW_ON_ERROR),true,64,JSON_THROW_ON_ERROR);
    $d=stemStudioNormalizeDraft(stemStudioRecoverWorksheetFields($copy));
    boundaryCheck(count($d['questions'])===1,'Changed exercise count on reopening');
    return $d['questions'][0];
}
function boundaryExercise(string $intro,array $lines,array $units,array $answers,array $weights,string $newline="\n"):void {
    global $DBH;
    $count=count($lines);
    $total=array_sum($weights);
    $q=boundaryImport(implode($newline,[$intro,...$lines]),$total);
    boundaryCheck($q['type']==='multipart' && $q['prompt']===$intro &&
        array_column($q['parts'],'prompt')===$lines && $q['sourcePage']===3,'Printed boundary lost for '.$intro);
    $plan=stemStudioKeyRequest($q,6)['requestedFields'];
    boundaryCheck(array_column($plan,'field')===range(1,$count) &&
        array_column($plan,'kind')===[...array_fill(0,$count-1,'value'),'written'] &&
        array_column(array_column($plan,'format'),'printedUnit')===$units,'Incorrect order, kind or unit');
    boundaryCheck($q['points']===$total && $q['sourcePointsReview']===true && !stemStudioSourceReady($q) &&
        !array_column($q['parts'],'referenceKey') && empty($q['approved']),'Unexpected credit or answer before solving');
    foreach ($q['parts'] as $i=>$part)
        boundaryCheck($part['points']===stemStudioEvenCredit($total,$count,$i),'Provisional shares do not add up');
    // Simulate a partial, scrambled reply. Only the missing request can be retried.
    $reply=['type'=>'multipart','answer'=>'','fields'=>[]];
    foreach ($units as $i=>$unit) $reply['fields'][]=['field'=>$i+1,'type'=>'number','answer'=>$answers[$i]];
    $reply['fields']=array_reverse($reply['fields']);
    stemStudioApplyFieldKeys($q,$reply,$plan);
    $pending=stemStudioKeyRequest($q,6);
    boundaryCheck($pending['requestedFields']===[end($plan)] && !stemStudioCheckableFields($q) &&
        empty($q['verified']),'Retry affected other answers');
    $bad=$q;
    $reply['fields']=[['field'=>$count,'type'=>'number','answer'=>'42']];
    stemStudioApplyFieldKeys($bad,$reply,$pending['requestedFields']);
    boundaryCheck($bad['parts'][$count-1]['type']==='essay' && !isset($bad['parts'][$count-1]['number']),
        'A numeric reply silently turned writing into automatic credit');
    $reply['fields']=[['field'=>$count,'type'=>'essay','answer'=>end($answers)]];
    stemStudioApplyFieldKeys($q,$reply,$pending['requestedFields']);
    boundaryCheck(array_column($q['parts'],'type')===[...array_fill(0,$count-1,'number'),'essay'] &&
        array_column($q['parts'],'number')===array_slice($answers,0,-1),'Lost a key or grading type');

    // Even a later source check plus per-field solution check cannot choose
    // how much the instructor wants the written response to count.
    $q['sourceCheck']=['version'=>1,'pageHash'=>str_repeat('9',64)];
    stemStudioRecordCheck($q,'fields');
    $saved=boundaryReopen($q);
    $test=stemStudioCheckDraft($DBH,['questions'=>[$saved]],true)[0];
    boundaryCheck($saved['answerVerified'] && !$saved['verified'] && !stemStudioVerifiedArithmetic($saved) &&
        str_contains($test['error']??'','approve') && $saved['responseLayout']===$q['responseLayout'],
        'A source check approved provisional point shares');
    foreach ($weights as $i=>$weight) $saved['parts'][$i]['points']=$weight;
    $saved['approved']=true;
    $item=boundaryReopen($saved);
    $test=stemStudioCheckDraft($DBH,['questions'=>[$item]],true)[0];
    boundaryCheck(($test['scoredParts']??null)===$count-1 && $item['approved'] &&
        array_column($item['parts'],'points')===$weights,'A teacher could not confirm the edited shares');
    $compiled=stemStudioCompileQuestion($item,true);
    $student=stemStudioRender($DBH,$compiled,7,true,false);
    preg_match_all('/<(input|textarea)\b[^>]*\bname="qn(\d+)"/i',$student['html'],$boxes);
    boundaryCheck(array_map('intval',$boxes[2])===range(1000,999+$count) &&
        $boxes[1]===[...array_fill(0,$count-1,'input'),'textarea'] && !isset($student['jsparams']['ans']) &&
        !str_contains(json_encode($student),end($answers)) && array_map('intval',$student['weights'])===$weights,
        'Lost or repeated input, altered grading or exposed private answer');
    // The written response never earns automatic credit, even when identical to the key.
    for ($wrong=-1;$wrong<$count-1;$wrong++) {
        $post=[];
        foreach ($answers as $i=>$value) $post['qn'.(1000+$i)]=$wrong===$i?'999':$value;
        $trial=stemStudioTrial($DBH,$item,$post,true);
        $_POST=$post;
        try { $grade=stemStudioStandalone($DBH,$compiled,7,true)->scoreQuestion(0); }
        finally { $_POST=[]; }
        foreach ($weights as $i=>$weight) {
            $credit=$i===$count-1?null:(float)($i!==$wrong);
            boundaryCheck($trial['parts'][$i]['credit']===$credit && (float)$grade['raw'][$i]===($credit??-2.) &&
                abs($grade['scores'][$i]-($credit??0)*$weight/$total)<0.00011,'Teacher trial or grading mismatch');
        }
    }
}
boundaryExercise('A cart moves forward, slowing from 8 m/s to 2 m/s in 3 s. Take forward to be positive.',
    ['Calculate the average acceleration: ____ m/s²','In one sentence, explain what the sign means for the motion.'],
    ['m/s²'],['-2','Acceleration is opposite the direction of motion.'],[2,4]);
boundaryExercise('After 12 hours, a pot in full sun dropped from 560 g to 515 g. A shaded pot dropped from 560 g to 540 g. Calculate each mass loss.',
    ['Full sun: ____ g','Shade: ____ g','Name one additional variable to control in this investigation.'],
    ['g','g'],['45','20','Keep the area of leaves constant.'],[1,1,2]);
boundaryExercise('A triangle has angles of 40 and 50 degrees.',
    ['(a) Missing angle = [BLANK]°.','(b) Justify your answer.'],
    ['°'],['90','The angles of a triangle add up to 180 degrees.'],[2,1],"\r\n");
boundaryExercise('A bicycle travels 90 km in 3 h.',
    ['a) Speed = ____ km/h','b) Briefly explain how you found the speed.'],
    ['km/h'],['30','Divide distance by elapsed time.'],[1,2],"\u{2028}");
boundaryExercise('A control tray had 12 sprouts out of 20.',
    ['Germination = ___ %','In one complete sentence, explain the percentage.'],
    ['%'],['60','Twelve out of twenty is sixty out of one hundred.'],[3,1]);

boundaryExercise('A falling object has a mass of 2 kg. Take g = 9.8 m/s².',
    ['Weight = ____ N','Explain why the weight is given in newtons.'],
    ['N'],['19.6','Weight is a force.'],[3,2]);
$base=['type'=>'essay','points'=>3,'worksheetImport'=>true,'prompt'=>"Length: ___ cm\nExplain your answer."];
function boundaryKeep(array $q,string $name):void {
    $before=$q;
    stemStudioPlanPrintedFields($q);
    boundaryCheck($before===$q,'Unexpected proposed split for '.$name);
}
foreach ([
    'Use one answer for both parts.','Answer together in a single paragraph.','Use the blank for scratch work.',
    'Use the graph on the previous page.','Which value is larger?','Record temperature.','Label each item.',
    'Read the worked examples.','Teacher notes','Show all workings.','Answer either question.',
    'Complete only one.','Choose two.','Give all values to two significant figures.','Round to one decimal place.',
    'Write units with your answers.','Place a mark on the diagram.','Do not answer this.','A second question follows.',
    'Use the photo below.','Please name the student.','Show the calculation.','A third of the credit is for the explanation.',
    'Skip the written question.','Worked solution','Independent work is not required.','1) Name the animal.',
    'Complete parts b and c below.','Answer in the same field.','Write both answers on the same line.',
    'Length is 12 cm. Ignore the next sentence.','Length is 12 cm. Calculate each speed and identify errors.',
    'Read the worked solution for experiment 3.','The sign convention is explained in question 4 above.'
] as $heading) boundaryKeep(['prompt'=>$heading."\n".$base['prompt']]+$base,$heading);
foreach ([
    'Explain in the box above.','Explain how you measured it and justify your choice.','Explain why if requested.',
    'Explain .','Name one variable.','Why?','Justify your answer (4 points).','Draw the apparatus.',
    'Explain the result. Record your name.','Give a value between zero and one.','Include units.',
    '2. Explain what the plant needs.','(b) Explain your answer.',"Explain your result.\nWrite the date.",
    "State the mass.\nExplain your reasoning.",'Explain the difference between the two examples.'
] as $last) boundaryKeep(['prompt'=>"Length: ___ cm\n".$last]+$base,$last);
foreach ([
    '___ m','A name: ____','Area: ___ squared units','Mass: ___ g if dry','Mass and volume: ___ g',
    'Length: ___ cm or m','x + y = ___ m','1. Length: ___ m','a) Length: ___ m','Height: ___ m  Width: ___ m',
    "Height: ___ m\nheight: ___ cm","Mass: ___ g\nUse the new scale.\nLength: ___ cm",
    'Height = ___ m. Another reading: ___ cm','Time: [blank] unknown','Length = ___ m [3 points]',
    "Calculate ___\nLength: ___ m","Sample | Length\nA | ___ cm",
    implode("\n",array_map(static fn($i)=>"Trial $i: ___ s",range(1,8)))
] as $line) boundaryKeep(['prompt'=>$line."\nExplain the result."]+$base,$line);
foreach (["a) Length: ___ cm\nc) Explain your answer.","(a) Length: ___ cm\nb) Explain your answer.",
    'Length: ____ cm. Explain the result.'] as $text) boundaryKeep(['prompt'=>$text]+$base,$text);
foreach ([
    'sourceCheck'=>['version'=>1],'sourceWarning'=>'Original needs review','answerSeal'=>'old','verified'=>true,
    'approved'=>true,'referenceKey'=>'10 cm. The shorter line is one fifth the length.',
    'rubric'=>'Measurement | 1','qid'=>5,'sketch'=>['mode'=>'freehand'],'number'=>'7',
    'responseLayout'=>['fields'=>[['kind'=>'written','box'=>[]]]],'worksheetImport'=>false,
    'diagram'=>['id'=>'reference'],'points'=>0,'variants'=>'1,3','pin'=>['x'=>5,'y'=>5]
] as $field=>$value) boundaryKeep([$field=>$value]+$base,$field);

echo "$n mixed printed boundaries, approval and learner scoring checks passed\n";
