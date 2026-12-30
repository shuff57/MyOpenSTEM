<?php
// Synthetic print layouts. Keep directions, earlier givens and visual
// ownership attached to the correct question when a teacher shuffles it.
if (PHP_SAPI!=='cli') exit(2);
define('SIM_NAME','figurepoints');
require __DIR__.'/sim_engine.php';
require_once __DIR__.'/../includes/stemstudioconversion.php';
require_once __DIR__.'/../includes/stemstudiotrial.php';
$CFG['GEN']['filesigsecret']=[random_bytes(32)];
$checks=0;
function inventoryGuard(bool $ok,string $case): void {
    global $checks;
    if (!$ok) throw new RuntimeException($case);
    ++$checks;
}
$rayPages=[['number'=>3,'text'=>"Convex Lenses Worksheet\na) Draw a ray diagram for each to locate the image.\n".
    "b) State the characteristics (LOST).\n(1)\n(2)"],['number'=>4,'text'=>"Name: ________  Date: ____\n(3)\n(4)"]];
$selection="Which team has the median time?\nTeam | Red | Gold | Blue\nTime | 5 | 6.5 | 4\na) Red\nb) Gold\nc) Blue";
$sharedMotion=['kind'=>'schematic','settings'=>'','owner'=>0,'box'=>[50,90,480,390],
    'directions'=>'Moving objects','parts'=>['Find the speed.']];
$motion=[['label'=>'1','prompt'=>'For the object moving in a circle at constant speed, find a direction.']+$sharedMotion,
    ['label'=>'2','prompt'=>"For the object in problem 1:\nMass | 2 kg"]+$sharedMotion];
inventoryGuard(stemStudioSharedColumnFigures($motion)[1]['prompt']==="For the object moving in a circle at constant speed:\nMass | 2 kg",
    'Lost shared motion or copied an answer');
foreach (['label'=>'3','owner'=>1,'directions'=>'Circular motion','box'=>[50,91,480,390],
    'prompt'=>'For the particle moving in a circle at steady speed, compare the forces.'] as $key=>$value) {
    $changed=$motion;
    $changed[0][$key]=$value;
    inventoryGuard(stemStudioSharedColumnFigures($changed)===$changed,'Incompatible motion '.$key);
}
$emptyCredit=['credit'=>['total'=>'','parts'=>[]]];
$choicePrompt="For the object moving in a circle at constant speed, the net force points\n".
    "(a) outward\n(b) inward\n(c) forward\n(d) backward";
$attached=[
    ['prompt'=>$choicePrompt."\nGiven on the figure: r = 3 m",
        'parts'=>['The net force points: (a), (b), (c) or (d)','On the figure: Period ___ s'],
        'responses'=>[['kind'=>'label','box'=>[]],['kind'=>'value','box'=>[160,190,180,199]]]]+$emptyCredit+$motion[0],
    ['parts'=>['(a) Find the speed ___ m/s'],'responses'=>[['kind'=>'value','box'=>[130,190,150,199]]]]+
        $emptyCredit+$motion[1]];
$grouped=false;
$moved=stemStudioSharedColumnFigures($attached,$grouped);
inventoryGuard($grouped && $moved[0]['prompt']===$choicePrompt && $moved[0]['kind']==='none' &&
    $moved[0]['box']===[] && !$moved[0]['parts'] && $moved[0]['responses']===[$attached[0]['responses'][0]] &&
    str_ends_with($moved[1]['prompt'],"Mass | 2 kg\nGiven on the figure: r = 3 m") &&
    $moved[1]['parts']===[$attached[1]['parts'][0],$attached[0]['parts'][1]] &&
    $moved[1]['responses']===[$attached[1]['responses'][0],$attached[0]['responses'][1]] &&
    $moved[1]['box']===$attached[0]['box'],'Shared illustration lost a task, a value or an alternative');
inventoryGuard(stemStudioSharedColumnFigures($attached)[0]===$attached[0],'Regrouped during repair');
foreach (['credit','parts','missing','unit','overlap','outside','label','repeated','orphan','name','ambiguous',
    'held','other','sibling','words','invalid'] as $mode) {
    $changed=$attached;
    switch ($mode) {
        case 'credit': $changed[0]['credit']['total']='4';break;
        case 'parts': $changed[1]['credit']['parts']=['2'];break;
        case 'missing': unset($changed[0]['responses'][1]);break;
        case 'unit': $changed[0]['parts'][1]='On the figure: Period ___';break;
        case 'overlap': $changed[1]['responses'][0]['box']=[159,190,166,195];break;
        case 'outside': $changed[0]['responses'][1]['box']=[150,300,500,330];break;
        case 'label': $changed[1]['label']='3';break;
        case 'repeated': $changed[1]['parts'][0]='(a) Find the period ___ s';break;
        case 'orphan': $changed[1]['prompt'].="\nForce | ___";break;
        case 'name': $changed[0]['parts'][0]='The velocity points: (a), (b), (c) or (d)';break;
        case 'ambiguous': $changed[0]['prompt']=str_replace('(d)','(b)',$changed[0]['prompt']);break;
        case 'held': $changed[1]['_hold']='ambiguous';break;
        case 'other': $changed[1]['box'][0]++;break;
        case 'sibling': $changed[1]['prompt']='Find the force.';break;
        case 'words': $changed[1]['responses'][0]['kind']='written';break;
        case 'invalid': $changed[0]['parts'][1]=[];break;
    }
    $grouped=false;
    $unchanged=stemStudioSharedColumnFigures($changed,$grouped);
    inventoryGuard(!$grouped && $unchanged[0]===$changed[0] && $unchanged[1]['parts']===$changed[1]['parts'],
        'Moved fields without complete evidence '.$mode);
}
inventoryGuard(stemStudioTableDrawing($selection,$cells)!==null && $cells[1][2]==='6.5','Two-row option table');
foreach ([['c) Blue','c) Blue and Red'],['b) Gold','d) Gold'],['6.5','___'],['c) Blue','c) Red'],['4','4 ≈ 5']] as [$a,$b])
    inventoryGuard(!stemStudioTableDrawing(str_replace($a,$b,$selection)),'Unconfirmed short table '.$b);
foreach ([['prompt'=>'Read each instrument carefully.'],['directions'=>'Word bank: 0, 10, 20'],
    ['label'=>'3–5'],['prompt'=>'Use a vernier caliper.'],['prompt'=>"\xff"]] as $scan)
    inventoryGuard(stemStudioNeedsScanDetail($scan),'Missing document reader safeguard');
inventoryGuard(!stemStudioNeedsScanDetail(['label'=>'2b','prompt'=>'Calculate the scale factor.']),'Plain scan');
inventoryGuard(stemStudioNeedsScanDetail(['responses'=>array_fill(0,13,[])]),'Oversized scan table');
$firstAsk='Which objects are moving?';
$reason='How can you tell?';
$double=['prompt'=>"$firstAsk\n$reason ___",'parts'=>[$firstAsk,$reason],
    'responses'=>[['kind'=>'label','box'=>[]],['kind'=>'written','box'=>[]]]]+$sharedMotion;
inventoryGuard(stemStudioPairedQuestions($double)===['prompt'=>'']+$double,'Counted a third blank for two questions');
$together=['prompt'=>"How many forces act and what are they?\n___",
   'parts'=>['How many forces act?','What are they?']]+$double;
inventoryGuard(stemStudioPairedQuestions($together)===['prompt'=>'']+$together,'Joined questions left an extra blank');
foreach (['one','reordered','missing','more','repeated','mark','another','diagram','second','context','typed','extra'] as $why) {
    $changed=$double;
    switch ($why) {
        case 'one': array_pop($changed['responses']);break;
        case 'reordered': $changed['parts']=array_reverse($changed['parts']);break;
        case 'missing': $changed['prompt']="Why? ___";break;
        case 'more': $changed['prompt']="Name one example. ".$changed['prompt'];break;
        case 'repeated': $changed['prompt'].=" ___";break;
        case 'mark': $changed['responses'][1]['box']=[1,1,3,3];break;
        case 'another': $changed['parts'][0]='Which objects are stationary?';break;
        case 'diagram': $changed['owner']=1;break;
        case 'second': $changed['responses'][1]['kind']='value';break;
        case 'context': $changed['directions']='';break;
        case 'typed': $changed['parts'][1]=[];break;
        case 'extra': $changed['directions'].=' Why? ___';break;
    }
    inventoryGuard(stemStudioPairedQuestions($changed)===$changed,'Dropped a response '.$why);
}
$paper=imagecreatetruecolor(720,920);
imagefill($paper,0,0,0xffffff);
for ($i=0;$i<12;$i++) imageline($paper,40,60+40*$i,580,60+40*$i,0);
for ($i=0;$i<12;$i++) imageline($paper,40+35*$i,560,40+35*$i,770,0);
inventoryGuard(!stemStudioDenseScan($paper),'Small grid should get a first reading');
for ($i=12;$i<17;$i++) imageline($paper,40,60+40*$i,580,60+40*$i,0);
inventoryGuard(stemStudioDenseScan($paper),'Heavy rulings need a detailed reading');
imagefilledrectangle($paper,0,0,719,919,0xffffff);
for ($i=0;$i<24;$i++) imageline($paper,100+6*$i,200,100+6*$i,220+($i%5?0:15),0);
inventoryGuard(stemStudioDenseScan($paper),'Fine measuring ticks need a detailed reading');
imagefilledrectangle($paper,0,0,719,919,0xffffff);
for ($i=0;$i<5;$i++) imageline($paper,40,100+18*$i,145,100+18*$i,0);
inventoryGuard(!stemStudioDenseScan($paper),'A single small table gets a first reading');
for ($i=0;$i<5;$i++) imageline($paper,168,100+18*$i,259,100+18*$i,0);
inventoryGuard(stemStudioDenseScan($paper),'Crowded neighboring tables need a detailed reading');
unset($paper);
$nativeChoice=['worksheetImport'=>true,'type'=>'essay','sourceCheck'=>['version'=>1,'pageHash'=>str_repeat('a',64)],
    'responseLayout'=>['fields'=>[['kind'=>'label','box'=>[]]],'owner'=>0,'figureBox'=>[]],
    'prompt'=>"Directions: Complete each question.\nI. Particle Motion\nWhat is the SI unit of time?\n".
        "(a) meter\n(b) second\n(c) kilogram\n(d) kelvin"];
$selector=$nativeChoice;
inventoryGuard(stemStudioInventoryChoices($selector,'second') && $selector['correct']==='second' &&
    str_contains($selector['prompt'],'I. Particle Motion') && empty($selector['verified']),'Section title mistaken for a choice');
foreach (['I. Particle'=>'i. Particle','(c)'=>'(d)','(d)'=>'(e)','(a) meter'=>'(a) second',
    'I. Particle Motion'=>'B. Particle Motion','(b) second'=>'(b) None of the above'] as $a=>$b) {
    $bad=['prompt'=>str_replace($a,$b,$nativeChoice['prompt'])]+$nativeChoice;
    inventoryGuard(!stemStudioInventoryChoices($bad,'second'),'Unresolved list '.$b);
}
$rayContext=stemStudioRayDiagramSection($rayPages);
$ranges="Use the table to compare their sizes.\nPool | East | North | West\nDepth (cm) | 22.0–30 | 41–51 | 13–16.2";
inventoryGuard(stemStudioTableDrawing($ranges,$cells)!==null && $cells[1][1]==='22.0–30','Labeled range table');
foreach (['41–51'=>'15–49','West'=>'East','13–16.2'=>'16–13','(cm)'=>'','22.0–30'=>'___'] as $a=>$b)
    inventoryGuard(!stemStudioTableDrawing(str_replace($a,$b,$ranges)),'Unconfirmed range '.$b);
inventoryGuard(($rayContext[1]['labels']??[])===[3,4] && $rayContext[0]['through']===2 &&
    str_starts_with($rayContext[1]['directions'],'Convex Lenses Worksheet'),'Lost ray diagram context');
foreach (["(2) (3)","(3) (5)","(3) (4) Solutions","(3) Explain (4)","(3) (4) (4)","(3) (4) 5)"] as $badPage)
    inventoryGuard(!stemStudioRayDiagramSection([$rayPages[0],['number'=>4,'text'=>$badPage]]),'Unsafe ray continuation');
inventoryGuard(!stemStudioRayDiagramSection([$rayPages[0],['number'=>5,'text'=>'(3)']]),'Nonadjacent ray pages');
inventoryGuard(!stemStudioRayDiagramSection([$rayPages[1]]),'Missing introductory page');
$optics=imagecreatetruecolor(800,1000);
imagefill($optics,0,0,0xffffff);
$stack=[];
foreach ([220,460,700] as $index=>$center) {
    imageline($optics,100,$center,520,$center,0);
    imagearc($optics,360,$center,320,310,-48,48,0x306092);
    $stack[]=['kind'=>'schematic','owner'=>0,'settings'=>'',
        'box'=>[100,$center-106,700,$center+134],
        'responses'=>array_map(fn($k)=>['kind'=>$k,'box'=>[]],['drawing','written','written','written','written'])];
}
$clean=stemStudioRayCropRows($optics,$stack);
inventoryGuard(array_column($clean,'box')===[[100,100,700,340],[100,340,700,580],[100,580,700,834]],
    'Separate adjacent mirrors at clear seams');
foreach ([[0=>['kind'=>'grid']],[1=>['box'=>[2=>680]]],[2=>['box'=>[1=>580]]],
    [1=>['owner'=>2]],[0=>['responses'=>[0=>['kind'=>'written']]]],
    [1=>['responses'=>[1=>['box'=>[1,2,3,4]]]]]] as $change) {
    $bad=array_replace_recursive($stack,$change);
    inventoryGuard(stemStudioRayCropRows($optics,$bad)===$bad,'Changed an uncertain stack of diagrams');
}
foreach ([[110,100,114,100],[310,300,310,370],[100,415,520,415]] as [$x1,$y1,$x2,$y2]) {
    $blocked=imagecrop($optics,['x'=>0,'y'=>0,'width'=>800,'height'=>1000]);
    imageline($blocked,$x1,$y1,$x2,$y2,0);
    inventoryGuard(stemStudioRayCropRows($blocked,$stack)===$stack,'Crossed a mark or chose a second axis');
}
$scope=$rayContext[1];
$term=['type'=>'essay','worksheetImport'=>true,'points'=>0.75,'sourcePage'=>2,
    'prompt'=>"Cuticle   Root   Pollen\nStem   Leaf   Seed\n\n[blank] The three parts of the plant"];
$positions=['questions'=>array_map(fn($i)=>['title'=>'Page 2 · '.$i]+$term,[3,4,5])];
$modified=$positions;
$lists=stemStudioListPositions($modified);
foreach ($modified['questions'] as $i=>$one) {
    inventoryGuard(str_starts_with($one['prompt'],$term['prompt']."\nResponse ".($i+1).' of 3.') &&
        $one===array_replace($positions['questions'][$i],['prompt'=>$one['prompt']]),'One entry per list position');
}
$again=$modified;
stemStudioListPositions($again);
inventoryGuard($again===$modified,'Repeated the list directions');
$answered=$modified;
foreach (['Root','Stem','Leaf'] as $i=>$key) $answered['questions'][$i]['referenceKey']=$key;
$ready=$answered;
stemStudioListGuides($ready,$lists);
foreach ($ready['questions'] as $q)
    inventoryGuard(str_contains($q['referenceKey'],'Root, Stem, Leaf') && empty($q['verified']),'Allow any order');
foreach (['prompt'=>'edited','referenceKey'=>'Root','sourceCheck'=>[],'approved'=>true,'type'=>'number'] as $k=>$v) {
    $wrong=$answered;
    $wrong['questions'][1][$k]=$v;
    $keep=$wrong;
    stemStudioListGuides($wrong,$lists);
    inventoryGuard($wrong===$keep,'Changed an incomplete or edited group');
}
foreach (['','Tree','Stem and Leaf'] as $value) {
    $wrong=$answered;
    $wrong['questions'][1]['referenceKey']=$value;
    $keep=$wrong;
    stemStudioListGuides($wrong,$lists);
    inventoryGuard($wrong===$keep,'Accepted a term outside the printed bank');
}
$coord=['type'=>'number','worksheetImport'=>true,'number'=>'0',
    'prompt'=>"0   East   90°\nLatitude   Longitude\n\n[blank] The latitude of the equator"];
inventoryGuard(!stemStudioScalarNeedsReview($coord,'0°'),'Reference latitude in degrees');
foreach (['1°','0 m','90°','0 radians'] as $value)
    inventoryGuard(stemStudioScalarNeedsReview($coord,$value),'Unconfirmed coordinate: '.$value);
foreach (['90°'=>'90','equator'=>'station','0   East'=>'West   East'] as $from=>$to)
    inventoryGuard(stemStudioScalarNeedsReview(['prompt'=>str_replace($from,$to,$coord['prompt'])]+$coord,'0°'),
        'Assumed degrees without a printed coordinate');
foreach (['referenceKey'=>'root','qid'=>75,'approved'=>true,'sourcePage'=>3,'verified'=>true,
    'diagram'=>[],'sourceCheck'=>[],'title'=>'Page 2 · 7','prompt'=>'A different task'] as $key=>$value) {
    $bad=$positions;
    $bad['questions'][1][$key]=$value;
    $copy=$bad;
    stemStudioListPositions($copy);
    inventoryGuard($copy===$bad,'Changed an uncertain word bank: '.$key);
}
$scope['directions'].='*note- diagrams are not to scale';
$rayRows=array_map(static fn($i)=>['label'=>(string)$i,
    'directions'=>str_replace('*note',"\n*note",$scope['directions'])],[3,4]);
$rayChecks=[['continues'=>true],['continues'=>true]];
inventoryGuard(stemStudioDrillMatches($scope,$rayRows,$rayChecks),'Separated scale footnote');
$rayChecks[1]['continues']=false;
inventoryGuard(!stemStudioDrillMatches($scope,$rayRows,$rayChecks),'Missing visual confirmation of scope');
$rayChecks[1]['continues']=true;
$rayRows[1]['directions']=str_replace('not to scale','to scale',$rayRows[1]['directions']);
inventoryGuard(!stemStudioDrillMatches($scope,$rayRows,$rayChecks),'Changed scale warning');
foreach (['',"\f"," \r\n\t\f"] as $blank)
    inventoryGuard(stemStudioPortraitScan($blank,[1200,1600]),'Image-only page not recognized');
foreach (["0\f"," \n3. x = ___\f","\f−","\x00\f"," \fName","\xff"] as $printed)
    inventoryGuard(!stemStudioPortraitScan($printed,[1200,1600]),'Text layer bypassed');
foreach ([false,[0,0],[800,800],[1800,1200]] as $dimensions)
    inventoryGuard(!stemStudioPortraitScan("\f",$dimensions),'Unknown or landscape layout');
$force="Draw and label all forces on each body.\n".
    "1. At rest.                    2. In free fall.\n".
    "3. On a rough slope.           4. On a smooth slope.";
inventoryGuard(stemStudioNumberedTasks($force)===['count'=>4,'columns'=>2,'across'=>true],'Paired sketch cells');
foreach (['2.'=>'5.','3.'=>'2.','4.'=>'','Draw'=>'Discuss'] as $a=>$b)
    inventoryGuard(stemStudioDrawingRows(str_replace($a,$b,$force))===0,'Invalid sketch row '.$a);
inventoryGuard(!stemStudioDrawingRows('Worked example. '.$force),'Example included as a drawing cell');
inventoryGuard(!stemStudioDrawingRows($force."\n5. 42 N"),'Unpaired numerical task omitted');
$heading='Use the charge diagram to answer the questions below:';
$change='Use the following circuit diagram to answer the questions below:';
$continuation=[['number'=>4,'text'=>"$heading\n1. Which is positive?\n2. Which is negative?"],
    ['number'=>5,'text'=>"3. Which charges repel?\n4. Explain your reasoning.\n5. $change\n(a) What is the voltage?"]];
$section=stemStudioDiagramSection($continuation)[1];
inventoryGuard($section===['directions'=>$heading,'labels'=>[3,4,5],'through'=>4,'sharedDiagram'=>true],
    'Scope of a diagram across a page break');
foreach (['5.'=>'6.','3.'=>'2.','4.'=>'New section 4.','5. Use'=>'5. Explain','charges'=>'graphs on the previous page',
    '3. Which'=>"Answer key\n3. Which"] as $a=>$b) {
    $bad=$continuation;
    $bad[1]['text']=str_replace($a,$b,$bad[1]['text']);
    inventoryGuard(!stemStudioDiagramSection($bad),'Accepted broken continuation '.$a);
}
$firstCards=[];
foreach ([1,2] as $label) $firstCards[]=['title'=>"Page 4 · $label",'prompt'=>$heading."\nA question.",
    'diagram'=>['id'=>'crop'],'sourceCheck'=>['version'=>1,'pageHash'=>str_repeat('a',64)]];
inventoryGuard(stemStudioSharedReference($section,$firstCards,true)['id']==='crop','Same confirmed image');
foreach ([['sourceCheck'=>null],['sourceWarning'=>'Check me'],['diagram'=>['id'=>'different']],
    ['diagram'=>['id'=>'crop','source'=>'grid']],['prompt'=>'New heading'],['title'=>'Page 4 · 3']] as $bad)
    inventoryGuard(!stemStudioSharedReference($section,[$firstCards[0],$bad+$firstCards[1]],true),'Unsafe reference');
$continuedRows=[['label'=>'3','directions'=>$heading],['label'=>'4','directions'=>$heading],['label'=>'5','directions'=>$change]];
$scope=[['continues'=>true],['continues'=>true],['continues'=>false]];
inventoryGuard(stemStudioDrillMatches($section,$continuedRows,$scope),'Confirmed diagram scope');
foreach (array_keys($scope) as $i) {
    $bad=$scope;
    $bad[$i]['continues']=!$bad[$i]['continues'];
    inventoryGuard(!stemStudioDrillMatches($section,$continuedRows,$bad),'Unconfirmed diagram scope');
}
$mixed="Directions: Read the figure.\n1. A graph.                       3. Name a line.\n".
    "T F 2. There is a curve.          4. Match each symbol.";
inventoryGuard(stemStudioTwoColumnTasks($mixed)===4,'Interleaved true/false and matching');
inventoryGuard(!stemStudioTwoColumnTasks(str_replace('T F ','',$mixed)),'No mixed response evidence');
inventoryGuard(stemStudioTwoColumnTasks(str_replace(['T F ','Read the figure'],['_____ ','Use the figures'],$mixed))===4,
    'Matching and figures in two columns');
inventoryGuard(stemStudioStudentDrawing("Mark the center with a dot. Draw and label the forces.\nA crate at rest."),
    'The situation after the directions is still a drawing');
inventoryGuard(!stemStudioStudentDrawing("Draw the forces.\nCalculate and explain the acceleration."),
    'A force sketch cannot replace a calculation');
$columns="Directions: Read each diagram and complete the table.\n".
    "1. Read voltage.                 3. Read current.\n2. Read resistance.              4. Read energy.";
inventoryGuard(stemStudioNumberedTasks($columns)===['count'=>4,'columns'=>2],'Column-major numbering');
foreach (["Directions: Use the graphs to answer.\n1. Read time.           3. Read height.\n".
            "____ 2. True or false?    4. Match each sketch.",
        "Directions: Show your work.\n1. Estimate the shaded region.     3. Match each symbol.\n".
            "T F 2. The mean is 6.            4. Explain."] as $mixedPage) {
    inventoryGuard(stemStudioTwoColumnTasks($mixedPage)===4,'Missed mixed two-column response formats');
    inventoryGuard(stemStudioTwoColumnTasks(str_replace('Match each','Read each',$mixedPage))===0,
        'Spurious mixed page');
}
foreach (['3.'=>'4)','4.'=>'5.','Directions:'=>'Questions:','diagram'=>'note','complete the table'=>'use the meter'] as $a=>$b)
    inventoryGuard(stemStudioNumberedTasks(str_replace($a,$b,$columns))===null,'Invalid columns '.$a);
$sheet="Label the figures.\n1) Green\n2) Red\n3) Yellow\n4) Blue";
inventoryGuard(stemStudioNumberedTasks($sheet)===['count'=>4,'columns'=>1],'Consecutive numbered pictures');
foreach (["\n5)","\n5. 3m", "\n1. Repeat","\nAnswer key","\nNext page"] as $suffix)
    inventoryGuard(stemStudioNumberedTasks($sheet.$suffix)===null,'Unsafe count '.$suffix);
$base=['kind'=>'none','directions'=>'','parts'=>[],'prompt'=>'','responses'=>[],'owner'=>0,'settings'=>'','box'=>[]];
$figure=['box'=>[60,70,315,390],'kind'=>'schematic','directions'=>'Use SI units.']+$base;
$first=['label'=>'1','prompt'=>'Find the current.']+$figure;
$next=['label'=>'2','prompt'=>'Use the diagram in problem 1.','parts'=>['Find the power.']]+$figure;
inventoryGuard(stemStudioSharedColumnFigures([$first,$next])[1]['prompt']==='Use the diagram shown.','Keep same crop');
foreach (['kind'=>'none','settings'=>'new','box'=>[60,70,315,391],'owner'=>1,'parts'=>[],
    'prompt'=>'Use the answer in problem 1.'] as $k=>$v) {
    $rows=[$first,[$k=>$v]+$next];
    inventoryGuard(stemStudioSharedColumnFigures($rows)===$rows,'Changed a dependent reference '.$k);
}
$motion=['prompt'=>'Pulley system: m₁ = 2 kg and m₂ = 7 kg. Find a and T.']+$first;
$repeat=['prompt'=>"The masses in problem 1 are doubled. Calculate the tension.\nProblem 1 givens: Pulley system with m₁ = 2 kg and m₂ = 7 kg.",
    'parts'=>['Find the tension.']]+$next;
$copied=stemStudioCopiedGivens([$motion,$repeat])[1]['prompt'];
inventoryGuard(!str_contains(strtolower($copied),'problem 1') && str_contains($copied,'m₂ = 7 kg'),'Missing source givens');
foreach (['m₂ = 7'=>'m₂ = 9','kg'=>'g','Pulley system'=>'Cart system'] as $s=>$v) {
    $pair=[$motion,['prompt'=>str_replace($s,$v,$repeat['prompt'])]+$repeat];
    inventoryGuard(stemStudioCopiedGivens($pair)===$pair,'Reused inconsistent quantities '.$s);
}
$time=['prompt'=>'If the half-life of the sample from question 1 is 45 minutes, how many hours did it take to decay from 160 atoms to 10 atoms?']+$base;
$standalone=stemStudioStandaloneDecay($time);
inventoryGuard(!str_contains($standalone['prompt'],'from question') && str_contains($standalone['prompt'],'160 atoms'),'Self contained decay');
foreach (['160 atoms'=>'the starting number','45 minutes'=>'unknown','10 atoms'=>'the final count'] as $s=>$v) {
    $q=['prompt'=>str_replace($s,$v,$time['prompt'])]+$time;
    inventoryGuard(stemStudioStandaloneDecay($q)===$q,'Removed required information');
}
$age=['prompt'=>'Can you determine the age of an object by examining its half-life? Explain.']+$base;
$uses=['prompt'=>'In what other ways might it be useful to know a sample’s half-life?']+$base;
inventoryGuard(str_starts_with(stemStudioDecayContext([$age,$uses])[1]['prompt'],'Besides determining age'),'Age exclusion lost');
inventoryGuard(stemStudioDecayContext([$base,$uses])===[$base,$uses],'Added unprinted context');
$chart=['kind'=>'table','directions'=>'Use the chart to answer the following questions.',
    'prompt'=>"Use this data.\nTeam | Wins\nGreen | 3\nRed | 6"]+$figure;
inventoryGuard(stemStudioSharedChartHeadings([$chart,$chart])[1]['directions']==='Use the attached chart to answer this question.',
    'Chart directions lost');
foreach (['Green'=>'Blue','Red'=>'___','6'=>'5'] as $s=>$v) {
    $pair=[$chart,['prompt'=>str_replace($s,$v,$chart['prompt'])]+$chart];
    inventoryGuard(stemStudioSharedChartHeadings($pair)===$pair,'Shared a changed chart');
}
$f=['kind'=>'value','box'=>[]];$text=['kind'=>'written','box'=>[]];$label=['kind'=>'label','box'=>[]];
$rules=['prompt'=>'State the two equations for this circuit.','parts'=>['A. V = ___','B. I = ___'],
    'responses'=>[$f,$f]]+$base;
inventoryGuard(stemStudioEquationResponses($rules)['responses']===[$text,$text],'Equations became measurements');
$bad=['parts'=>['A. V = ___','B. V = ___']]+$rules;
inventoryGuard(stemStudioEquationResponses($bad)===$bad,'Duplicate equation names');
$triangle=['directions'=>'Determine whether the triangles in each pair are similar. If so, state how you know they are similar and complete the similarity statement.',
    'prompt'=>'ΔGHI ∼ ___','parts'=>['Similar?','Why?','ΔGHI ∼ ___'],'responses'=>[$label,$text,$label]]+$figure;
inventoryGuard(stemStudioSimilarityResponses($triangle)['responses']===[$f,$text,$f],'Conditional names became exclusive labels');
$bad=['prompt'=>'ΔHIG ∼ ___']+$triangle;
inventoryGuard(stemStudioSimilarityResponses($bad)===$bad,'Changed mismatched vertices');
$review=['supported'=>true,'matches'=>true,'clean'=>false,'evidence'=>'A stray letter appears at the edge of the crop.'];
inventoryGuard(stemStudioStrayCropEdge($figure,$review),'Did not offer a tighter crop');
foreach (['The answer is visible.','A label is missing.','Uncertain.','Includes handwriting.'] as $suffix)
    inventoryGuard(!stemStudioStrayCropEdge($figure,['evidence'=>$review['evidence'].' '.$suffix]+$review),'Unsafe crop '.$suffix);
$data=['index'=>0,'label'=>'1','directions'=>'Find the mean, median, mode, range and standard deviation of each data set.',
    'parts'=>['a) −3, 4, 4, 9','b) 1.50, 3.2, 8.0'],'responses'=>[$text,$text],'credit'=>['total'=>'','parts'=>[]]]+$base;
$split=stemStudioExpandDataSets([$data]);
inventoryGuard($split && array_column($split,'label')===['1a','1b'] && count($split[0]['parts'])===5 &&
    str_contains($split[1]['prompt'],'1.50'),'Split statistics lost precision');
inventoryGuard(array_column($split[0]['responses'],'kind')===['value','value','value','value','written'] &&
    array_column($split[1]['responses'],'kind')===['written','value','written','value','written'],'Ambiguous measures became numeric');
inventoryGuard(stemStudioDataSetNumbers('1, 4, 4, 9, 9',false)===[0=>'5.4',1=>'4',3=>'8'],'Tied modes');
inventoryGuard(stemStudioDataSetNumbers('−3, 2, 3, 8',true)===[1=>'2.5'],'Quartile convention');
inventoryGuard(stemStudioDataSetNumbers('1,250, 2,500, 5,000',false)===[],'Ambiguous commas');
inventoryGuard(stemStudioDataSetNumbers('2 cm, 4 cm, 4 cm',false)===[],'Dropped units');
foreach (['b)'=>'c)','8.0'=>'x','3.2'=>'3, twenty']as $s=>$v) {
    $bad=['parts'=>str_replace($s,$v,$data['parts'])]+$data;
    inventoryGuard(stemStudioExpandDataSets([$bad])===null,'Split unsupported data');
}
echo "$checks inventory context checks passed\n";
