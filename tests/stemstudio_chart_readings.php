<?php
// A matching checked answer is still required. A contradictory visible cell
// can veto even a valid old check. All items and signatures are synthetic.
if (PHP_SAPI!=='cli') exit(2);
define('SIM_NAME','figurepoints');
require __DIR__.'/sim_engine.php';
require_once __DIR__.'/../includes/stemstudioconversion.php';
require_once __DIR__.'/../includes/stemstudiotrial.php';
$CFG['GEN']=['filesigsecret'=>[random_bytes(32)]];
$checks=0;
function readingCheck(bool $ok,string $reason): void {
    global $checks;
    if (!$ok) throw new LogicException($reason);
    ++$checks;
}
function readingClaim(array $q,bool $conflict): void {
    global $DBH;
    readingCheck(!stemStudioVerifiedArithmetic($q),'A local reading supplied approval');
    readingCheck(stemStudioChartReadingConflict($q)===$conflict,'Wrong conflict decision: '.$q['prompt']);
    $q['answerCheck']='fields';
    $q['answerSeal']=stemStudioAnswerSeal($q);
    // Reload a valid seal with old positive flags, as if checked before
    // a stricter build. Refuse assignment independently of those flags.
    $q['verified']=$q['answerVerified']=true;
    $cached=json_decode(json_encode($q,JSON_THROW_ON_ERROR),true);
    readingCheck($cached['answerSeal']===stemStudioAnswerSeal($cached),'Lost the synthetic signature');
    readingCheck(stemStudioVerifiedArithmetic($cached)===!$conflict,'Stale approval');
    stemStudioUpdateVerification($cached);
    readingCheck($cached['verified']===!$conflict && $cached['answerVerified']===!$conflict,'Wrong review status');
    try { stemStudioCompileQuestion($q,true); $refused=false; }
    catch (InvalidArgumentException $e) { $refused=true; }
    readingCheck($refused===$conflict,'Wrong assignment decision');
    if ($conflict) {
        $q['approved']=true;
        readingCheck(!empty(stemStudioCompileQuestion($q,true)),'Teacher override disappeared');
        return;
    }
    $post=isset($q['parts'])?['qn1000'=>$q['parts'][0]['number'],'qn1001'=>$q['parts'][1]['number']]:['qn0'=>$q['number']];
    $trial=stemStudioTrial($DBH,$cached,$post,true);
    readingCheck(array_column($trial['parts'],'credit')===array_fill(0,count($post),1.0),'Valid numeric key did not score');
}
$base=['worksheetImport'=>true,'sourcePage'=>1,'sourceCheck'=>['version'=>1,'pageHash'=>hash('sha256','sample')],
    'type'=>'number','points'=>1,'tolerance'=>'0',
    'responseLayout'=>['owner'=>0,'fields'=>[['kind'=>'value','box'=>[]]],'figureBox'=>[]]];
$wind="Ridge | Morning wind (m/s) | Evening wind (m/s)\nRed Wall | 6 | 11\nKnoll | 7 | 5";
$ask='Use the table to find the evening wind at Red Wall.';
foreach ([
    ["$wind\n$ask",'11','6'],
    ["Time (ms) | Beam count\n10 | 52\n20 | 71\nUse the chart to find the beam count at 20 ms.",'71','20'],
    ["Using the chart, state the credit for Willow.\nStore | Credit\nWillow | 93\nBrook | 39",'93','39'],
    ["Trial | Temperature (°C)\nDelta | −17\nGamma | 17\nFrom the chart, give the temperature for Delta.",'-17','17'],
    ["Alloy | Loss (g)\nBronze | 0.80\nSteel | .08\nUsing the table, report the loss for Steel.",'0.08','0.8'],
    ["Lane | Gate count\nA1 | 40\nA10 | 0\nAccording to the table, what is the gate count at A10?",'0','40']
] as [$prompt,$correct,$neighbor]) {
    readingClaim(['prompt'=>$prompt,'number'=>$correct]+$base,false);
    readingClaim(['prompt'=>$prompt,'number'=>$neighbor]+$base,true);
}
$multi=['worksheetImport'=>true,'sourcePage'=>1,'sourceCheck'=>$base['sourceCheck'],'type'=>'multipart',
    'prompt'=>$wind,'points'=>3,'responseLayout'=>['fields'=>array_fill(0,2,['kind'=>'value','box'=>[]]),'owner'=>0,'figureBox'=>[]],
    'parts'=>[['type'=>'number','prompt'=>'a) '.$ask,'number'=>'11','tolerance'=>'0','points'=>2],
        ['type'=>'number','prompt'=>'b) From the chart, give the morning wind for Knoll.','number'=>'7','tolerance'=>'0','points'=>1]]];
readingClaim($multi,false);
$multi['parts'][1]['number']='5';
readingClaim($multi,true);
$rows="Flask | Volume (L)\nBlue | 2\nRed | 5";
$task='From the chart, give the volume for Blue.';
foreach (["Give all readings in millilitres.\n$rows\n$task","$rows\n$task Give the result in mL."] as $prompt) {
    readingClaim(['prompt'=>$prompt,'number'=>'2000']+$base,false);
    readingClaim(['prompt'=>$prompt,'number'=>'2']+$base,true);
}
$sum="$rows\nUse the chart to find the sum of the volumes for Red and Blue.";
readingClaim(['prompt'=>$sum,'number'=>'7']+$base,false);
readingClaim(['prompt'=>$sum,'number'=>'2000']+$base,true);
$cell='previous';
readingCheck(stemStudioVisualTableLookup($rows,' to find the sum of the volumes for Blue and Red.',[],$cell)
    && $cell===null,'An aggregate returned a single cell');
readingCheck(stemStudioVisualTableLookup($rows,' to find the volume for Blue.',[],$cell) && $cell==='2','Lost source coordinate');
readingCheck(!stemStudioVisualTableLookup($rows,' to find the volume for Green.',[],$cell) && $cell===null,'Leaked previous reading');

// Independent cases use the native key and Trial rather than comparing
// parsed numbers alone. Swapped and unconverted keys must not go live.
$heat="Site | Temperature (°C)\nEast | −5\nWest | 25";
$temp='From the table, give the temperature for East.';
$weights="Box | Seed count | Pot count\nEast | 14 | 6\nWest | 9 | 4";
$count='Use the chart to find the seed count for East.';
foreach ([
    ["$heat\n$temp Convert to degrees Fahrenheit using F = 1.8 × C + 32.",'23','-5'],
    ["Zone | Temperature (°F)\nCellar | 41\nRoof | 95\nRead the temperature at Cellar. Report in °C.",'5','41'],
    ["$heat\nUse the chart to find the difference between the temperatures at East and West. Report in °F.",'54','86'],
    ["Tube | Concentration (mg/mL)\nLake | 0.06\nBay | 1\nFind the concentration for Lake. Convert to g/L.",'0.06','60'],
    ["Use a density of 1.5 g/mL. Report the mass in kg.\n$rows\n$task",'3','3000'],
    ["Each litre of the sample has a mass of 805 g.\n$rows\n$task Report the mass in grams.",'1610','805'],
    ["Give the actual number of fans.\nGate | Fan count (hundreds)\nRed | 2.7\nBlue | 3\nGive the fan count at Red.",'270','2.7'],
    ["The table records groups in tens of visitors. Give the actual number of visitors.\n".
        "Line | Group size\nA | 4\nB | 5\nRead the group size for A.",'40','4'],
    ["Seed counts are recorded in tens. Give the actual number of seeds.\n$weights\n$count",'140','14'],
    ["West totals are recorded in tens. Give the actual number of seeds.\n$weights\n$count",'14','140'],
    ["$weights\n$count Add four to the value.",'18','14'],
    ["$weights\n$count Subtract 21 from the value.",'-7','7'],
    ["$weights\n$count Enter half the reading.",'7','28'],
    ["$weights\n$count Divide it by four.",'3.5','56'],
    ["$weights\n$count Square the displayed value.",'196','14'],
    ["$rows\nUse the table to find the sum of the volumes for Blue and Red. Express the result in mL.",'7000','2000']
] as [$prompt,$correct,$incorrect]) {
    readingClaim(['prompt'=>$prompt,'number'=>$correct]+$base,false);
    readingClaim(['prompt'=>$prompt,'number'=>$incorrect]+$base,true);
}
foreach ([
    ["$heat\n$temp Convert to °F using F = 1.8 × C.",'23'],
    ["$heat\n$temp Convert to °F using F = 1.8 × C + 31.",'22'],
    ["$heat\n$temp Report in seconds.",'-5'],
    ["$weights\n$count Enter twice the value. Divide it by two.",'14'],
    ["East totals are recorded in tens. Give the actual number of seeds.\n$weights\n".
        'Use the table to find the sum of the seed counts at East and West.','230'],
    ["Each entry represents tens of pots. Give the actual number of seeds.\n$weights\n$count",'140'],
    ["Counts are recorded in tens. Give the actual number of seeds.\n$weights\n$count",'140'],
    ["$rows\n$task Report the mass in grams.",'2000'],
    ["Use 2 s per mL. Report the mass in g.\n$rows\n$task",'4000'],
    ["Use a density of 2 g/mL. Report the mass in g.\n".
        "Flask | Volume (L) | Mass (g)\nBlue | 2 | 90\nRed | 3 | 100\n$task",'4000'],
    ["$rows\nUse the table to find the sum of the volumes for Blue and Blue.",'4']
] as [$prompt,$number]) readingCheck(stemStudioChartReadingConflict(compact('prompt','number')+$base),
    'Unsupported conversion accepted: '.$prompt);

foreach ([
    ['11.34','tenth',1,'11.3'],['−7.856','hundredth',2,'-7.86'],['0.0006','thousandth',3,'0.001'],
    ['126','ten',-1,'130'],['-141','hundred',-2,'-100'],['492','thousand',-3,'0'],['35.6','integer',0,'36']
] as [$literal,$round,$places,$answer]) {
    $grid="Site | Depth (m)\nEast | $literal\nWest | 3";
    $request='Read the depth at East.';
    $direction="Round to the nearest $round.";
    foreach (["$direction\n$grid\n$request","$grid\n$request $direction"] as $prompt) {
        readingCheck(stemStudioRoundedValuePlaces($prompt,$answer)===$places,'Missed rounding: '.$prompt);
        $field=['prompt'=>$prompt,'number'=>$answer,'sourceRoundPlaces'=>$places]+$base;
        readingClaim($field,false);
        foreach (['number'=>'3','sourceRoundPlaces'=>4,'tolerance'=>'0.1','sourceCheck'=>['version'=>1,'pageHash'=>'stale']] as $k=>$v)
            readingCheck(stemStudioChartReadingConflict([$k=>$v]+$field),'Rounding accepted invalid '.$k);
    }
}
foreach ([['12.50',0,'13'],['-0.005',2,'-0.01'],['150',-2,'200'],['−50',-2,'0'],['1,252',-1,'1250']] as $case)
    readingCheck(!stemStudioRoundedDecimalMatches(...$case),'Guessed rounding convention or malformed decimal');
$checked=stemStudioChartReadings(['prompt'=>"$weights\n$count",'number'=>'14']+$base)[0];
foreach (['The pot count for East is 14.','For West, the seed count at East is 14.',
    'The pot count and seed count are both 14.','14 or 15','East != 14','East >= 14'] as $claim)
    readingCheck(stemStudioChartReport($checked,$claim)===null,'Accepted contradictory reading: '.$claim);
readingCheck(stemStudioChartReport($checked,'Seed count at East: 14')==='14','Lost the correct reference');
echo "$checks exact printed chart reading and assignment checks passed.\n";
