<?php
// Units and counted nouns a question names itself, and the other ways a table
// word may be written. Each rule is shown accepting and refusing, through the
// real compiler and scorer. Synthetic data, offline.
if (PHP_SAPI!=='cli') exit(2);
require_once __DIR__.'/../includes/sanitize.php';
require_once __DIR__.'/../includes/stemstudio.php';
require_once __DIR__.'/../includes/stemstudioauthor.php';
require_once __DIR__.'/../includes/stemstudioconversion.php';
require_once __DIR__.'/../includes/worksheettable.php';
require_once __DIR__.'/../includes/worksheetroundingrules.php';
require_once __DIR__.'/../includes/stemstudioverify.php';
$GLOBALS['CFG']['GEN']['filesigsecret']=[str_repeat('t',32)];
$DBH=new PDO('sqlite::memory:');
$myrights=40;
$_SESSION=['graphdisp'=>1,'mathdisp'=>9,'userprefs'=>['graphdisp'=>1,'drawentry'=>1]];
$_SERVER['HTTP_HOST']='localhost';
$_SERVER['REMOTE_ADDR']='127.0.0.1';
$imasroot='';
$stemStudioLiveScoring=false;
$checks=0;
$failures=[];
function namedCheck(bool $ok,string $why): void {
    global $checks,$failures;
    ++$checks;
    if (!$ok) $failures[]=$why;
}
function compiled(array $item,string $name): ?array {
    try { return stemStudioCompileQuestion($item,true); }
    catch (Throwable $e) { namedCheck(false,"$name did not compile: ".$e->getMessage()); return null; }
}
// Each response alone in the box at $slot (null for a one-box card).
function namedCases(array $item,array $pass,array $fail,string $name,?int $slot=null,?string $edit=null): void {
    global $DBH;
    if (!($question=compiled($item,$name))) return;
    if ($edit!==null) {
        // A teacher corrects the key in the question editor.
        $line='/^(\$answer'.($slot===null?'':'\['.$slot.'\]').' = )["\'0-9][^\n]*$/m';
        $question['control']=preg_replace_callback($line,static fn($m)=>$m[1].$edit,$question['control'],1,$changed);
        namedCheck($changed===1,"$name: no key line\n".$question['control']);
    }
    foreach ([[$pass,1.0],[$fail,0.0]] as [$responses,$expected]) foreach ($responses as $response) {
        $_POST=['qn'.($slot===null?0:1000+$slot)=>$response];
        $result=stemStudioStandalone($DBH,$question,7,true)->scoreQuestion(0);
        $_POST=[];
        $got=(float)($result['raw'][$slot??0]??-1);
        namedCheck($got===$expected,"$name ".($expected?'refused ':'accepted ').
            json_encode($response,JSON_UNESCAPED_UNICODE));
    }
}
function namedCard(string $number,string $prompt,array $extra=[]): array {
    return $extra+['type'=>'number','title'=>'Card','points'=>1,'worksheetImport'=>true,'approved'=>true,
        'tolerance'=>'0','prompt'=>$prompt,'number'=>$number];
}
// One answer cell under $header. Its row label is "Item".
function namedSheet(string $header,array $cell,string $prompt='Complete the chart.',array $extra=[]): array {
    return $extra+['type'=>'table','title'=>'Table','points'=>1,'worksheetImport'=>true,'approved'=>true,
        'prompt'=>$prompt,'table'=>['rows'=>[['Sample',$header],['Item',$cell]]]];
}

// An implied survey count can take its noun from the preceding question.
$survey=['type'=>'multipart','title'=>'Survey','worksheetImport'=>true,'approved'=>true,'points'=>1,
    'prompt'=>'Use the frequency table from a survey of different age groups.',
    'parts'=>[['type'=>'number','prompt'=>'How many people were undecided?','number'=>'8','points'=>.5,'tolerance'=>'0'],
        ['type'=>'number','prompt'=>'For ages 18–24 how many were against the proposal?','number'=>'42','points'=>.5,'tolerance'=>'0']]];
namedCases($survey,['42','42 people'],['43 people','42 years','42 votes','42 percent','42 students'],'survey count',1);
namedCases(['prompt'=>'Use the frequency table.']+$survey,['42'],['42 people'],'missing survey context',1);
$survey['parts'][0]['prompt']='How many votes were recorded?';
namedCases($survey,['42'],['42 people'],'missing noun',1);

// ---- A counted noun.
$seats='A theater has 18 seats in row 1 and each row has 4 more seats. How many in row 9?';
namedCases(namedCard('50',$seats),['50','50 seats','50 Seats','50 seats.'],
    ['49 seats','50 rows','50 chairs','50 seats left','50 m','about 50 seats','50 seats 3','seats'],'counted before');
namedCases(namedCard('50',$seats),['60 seats','60'],['50','50 seats'],'counted, edited key',null,'60');
namedCases(namedCard('1',"A bag holds 3 marbles. You take 2 marbles. How many are left?"),['1','1 marble','1 marbles'],
    ['1 bag'],'singular');
foreach ([
    'one count only'=>['24','There are 4 boxes. Each box holds 6. How many in all?','24 boxes'],
    'two nouns'=>['17','She has 12 apples and 5 pears, then 3 apples and 2 pears. How many in all?','17 apples'],
    'a measure'=>['4','A rope is 12 meters long. Cut pieces of 3 meters. How many are there?','4 meters'],
    'no how many'=>['50','A theater has 18 seats in row 1 and 4 more seats after. Find row 9.','50 seats'],
    'pairs'=>['6','Sam has some shoes. How many pairs of shoes are there?','6 shoes'],
    'dozens'=>['5','The baker has 60 eggs. How many dozen eggs are there?','5 eggs'],
    'needed'=>['5','A van holds 8 students. 40 students are going. How many are needed?','5 students'],
    'will be needed'=>['5','A van holds 8 students. 40 students are going. How many will be needed?','5 students'],
    'must be used'=>['5','A van holds 8 students. 40 students are going. How many in all must be used?','5 students'],
] as $name=>[$key,$prompt,$wrong]) namedCases(namedCard($key,$prompt),[$key],[$wrong],$name);

foreach (['How many are left?','How many are there now?','How many will there be in row 9?'] as $ask)
    namedCases(namedCard('50','There are 18 seats and 4 more seats. '.$ask),['50','50 seats'],['50 rows'],$ask);

// ---- A degree mark where the directions ask for angles.
$angles="Angles in a Triangle\nFind the measure of each angle indicated.\n1)";
namedCases(namedCard('58',$angles),['58','58°','58 °','58 degrees','58 degree','58 deg'],
    ['57°','122°','58 radians','58°C','58 °F','58 m','58 cm','58%','58° 2'],'angle');
namedCases(namedCard('58',$angles),['61°','61 degrees'],['58°','58'],'angle, edited key',null,'61');
namedCases(namedCard('58',"Find each angle measure."),['58°','58 degrees'],['58 m'],'angle, one line');
namedCases(namedCard('58',"Triangle Angle Sum\nFind the measure of each angle indicated.\n1)"),['58°','58 degrees'],
    ['58 m'],'angle, sum in the title');
foreach ([
    'radians'=>"Find the measure of each angle in radians.\n1)",
    'a side'=>"Find the measure of each angle. Then find the length of side AB.\n1)",
    'a variable'=>"Find the measure of each angle. Then find the value of x.\n1)",
    'opposite a side'=>"Find the length of the side opposite the 30° angle.\n1)",
    'no request'=>"The angles of a triangle add to 180.\n1)",
    'temperature'=>"Find the measure of each angle of the thermometer temperature.\n1)",
] as $name=>$prompt) namedCases(namedCard('58',$prompt),['58'],['58°','58 degrees'],"no angle, $name");

// ---- Square units written in words.
$area=['type'=>'string','title'=>'Area','points'=>1,'worksheetImport'=>true,'approved'=>true,
    'prompt'=>"Area of Composite Rectangles\nArea = ___",'blankanswer'=>'700 cm²','blankalt1'=>'','blankalt2'=>'',
    'quantityAnswer'=>'measure','quantityUnit'=>''];
namedCases($area,['700','700 cm²','700 cm^2','700 sq cm','700 sq. cm','700 square cm','700 square centimeters',
    '700 centimeters squared'],
    ['701 sq cm','700 cm','700 sq m','700 m²','700 cu cm','700 cubic centimeters','700 cm³','700 squares',
    '700 sq cm more','700 sq'],'square words');

// ---- The unit or noun a column heading names.
$waves='Count grid squares to measure each wave. Use the scale to change squares into meters.';
namedCases(namedSheet('Wavelength (squares)',['answer'=>'10'],$waves),['10','10 squares','10 square','10 Squares'],
    ['11 squares','10 m','10 cm','10 boxes','10 waves'],'column noun',0);
namedCases(namedSheet('Wavelength (squares)',['answer'=>'10'],$waves),['12'],['10 squares','10'],'column noun, edited',0,'"12"');
namedCases(namedSheet('Wavelength (m)',['answer'=>'0.1'],$waves),['0.1','0.10','0.1 m','0.10 m','0.1 meters','0.1m'],
    ['0.2 m','0.1 cm','0.1 km','10 cm','0.1 squares','0.1 s'],'column unit',0);
namedCases(namedSheet('Wavelength (m)',['answer'=>'0.1'],$waves),['0.2'],['0.1 m','0.1'],'column unit, edited',0,'"0.2"');
namedCases(namedSheet('Area (sq cm)',['answer'=>'12']),['12','12 cm²','12 sq cm','12 square centimeters'],
    ['12 cm','12 m²'],'column square unit',0);
namedCases(namedSheet('Angle (°)',['answer'=>'40']),['40','40°','40 degrees'],['40 radians','40 m'],'column degrees',0);
namedCases(namedSheet('Wavelength (squares)',['answer'=>'2.5'],$waves),['2.5','2.5 squares','2.5 Squares'],
    ['2 squares','2.5 m','2.5 boxes'],'decimal count',0);
namedCases(namedSheet('Time (days)',['answer'=>'5']),['5','5 days','5 day'],['5 weeks','5 hours','5 dollars'],
    'column days',0);
namedCases(namedSheet('Cost (dollars)',['answer'=>'5']),['5','$5','5 dollars'],['5 cents','€5','5 days'],
    'column dollars',0);
namedCases(namedSheet('Cost (cents)',['answer'=>'5']),['5','5 cents'],['5 dollars'],'column cents',0);
foreach ([
    'mass m'=>['Mass (m)','5','5 meters'],
    'height h'=>['Height (h)','5','5 hours'],
    'mass number A'=>['Mass number (A)','35','35 amps'],
    'neutrons N'=>['Neutrons (N)','18','18 newtons'],
    'length L'=>['Length (L)','4','4 liters'],
    'work W'=>['Work (W)','6','6 watts'],
    'noun not in directions'=>['Total (squares)','9','9 squares'],
    'thousands'=>['People (thousands)','7','7 thousands'],
] as $name=>[$header,$key,$wrong]) namedCases(namedSheet($header,['answer'=>$key]),[$key],[$wrong],"not a unit, $name",0);

// ---- A margin keeps the degree mark and the column's unit.
foreach ([
    'angle margin'=>[namedCard('38.33',"Find the measure of each angle indicated.\n1)"),null,
        ['38.33°','38.333°','38.333 degrees','38.333'],['38.4°','38.333 m','38.333 radians']],
    'column margin'=>[namedSheet('Wavelength (m)',['answer'=>'3.33'],'Divide 10 m into 3 equal waves.'),0,
        ['3.33 m','3.333 m','3.333'],['3.34 m','3.333 cm','3.333 s']],
] as $name=>[$item,$slot,$pass,$fail]) {
    $box=stemStudioMarginBoxes($item)[$slot??0]??null;
    namedCheck($box!==null,"$name: no offer");
    if (!$box) continue;
    $match=['key'=>$box['key'],'places'=>$box['choices']['places']];
    if ($slot===null) $item['roundMatch']=$match;
    else $item['table']['rows'][1][1]['roundMatch']=$match;
    namedCases($item,$pass,$fail,$name,$slot);
}

// ---- A heading that lists its values is typed, not a two-way choice.
namedCheck(stemStudioHeaderChoices('KE, PE or B?')===null,'listed heading still a choice');
namedCheck(stemStudioListedChoices('KE, PE or B?')===['KE','PE','B'],'listed values');
namedCheck(stemStudioHeaderChoices('Metal or nonmetal')===['Metal','nonmetal'],'two-way heading lost');
namedCheck(stemStudioListedChoices('Metal or nonmetal')===[],'two-way heading listed');
namedCheck(stemStudioListedChoices('Mass, in grams, or weight and more, or less')===[],'two ors listed');
$energy='Read each statement and identify it as having to do with kinetic energy (KE), potential energy (PE) or both (B).';
function namedEnergy(string $key,string $prompt,string $header='KE, PE or B?'): array {
    return ['type'=>'table','title'=>'Energy','points'=>1,'worksheetImport'=>true,'approved'=>true,'prompt'=>$prompt,
        'table'=>['rows'=>[[$header,'Statement'],[['answer'=>$key],'The unit is the joule (abbreviated J).']]]];
}
namedCheck(stemStudioTableReviewNotice(namedEnergy('KE',$energy))===null,'listed key held');
namedCheck(stemStudioTableReviewNotice(namedEnergy('Q',$energy))!==null,'key outside the list not held');

// ---- A letter code the directions spell out.
namedCases(namedEnergy('KE',"Unit 5: Energy\n".$energy),['ke','kinetic energy'],['PE'],'code under a unit heading',0);
namedCheck(stemStudioNamedCodes('Identify the units kinetic energy (KE) or potential energy (PE).','KE')===[],
    'a units question spelled its codes');
namedCases(namedEnergy('KE',$energy),['KE','ke','Ke','K.E.','k.e.','K.E','kinetic energy','Kinetic Energy','kinetic'],
    ['PE','pe','B','potential energy','potential','both','energy','kineticenergy','k','K','kinetic energies',
    'the kinetic','KE and PE'],'code KE',0);
namedCases(namedEnergy('PE',$energy),['PE','pe','P.E.','potential energy','potential'],['KE','kinetic','B','P'],'code PE',0);
namedCases(namedEnergy('B',$energy),['B','b','both','Both','KE and PE','both KE and PE'],
    ['KE','PE','kinetic energy','potential energy','neither','boron'],'code B',0);
namedCases(namedEnergy('KE',$energy),['PE'],['ke','kinetic energy'],'code, edited key',0,'"PE"');
namedCheck(!str_contains(compiled(namedEnergy('KE',$energy),'meaning')['control'],'stemmeaning'),'code cell gained a meaning check');
foreach ([
    'no expansion'=>['KE','Label each statement KE, PE or B.'],
    'element names'=>['C','Identify each as carbon (C) or oxygen (O).'],
    'symbols'=>['KE','Write the symbol: kinetic energy (KE) or potential energy (PE).'],
    'case pair'=>['A','Identify each as apple (A) or ant (a).'],
    'one code'=>['KE','Identify the kinetic energy (KE) in each.'],
    'wrong letters'=>['KE','Identify kinetic force (KE) or potential energy (PE).'],
] as $name=>[$key,$prompt]) namedCases(namedEnergy($key,$prompt,'Answer'),[$key],
    [strtolower($key),'kinetic energy','carbon','apple'],"exact code, $name",0);
// "No" is a symbol until the column asks yes or no.
$yes=['type'=>'table','title'=>'Yes','points'=>2,'worksheetImport'=>true,'approved'=>true,'prompt'=>'Answer each.',
    'table'=>['rows'=>[['Question','Answer'],['One',['answer'=>'No']],['Two',['answer'=>'Yes']]]]];
namedCases($yes,['No','no','NO'],['Yes','n','nope'],'no beside yes',0);
namedCases(namedSheet('Element symbol',['answer'=>'No'],'Write each symbol.'),['No'],['no','NO'],'nobelium',0);

// ---- Gain and lose.
$header='# of Electrons Gained or Lost';
namedCases(namedSheet($header,['answer'=>'Gains 1']),['Gains 1','gain 1','Gain 1','gained 1','1 gained','1'],
    ['Loses 1','lose 1','lost 1','1 lost','Gains 2','2','-1','+1','1 electron','gain or lose 1'],'gains',0);
namedCases(namedSheet($header,['answer'=>'Loses 2']),['loses 2','Lose 2','lost 2','2 lost','2'],
    ['gains 2','gained 2','2 gained','3','-2'],'loses',0);
namedCases(namedSheet('Electrons gained or lost',['answer'=>'Gains 1']),['gained 1','1 gained'],['1','lost 1'],
    'no count asked',0);
namedCases(namedSheet($header,['answer'=>'Gains 1']),['Loses 3'],['gained 1','1 gained','1'],'gain, edited key',0,'"Loses 3"');

// ---- Alternates the reader listed.
function namedKept(string $header,string $answer,array $accept): array {
    $table=['rows'=>[['Sample',$header],['Item','']],'blanks'=>[[1,1]]];
    $out=stemStudioTableFromAnswers($table,[['answer'=>$answer,'accept'=>$accept]]);
    return $out[1][1]['accept']??[];
}
foreach ([
    ['Change','Gains 1',['1 gained','gain 1','1','Loses 1','gained 2'],['1 gained','gain 1']],
    ['Change','Loses 1',['1 lost','lose 1','Gains 1','1 gained','gain or lose 1'],['1 lost','lose 1']],
    ['Change','Gains or loses 4',['4 gained or lost','gain or lose 4','Loses 4','Gains 4','4'],[]],
    ['Organelle','Chromatin',['DNA','chromosome','chromatins'],['chromatins']],
    ['Structure','cell wall',['Wall','cell walls','cell-wall','membrane','plant cell wall','wall cell'],
        ['cell walls','cell-wall']],
    ['Structure','Spindle fibers',['spindle','microtubules','spindle fiber'],['spindle fiber']],
    ['Element','Cobalt',['cobalts','CO'],[]],
    ['Symbol','Co',['CO','co'],[]],
    ['Genotype','Aa',['aA','AA'],[]],
    ['Charge','+1',['1+','-1','1'],[]],
    ['Order','parent to child',['child to parent'],[]],
    ['Order','group 2',['2 group','groups 2'],['groups 2']],
] as [$header,$answer,$accept,$expected]) {
    $got=namedKept($header,$answer,$accept);
    namedCheck($got===$expected,"alternates for $answer: ".json_encode($got));
}
namedCheck(!stemStudioSameWording('2 groups','Group 2') && !stemStudioSameWording('Group 2','2 group') &&
    stemStudioSameWording('Gains 1','1 gained'),'a number moved outside gain and lose');
namedCases(namedSheet('Organelle part',['answer'=>'cell wall','accept'=>namedKept('Structure','cell wall',['Wall','cell walls'])]),
    ['cell wall','Cell Wall','cell walls'],['Wall','wall','cell','membrane'],'kept alternate',0);

// ---- "$5" is wrong unless the question, the heading or the key is about money.
$dollar=['$5','5$','5 $','$5.00','-$5','$-5','＄5'];
foreach (['Cost (cents)','Cost (¢)','Cost in cents','Cents','Cost (€)','Length (cm)','Length in cm','Rate (%)','Percent',
    '% of total','Count (squares)','Number of $1 bills','# of dollar bills','Miles per dollar','Time (days)','Angle (°)',
    'Speed (m/s)'] as $header)
    namedCases(namedSheet($header,['answer'=>'5'],'Count the squares and complete the chart.'),['5'],$dollar,
        "dollar under $header",0);
namedCases(namedSheet('Cost (cents)',['answer'=>'5']),['5 cents'],['$5 cents'],'dollar beside cents',0);
foreach (['Cost ($)','Cost (dollars)'] as $header)
    namedCases(namedSheet($header,['answer'=>'5']),['5','$5','5$','5 $','$5.00','5 dollars'],['5¢','5 cents','€5'],
        "dollars under $header",0);
foreach (['Price','Total cost','Price after 20%','Sales','Cost ($/lb)','Cost (thousands)','Cost (millions of dollars)',
    'Cost in dollars and cents','Number of dollars'] as $header)
    namedCases(namedSheet($header,['answer'=>'5']),['5','$5'],['5¢','5 cents'],"money under $header",0);
foreach (['Value','Min','Plan (A)','x','Total amount'] as $header)
    namedCases(namedSheet($header,['answer'=>'5']),['5'],$dollar,"no money under $header",0);
namedCases(['table'=>['rows'=>[['Sample','Value'],['Cost in cents',['answer'=>'5']]]]]+namedSheet('Value',['answer'=>'5']),
    ['5'],$dollar,'row label in cents',0);
namedCases(namedSheet('Cost',['answer'=>'5'],'Give each cost in cents.'),['5'],$dollar,'directions in cents',0);
foreach (['5 cm','5%','5 cents'] as $key)
    namedCases(namedSheet('Value',['answer'=>$key]),['5',$key],['$5'],"dollar for a key of $key",0);
namedCases(namedSheet('Value',['answer'=>'$5']),['5','$5'],['5¢','5 cents'],'key in dollars',0);
foreach (['The rod is ___ cm long.','She has ___ cents.','It costs ___¢.','___% of them are red.','How many cents is it?',
    'How many apples are there?','The length in cm is ___.','Give the cost in cents. ___','What percent is shaded? ___',
    "Find the measure of each angle indicated.\n1)",'A bag costs $5. How many cents is one apple?',
    'How many dollar bills does Ana have?','What is the total number of marbles?','Convert $0.05 to cents.',
    'Cost (cents): ___','She has 3 apples. Now she has ___ apples.','Find the length to the nearest centimeter.'] as $prompt)
    namedCases(namedCard('5',$prompt),['5'],$dollar,"dollar card: $prompt");
foreach (['How much does it cost?','How many dollars is it?','How many more dollars does Ana need?',
    'She buys 5 apples. How many did she buy? How much did they cost? ___',
    'She has 20 dollars and spends 15 dollars. How many does she have left?','What is 20 percent of $25? ___',
    'Convert 500 cents to dollars.','Total cost: $___','There are ___ dollars in the jar.',
    'A rod is measured in cm. It costs $1 per cm. What is the total cost?','Find the price to the nearest cent.',
    'Who finished in second place and won? How much is the prize? ___'] as $prompt)
    namedCases(namedCard('5',$prompt),['5','$5'],['5¢','5 cents'],"money card: $prompt");
namedCases(namedCard('5.3','How many cents, to the nearest tenth?'),['5.3'],['$5.3'],'dollar, rounded cents');
namedCases(namedCard('5','She has ___ cents.'),['60'],['$60','$5'],'dollar, edited key',null,'60');
$two=['type'=>'multipart','title'=>'Two','points'=>2,'worksheetImport'=>true,'approved'=>true,
    'prompt'=>'Give each answer in cents.','parts'=>[
    ['type'=>'number','tolerance'=>'0','prompt'=>'Apple: ___','number'=>'5','points'=>1],
    ['type'=>'number','tolerance'=>'0','prompt'=>'How many dollars? ___','number'=>'5','points'=>1]]];
namedCases($two,['5'],['$5'],'part under shared cents',0);
namedCases($two,['5','$5'],['5 cents'],'part that asks dollars',1);

// A dollars column takes the words too.
foreach (['Cost in dollars','Dollars','Number of dollars'] as $header)
    namedCases(namedSheet($header,['answer'=>'5']),['5','$5','5 dollars'],['5¢','5 cents'],"words under $header",0);
namedCases(namedSheet('Squares',['answer'=>'5'],'Count the squares and complete the chart.'),['5'],$dollar,
    'counted heading',0);

// Money is not refused for a length named somewhere else.
foreach (['row label'=>['Price','Rope (ft)','Complete the chart.'],'fruit label'=>['Cost','Apples (lb)','Complete the chart.'],
    'directions'=>['Cost','Item','Measure each length in cm.']] as $name=>[$header,$label,$prompt]) {
    $item=namedSheet($header,['answer'=>'5'],$prompt);
    $item['table']['rows'][1][0]=$label;
    namedCases($item,['5','$5'],[],"money beside a unit, $name",0);
}
$item=namedSheet('Cost',['answer'=>'5'],'Give each cost in cents.');
namedCases($item,['5'],$dollar,'cost in cents',0);
namedCases(namedCard('5','Measure the ribbon in cm. It costs $1 per cm. What is the total cost?'),['5','$5'],[],
    'money after a measuring direction');
$ribbon=['prompt'=>'Measure the ribbon in cm.','parts'=>[
    ['type'=>'number','tolerance'=>'0','prompt'=>'How long is it? ___','number'=>'5','points'=>1],
    ['type'=>'number','tolerance'=>'0','prompt'=>'How much does it cost?','number'=>'5','points'=>1]]]+$two;
namedCases($ribbon,['5'],['$5'],'length under shared cm',0);
namedCases($ribbon,['5','$5'],[],'cost under shared cm',1);
// The percent a question asks for, not one it mentions.
namedCases(namedCard('5','Find the percent of the total price she paid. ___'),['5'],$dollar,'find the percent');
foreach (['Find the sale price using the percent discount.','What is the price after the percent decrease?'] as $prompt)
    namedCases(namedCard('5',$prompt),['5','$5'],[],"money with a percent: $prompt");

// An answer box in the first column is no row label.
foreach ([1,2] as $blanks) {
    $item=namedSheet('Value',['answer'=>'5']);
    $item['table']['rows'][1][0]=['answer'=>'5'];
    if ($blanks===1) $item['table']['rows'][1][1]='given';
    else $item['points']=2;
    namedCases($item,['5'],$dollar,"box in the first column, $blanks blank",0);
}

// Percents, areas and conversions, however the question words them.
foreach (['Write 0.05 as a percent. ___','Express the discount as a percentage.','Convert 0.05 to a percent.',
    'Find the area in square centimeters.','Find the area in cm².','Area = ___ square units',
    'Change 2 m to centimeters.'] as $prompt)
    namedCases(namedCard('5',$prompt),['5'],$dollar,"dollar card: $prompt");
namedCases(namedSheet('Area (square units)',['answer'=>'5']),['5'],$dollar,'area heading',0);
foreach (['Find','Calculate','Determine'] as $verb) {
    namedCases(namedSheet('Value',['answer'=>'5'],"$verb each length in cm."),['5'],$dollar,"$verb in a table",0);
    $ribbon['prompt']="$verb each length in cm.";
    $ribbon['parts'][0]['prompt']='A: ___';
    namedCases($ribbon,['5'],['$5'],"$verb shared, length",0);
    namedCases($ribbon,['5','$5'],[],"$verb shared, cost",1);
}
// Money that is counted keeps its sign.
foreach (['Money','Change','Coins'] as $header)
    namedCases(namedSheet($header,['answer'=>'5'],'Count the '.strtolower($header).' and complete the chart.'),['5','$5'],
        [],"counted $header",0);
$item=['table'=>['rows'=>[['Sample','Price','Percent'],['Item',['answer'=>'5'],['answer'=>'20']]]],'points'=>2]
    +namedSheet('Price',['answer'=>'5'],'Write each share as a percent.');
namedCases($item,['5','$5'],[],'price beside a percent column',0);
namedCases($item,['20'],['$20'],'the percent column',1);

// ---- Under a percent heading, 0.5 is not "50%" or "1/2".
namedCases(namedSheet('Relative frequency (%)',['answer'=>'0.5']),['0.5','0.5%'],['50%','1/2','$0.5'],
    'percent heading share',0);
namedCases(namedSheet('Relative frequency',['answer'=>'0.5'],'Write each relative frequency as a percent.'),['0.5'],
    ['50%','1/2','$0.5'],'percent directions share',0);
namedCases(namedSheet('Relative frequency',['answer'=>'0.125']),['0.125','12.5%','25/200'],['12.5','0.125%'],
    'decimal share',0);
namedCases(namedSheet('Relative frequency',['answer'=>'0.5'],'Write it as a decimal or as a percent.'),['0.5','50%','1/2'],
    ['50'],'either share',0);

// ---- A count heading with "or" is not two choices.
foreach (['# of Electrons Gained or Lost','Number of protons or neutrons','How many gained or lost',
    'How many electrons gained or lost?'] as $header)
    namedCheck(stemStudioHeaderChoices($header)===null,"$header is still a choice");
foreach (['Metal or nonmetal'=>['Metal','nonmetal'],'Gain or lose'=>['Gain','lose'],'KE or PE'=>['KE','PE'],
    '# of sides: even or odd'=>['# of sides: even','odd']] as $header=>$choices)
    namedCheck(stemStudioHeaderChoices($header)===$choices,"$header lost its choices");
namedCheck(stemStudioTableReviewNotice(namedSheet('# of Electrons Gained or Lost',['answer'=>'Gains 1']))===null,
    'count heading held');
namedCheck(stemStudioTableReviewNotice(namedSheet('Metal or nonmetal',['answer'=>'gas']))!==null,
    'choice outside the heading not held');

// ---- No money, no dollar sign.
foreach (['Find x.','Solve. ___',"Determine the y-intercept of the line.\ny = ___",'What is the atomic number?',
    'How long will it take her to save $50? ___','What is the area of the floor? Tile costs $2 per square foot.',
    'What is the change in velocity? ___','Balance the equation. ___','The bill of a finch is measured. What is its length?',
    'A rope costs €3 a meter. How much is 3 meters? ___','What is 2 + 7?'] as $prompt)
    namedCases(namedCard('9',$prompt),['9'],['$9','9$','9 $','$9.00'],"dollar with no money: $prompt");
foreach (['What is the total? A pen is $4 and a pad is $5.','How much is left in her bank account?',
    'Ana earns 3 an hour for 3 hours. How much does Ana earn?','What is the sale price? ___','Tip: ___',
    'How much change will Sam get back?','How much money does Kim have?','What is her balance? She had $20 and spent $11.']
    as $prompt) namedCases(namedCard('9',$prompt),['9','$9'],['10','$10'],"dollar with money: $prompt");
namedCases(namedCard('9','Find x.',['title'=>'Unit prices']),['9','$9'],['$10'],'money in the title');
namedCases(namedCard('9','Find x.'),['60'],['$60','60$'],'no money, edited key',null,'60');
$shop=['type'=>'multipart','title'=>'Shop','points'=>2,'worksheetImport'=>true,'approved'=>true,'prompt'=>'Solve.','parts'=>[
    ['type'=>'number','tolerance'=>'0','prompt'=>'A shirt costs $9. What does one shirt cost?','number'=>'9','points'=>1],
    ['type'=>'number','tolerance'=>'0','prompt'=>'What is the total? ___','number'=>'9','points'=>1]]];
namedCases($shop,['9','$9'],[],'money named in the part',0);
namedCases($shop,['9','$9'],[],'money named in another part',1);
$prices=['points'=>2]+namedSheet('Total',['answer'=>'9']);
$prices['table']['rows']=[['Item','Price','Quantity','Total'],['Pen','$3',['answer'=>'3'],['answer'=>'9']]];
namedCases($prices,['9','$9'],[],'total beside prices',1);
namedCases($prices,['3'],['$3','3$'],'quantity beside prices',0);

// A story about money does not make a tally money.
$survey=['points'=>2]+namedSheet('For',['answer'=>'9'],
    'A survey explored support for increasing the minimum wage. Fill in the missing data in the table.');
$survey['table']['rows']=[['','For','Against','TOTAL'],['Ages 21-40',['answer'=>'9'],'20','50'],
    ['TOTAL',['answer'=>'105'],'70','200']];
namedCases($survey,['9'],$dollar,'survey cell',0);
namedCases($survey,['105'],['$105','105$'],'survey total',1);
namedCases(namedCard('9','A poll asked about the minimum wage. What is the sample size? ___'),['9'],['$9'],
    'story money, another ask');
namedCases(namedCard('9','Sam saves 3 each week. What is the total after 3 weeks?'),['9','$9'],['$10'],
    'story money, an amount asked');
namedCases(namedCard('9',"Wages\nAdd the hours. What do you get?"),['9','$9'],['$10'],'money heading line');

// ---- The measure of an arc is in degrees.
$degrees=['125°','125 degrees','125 degree','125 deg','125 °'];
$notDegrees=['125 radians','125 rad','125°C','125 °F','125 m','125 cm','125%','125 percent','$125','125$','126°'];
foreach (['In ⊙K, find the measure of arc DE.','Find the measure of arc AB.','What is the measure of minor arc AB?',
    'Find the measure of the major arc ACB.'] as $prompt)
    namedCases(namedCard('125',$prompt),['125',...$degrees],$notDegrees,"arc: $prompt");
$arc=['type'=>'multipart','title'=>'Arcs','points'=>2,'worksheetImport'=>true,'approved'=>true,
    'prompt'=>'Find the value of x. Then find the measure of arc AB.','parts'=>[
    ['type'=>'number','tolerance'=>'0','prompt'=>'Find the value of x.','number'=>'125','points'=>1],
    ['type'=>'number','tolerance'=>'0','prompt'=>'Find the measure of arc AB.','number'=>'125','points'=>1]]];
namedCases($arc,['125'],['125°','125 degrees','$125'],'x beside an arc',0);
namedCases($arc,['125',...$degrees],$notDegrees,'arc beside x',1);
foreach (['Find the arc length of AB.','Find the length of arc AB.','Find the measure of arc AB in radians.',
    'How many arcs are shown?','Find the measure of the arc length AB.','What is the temperature of the arc?'] as $prompt)
    namedCases(namedCard('125',$prompt),['125'],['125°','125 degrees'],"no degrees: $prompt");

// ---- "Xenon (Xe)" is the element, a mismatched pair is not.
$pairs=['Xenon (Xe)','xenon (Xe)','XENON(Xe)','Xenon (Xe).'];
$wrongPairs=['Xenon (Ar)','Argon (Xe)','Argon (Ar)','Xenon (XE)','Xenon (xe)','Xe (Xenon)','Xenon Xe','Xenon (Xe) gas',
    'Xenon (Xe, Ar)','Xenon (54)','(Xe)'];
$atom=['type'=>'multipart','title'=>'Atom','points'=>2,'worksheetImport'=>true,'approved'=>true,
    'prompt'=>'A neutral atom has 54 protons.','parts'=>[
    ['type'=>'string','prompt'=>'What is the name of the atom? ___','blankanswer'=>'xenon','blankalt1'=>'','blankalt2'=>'',
        'points'=>1],
    ['type'=>'string','prompt'=>'What is the symbol of the atom? ___','blankanswer'=>'Xe','blankalt1'=>'','blankalt2'=>'',
        'points'=>1]]];
namedCases($atom,['xenon','Xenon',...$pairs],['Xe',...$wrongPairs],'element name',0);
namedCases($atom,['Xe',...$pairs],['Xenon',...$wrongPairs],'element symbol',1);
namedCases($atom,['argon'],['Xenon (Xe)','xenon'],'element, edited key',0,'"argon"');
foreach (['Xe','Xenon','xenon'] as $key)
    namedCases(namedSheet('Element',['answer'=>$key],'Name each element.'),$pairs,$wrongPairs,"element cell $key",0);
namedCases(namedSheet('Pronoun',['answer'=>'He'],'Fill in each pronoun.'),['He'],['Helium (He)'],'a word, not a symbol',0);
namedCases(namedSheet('Element symbol',['answer'=>'Xe'],'Write the symbol only.'),['Xe'],['Xenon (Xe)'],'symbol only',0);
namedCases(namedSheet('Planet',['answer'=>'Mercury'],'Which planet is closest to the sun?'),['Mercury'],['Mercury (Hg)'],
    'a planet, not an element',0);
// A count asked inside a money story takes no dollar sign.
namedCases(namedCard('9','Tickets cost $5 each. Sam spent $45. How many tickets did Sam buy?'),['9'],['$9','9$'],
    'count in a money story');
$story=['type'=>'multipart','title'=>'Tickets','points'=>2,'worksheetImport'=>true,'approved'=>true,
    'prompt'=>'Tickets cost $5 each. Sam bought 9 tickets.','parts'=>[
    ['type'=>'number','tolerance'=>'0','prompt'=>'How much did Sam pay? ___','number'=>'45','points'=>1],
    ['type'=>'number','tolerance'=>'0','prompt'=>'How many tickets did Sam buy? ___','number'=>'9','points'=>1]]];
namedCases($story,['45','$45'],['$9'],'the money part',0);
namedCases($story,['9'],['$9','9$'],'the count part',1);

// ---- "semi-circle" is "semicircle". No other hyphen is read away.
$word=static fn(string $key,string $prompt='Name the figure. ___',array $extra=[]) => ['type'=>'string','title'=>'Arc',
    'points'=>1,'worksheetImport'=>true,'approved'=>true,'prompt'=>$prompt,
    'blankanswer'=>$key,'blankalt1'=>'','blankalt2'=>'']+$extra;
foreach ([[],['diagram'=>['id'=>'native-wave','alt'=>'A circle with an arc']]] as $extra) {
    $drawn=$extra?' on a figure':'';
    namedCases($word('semicircle','Name the arc. ___',$extra),['semicircle','semi-circle','Semi-Circle','semi-circle.'],
        ['circle','semi','semi circle arc','semi-circles','minor arc'],"semicircle$drawn");
    namedCases($word('semi-circle','Name the arc. ___',$extra),['semicircle','semi-circle'],['circle'],"semi-circle$drawn");
}
namedCases($word('unionized'),['unionized'],['un-ionized','union-ized'],'a hyphen that changes the word');
namedCases($word('semicircle'),['radius'],['semicircle','semi-circle'],'semicircle, edited key',null,'"radius"');
namedCases(namedSheet('Shape',['answer'=>'semicircle'],'Name each shape.'),['semi-circle'],['circle'],'semicircle cell',0);

// ---- "-" and "+" where the question is about charge.
$text=static fn(string $prompt,string $key,string $alt='',array $extra=[])=>$extra+['type'=>'string','title'=>'Card',
    'points'=>1,'worksheetImport'=>true,'approved'=>true,'prompt'=>$prompt,'blankanswer'=>$key,'blankalt1'=>$alt,
    'blankalt2'=>''];
$gains='An atom that gains one or more electrons will have a ___ charge.';
$loses='An atom that loses one or more electrons will have a ___ charge.';
namedCases($text($gains,'negative','minus'),['negative','minus','-','−','(-)','negative (-)','negative(−)'],
    ['+','(+)','positive','negative (+)','positive (-)','1-','--','neg','- charge'],'negative charge');
namedCases($text($loses,'positive','plus'),['positive','+','(+)','positive (+)'],
    ['-','(-)','negative','positive (-)','1+','++'],'positive charge');
namedCases($text("What is the charge of an electron? ___",'negative'),['-'],['+'],'the blank alone');
foreach (['The slope of the line is ___.'=>'Algebra','The company adds a ___ charge to the bill.'=>'Fees',
    'The test for the protein was ___.'=>'Lab'] as $prompt=>$why)
    namedCases($text($prompt,'positive'),['positive'],['+','(+)'],"not a charge: $why");
namedCases($text($gains,'negative'),['neutral'],['-','negative'],'charge, edited key',null,'"neutral"');
namedCases(namedSheet('Charge',['answer'=>'negative'],'Give the charge of each particle in an atom.'),['-','(-)'],['+'],
    'charge cell',0);

// ---- "e-" for electrons in chemistry.
$transfer='Atoms will transfer one or more ___ to another to form the bond.';
namedCases($text($transfer,'electrons','electron'),['electrons','electron','e-','e⁻','e−'],
    ['e','e+','2e-','E-','protons','e--'],'electrons');
namedCases($text('The people who choose the president are called ___.','electors','electrons'),['electors'],['e-'],
    'no chemistry');
namedCases(namedSheet('Particle',['answer'=>'electron'],'Name each particle in the atom.'),['e-','e⁻'],['p+','e'],
    'electron cell',0);

// ---- Plain and subscript digits are the same formula. Order and case stay.
foreach (['AgC₂H₃O₂'=>'CH₃COOAg','AgC2H3O2'=>'CH3COOAg'] as $key=>$alt) {
    $pass=['AgC2H3O2','AgC₂H₃O₂','CH3COOAg','CH₃COOAg'];
    $fail=['AgCOOCH3','CH3COOAg2','AgC2H3O','CH3 COOAg2'];
    namedCases($text('Write the formula for silver acetate. ___',$key,$alt),$pass,$fail,"silver acetate $key");
    namedCases(namedSheet('silver',['answer'=>$key,'accept'=>[$alt]],'Write the chemical formulas.'),$pass,
        [...$fail,'ch3cooag'],"silver acetate cell $key",0);
}
namedCases($text('Write the formula. ___','CH₃COOAg'),['CH3COOAg'],['ch3cooag','Ch3COOAg'],'formula case');
namedCases($text('Write the formula for water. ___','H2O'),['H2O','H₂O'],['H2O2','HO2','H₃O'],'water');

// ---- A sign which is the point of the answer.
foreach (['+1'=>[['+1','1+'],['1','+','-1','1-','positive 1','2+']],
    '-1'=>[['-1','1-','−1'],['1','-','+1','1+']]] as $key=>[$pass,$fail])
    namedCases(namedSheet('Oxidation Number',['answer'=>(string)$key]),$pass,$fail,"oxidation cell $key",0);
namedCases(namedCard('+1','What is the oxidation number of sodium? ___'),['+1'],['1','-1'],'oxidation number box');
namedCases(namedCard('+2','What is the charge of a magnesium ion? ___'),['+2'],['2','-2'],'ion charge box');
namedCases(namedSheet('Charge',['answer'=>'+2'],'Give the charge of each ion.'),['+2','2+'],['2','-2'],'ion charge cell',0);
namedCases(namedSheet('Oxidation Number',['answer'=>'+1','accept'=>['1']]),['1','+1'],['-1'],'a listed bare number',0);
foreach (['What is 3 - 2? ___','Find the slope of the line. ___'] as $prompt)
    namedCases(namedCard('+1',$prompt),['1','+1'],['-1'],"ordinary math: $prompt");
namedCases(namedSheet('Change',['answer'=>'+4'],'Complete the table of temperatures.'),['4','+4'],['-4'],
    'ordinary signed cell',0);

// ---- The shared directions say what a bare item wants.
$parts=static fn(string $shared,array $list)=>['type'=>'multipart','title'=>'Card','points'=>count($list),
    'worksheetImport'=>true,'approved'=>true,'prompt'=>$shared,'parts'=>array_map(static fn($p)=>$p[0]==='number'
        ?['type'=>'number','tolerance'=>'0','prompt'=>$p[1],'number'=>$p[2],'points'=>1]
        :['type'=>'string','prompt'=>$p[1],'blankanswer'=>$p[2],'blankalt1'=>'','blankalt2'=>'','points'=>1],$list)];
$each=$parts('Give the oxidation number of each element.',[['number','a. Na ___','+1'],['string','b. Chlorine ___','-1'],
    ['string','c. The magnesium ion ___','+2']]);
namedCases($each,['+1'],['1','-1'],'shared directions, number part',0);
namedCases($each,['-1'],['1','+1'],'shared directions, word part',1);
namedCases($each,['+2'],['2','-2'],'shared directions, ion',2);
namedCases($text("Give the oxidation number of the metal.\nNaCl ___",'+1'),['+1'],['1','-1'],'standalone bare item');
$earlier=$parts('Answer each part.',[['number','Give the oxidation number of sodium. ___','+1'],['number','b. Potassium ___','+1']]);
namedCases($earlier,['+1'],['1','-1'],'an earlier part gives the directions',1);
$groups=$parts('Give the charge of the ion formed by each group of elements.',[['number','a. Group 2 elements ___','+2'],['number','b. Group 1 elements ___','+1']]);
namedCases($groups,['+2'],['2'],'a long part under charge directions',0);
$within=$parts('Give the oxidation number of the named element.',[['number','Cr in the dichromate ion ___','+6'],
    ['number','N in nitrate (NO₃⁻) ___','+5']]);
namedCases($within,['+6'],['6'],'an element inside an ion',0);
namedCases($within,['+5'],['5'],'an element inside a formula',1);
namedCases(namedCard('+1','Oxidation # of Na: ___'),['+1'],['1'],'oxidation # box');
namedCheck(stemStudioUnsignedKeyNotice($text('Give the oxidation no. of sodium. ___','1'))!=='','oxidation no. was not held');
namedCheck(stemStudioUnsignedKeyNotice($parts('Give the oxidation number of each.',
    [['number','Cr in the dichromate ion ___','6']]))!=='','an unsigned part under directions was not held');
foreach (['Oxidation','Oxidation No.','Oxidation #'] as $header)
    namedCheck(stemStudioUnsignedKeyNotice(['type'=>'table','title'=>'Table','points'=>1,'worksheetImport'=>true,'approved'=>true,
        'prompt'=>'Complete the chart.','table'=>['rows'=>[['Element',$header],['Magnesium',['answer'=>'2']]]]])!=='',
        "an unsigned $header cell was not held");
$listed=$text('Give the oxidation number of sodium. ___','+1');
$listed['blankalt1']='1';
namedCheck(stemStudioUnsignedKeyNotice($listed)!=='','a bare number listed beside a signed key was not held');
$counts=$parts('Give the charge, then the counts, for this atom.',[['number','Protons ___','11'],['number','Charge ___','+1']]);
namedCases($counts,['11','+11'],['1'],'a count beside a charge',0);
namedCases($counts,['+1'],['1'],'its charge',1);
namedCheck(stemStudioUnsignedKeyNotice($counts)==='','a count was held');
namedCheck(stemStudioUnsignedKeyNotice($parts('Give the oxidation number of each.',[['number','a. Na ___','1'],
    ['number','b. Mg ___','+2']]))!=='','an unsigned shared key was not held');
namedCases(namedCard('+2','What charge does the element Mg form? ___'),['+2'],['2'],'element charge box');

// ---- A table's charge cells need the sign whatever the card's words are.
foreach (['Charge','Oxidation','Oxidation No.','Oxidation #','Ion formed'] as $header) {
    $sheet=['type'=>'table','title'=>'Table','points'=>1,'worksheetImport'=>true,'approved'=>true,
        'prompt'=>'Complete the chart using a periodic table.',
        'table'=>['rows'=>[['Element','Symbol',$header],['Magnesium','Mg',['answer'=>$header==='Ion formed'?'2+':'+2']]]]];
    namedCases($sheet,['+2','2+'],['2','-2'],"charge column $header",0);
    $sheet['table']['rows'][1][2]['answer']='²⁺';
    namedCases($sheet,['2+'],['2'],"superscript charge $header",0);
}

// ---- Plain digits never turn a charge into a count.
$ion=static fn(string $key)=>$text('Write the formula of the ion. ___',$key);
namedCases($ion('Mg2+'),['Mg2+'],['Mg₂+','Mg₂⁺','Mg2-'],'magnesium ion');
namedCases($ion('SO₄²⁻'),['SO₄²⁻','SO4²⁻'],['SO²⁻','SO4²⁺'],'sulfate ion');

// ---- A card's own signed spelling still scores.
namedCases(namedSheet('# of Electrons Gained or Lost',['answer'=>'2 lost','accept'=>['2 lost (2+)','-2 lost']],
    'Complete the chart for each element.'),['2 lost','2 lost (2+)','-2 lost'],['2 gained','+2','+2 lost'],'listed signs',0);

// ---- A count gained or lost takes no sign.
foreach (['1 gained'=>[['1','1 gained'],['+1','-1','1+','1-','+1 gained','1 lost']],
    '2 lost'=>[['2','2 lost'],['+2','-2','2+','-2 lost','2 gained']]] as $key=>[$pass,$fail])
    namedCases(namedSheet('# of Electrons Gained or Lost',['answer'=>$key],'Complete the chart for each element.'),
        $pass,$fail,"electrons $key",0);
namedCases(namedSheet('Change',['answer'=>'3 lost'],'Complete the weight chart.'),['3','3 lost'],['+3'],'weight lost',0);

// ---- An unsigned oxidation number or ion charge key waits for the teacher.
require_once __DIR__.'/../includes/worksheettable.php';
require_once __DIR__.'/../includes/worksheetanswerformats.php';
$unsigned='keyed without a sign';
foreach ([['Oxidation Number','2',true],['Oxidation Number','+2',false],['Oxidation Number','0',false],
    ['Ion charge','1',true],['Nuclear charge','11',false],['Mass','2',false]] as [$header,$key,$held]) {
    $table=namedSheet($header,['answer'=>$key],'Complete the chart for each atom.');
    namedCheck(str_contains(stemStudioTableReviewNotice($table)??'',$unsigned)===$held,"hold $header $key");
}
foreach ([['1','What is the oxidation number of sodium? ___',true],['1','What is the charge of a proton? ___',true],
    ['+1','What is the charge of a proton? ___',false],['1','How many protons are in hydrogen? ___',false],
    ['5','Find the value of x. ___',false]] as [$key,$prompt,$held])
    namedCheck(str_contains(stemStudioResponseFormatWarning(namedCard($key,$prompt)),$unsigned)===$held,
        "hold box $key $prompt");

// ---- A short form means its subject's thing only in that subject.
$codons="Protein Synthesis and Codons Practice\nUse the codon chart to write the amino acid for each codon in mRNA.";
$ser=$parts($codons,[['string','A G U ___','Ser'],['string','C A G ___','Gln']]);
$ser['parts'][0]['blankalt1']='Serine';
namedCases($ser,['Ser','ser','Serine'],['smooth ER','smooth endoplasmic reticulum','rough ER','endoplasmic reticulum'],
    'a codon is not an organelle',0);
namedCases($text($codons."\nA G U ___",'Ser','Serine'),['Ser','Serine'],['smooth ER','smooth endoplasmic reticulum'],
    'a lone codon box');
namedCases(namedSheet('Amino acid',['answer'=>'Ser'],$codons),['Ser','Serine'=>'Ser'],
    ['smooth ER','smooth endoplasmic reticulum'],'a codon table',0);
$organelle='Which organelle makes lipids in the cell? ___';
namedCases($text($organelle,'SER'),['SER','smooth ER','smooth endoplasmic reticulum'],['rough ER'],'the organelle');
namedCases($text($organelle,'smooth ER'),['smooth ER','SER','smooth endoplasmic reticulum'],['rough ER'],'its long name');
namedCases(namedSheet('Organelle',['answer'=>'endoplasmic reticulum']),['ER','endoplasmic reticula'],
    ['smooth ER','rough endoplasmic reticula'],'an organelle column',0);
namedCases($text($organelle,'smooth endoplasmic reticula'),['smooth endoplasmic reticulum','SER'],
    ['rough endoplasmic reticula','endoplasmic reticula','RER'],'plural organelle names');
namedCases($text('Which element is bound to the protein in the cell? ___','Er'),['Er'],['endoplasmic reticulum'],'erbium');
namedCases($text('What molecule carries genetic information? ___','DNA'),['DNA','deoxyribonucleic acid'],['RNA'],'DNA');
namedCases($text('Which tour do tennis professionals play on? ___','ATP'),['ATP'],['adenosine triphosphate'],'a tennis tour');
namedCases(namedSheet('Stage',['answer'=>'synthesis'],'Name each stage of the project.'),['synthesis'],['combination'],
    'a stage is not a reaction',0);
namedCases(namedSheet('Reaction type',['answer'=>'synthesis']),['synthesis','combination'],['decomposition'],'a reaction',0);
namedCases($text('Write the symbol for the unit of power. ___','W'),['W'],['Tungsten (W)'],'a unit is not an element');
namedCases($text('Write the symbol of the element tungsten as name (symbol). ___','W'),['W','Tungsten (W)'],['Watt (W)'],
    'the element');

// ---- A unit letter that means something else in the question.
namedCases($text('The compass shows where the hiker walked. Give the distance in miles and the direction. ___','5 N'),
    ['5 N'],['5','5 newtons'],'north is not newtons');
namedCases(namedCard('5','How many minutes did the walk take? Time: ___ m'),['5'],['5 meters'],'m for minutes');
namedCases(namedCard('5','A car drives for 3 minutes. How far does it travel? ___ m'),['5','5 m','5 meters'],['5 miles'],
    'meters stay meters');

// ---- A count and the noun the question itself names.
$config=$parts("Write the full electron configuration. Write the number of electrons first.\nBe",
    [['number','# e ___','4'],['string','e⁻ configuration ___','1s² 2s²']]);
namedCases($config,['4','4 electrons','4 Electrons'],['4 protons','4 atoms','4 volts','4 e','4 electrons lost','5 electrons',
    'electrons','4 electrons 2'],'electron count',0);
foreach (['# e⁻ ___','Number of electrons: ___','a. ___','___'] as $label) {
    $card=$parts('Write the number of electrons for this atom.',[['number',$label,'4'],['string','Symbol ___','Be']]);
    namedCases($card,['4','4 electrons'],['4 protons'],"electron count $label",0);
}
$particles=$parts('Find the number of protons, neutrons and electrons.',[['number','Protons ___','4'],
    ['number','Neutrons ___','5'],['number','Electrons ___','4']]);
namedCases($particles,['4','4 protons'],['4 electrons','4 neutrons'],'its own particle',0);
namedCases($particles,['5','5 neutrons'],['5 protons'],'its own particle',1);
namedCases(namedCard('4','What is the number of valence electrons in carbon? ___'),['4','4 electrons','4 valence electrons'],
    ['4 protons','4 valence'],'valence electrons');
foreach ([
    'two counted'=>['10','What is the number of protons and neutrons in beryllium? ___','10 protons'],
    'another label'=>['4','# p ___ Write the number of electrons first.','4 electrons'],
    'no noun'=>['4','Write the number that solves x + 1 = 5. ___','4 solves'],
    'dozens'=>['4','Write the number of dozens of eggs. ___','4 dozens'],
    'a mass'=>['9','Write the number of electrons first, then the mass number. Mass ___','9 electrons'],
] as $name=>[$key,$prompt,$wrong]) namedCases(namedCard($key,$prompt),[$key],[$wrong],"no noun: $name");
namedCases(namedSheet('Number of electrons',['answer'=>'4']),['4','4 electrons'],['4 protons'],'a count column',0);
namedCases(namedSheet('Electrons',['answer'=>'4'],'Find the number of each particle.'),['4','4 electrons'],['4 protons'],
    'a particle column',0);

// ---- A written pair, where the page asks for one. Order is kept.
$symbols='Symbol Summary: + = benefits, - = harm, N = neutral';
namedCases(namedSheet($symbols,['answer'=>'+ / +','accept'=>['++','+ +']],''),
    ['+ / +','+/+','++','+ +','+,+','+, +','(+,+)','(+, +)','( + , + )','(+/+)'],
    ['+','+,-','-,-','+,N','(+,+','+,+)','+,+,+','(+)(+)','+ and +'],'a pair of benefits',0);
namedCases(namedSheet($symbols,['answer'=>'+ / -','accept'=>['+ -']],''),['+,-','(+, -)','(+,−)','+/−'],
    ['-,+','(-, +)','- / +','+,+'],'order kept',0);
namedCases(namedSheet($symbols,['answer'=>'+ / N'],''),['+,N','(+, N)','+,n'],['N,+','(N,+)','+,0','+,-'],'neutral',0);
namedCases($text('Symbols in the parentheses: → ( , ) ___','+, +'),['+, +','(+,+)','+ / +'],['+,-','+'],'printed brackets');
namedCases($text('Name the two members as ( , ). ___','(parasite, host)'),['(parasite, host)','parasite, host',
    '(Parasite,host)'],['host, parasite','(host, parasite)','parasite/host','parasite host'],'a pair of words');
namedCases($text('The speed is ( , ) in the table. Give its unit. ___','m/s'),['m/s'],['m,s','(m,s)'],'a rate is not a pair');
namedCases($text('Which symbol means plus or minus? ___','+/-'),['+/-'],['+,-','(+,-)'],'no pair asked');

// ---- The same fixes on the shapes beside them.
$decode="Protein synthesis: decode the mRNA.\nAGU ___";
namedCases($text($decode,'SER'),['SER','Ser'],['smooth ER','smooth endoplasmic reticulum'],'a capital codon key');
namedCases($text('Which protein chain starts with this cell signal? ___','SER'),['SER'],['smooth ER'],'protein is no organelle');
namedCases($text('Which part of the cell makes lipids? ___','SER'),['SER','smooth ER'],['rough ER'],'part of the cell');
namedCases(namedSheet('Mass number (number of protons + neutrons)',['answer'=>'23']),['23'],['23 protons','23 neutrons'],
    'a sum column',0);
namedCases(namedCard('12','If the number of protons is 11 and the mass number is 23, find the neutrons. ___'),['12'],
    ['12 protons'],'a given count');
namedCases($parts('If the number of electrons is 11, find the mass.',[['number','a. ___','23'],['number','b. ___','5']]),['23'],['23 electrons'],
    'a given count in the directions',0);
$two=$parts('Write the number of electrons first, then the mass number.',[['number','a. ___','9'],['number','b. ___','19']]);
namedCases($two,['19'],['19 electrons'],'two unlabelled boxes, second',1);
namedCases($two,['9'],['9 electrons'],'two unlabelled boxes, first',0);
namedCases(namedSheet('#',['answer'=>'4'],'Write the number of electrons first.'),['4'],['4 electrons'],'a bare column',0);
$alleles=$text('Write the two alleles as ( , ). ___','(T, t)','',['casesensitive'=>true]);
namedCases($alleles,['(T, t)','T,t','(T,t)'],['t, T','T, T','t, t','(t, t)'],'allele order');
namedCases($text('Write the two alleles as ( , ). ___','(T, t)'),['T,t'],['t,T','T,T','t,t'],'allele case');
namedCases(namedSheet('Alleles ( , )',['answer'=>'(T, t)']),['T,t'],['t,T','T,T','t,t'],'an allele cell',0);
namedCases($text('The compass shows where the hiker walked. Give the distance in miles and the direction. ___','5 N','',
    ['quantityAnswer'=>'measure','quantityUnit'=>'']),['5 N'],['5','5 newtons'],'north in a measure box');

// ---- The letter a figure gives the unknown, "c = ?" or a bare x.
// The scorer needs a picture on disk.
$canvas=imagecreatetruecolor(600,300);
imagesetpixel($canvas,300,150,random_int(1,0xfffffe));
ob_start();
imagepng($canvas);
$picture=stemStudioSaveImage(ob_get_clean());
register_shutdown_function(static function() use ($picture) {
    $file=__DIR__.'/../assessment/qimages/'.$picture.'.png';
    if (is_file($file)) unlink($file);
});
function figureCard(array $labels,string $prompt,string $key): array {
    $diagram=['nodes'=>['a'=>[194,130],'b'=>[194,610],'c'=>[914,610]],'segments'=>array_map(
        static fn($s)=>['style'=>'solid','arrows'=>'none','width'=>5,'from'=>$s[0],'to'=>$s[1]],[['a','b'],['b','c'],['c','a']]),
        'labels'=>array_map(static fn($t,$i)=>['text'=>$t,'at'=>[100+200*$i,370],'size'=>32],$labels,array_keys($labels))];
    return namedCard($key,$prompt,['diagram'=>['id'=>$GLOBALS['picture'],'source'=>'geometry-diagram',
        'params'=>['width'=>1000,'height'=>1000,'font'=>'Sans','diagram'=>json_encode($diagram)],'alt'=>'Figure']]);
}
function figureScores(array $item,string $response): bool {
    $token=stemStudioNumberFormToken($item,0,($item['type']==='multipart'?$item['parts'][0]:$item));
    return stemStudioReduceNumberForm($response,$token)===($item['type']==='multipart'?$item['parts'][0]:$item)['number'];
}
$radicals="Use each right-triangle diagram to find the missing side. Simplify radicals.\n";
$hyp=$radicals.'Find the hypotenuse.';
foreach ([
    'hypotenuse'=>[['8','6','c = ?'],$hyp,'10','c'],
    'separate equality label'=>[['8','6','c','= ?'],$hyp,'10','c'],
    'tight spacing'=>[['12','5','c =?'],$hyp,'13','c'],
    'leg'=>[['a = ?','13','5'],$radicals.'Find the missing leg.','12','a'],
    'bare letter'=>[['x','12','5'],'Find the missing side.','13','x'],
    'bare letter with units'=>[['5 cm','12 cm','x'],'Find the length of the missing side. Simplify radicals.','13','x'],
] as $name=>[$labels,$prompt,$key,$letter]) {
    $item=figureCard($labels,$prompt,$key);
    foreach ([$key,"$letter = $key","$letter=$key"] as $given) namedCheck(figureScores($item,$given),"figure $name refused $given");
    foreach (["q = $key","b = $key","$letter = ".($key-1),"$letter = $key cm"] as $given)
        namedCheck(!figureScores($item,$given),"figure $name accepted $given");
}
namedCases(figureCard(['8','6','c = ?'],$hyp,'10'),['10','c = 10','c=10'],['a = 10','x = 10','c = 9','b = 10'],'a figure letter, scored');
foreach ([
    'area'=>[['8','6','c = ?'],'Find the area.','24'],
    'perimeter'=>[['8','6','c = ?'],'Find the perimeter.','24'],
    'a second task'=>[['8','6','c = ?'],'Find the missing side. Then find the area.','24'],
    'two unknowns'=>[['a = ?','c = ?','6'],'Find the hypotenuse.','10'],
    'a second question mark'=>[['c = ?','8','?'],'Find the hypotenuse.','10'],
    'two split question marks'=>[['c','= ?','8','?'],'Find the hypotenuse.','10'],
    'no letter'=>[['?','10','6'],'Find the missing leg.','8'],
    'a leg letter asked as hypotenuse'=>[['a = ?','13','5'],'Find the hypotenuse.','12'],
    'a longer leg'=>[['c = ?','8','6'],'Find the missing leg.','10'],
    'a bare letter and a hypotenuse ask'=>[['x','12','5'],'Find the hypotenuse.','13'],
    'a given letter'=>[['x','12','5'],'If x = 3, find the missing side.','13'],
    'a unit label'=>[['m','12','5'],'Find the missing side.','13'],
    'two letters'=>[['x','y','5'],'Find the missing side.','13'],
    'an expression'=>[['x','2x + 1','5'],'Find the missing side.','13'],
    'a capital'=>[['X','12','5'],'Find the missing side.','13'],
] as $name=>[$labels,$prompt,$key]) {
    $item=figureCard($labels,$prompt,$key);
    foreach (['a','c','m','q','x','y','X'] as $letter)
        namedCheck(!figureScores($item,"$letter = $key"),"figure $name accepted $letter = $key");
}
// A figure shared by several boxes cannot say which box its letter is for.
$pair=figureCard(['8','6','c = ?'],'Find the missing side.','10');
$pair=['type'=>'multipart','parts'=>[['type'=>'number','prompt'=>'Find the missing side.','number'=>'10','tolerance'=>'0'],
    ['type'=>'number','prompt'=>'Find the missing side.','number'=>'12','tolerance'=>'0']]]+$pair;
namedCheck(!figureScores($pair,'c = 10'),'A shared figure named one box');

if ($failures) {
    fwrite(STDERR,implode("\n",array_slice($failures,0,80))."\n".count($failures)." of $checks named unit checks failed.\n");
    exit(1);
}
echo "$checks named unit and table word checks passed\n";
