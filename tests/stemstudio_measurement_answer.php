<?php
// Standalone student Number scorer and Studio's local trial. Synthetic data only.
if (PHP_SAPI!=='cli') exit(2);
define('SIM_NAME','units');
require __DIR__.'/sim_engine.php';
require_once __DIR__.'/../includes/stemstudiotrial.php';
$checks=0;
function measureCheck(bool $ok,string $reason): void {
    global $checks;
    if (!$ok) throw new RuntimeException($reason);
    ++$checks;
}

function measureRow(array $item): array {
    $compiled=stemStudioCompileQuestion(['approved'=>true]+$item,true);
    return ['id'=>1,'qtype'=>$compiled['type'],'control'=>$compiled['control'],'qtext'=>$compiled['text'],
        'answer'=>'','qcontrol'=>'','solution'=>'','solutionopts'=>0,'extref'=>'','hasimg'=>0,'ownerid'=>1,
        'license'=>1,'userights'=>0,'deleted'=>0,'a11yalt'=>0,'a11yalttype'=>0,'avgtime'=>0,'broken'=>0,'lastmoddate'=>0];
}

function measureItem(string $answer,string $unit,string $tolerance='0'): array {
    return ['type'=>'number','worksheetImport'=>true,'title'=>'Measuring motion','points'=>3,
        'prompt'=>"How long did the trip take?\nInclude units with your answer. Equivalent measurements are accepted.",
        'number'=>$answer,'units'=>$unit,'tolerance'=>$tolerance,'referenceKey'=>"$answer $unit",'approved'=>false,
        'verified'=>false,'answerVerified'=>false,'sourceLabel'=>'Test handout','sourcePage'=>1];
}

function measureScores(array $item,array $answers): void {
    global $DBH;
    $row=measureRow($item);
    foreach ($answers as $response=>$expected) {
        $score=engineScore($row,7,(string)$response);
        $trial=stemStudioTrial($DBH,$item,['qn0'=>(string)$response],true)['parts'];
        $description=$item['number'].' '.($item['units']??'').' ±'.($item['tolerance']??'default').' got '.$score.' for '.$response;
        measureCheck($score==$expected,$description);
        measureCheck(count($trial)===1 && $trial[0]['points']==$item['points'] &&
            $trial[0]['credit']!==null && $trial[0]['credit']==$score,'Trial disagreed for '.$description);
    }
}

function measureReview(array $item): array {
    global $DBH;
    $draft=stemStudioNormalizeDraft(['questions'=>[$item]]);
    $saved=$draft['questions'][0];
    measureCheck(empty($saved['approved']) && empty($saved['verified']) && empty($saved['answerVerified']),
        'The imported answer bypassed review');
    foreach (['diagram','sourcePage','sourceLabel','sourceWarning','title','prompt','referenceKey',
        'number','units','tolerance','points'] as $key)
        measureCheck(($saved[$key]??null)===($item[$key]??null),'Normalization changed '.$key);
    $blocked=false;
    try { stemStudioCompileQuestion($saved,true); }
    catch (InvalidArgumentException $e) { $blocked=str_contains($e->getMessage(),'approve'); }
    measureCheck($blocked,'Assigning a measurement should still require approval');
    $saved['approved']=true;
    $check=stemStudioCheckDraft($DBH,['questions'=>[$saved]],true)[0];
    measureCheck(($check['scoredParts']??0)===1 && $check['seeds']===[7,99,4242],
        'A reviewed measurement failed native checks '.($check['error']??''));
    $row=measureRow($saved);
    $student=engineShow($row,7);
    $html=engineFiltered($student);
    measureCheck(!isset($student['jsparams']['ans']) && substr_count($html,'id="qn0"')===1 &&
        !str_contains($html,$item['referenceKey']) && !str_contains($html,$item['sourceLabel']) &&
        str_contains($html,'Include units with your answer.'),'Student content lost instructions or leaked private data');
    if (isset($item['diagram']))
        measureCheck(str_contains($html,$item['diagram']['alt']),'The original figure disappeared from the student view');
    return $draft;
}

if (in_array('--item',$argv,true)) {
    $input=json_decode(stream_get_contents(STDIN),true,32,JSON_THROW_ON_ERROR);
    $draft=measureReview($input['item']);
    measureScores($input['item'],$input['answers']);
    echo json_encode($draft,JSON_THROW_ON_ERROR);
    exit;
}

$minutes=measureItem('16','min','0.5');
$minutes['referenceKey']='16 minutes';
$minutes['diagram']=['id'=>'native-wave','alt'=>'A printed example included in the worksheet'];
measureReview($minutes);
measureScores($minutes,['16 minutes'=>1,'16 min'=>1,'16min'=>1,'960 seconds'=>1,'930 s'=>1,'990 s'=>1,
    '16.500001 min'=>0,'15.499999 min'=>0,'929.999 s'=>0,'990.001 s'=>0,'16 m'=>0,'16'=>0,'16 h'=>0,
    '4 * 4 min'=>0,'16 unknown'=>0,''=>0]);
$distance=measureItem('200','m');
$distance['prompt']=str_replace('How long did the trip take?','How far did the cyclist travel?',$distance['prompt']);
measureReview($distance);
measureScores($distance,['200 m'=>1,'200 meters'=>1,'20000 cm'=>1,'0.2 km'=>1,'200.00001 m'=>0,
    '0.19999999 km'=>0,'200 min'=>0,'200 km'=>0,'200'=>0,'200 m/s'=>0,'200 m or 20 m'=>0]);

// Avoid both a false negative on equal values and a false positive when
// PHP's display precision rounds a nearby wrong submission onto the key.
measureScores(measureItem('123.456','h'),['123.456 h'=>1,'444441.6 s'=>1,'7407.36 min'=>1,
    '123.4560000000001 h'=>0,'444441.6000001 s'=>0,'123.456 m'=>0]);
measureScores(measureItem('444441.6','s'),['123.456 h'=>1,'444441.6 s'=>1,'123.45600000001 h'=>0]);
measureScores(measureItem('12345.678','min'),['12345.678 min'=>1,'740740.68 s'=>1,'740740.680001 s'=>0]);
measureScores(measureItem('740740.68','s'),['12345.678 min'=>1,'12345.678001 min'=>0]);
measureScores(measureItem('-123.456','h','0.001'),['-444441.6 s'=>1,'-123.455 h'=>1,'-444445.2 s'=>1,
    '-444438 s'=>1,'-444437.999999 s'=>0,'-444445.200001 s'=>0,'123.456 h'=>0]);
measureScores(measureItem('1000000','m'),['1000000 m'=>1,'1000000.00000001 m'=>0,'999999.999999999 m'=>0]);
measureScores(measureItem('0.000001','s'),['0.000001 s'=>1,'0.001 ms'=>1,'0.0000010000001 s'=>0,'0.0000009999999 s'=>0]);
measureScores(measureItem('0','m','0.25'),['-25 cm'=>1,'0.25 m'=>1,'25.00001 cm'=>0,'-25.00001 cm'=>0,'0'=>0]);
measureScores(measureItem('9000000.5678','km'),['9000000.5678 km'=>1,'9000000.5679 km'=>0,'9000000.5677 km'=>0]);

foreach (['min'=>'60 s','s'=>'1000 ms','h'=>'60 min','m'=>'100 cm','km'=>'1000 m','cm'=>'10 mm',
    'mm'=>'0.1 cm','kg'=>'1000 g','g'=>'1000 mg','L'=>'1000 mL','mL'=>'0.001 L'] as $unit=>$equivalent) {
    measureScores(measureItem('1',$unit),[$equivalent=>1,'1 '.$unit=>1,'1'=>0]);
    foreach (['123.456','12345.678','0.000001','9000.123'] as $value) {
        $lower=number_format($value-0.001,6,'.','');
        $upper=number_format($value+0.001,6,'.','');
        $outside=number_format($value+0.001001,6,'.','');
        measureScores(measureItem($value,$unit,'0.001'),["$lower $unit"=>1,"$upper $unit"=>1,"$outside $unit"=>0]);
    }
}
$precision=measureRow(measureItem('123.456','h'));
$precision['control'].="\n".'$reqdecimals = "=3"';
foreach (['123.456 h'=>1,'123.4560 h'=>0,'444441.600 s'=>1,'444441.6 s'=>0,'444441.601 s'=>0] as $answer=>$expected)
    measureCheck(engineScore($precision,7,$answer)==$expected,'Required decimals changed for '.$answer);
// Retain native policies on already-authored Number questions too.
foreach ([
    [['$answer = "123.456 h,200 m"','$answerformat = "orderedlist,units"'],
        ['444441.6 s,0.2 km'=>1,'200 m,123.456 h'=>0,'123.4559 h,200 m'=>.5]],
    [['$answer = "123.456 h or 200 m"','$answerformat = "units"'],
        ['444441.6 s'=>1,'200 m'=>1,'123.4559 h'=>0]],
    [['$answer = "123.456 h"','$answerformat = "units"','$partialcredit = array("200 m",0.5)'],
        ['444441.6 s'=>1,'200 m'=>.5,'123.4559 h'=>0]],
    [['$answer = "1.2 m"','$answerformat = "units"','$reqsigfigs = "=3"'],
        ['1.20 m'=>1,'1.2 m'=>0,'1.20 kg'=>0,'1.200 m'=>0]]
] as [$control,$examples]) {
    $precision['control']=implode("\n",[...$control,'$abstolerance = 0']);
    foreach ($examples as $answer=>$expected)
        measureCheck(engineScore($precision,7,$answer)==$expected,'Native unit policy changed on '.$answer);
}
$plain=measureItem('200','','0.1');
$blocked=false;
try { measureRow($plain); }
catch (InvalidArgumentException $e) { $blocked=str_contains($e->getMessage(),'Required units'); }
measureCheck($blocked,'A prompt promising equivalent measurements allowed a unitless scorer');
$plain['prompt']='How many minutes did the trip take? Enter the number only.';
measureScores($plain,['200'=>1,'200.1'=>1,'200.11'=>0,'199.9'=>1,'200 m'=>0]);
// No stated tolerance on an imported measurement means exact; equal
// conversions still match, and a teacher's own tolerance still widens it.
measureScores(measureItem('16','min',''),['16 min'=>1,'16.00 min'=>1,'960 s'=>1,'16.023 min'=>0,
    '959.999 s'=>0,'17 min'=>0]);
measureScores(measureItem('16','min','0.023'),['16.023 min'=>1,'16.0231 min'=>0]);
$mixed=['type'=>'multipart','points'=>9,'prompt'=>'Independent measurements','parts'=>[
    ['type'=>'number','prompt'=>'Duration','number'=>'123.456','units'=>'h','tolerance'=>'0','points'=>3],
    ['type'=>'number','prompt'=>'Plain number','number'=>'2','tolerance'=>'0','points'=>3],
    ['type'=>'number','prompt'=>'Measured length','number'=>'200','units'=>'m','tolerance'=>'5','points'=>3]]];
foreach ([
    [['qn1000'=>'444441.6 s','qn1001'=>'2','qn1002'=>'0.205 km'],[1,1,1]],
    [['qn1000'=>'444441.600001 s','qn1001'=>'2 m','qn1002'=>'0.20501 km'],[0,0,0]],
    [['qn1000'=>'123.456 h','qn1001'=>'2','qn1002'=>'200 s'],[1,1,0]]
] as [$response,$expected]) {
    $_POST=$response;
    $engine=stemStudioStandalone($DBH,stemStudioCompileQuestion($mixed,true),7,true);
    measureCheck($engine->scoreQuestion(0)['raw']==$expected,'Mixed Number scoring changed');
    measureCheck(array_column(stemStudioTrial($DBH,$mixed,$response,true)['parts'],'credit')==$expected,
        'Mixed trial disagreed with native scoring');
}
measureCheck(!preg_match('/Caught error|Warning|Notice|Deprecated/',$engineNoise),substr($engineNoise,0,300));
echo "$checks native measurement grading, trial, review and precision checks passed\n";
