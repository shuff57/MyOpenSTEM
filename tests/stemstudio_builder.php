<?php
// On a configured installation, pipe the output of tests/stemstudio_templates.mjs to this script.
if (PHP_SAPI !== 'cli') exit;
require __DIR__ . '/stemstudio_tests.php';
require_once 'includes/stemstudioconversion.php';

$questions = json_decode(stream_get_contents(STDIN),true,32,JSON_THROW_ON_ERROR);
verifyStudio(count($questions)>=515, 'Missing starters');
foreach (array_chunk($questions,50) as $chunk) foreach (stemStudioCheckDraft($DBH,['questions'=>$chunk],true) as $result) {
    verifyStudio(!isset($result['error']), $chunk[$result['index']]['title'] . ' ' . ($result['error']??''));
}
$byTitle = array_column($questions,null,'title');
$cross = $byTitle['Complete a Punnett square'];
$compiled = stemStudioCompileQuestion($cross,true);
verifyStudio(stemStudioCheckScoring($DBH,$cross,$compiled)===4,'Check correct and empty cells');
$student = stemStudioRender($DBH,$compiled,7,true,false)['html'];
verifyStudio(substr_count($student,'position:absolute')===4 && substr_count($student,'<input')===4, 'Expected four positioned answers');
$printed = stemStudioWorksheetHtml($student);
verifyStudio(!str_contains($printed,'<input') && substr_count($printed,'__________')===4 && str_contains($printed,'Tt'), 'Printable labels and blanks');
$post = $_POST;
try {
    $_POST = ['qn1000'=>'TT','qn1001'=>'Tt','qn1002'=>'Tt','qn1003'=>'TT'];
    $grades=stemStudioStandalone($DBH,$compiled,7,true)->scoreQuestion(0,[true,true,true,true]);
    verifyStudio(array_map('floatval',$grades['raw'])===[1.0,1.0,1.0,0.0], 'Partial credit is independent per cell');
} finally { $_POST=$post; }
$variant=stemStudioCompileQuestion($byTitle['Solve a linear equation'],true);
$seen=[];
foreach (range(1,16) as $seed) {
    $r=stemStudioRender($DBH,$variant,$seed,true);
    preg_match('/2x \+ 1 = (\d+)/',$r['html'],$m);
    verifyStudio(isset($m[1]) && 2*(float)$r['jsparams']['ans'][0]+1===(float)$m[1], 'Incorrect variant key');
    $seen[$m[1]]=true;
}
verifyStudio(count($seen)>1,'Variant did not change');
$units=['type'=>'number','prompt'=>'Length in meters','number'=>'3.5','points'=>1,'units'=>'m','sigfigs'=>'2','tolerance'=>'0.1'];
verifyStudio(stemStudioCheckScoring($DBH,$units,stemStudioCompileQuestion($units,true))===1,'Units and precision');
$from=stemStudioConvertTrace('/unused',['pages'=>[
    ['page'=>1,'warnings'=>[],'questions'=>[
        ['stem'=>'Evaluate each expression. ' . '$7 \\times 8$', 'kind'=>['Short'=>['sample'=>'56']]],
        ['stem'=>'Explain why.', 'kind'=>['Short'=>['sample'=>'Evidence is needed.']]],
    ], 'items'=>[['index'=>0,'question_index'=>0,'label'=>'4a'],['index'=>1,'status'=>'dropped','label'=>'4b']]],
    ['page'=>2,'warnings'=>[],'questions'=>[]],
]],'Import');
verifyStudio(!$from['questions'][0]['verified'] && isset($from['questions'][0]['sourceWarning']) && str_contains($from['questions'][0]['title'],'4a'), 'Source gap must trigger review and preserve source number');
verifyStudio(str_contains($from['reviewNotes'],'4b') && str_contains($from['reviewNotes'],'Page 2'), 'Missing source exercises are not accounted for');
verifyStudio(!stemStudioVerifiedArithmetic(['type'=>'number','number'=>'0.33','prompt'=>'1 / 3']), 'Rounded guess marked verified');
$wrong = $from['questions'][0];
$wrong['number']='55';
$badPin = $cross;
$badPin['parts'][0]['pin']['x']=101;
$badId=$cross;
$badId['diagram']['id']='../secret';
$badUnits=$units;
$badUnits['units']='m"; exit';
foreach ([$wrong,$from['questions'][1],$badPin,$badId,$badUnits,
    ['type'=>'plot','points'=>1,'prompt'=>'Graph','coordinates'=>'1,1;exit()'],
    ['type'=>'number','points'=>1,'prompt'=>'{{value}}','variants'=>"2,2\n2,3"]] as $bad) {
    try {
        stemStudioCompileQuestion($bad,true);
        verifyStudio(false,'Unapproved or invalid question passed validation');
    } catch (InvalidArgumentException $expected) { verifyStudio(true,'Expected rejection'); }
}
$reviewed = $from['questions'][1];
$reviewed['approved']=true;
verifyStudio(!str_contains(stemStudioCompileQuestion($reviewed,true)['text'],'Evidence is needed'), 'Reference key leaked');
// Native player payloads use pixels, with an origin of 225 and 22 pixels per unit.
foreach ($questions as $test) {
 if ($test['type']!=='plot') continue;
 $mode=$test['plotMode'];
 $lines=[];
 foreach(explode(';',$test['coordinates']) as $row){
    $coords=explode(',',$row);
    foreach ($coords as $i=>$n) $coords[$i]=225+($i%2?-22:22)*$n;
    if ($mode!=='dot') array_unshift($coords,['line'=>'5','lineseg'=>'5.3','vector'=>'5.4'][$mode]);
    $lines[]='('.implode(',',$coords).')';
 }
 $ans=array_fill(0,5,'');
 $ans[$mode==='dot'?1:3]=implode(',',$lines);
 $_POST=['qn0'=>implode(';;',$ans)];
 $engine=stemStudioStandalone($DBH,stemStudioCompileQuestion($test,true),7,true);
 verifyStudio($engine->scoreQuestion(0,[true])['raw'][0]===1.0, "Correct $mode submission rejected");
}
$_POST=$post;
verifyStudio(stemStudioArithmeticValue('Solve for x. 3x + 2 = 17')===5,'Linear equation check');
echo "$checks checks passed including assignment builder\n";

$valid=[
    ['Find the area of a rectangle with length 8 and width 5.',40],
    ['Find the area of a triangle with base 5 and height 3.',7.5],
    ['Find the slope of the line through (2, 3) and (6, 11).',2],
    ['Find the hypotenuse of a right triangle with legs 3 and 4.',5],
    ['Evaluate sin(30°)',.5], ['cos60°',.5], ['tan45°',1],
    ['Find the median of 13, 4, 11, 2, 17, 9.',10], ['Find the mean of 3, 7, 10, 12.',8],
    ['Find the range of -1, 0, 5.',6], ['Find the mode of 2, 2, 3.',2],
    ['Convert 20 cm to m.',.2], ['Convert 2 kg to g.',2000],
    ['A net force of 8 N acts on a 2 kg mass. Find its acceleration in m/s².',4],
    ['A 12 V battery is connected to a 4 Ω resistor. Find the current in amperes.',3],
    ['Find the molarity of a solution with 2 mol solute in 4 L.',.5],
    ['For 2 H₂ + O₂ → 2 H₂O, how many moles of oxygen react with 8 mol of hydrogen?',4],
    ['A bag contains 3 red and 9 blue balls only. Find the probability of drawing a red ball at random.',.25],
    ['Write each as a decimal. Round to the thousandths place. 90%',.9],
    ['Evaluate each expression. (5)/(4) - (3)/(4)',.5]
];
foreach ($valid as [$prompt,$answer]) {
    $q=['prompt'=>$prompt,'type'=>'number','number'=>(string)$answer];
    verifyStudio(stemStudioVerifiedArithmetic($q),$prompt);
    $q['number']=(string)($answer+1);
    verifyStudio(!stemStudioVerifiedArithmetic($q),'Wrong key passed '.$prompt);
}
foreach (['Convert 5 m to kg','Evaluate sin(30)','Find the mean of 1, 2, 4','Find the mode of 1, 2','What is 2+3? Explain.','Find the area of a rectangle with length 3 and width 2 or 4'] as $s)
    verifyStudio(!stemStudioVerifiedArithmetic(['type'=>'number','prompt'=>$s,'number'=>'5']),'Ambiguity '.$s);
foreach ([['Expand (x+1)^2.','x^2+2x+1'],['Differentiate 3x^3 - 5x + 2.','9x^2-5'],['Evaluate 1/2 + 1/3','5/6']] as [$s,$expr]) {
    $q=['type'=>'numfunc','prompt'=>$s,'expression'=>$expr,'variables'=>'x','points'=>1];
    verifyStudio(stemStudioVerifiedArithmetic($q),$s);
    stemStudioCompileQuestion($q,true);
    $q['expression'].='+1';
    verifyStudio(!stemStudioVerifiedArithmetic($q),'Incorrect expansion');
}
foreach (['2H2 + O2 -> 2H2O'=>true,'4H2 + 2O2 -> 4H2O'=>false,'H2 + O2 -> H2O'=>false,'H2 + O2 -> H2O2'=>false] as $reaction=>$validKey) {
    verifyStudio(stemStudioVerifiedReaction('Balance: H2 + O2 -> H2O',$reaction)===$validKey,$reaction);
}
echo "$checks total checks with independent verification\n";
foreach (['6 - (1)/(6)'=>[35,6],'2 (1)/(3) + \left(-1 (2)/(3)\right)'=>[2,3],
    'Write each as a fraction. 25%'=>[1,4],'\frac{1}{2} + \frac{1}{4}'=>[3,4],
    '2/0 + 2/3'=>null,'2/(3+4)'=>null,'2/3 + 5/2 and 3/7'=>null] as $s=>$expected)
    verifyStudio(stemStudioFractionProblem($s)===$expected,$s);
echo "$checks total checks including fractions\n";
$lines=[['type'=>'string','prompt'=>'___','title'=>'Page 1 · A','blankanswer'=>'X','diagram'=>['id'=>'rectangle','alt'=>'Rectangle']],
    ['type'=>'string','prompt'=>'___','title'=>'Page 1 · 1','blankanswer'=>'','sourceWarning'=>'Review crop.'],
    ['type'=>'essay','prompt'=>'In the cell pictured above, how many chromosomes are visible?'],
    ['type'=>'essay','prompt'=>'Name the phases.']];
stemStudioReviewBlanks($lines);
verifyStudio($lines[1]['type']==='essay' && isset($lines[1]['sourceWarning']) && $lines[1]['diagram']===$lines[0]['diagram'],'Lost shared image or blank key');
verifyStudio(str_contains($lines[1]['sourceWarning'],'Review crop.'),'Lost source warning on blank');
verifyStudio($lines[2]['diagram']===$lines[0]['diagram'] && isset($lines[2]['sourceWarning']),'Lost referenced image');
verifyStudio(!isset($lines[3]['diagram']),'Unrelated exercise inherited a figure');
$ambiguous=[$lines[0],$lines[1],['type'=>'essay','prompt'=>'Use the graph above.']];
stemStudioReviewBlanks($ambiguous);
verifyStudio(!isset($ambiguous[2]['diagram']) && isset($ambiguous[2]['sourceWarning']),'Ambiguous figure assigned');
verifyStudio(str_contains($lines[0]['prompt'],'A.'),'Lost lettered label');
$multi=stemStudioConvertKind("First ___\nSecond ___",['Blank'=>['accept'=>[['2'],['72']]]],1);
verifyStudio($multi['type']==='multipart' && !isset(stemStudioCheckDraft($DBH,['questions'=>[$multi]],true)[0]['error']),'Multi-blank import failed');
$exact=stemStudioConvertKind('Evaluate each expression. $(-(4)/(5)) - (7)/(8)$',['Short'=>['sample'=>'$-(67)/(40)$']],1);
verifyStudio(stemStudioVerifiedArithmetic($exact),'Parenthesized negative fraction');
$exact['expression']='-66/40';
verifyStudio(!stemStudioVerifiedArithmetic($exact),'Wrong fraction key accepted');
echo "$checks checks passed in total\n";
verifyStudio(stemStudioPageRange([],4)===[1,4],'Default page range');
verifyStudio(stemStudioPageRange(['firstPage'=>'26'],60)===[26,26],'Single page retry');
verifyStudio(stemStudioPageRange(['firstPage'=>'11','lastPage'=>'30'],60)===[11,30],'Long document chunk');
foreach ([[0,1],[1,21],[2,1],[2,62],['x',5]] as [$a,$b]) {
    try {
        stemStudioPageRange(['firstPage'=>$a,'lastPage'=>$b],60);
        verifyStudio(false,'Invalid range accepted');
    } catch(InvalidArgumentException $expected) { verifyStudio(true,'Rejected invalid range'); }
}
echo "$checks checks passed including page selection\n";

$shared=[];
foreach (['Compare rock layer A to B.', 'Look at the left of the picture.', 'Explain the event in #2.',
          'Find the age of the rock layers in the picture.', 'Which layer formed first?', 'Calculate the median.'] as $index=>$text) {
    $shared[]=['type'=>'essay','prompt'=>$text,'title'=>'Page 1 · '.($index+1)];
}
$shared[0]['diagram']=['id'=>'strata','alt'=>'Layers'];
$twoImages=$shared;
$twoImages[4]['diagram']=['id'=>'other','alt'=>'Unrelated'];
verifyStudio(!stemStudioSharedFigureItems($twoImages),'Ambiguous figure inherited across exercises');
stemStudioReviewBlanks($shared);
foreach ([1,2,3,4] as $index) {
    verifyStudio($shared[$index]['diagram']===$shared[0]['diagram'] && isset($shared[$index]['sourceWarning']),'Missing shared science diagram');
}
verifyStudio(!isset($shared[5]['diagram']),'Unrelated question inherited a shared image');
echo "$checks checks passed including shared figures\n";
$prose=stemStudioConvertKind('Pay \$35 for $x < 4$ and <b></b>save \$7.', ['Short'=>['sample'=>'']], 1);
verifyStudio($prose['prompt']==='Pay $35 for \(x < 4\) and save $7.','Currency and inequality did not survive import');
$tex=stemStudioConvertKind('Compare $\$20 + x$ with $y > 4$.', ['Short'=>['sample'=>'']], 1);
verifyStudio($tex['prompt']==='Compare \(\$20 + x\) with \(y > 4\).','Changed currency inside math');
echo "$checks checks including native transcription\n";

foreach ([[],[[],[]],[[' '],['']]] as $answers) {
    $empty=stemStudioConvertKind('Complete the entries.', ['Blank'=>['accept'=>$answers]], 1);
    verifyStudio(stemStudioNeedsReference($empty),'Empty answers must remain unresolved');
}
verifyStudio(!stemStudioNeedsReference($multi),'Keep multipart supplied answers');
$parent=['type'=>'multipart','parts'=>[['type'=>'essay','prompt'=>'Explain.']]];
verifyStudio(stemStudioNeedsReference($parent),'Missing multipart explanation');
verifyStudio(!stemStudioNeedsReference($parent+['referenceKey'=>'0']),'Keep zero reference');
$interest='Use simple interest to find the ending balance. $1,000.50 at 5% for 1 1/2 years.';
verifyStudio(stemStudioInterestReference($interest)==='$1,075.54','Fractional years and cents');
verifyStudio(stemStudioInterestReference(str_replace('1 1/2','1/0',$interest))===null,'Invalid duration');
verifyStudio(stemStudioInterestReference($interest.' Apply fees.')===null,'Do not ignore new conditions');
$compound='Find the total value of the investment after the time given. $100 at 10% compounded semiannually for 1 year.';
verifyStudio(stemStudioInterestReference($compound)==='$110.25','Round once at maturity');
$crossPrompt='Find the cross product of the given vectors. \vec{a} × \vec{b} \vec{a} = (1, 0, 0) \vec{b} = (0, 1, 0)';
verifyStudio(stemStudioVectorReference($crossPrompt)==='⟨0, 0, 1⟩','Right-handed basis');
verifyStudio(stemStudioVectorReference(str_replace('a} × \vec{b','b} × \vec{a',$crossPrompt))===null,'Avoid reversing cross products');
verifyStudio(stemStudioVectorReference(str_replace('{b}','{a}',$crossPrompt))===null,'Duplicate names');
verifyStudio(stemStudioVectorReference('Find the area of a triangle with the given vertices. A = (1,1,1) B = (4,1,1) C = (1,5,1)')==='6 square units (cross product ⟨0, 0, 12⟩)','Translate triangle vertices');
verifyStudio(stemStudioVectorReference('Find the volume of a parallelepiped with the given vectors as adjacent edges. \vec{a} = (3,0,0) \vec{b} = (0,0,2) \vec{c} = (0,5,0)')==='30 cubic units','Unsigned volume');
$refs=['questions'=>[['type'=>'essay','prompt'=>$compound,'points'=>1],['type'=>'essay','prompt'=>$interest,'referenceKey'=>'supplied','points'=>1]],'reviewNotes'=>''];
stemStudioCompleteKeys($refs);
$calculated=$refs['questions'][0];
verifyStudio($refs['questions'][1]['referenceKey']==='supplied','Supplied reference preserved');
verifyStudio($calculated['referenceKey']==='$110.25' && stemStudioVerification($calculated)==='Interest calculation in cents','Verify using independent accumulation');
$calculated['approved']=true;
$student=stemStudioRender($DBH,stemStudioCompileQuestion($calculated,true),7,true,false)['html'];
verifyStudio(!str_contains($student,'110.25'),'Teacher reference leaked to student');
echo "$checks checks passed including reference keys\n";

// Simulate a server-issued result through save, reload and teacher preview.
$sealed=['prompt'=>'Explain why the result is even.','type'=>'essay','points'=>1,'title'=>'Short explanation',
    'referenceKey'=>'Both factors are even.','answerCheck'=>'blind','worksheetImport'=>true];
$sealed['answerSeal']=stemStudioAnswerSeal($sealed);
verifyStudio($sealed['answerSeal']!==null,'Test installation must have a file signing secret');
$roundtrip=stemStudioNormalizeDraft(json_decode(json_encode(['title'=>'Import','questions'=>[$sealed]]),true));
$restored=$roundtrip['questions'][0];
verifyStudio($restored['verified'] && !isset(stemStudioCheckDraft($DBH,$roundtrip,true)[0]['error']),'Saved check did not survive reload');
foreach (['prompt','referenceKey','answerSeal'] as $field) {
    $modified=$restored;
    $modified[$field].=' changed';
    verifyStudio(isset(stemStudioCheckDraft($DBH,['questions'=>[$modified]],true)[0]['error']),'Stale verification accepted after editing '.$field);
}
$sealed['sourceWarning']='Check the scan';
$sealed['answerSeal']=stemStudioAnswerSeal($sealed);
stemStudioUpdateVerification($sealed);
verifyStudio($sealed['answerVerified'] && !$sealed['verified'] && isset(stemStudioCheckDraft($DBH,['questions'=>[$sealed]],true)[0]['error']),'Answer check cleared a source warning');
$sealed['approved']=true;
verifyStudio(!isset(stemStudioCheckDraft($DBH,['questions'=>[$sealed]],true)[0]['error']),'Source approval did not persist');
echo "$checks checks passed including verification and source review\n";
