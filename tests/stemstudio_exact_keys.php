<?php
// Imported keys take no margin that nobody stated, and a key that cannot be
// told exact or rounded is held for the teacher. Synthetic and offline.
if (PHP_SAPI!=='cli') exit(2);
require_once __DIR__.'/../includes/sanitize.php';
require_once __DIR__.'/../includes/stemstudio.php';
require_once __DIR__.'/../includes/stemstudioauthor.php';
require_once __DIR__.'/../includes/stemstudioconversion.php';
$GLOBALS['CFG']['GEN']['filesigsecret']=[str_repeat('e',32)];
$DBH=new PDO('sqlite::memory:');
$myrights=40;
$_SESSION=['graphdisp'=>1,'mathdisp'=>9,'userprefs'=>['graphdisp'=>1,'drawentry'=>1]];
$_SERVER['HTTP_HOST']='localhost';
$_SERVER['REMOTE_ADDR']='127.0.0.1';
$imasroot='';
$stemStudioLiveScoring=false;
$stemCellMeaningTestJudge=static function(){throw new RuntimeException('Unexpected meaning check');};
$checks=0;
function exactCheck(bool $ok,string $reason): void {
    global $checks;
    if (!$ok) throw new RuntimeException($reason);
    ++$checks;
}
function exactTable(string $prompt,array $header,array $rows,bool $import=true): array {
    $table=[$header];
    foreach ($rows as $row) $table[]=array_map(static fn($c)=>is_array($c)?['answer'=>$c[0]]:$c,$row);
    return ['type'=>'table','points'=>8,'prompt'=>$prompt,'table'=>['rows'=>$table],'approved'=>true]+
        ($import?['worksheetImport'=>true]:[]);
}
// Credit for one response in the box at $index, leaving the others empty.
function exactScore(array $q,int $index,string $response): float {
    global $DBH;
    $compiled=stemStudioCompileQuestion($q,true);
    $_POST=['qn'.(1000+$index)=>$response];
    $result=stemStudioStandalone($DBH,$compiled,7,true)->scoreQuestion(0);
    $_POST=[];
    exactCheck(empty($result['errors']),'Scoring error '.json_encode($result['errors']));
    return (float)$result['raw'][$index];
}
function exactCases(array $q,int $index,array $pass,array $fail,string $name): void {
    foreach ($pass as $value) exactCheck(exactScore($q,$index,$value)===1.0,"$name rejected $value");
    foreach ($fail as $value) exactCheck(exactScore($q,$index,$value)===0.0,"$name accepted $value");
}
function held(array $table): bool {
    return stemStudioTeacherGradedTable($table) && stemStudioTableInstructionNotice($table)!==null;
}

// Grid readings and the speeds worked out from them.
$waves=exactTable("Count grid squares to measure each wave. Use the scale to change squares into meters, then find the speed with v = f × λ.\n".
    "1 cm = 0.01 m. Wave A: 1 square = 1 cm. Frequency = 4 Hz. Wave B: 1 square across = 0.5 m, 1 square up = 0.1 m. ".
    "Frequency = 0.5 Hz. Wave C: 1 square across = 2 cm, 1 square up = 1 cm. Frequency = 5 Hz.",
    ['Wave','Wavelength (squares)','Wavelength (m)','Amplitude (squares)','Amplitude (m)','Frequency','Speed v = f × λ'],
    [['A',['10'],['0.10 m'],['2'],['0.02 m'],'4 Hz',['0.4 m/s']],
     ['B',['12'],['6 m'],['3'],['0.3 m'],'0.5 Hz',['3 m/s']],
     ['C',['6'],['0.12 m'],['2'],['0.02 m'],'5 Hz',['0.6 m/s']]]);
exactCheck(!held($waves),'Held an exact grid table: '.stemStudioTableInstructionNotice($waves));
foreach ([
    1=>[['0.1','.1','0.10','.10','0.100'],['0.096','0.104','0.105','0.11','0.09']],
    3=>[['0.02','.02','0.020'],['0.016','0.024','0.025','0.03']],
    4=>[['0.4','.4','0.40'],['0.351','0.41','0.44','0.449','0.39','0.4001']],
    8=>[['0.3','.3','0.30'],['0.251','0.34','0.35','0.29']],
    11=>[['0.12','.12','0.120'],['0.116','0.124']],
    13=>[['0.02','.020'],['0.016','0.024','0.025']],
    14=>[['0.6','.6','0.60'],['0.551','0.61','0.64','0.649']],
] as $index=>[$pass,$fail]) exactCases($waves,$index,$pass,$fail,"Waves box $index");

// A quotient that never ends is held to the printed key: no margin is
// assumed. Stating one, in the worksheet or on the cell, widens it.
$speed=exactTable('Find each speed.',['Distance (m)','Time (s)','Speed (m/s)'],
    [['10','3',['3.33']],['2','3',['0.667']]]);
exactCheck(!held($speed),'Held a recognisably rounded key');
exactCases($speed,0,['3.33','3.330'],['3.3333','3.333333','3.3','3.34','3.4','3.32','10/3'],'Ten thirds');
exactCases($speed,1,['0.667','.6670'],['0.6667','0.666667','0.67','0.668','0.66','0.7'],'Two thirds');
$stated=$speed;
$stated['prompt'].=' Accept answers within 0.005.';
// A table stating its own margin is left for the teacher to set a rule.
exactCheck(held($stated),'Graded a stated tolerance as exact');
$widened=$speed;
$widened['table']['rows'][1][2]=['answer'=>'3.33','grading'=>'number','tolerance'=>'0.004'];
exactCases($widened,0,['3.33','3.3333'],['3.335','3.32'],'Teacher tolerance');
// The same quotient beside a scale reading cannot be told apart.
$mixed=exactTable('Read each value from the graph.',['Reading','Divisor','Length'],[['10','3',['3.33']]]);
exactCheck(held($mixed),'Did not hold a quotient on a scale worksheet');
// Another rounded key in the row cannot make 0.33 exact by 1 − 0.67.
$shares=exactTable('Complete the chart.',['Part','Whole','Share','Rest'],[['1','3',['0.33'],['0.67']]]);
exactCheck(held($shares),'Called two rounded shares exact');
exactCases($shares,0,['0.33','.330'],['0.3333','0.34'],'Share');
exactCases($shares,1,['0.67','.670'],['0.6667','0.68'],'Rest');
// A reciprocal is not read off the grid its worksheet counts.
$period=exactTable('Count grid squares to read each wave.',['Frequency','Period (s)'],[['3 Hz',['0.33']]]);
exactCases($period,0,['0.33'],['0.3333','0.34'],'Period');
// π in the directions does not round a column that does not use it.
$diameter=exactTable('Use 3.14 for π.',['Radius','Diameter'],[['0.2',['0.4']]]);
exactCheck(held($diameter),'Loosened a diameter without saying');
// A printed stand-in for an irrational number.
$circle=exactTable('Use 3.14 for π. Find each area.',['Radius','Area'],[['5',['78.5']]]);
exactCases($circle,0,['78.5','78.50'],['78.54','79','78.6'],'Circle');
exactCheck(!held($circle),'Held a printed approximation');
// Reference masses differ between tables, but no allowance is assumed.
$mass=exactTable('Complete the chart.',['Element','Atomic mass'],[['Cl',['35.45']]]);
exactCases($mass,0,['35.45'],['35.453','35.6'],'Atomic mass');
exactCheck(!held($mass),'Held a reference mass');
// Exact arithmetic on the row.
$product=exactTable('Complete the chart.',['Price','Count','Cost'],[['0.25','3',['0.75']]]);
exactCases($product,0,['0.75','.75'],['0.754','0.8'],'Product');

// Nothing shows what kind 1.59 is: exact, and held for the teacher.
$unknown=exactTable('Complete the chart.',['Sample','Reading'],[['Item',['1.59']]]);
exactCheck(held($unknown),'Did not hold an unclear key');
exactCheck(stemStudioTableModes(['questions'=>[$unknown]])[0]['1.1']==='unsure','Wrong editor mode');
exactCases($unknown,0,['1.59','1.590'],['1.6','1.594','1.7'],'Unclear key');
// A computed column on a counting worksheet is not a reading.
$density=exactTable('Count the squares for each block, then complete the chart.',['Block','Density'],[['A',['2.7']]]);
exactCheck(held($density),'Called an unreproduced calculation exact');
// Unit conversions only move the decimal point.
$volume=exactTable('Complete the table.',['Volume (mL)','Volume (L)'],[['750',['0.75']]]);
exactCheck(!held($volume),'Held a unit conversion');
exactCases($volume,0,['0.75','.750'],['0.754','0.8'],'Conversion');
// Teacher-authored tables are untouched.
$authored=exactTable('Count the grid squares.',['Wave','Speed'],[['A',['0.4']]],false);
exactCheck(!held($authored) && str_contains(stemStudioCompileQuestion($authored,true)['control'],'$abstolerance[0] = 0.05'),
    'Changed a hand-authored table');

// Number fields created by the importer.
function imported(string $number,string $prompt): array {
    return stemStudioImportedNumber(['type'=>'number','worksheetImport'=>true,'number'=>$number],$prompt);
}
foreach ([['400','How many seats are there in total?'],['0.4','Measure the length with a ruler.'],
    ['0.75','Find 0.25 × 3.']] as [$key,$prompt])
    exactCheck((imported($key,$prompt)['tolerance']??null)==='0' && !isset(imported($key,$prompt)['sourceWarning']),"Not exact: $key");
foreach ([['3.33','Find 10 ÷ 3.'],['78.5','Use 3.14 for π to find the area of a circle with radius 5.']] as [$key,$prompt])
    exactCheck(!isset(imported($key,$prompt)['tolerance']) && !isset(imported($key,$prompt)['sourceWarning']),"Not rounded: $key");
$unclear=imported('1.59','Solve for x.');
exactCheck(!isset($unclear['tolerance']) && str_contains($unclear['sourceWarning'],'tolerance of 0'),'Unclear number not flagged');
foreach ([['4','How many sides does the shape have?'],['12','Count the tiles.'],['12','Find 3 × 4.'],['64','Find the missing angle p.'],
    ['5','a. Length AB = ___ cm'],['64','Find the missing angle in the diagram.'],
    ['64','Find angle p in the parallelogram.'],['6','How many parallelograms are there?'],
    ['3','How many parameters does it have?']] as [$key,$prompt])
    exactCheck((imported($key,$prompt)['tolerance']??null)==='0',"Count not exact: $prompt");
// A whole number can be a rounded result.
// Trigonometry written out in words is still rounded.
exactCheck(!isset(imported('127','Use the cosine rule to find angle p.')['tolerance']),'Trigonometry silently exact');
foreach (['1200','700'] as $key)
    exactCheck(isset(imported($key,'Find the distance.')['sourceWarning']),"Large integer silently exact: $key");
foreach (['How many moles are in the sample?','Find the mass of the sample.','How many grams remain?'] as $prompt)
    exactCheck(!isset(imported('12',$prompt)['tolerance']) && isset(imported('12',$prompt)['sourceWarning']),
        "Integer silently exact: $prompt");
exactCheck(stemStudioImportedNumber(['type'=>'number','number'=>'4','tolerance'=>'0.5'],'x')['tolerance']==='0.5',
    'Replaced a supplied tolerance');

// Prism keys take no margin, including a result printed rounded.
function prism(string $lengths,string $reference): array {
    $q=['type'=>'essay','points'=>2,'worksheetImport'=>true,'referenceKey'=>$reference,
        'prompt'=>"Find the volume and surface area of this triangular prism.\n".$lengths,
        'diagram'=>['id'=>'prism','source'=>'prism','alt'=>'Prism','params'=>[]]];
    stemStudioRecoverPrism($q);
    return array_column($q['parts']??[],'tolerance');
}
exactCheck(prism("3 cm\n4 cm\n5 cm\n7 cm",'Volume: 42 cm³; surface area: 96 cm².')===['0','0'],'Exact prism keys');
// 1.5 cm³ times 1.25 is 1.875, printed to two places.
exactCheck(prism("1.5 cm\n2 cm\n2.5 cm\n1.25 cm",'Volume: 1.88 cm³; surface area: 10.5 cm².')===['0','0'],
    'Rounded prism key');

// Measured quantities written with their unit.
function measuredRule(string $prompt,string $key,array $extra=[]): array {
    $item=['type'=>'string','worksheetImport'=>true,'prompt'=>$prompt.' ___','blankanswer'=>$key,
        'blankalt1'=>'','blankalt2'=>'','quantityAnswer'=>'measure','quantityUnit'=>'','points'=>1]+$extra;
    $compiled=['control'=>'','text'=>'$answerbox'];
    stemStudioQuantityRules($item,$compiled);
    return $compiled;
}
$graph=['diagram'=>['id'=>'g','source'=>'g','alt'=>'Graph','params'=>[]]];
exactCheck(!str_contains(measuredRule('Read the distance at 2 s from the graph.','0.4 m',$graph)['control'],'+near'),
    'Kept a margin on a graph reading');
exactCheck(!str_contains(measuredRule('Measure the wavelength with a ruler.','0.4 m')['control'],'+near'),
    'Kept a margin on a ruler reading');
exactCheck(!str_contains(measuredRule('Find the resistance from the graph.','3.33 Ω',$graph)['control'],'+near'),
    'Kept a margin on a value worked out from a graph');
exactCheck(!str_contains(measuredRule('What is the speed of the ball?','3.33 m/s',['quantityNear'=>true])['control'],'+near'),
    'Kept a margin on a rounded quantity');
exactCheck(stemStudioQuantityMatches('3.3333 m/s','3.33 m/s','measure','',false,true),'Rejected a more precise form');
exactCheck(stemStudioShowsUnrounded('10/3 ≈ 3.33','3.33 m/s') && stemStudioShowsUnrounded('150/19.4 = 7.7319 ≈ 7.73','7.73 J') &&
    !stemStudioShowsUnrounded('The graph shows ≈ 0.4 m.','0.4 m') && !stemStudioShowsUnrounded('4 × 0.1 ≈ 0.4','0.4 m/s'),
    'Wrong rounding evidence');

// The written-quantity upgrade records what the reader's working shows.
function upgraded(string $prompt,string $key,string $work,array $extra=[]): array {
    $q=['type'=>'essay','points'=>1,'worksheetImport'=>true,'prompt'=>$prompt.' ___','referenceKey'=>$key,
        'sourceCheck'=>['version'=>1,'pageHash'=>str_repeat('a',64)],
        'responseLayout'=>['fields'=>[['kind'=>'value','box'=>[]]],'owner'=>0,'figureBox'=>[]]]+$extra;
    stemStudioUpgradeQuantities($q,[1=>$work]);
    exactCheck($q['type']==='string',"Not upgraded: $prompt");
    return $q;
}
$slash=chr(92);
$q=upgraded('What is the speed of the ball?','3.33 m/s','$10/3 '.$slash.'approx 3.33$'."\nFinal answer: 3.33 m/s");
exactCheck(!empty($q['quantityNear']) && !stemStudioPrecisionHeld($q),'Missed a LaTeX approximation sign');
$q=upgraded('Measure the length with a ruler.','4.2 cm','About 4.2 cm (rounded).'."\nFinal answer: 4.2 cm");
exactCheck(empty($q['quantityNear']) && !stemStudioPrecisionHeld($q),'Loosened a ruler reading');
$q=upgraded('What is the speed of the ball?','3.33 m/s','I rounded this.'."\nFinal answer: 3.33 m/s");
exactCheck(!empty($q['quantityNear']) && stemStudioPrecisionHeld($q),'Unsupported rounding not held');
$q=upgraded('Find the resistance from the graph.','3.33 Ω','10/3 ≈ 3.33 Ω'."\nFinal answer: 3.33 Ω",$graph);
exactCheck(!empty($q['quantityNear']) && !stemStudioPrecisionHeld($q),'Lost a shown rounding');
$q=upgraded('Find the resistance from the graph.','4 Ω','Final answer: 4 Ω',$graph);
exactCheck(stemStudioPrecisionHeld($q),'Graph calculation not held');

echo "Exact key checks passed ($checks)\n";
