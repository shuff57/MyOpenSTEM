<?php
// A deliberately undercounted reader and agreeing audit, using only local
// synthetic prompts. A verified first result is not a count of the answers.
if (PHP_SAPI!=='cli') exit(2);
function stemStudioText($s,$n,$required=false) {return $s;}
require_once __DIR__.'/../includes/sanitize.php';
require_once __DIR__.'/../includes/stemstudioconversion.php';
require_once __DIR__.'/../includes/stemstudioauthor.php';
$CFG['GEN']=['stem_worksheet_cheaper_key_file'=>'unused','stem_worksheet_sonnet'=>true,
    'filesigsecret'=>[random_bytes(32)]];
StemStudioWorksheetModels::$active=true;
StemStudioWorksheetModels::$reviewsLeft=2;
$imasroot='';
$checks=0;
function demandCheck(bool $ok,string $why): void {
    global $checks;
    if (!$ok) throw new LogicException($why);
    ++$checks;
}
function demandBlocked(array $item): bool {
    try {stemStudioCompileQuestion($item,true);}
    catch (InvalidArgumentException $e) {return true;}
    return false;
}

$multiple=[
    "Calculate:\n1. 14 + 3\n2. 14 − 3"=>'17',
    "Read the cart data.\na. What is its speed?\nc. What is its mass?"=>'4',
    'Use the image. a) Find the width. a) Find the height.'=>'6',
    "Compute each.\n3. 2 + 3\n2. 2 − 3"=>'5',
    'Calculate both answers. (i) 8 + 4 (ii) 8 − 4'=>'12',
    'Find each value. (a) What is twice 5? (b) What is three times 5?'=>'10',
    'Use ratio 2:3. (a) Give the first number. (b) Give the second number.'=>'2',
    'Use the sketch. How many circles are solid? How many are outlines?'=>'4',
    'How many dark marbles and how many clear marbles were packed, respectively?'=>'12',
    "a) How much water was added, and\nhow much was left?"=>'20',
    '(ii) How far did it roll and how long did it take?'=>'12',
    'Measure the kite. How wide is it and how high does it fly?'=>'12',
    'a) Calculate the average speed for the outward trip and for the return trip, in km/h.'=>'18',
    'Compute the volume for flask X and for flask Y.'=>'23',
    'Report the pass percentage for each lot, in the order given. Omit the percent signs.'=>'65',
    'Find the mean for each class separately.'=>'19',
    'List all the modes of these scores.'=>'2',
    'Give both roots of the quadratic equation.'=>'1',
    'Give the final volume. Put the number on the first answer line and the unit symbol on the second answer line.'=>'65',
    'Enter the mass in the 1st box and the volume in the 2nd box.'=>'14',
    'Draw the line through these points on a pair of labelled axes and give its slope.'=>'2',
    'Find the line of best fit, then sketch it on graph paper.'=>'3',
    'Construct a graph of temperature versus time. Determine the maximum temperature.'=>'22',
    'What is the mean of 2, 4, 9? What is the range?'=>'5',
    'A rectangle measures 8 cm by 5 cm. Find its area in cm² and its perimeter in cm.'=>'40',
    'Record each result. a) Calculate the slope. b) Calculate the intercept.'=>'3',
    'Use the table. (i) State the minimum temperature. (ii) State the maximum temperature.'=>'12',
    'Calculate the sample’s mass in g and its volume in cm³.'=>'14',
    'Determine the area (m²) and the perimeter (m) of the garden.'=>'12',
    'Find its speed in m/s and acceleration in m/s².'=>'4',
    'Calculate the volume in mL. Calculate the density in g/mL.'=>'8',
    'Give the radius and the diameter of this circle.'=>'2',
    'What are the area and perimeter of this rectangle?'=>'25',
    "Two plots grew 12 cm and 4 cm.\na. What is the difference? ___ cm\nb. Why could other factors have caused the difference?"=>'8',
    "(a) How fast did the trolley move? [blank] m/s. (b) How did you choose the time interval?"=>'5',
    "a. What mass remains?\n___ grams\nb. Is the sample pure?"=>'12',
];
$single=[
    'What is 4 + 9? (a) 12 (b) 13 (c) 14',
    'Which question tests force? (i) What is mass? (ii) What is velocity?',
    'Choose one problem. (a) Calculate the slope. (b) Calculate the intercept.',
    'Word bank: 1) North 2) West. Which direction is opposite East?',
    'Given (a) 1.2 g (b) 3.5 g. Calculate the difference.',
    "Read the data.\n1. 2021: four plants\n2. 2022: seven plants\nHow many were added?",
    "Compute the mean of these values:\n1. 6\n2. 8",
    'Find the sum of (i) 4 + 2 and (ii) 7 + 9.',
    'Compute the ratio of (1) 7 + 3 to (2) 2 + 3.',
    '1. Find 2.5 times 4.7.',
    'See page 1. On page 2.4 of the notes, find the force.',
    'In diagram 1. Find the length of line 2.',
    'Use graph (a) to find the maximum height of the curve in graph (b).',
    'The film asks “How tall is it? How wide is it?” Count the words.',
    'Use these steps. (1) Add 6 to 4. (2) Double the result.',
    'Calculate: (1) 3 + 8. (2) Use your previous answer and divide by 11.',
    'Calculate the area and show your work.',
    'What is the speed? Explain your reasoning.',
    'Find the sum of x and y.',
    'Calculate the sum of the length and the width.',
    'Find the distance between X and Y.',
    'Find the ratio of voltage and current.',
    'Calculate the radius, then use it to find area. Give only the final answer.',
    'Find the distance in miles and kilometres.',
    'How many dark and clear marbles are in one bag in total?',
    'Find the difference between how many were packed and how many were shipped.',
    'Choose how many coins to keep and how many to exchange.',
    'How many coins and tokens, respectively, count as one point? Give one answer.',
    'Record time in minutes and seconds.',
    'Calculate one average speed for the outward and return trips combined, in km/h.',
    'Report one pooled pass percentage across both lots. Omit the percent sign.',
    'Find the area for each tile if 10 equal tiles cover 50 square feet.',
    'Find the total volume for flask X and for flask Y combined.',
    'How many modes does this set have?',
    'Of all the roots, give the largest.',
    'Calculate the slope and write your answer on the second line.',
    'You may use graph paper if useful. Calculate the slope.',
    'If needed, draw a diagram and find the area.',
    'Use the line drawn on the axes and give its slope.',
    'Calculate the volume as a number followed by mL in the same answer.',
    'Calculate the mean including the outlier. Exclude the outlier from the median.',
    'Find the mean excluding the outlier. Omit the outlier from that same mean.',
    'Find the mean with the outlier. Include the outlier in the mean.',
    'Give the mass in grams and in kilograms.',
    'Find the volume in L and the volume in mL.',
    'Use mass in grams and volume in millilitres to compute density.',
    'The table lists length, width and height. Calculate the volume.',
    'Find the speed and direction of the velocity vector as one ordered pair.',
    "Context from exercise 2 (for reference only)\n(a) What is time? (b) What is speed?\n\nQuestion\nFind the acceleration."
];
$check=['version'=>1,'pageHash'=>str_repeat('b',64)];
foreach (['Compute the mean including the outlier. Exclude the outlier from that same mean.',
    'Find the sum without the endpoints. Include the endpoints in this sum.'] as $conflict) {
    $q=['worksheetImport'=>true,'type'=>'number','prompt'=>$conflict,'number'=>'10','points'=>1,
        'sourceCheck'=>$check,'sourceWarning'=>'Check the heading.'];
    stemStudioRecordCheck($q,'blind');
    demandCheck(!$q['verified'] && demandBlocked($q) && str_contains($q['sourceWarning'],'both includes and excludes'),
        'Opposing instructions reached the student unchallenged.');
    $q['prompt']='Compute the mean including the outlier.';
    stemStudioUpdateVerification($q);
    demandCheck($q['sourceWarning']==='Check the heading.','Editing directions removed an unrelated warning.');
}
foreach (['Enter the final volume as a number followed by mL in the same answer.',
    'Write kg after the number in the same answer.',
    'Enter the number followed by cm in this response.'] as $text) {
    demandCheck(stemStudioUnitInstruction($text)==='required' && !stemStudioBareNumberAllowed($text),
        'A bare number satisfied an explicit unit suffix.');
}
foreach ($single as $prompt) {
    $item=['worksheetImport'=>true,'type'=>'essay','prompt'=>$prompt];
    demandCheck(!stemStudioMultipleDemands($item),$prompt);
}
foreach ($multiple as $prompt=>$number) {
    // A cached positive check from before the new guard must also fail at
    // assignment without opening, re-reading or signing the draft again.
    $item=['worksheetImport'=>true,'type'=>'number','points'=>1,'prompt'=>$prompt,'number'=>$number,
        'sourceCheck'=>$check,'answerCheck'=>'blind','answerVerified'=>true,'verified'=>true];
    $item['answerSeal']=stemStudioAnswerSeal($item);
    demandCheck(!stemStudioSourceReady($item) && !stemStudioVerifiedArithmetic($item) &&
        demandBlocked($item),'Stale positive check bypassed the response guard: '.$prompt);
    $q=stemStudioNormalizeDraft(['questions'=>[$item]])['questions'][0];
    stemStudioRecordCheck($q,'blind');
    demandCheck(!$q['verified'] && !$q['answerVerified'] && $q['number']===$number &&
        $q['prompt']===$prompt && substr_count($q['sourceWarning'],'Several requests')===1,
        'A repeated check lost the prompt, first result or review hold.');
    $q['approved']=true;
    stemStudioUpdateVerification($q);
    demandCheck(!demandBlocked($q),'A deliberate teacher decision must remain possible.');
    unset($q['worksheetImport']);
    demandCheck(!stemStudioMultipleDemands($q),'The source rule changed a teacher-authored item.');
}

// The source audit must see the proposed controls before any key is written.
// A single field can survive only as a held response on an unresolved task.
function stemStudioModel($prompt,$input,$role,$schema,$images) {
    global $row,$count,$card;
    if (isset($input['page'])) return ['results'=>[$row]];
    demandCheck(isset($input['cards']),'An unexpected solver ran.');
    $card=$input['cards'][0];
    return ['results'=>[['index'=>0,'clean'=>true,'matches'=>true,'supported'=>true,
        'credit'=>$row['credit'],'responseCount'=>$count,'evidence'=>'Compared the calculations and page heading.']]];
}
$row=['index'=>0,'label'=>'1','kind'=>'none','settings'=>'','box'=>[],'owner'=>0,'directions'=>'',
    'parts'=>[],'prompt'=>array_key_first($multiple),'responses'=>[['kind'=>'value','box'=>[]]],
    'credit'=>['total'=>'3','parts'=>[]]];
foreach (['value'=>8,'written'=>12] as $kind=>$limit) {
    foreach (range(2,$limit+1) as $size) {
        $prompts=[];
        for ($i=0;$i<$size;++$i) $prompts[]=chr(65+$i).') Calculate the volume of sample '.($i+1).'.';
        $source=['directions'=>'Use the chart.','prompt'=>"Find each answer.\r\n".implode("\r\n",$prompts),
            'kind'=>'schematic','box'=>[8,45,700,400],'responses'=>[['kind'=>$kind,'box'=>[]]]]+$row;
        $plan=stemStudioPlanInventoryRequests($source);
        if ($size>$limit) {
            demandCheck($source===$plan,'An overlong set of requests was truncated.');
            continue;
        }
        $expected=array_replace($source,['prompt'=>'Find each answer.','parts'=>$prompts,
            'responses'=>array_fill(0,$size,$source['responses'][0])]);
        demandCheck($plan===$expected && stemStudioPlanInventoryRequests($plan)===$plan,
            'A shared diagram, direction, field kind or original label moved during planning.');
    }
}
foreach ([
    ['(i) State the frog’s habitat.','(ii) Identify the food source.','(iii) Name a predator.'],
    ['1. Calculate the area.','2. Determine the perimeter.'],
    ['Part A: What is the slope?','Part B: How far is the intercept from zero?'],
    ['(a) Find the value of 3x.','(b) Give the value of x.']
] as $prompts) {
    $plan=stemStudioPlanInventoryRequests(['prompt'=>implode("\n",$prompts)]+$row);
    demandCheck($plan['parts']===$prompts && $plan['prompt']==='' && count($plan['responses'])===count($prompts),
        'The original sequential labels or question wording changed. '.$prompts[0]);
}
$unsafe=array_merge($single,[
    "Calculate:\n1. 6 + 2\n3. 1 + 2", "Calculate:\n1. 2 + 6\n1. 3 + 5",
    'Calculate: a) 4 + 2 c) 3 + 6','Calculate: b) 3 + 3 a) 1 + 1',
    'Calculate: h) 4 + 2 i) 3 + 6 ii) 4 + 7','Calculate: a) 4 + 2 (b) 3 + 6',
    'Calculate: (5) -3 + 2 (6) -4 + 1','Calculate: (x) 4 + 2 (y) 6 + 2',
    'Choose one. (a) Give two reasons. (b) State the total.',
    'Answer two of the following. a) Name a solid. b) Name a liquid. c) Name a gas.',
    'Complete any four. a) Find x. b) Find y. c) Find z. d) Find r. e) Find t.',
    'Multiple choice. a) Give a definition. b) Name a species.',
    'Optional. (a) Find x. (b) Find y.', 'Show your work. (a) Find x. (b) Find y.',
    'What is its age? (a) Give the height. (b) Give the weight.',
    'Part 1: Find the area and perimeter. Part 2: Give the width.',
    '(a) Calculate x and find y. (b) Determine z.',
    '(i) Calculate the sum. (ii) Explain your reasoning.',
    'a) Find the angle ___. b) Find the side [blank].',
    'a) Find the angle. b) Find the area using your previous answer.',
    "a) Find x.\nb) Find y.\nGive one answer.",
    'a) Find '.str_repeat('x',1800).'. b) Find y.',
    str_repeat(' ',3001).'a) Find x. b) Find y.'
]);
foreach ($unsafe as $prompt) {
    $test=['prompt'=>$prompt]+$row;
    demandCheck(stemStudioPlanInventoryRequests($test)===$test,'Unsafe structural change: '.substr($prompt,0,90));
}
foreach ([['kind'=>'table'],['kind'=>'angles'],['owner'=>1],['parts'=>['Find y.']],
    ['responses'=>[['kind'=>'value','box'=>[10,20,40,60]]]],['responses'=>[['kind'=>'value','box'=>null]]],
    ['responses'=>[['kind'=>'value','box'=>[],'index'=>0]]],['responses'=>[['kind'=>'drawing','box'=>[]]]],
    ['responses'=>[['kind'=>'label','box'=>[]]]],['responses'=>[]],['responses'=>[true]],
    ['responses'=>array_fill(0,2,['kind'=>'written','box'=>[]])],
    ['directions'=>'Read each. a) Find x.','prompt'=>'b) Find y.']
] as $override) {
    $test=$override+$row;
    demandCheck(stemStudioPlanInventoryRequests($test)===$test,'An existing or malformed layout changed.');
}
$model=['kind'=>'none','box'=>[],'owner'=>0,'settings'=>'','label'=>'3.',
    'directions'=>"8.3 Sampling\nWrite the models for a length X and the sample mean X̄ as N(mean, standard deviation). ".
        'Show how you found the standard error.',
    'prompt'=>'Sixteen independent lengths are normal with mean 12 m and standard deviation 4 m.',
    'credit'=>['total'=>'','parts'=>[]],'parts'=>['a length X','the sample mean X̄'],
    'responses'=>array_fill(0,2,['kind'=>'value','box'=>[]])];
$work=stemStudioPlanInventoryRequests($model);
demandCheck($work['parts']===[...$model['parts'],'Standard error calculation'] &&
    $work['responses']===[...$model['responses'],['kind'=>'written','box'=>[]]] &&
    $work['directions']===$model['directions'] && $work['prompt']===$model['prompt'],
    'Missing work field for a separate model calculation');
demandCheck(stemStudioPlanInventoryRequests($work)===$work,'Repeated the standard error field');
$planned=stemStudioInventoryQuestion($work,1,'Averages',null);
demandCheck(count($planned['parts'])===3 && array_column($planned['responseLayout']['fields'],'kind')===
    ['value','value','written'] && empty($planned['verified']) && empty($planned['approved']),'Lost or approved the work field');
foreach ([
    ['parts'=>array_reverse($model['parts'])],['parts'=>['a length X','a length X']],
    ['parts'=>['a length X','the sample mean X̄ and calculation']],
    ['responses'=>[$model['responses'][0],['kind'=>'written','box'=>[]]]],
    ['responses'=>[$model['responses'][0],['kind'=>'value','box'=>[0,0,100,100]]]],
    ['directions'=>str_replace('Show how','Optionally show how',$model['directions'])],
    ['directions'=>str_replace('standard error','mean',$model['directions'])],
    ['directions'=>$model['directions'].' Use a diagram.'],['prompt'=>'Standard error = ___'],
    ['credit'=>['total'=>'6','parts'=>['2','4']]],['kind'=>'table'],['owner'=>1],['qid'=>12],['approved'=>true],
    ['responses'=>['bad',null]],['parts'=>[null,'the sample mean X̄']]
] as $edit) {
    $original=$edit+$model;
    demandCheck(stemStudioPlanInventoryRequests($original)===$original,'Changed ambiguous, scored or existing model fields');
}
$image=imagecreatetruecolor(260,110);
imagefill($image,0,0,0xffffff);
foreach (explode("\n",$row['prompt']) as $i=>$line) imagestring($image,5,12,10+25*$i,$line,0);
$path=tempnam(sys_get_temp_dir(),'studio-demands-');
try {
    imagepng($image,$path);
    $count=2;
    $draft=stemStudioInventoryPage($path,1,'Lists');
    $q=$draft['questions'][0];
    demandCheck($q['type']==='multipart' && $card['prompt']==='Calculate:' &&
        $card['parts']===['1. 14 + 3','2. 14 − 3'] && count($card['responses'])===2 &&
        $card['parts']===array_column($q['parts'],'prompt') && array_column($q['parts'],'points')===[1.5,1.5] &&
        !array_column($q['parts'],'referenceKey') && !$q['verified'],'Pre-solve grouping lost labels, points or the audit.');
    $count=1;
    demandCheck(!stemStudioInventoryPage($path,1,'Lists'),'A wrong audit count let the regenerated parts pass.');
    $row['prompt']='A rectangle is 4 cm by 5 cm. Find its area in cm² and its perimeter in cm.';
    $count=2;
    demandCheck(!stemStudioInventoryPage($path,1,'Lists'),'A disagreement about response count was ignored.');
    $count=1;
    $draft=stemStudioInventoryPage($path,1,'Lists');
    $q=$draft['questions'][0];
    demandCheck($q['points']===3 && str_contains($q['sourceWarning'],'Several requests') &&
        !stemStudioSourceReady($q),'The checkpoint concealed a potential missing answer.');
    stemStudioApplySingleResponse($q,'number','17');
    stemStudioRecordCheck($q,'fields');
    demandCheck(demandBlocked($q) && !$q['verified'],'A positive answer check removed the source hold.');
    $row['prompt']=array_key_first($multiple);
} finally {
    unlink($path);
}

// An older trace with only the first numeric sample must not become
// self-verifying when an answer is recovered or a signed draft is reopened.
$trace=['pages'=>[['page'=>1,'warnings'=>[],'questions'=>[
    ['stem'=>$row['prompt'],'kind'=>['Short'=>['sample'=>'17']],'points'=>3]]]]];
$draft=stemStudioConvertTrace(__DIR__,$trace,'Lists');
$q=stemStudioRecoverWorksheetFields($draft)['questions'][0];
demandCheck($q['number']==='17' && $q['points']===3 && demandBlocked($q) &&
    str_contains($q['sourceWarning'],'Several requests'),'A converted sample lost its key or its review requirement.');
$q['type']='essay';
$q['referenceKey']='First result: 17. Second result: 11.';
unset($q['number']);
$q['approved']=true;
demandCheck(!demandBlocked($q),'A teacher cannot combine the two answers for manual grading.');

// The local arithmetic solver and the editor already have separate fields.
// Neither the calculation heading nor a figure for a different part is a list.
$row['parts']=['1) 14 + 3','2) 14 - 3'];
$row['responses'][]=$row['responses'][0];
$row['prompt']='Calculate:';
$q=stemStudioInventoryQuestion($row,1,'Lists',null);
$q['sourceCheck']=$check;
demandCheck(stemStudioFillArithmeticFields($q) && $q['verified'] && !demandBlocked($q),
    'Two independently keyed local calculations were held.');
$strip=imagecreatetruecolor(400,60);
imagefill($strip,0,0,0xffffff);
$ink=random_int(1,0x555555);
foreach (range(0,10) as $i) imagefilledellipse($strip,20+35*$i,30,13,13,$ink);
imagesavealpha($strip,true);
ob_start();
imagepng($strip);
$bytes=ob_get_clean();
$file=__DIR__.'/../assessment/qimages/studio-'.hash('sha256',$bytes).'.png';
if (!is_file($file)) register_shutdown_function(static function () use ($file) {
    if (is_file($file)) unlink($file);
});
$q['diagram']=['id'=>stemStudioSaveImage($bytes),'alt'=>'Strip of marked points'];
$q['responseLayout']['owner']=2;
$q['responseLayout']['figureBox']=[10,15,510,540];
$q['parts'][1]['prompt']='2) Count the marked points.';
stemStudioRecordCheck($q,'fields');
demandCheck(!stemStudioMultipleDemands($q) && $q['verified'] &&
    str_contains(stemStudioCompileQuestion($q,true)['text'],'Figure for Part 2'),'Part ownership changed.');
foreach ([array_key_first($multiple),'a) How many red beads and how many blue beads are left, respectively?'] as $undercount) {
    $q['parts'][0]['prompt']=$undercount;
    stemStudioRecordCheck($q,'fields');
    demandCheck(!$q['verified'] && demandBlocked($q),'An undercounted child escaped when it had a sibling.');
}
$q['parts'][0]['prompt']='1) 14 + 3';
stemStudioUpdateVerification($q);
stemStudioRecordCheck($q,'fields');
demandCheck($q['verified'] && empty($q['sourceWarning']) && !demandBlocked($q),'Editing the child did not clear its hold.');
echo "$checks independent request and approval checks passed.\n";
