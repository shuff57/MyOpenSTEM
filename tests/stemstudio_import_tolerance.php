<?php
// Imported keys with no stated or teacher-set tolerance are exact after
// approval, and the unit printed on a key may be typed again when the question
// does not ask for units. Real compiler and scorer, synthetic data, offline.
if (PHP_SAPI!=='cli') exit(2);
require_once __DIR__.'/../includes/sanitize.php';
require_once __DIR__.'/../includes/stemstudio.php';
require_once __DIR__.'/../includes/stemstudioauthor.php';
require_once __DIR__.'/../includes/stemstudioconversion.php';
require_once __DIR__.'/../includes/worksheetacceptance.php';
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
function tolCheck(bool $ok,string $why): void {
    global $checks,$failures;
    ++$checks;
    if (!$ok) $failures[]=$why;
}
// Each response alone in the box at $slot (null for a one-box card).
function tolCases(array $item,array $pass,array $fail,string $name,?int $slot=null): void {
    global $DBH;
    try { $compiled=stemStudioCompileQuestion($item,true); }
    catch (Throwable $e) { tolCheck(false,"$name did not compile: ".$e->getMessage()); return; }
    foreach ([[$pass,1.0],[$fail,0.0]] as [$responses,$expected]) foreach ($responses as $response) {
        $_POST=['qn'.($slot===null?0:1000+$slot)=>$response];
        $result=stemStudioStandalone($DBH,$compiled,7,true)->scoreQuestion(0);
        $_POST=[];
        $got=(float)($result['raw'][$slot??0]??-1);
        tolCheck(empty($result['errors']) && $got===$expected,
            "$name ".($expected?'refused ':'accepted ').json_encode($response,JSON_UNESCAPED_UNICODE));
    }
}
function card(string $number,string $prompt,array $extra=[]): array {
    return $extra+['type'=>'number','title'=>'Card','points'=>1,'worksheetImport'=>true,'approved'=>true,
        'prompt'=>$prompt,'number'=>$number];
}
function parts(array $parts,string $prompt='Answer each part.',array $extra=[]): array {
    // A multipart card needs two parts; only the first is scored below.
    if (count($parts)<2) $parts[]=['prompt'=>'Another ___','number'=>'1'];
    foreach ($parts as $i=>$part) $parts[$i]+=['type'=>'number','points'=>1];
    return $extra+['type'=>'multipart','title'=>'Parts','points'=>count($parts),'worksheetImport'=>true,
        'approved'=>true,'prompt'=>$prompt,'parts'=>$parts];
}
function sheet(string $header,array $cell,string $prompt='Complete the chart.',array $extra=[]): array {
    return $extra+['type'=>'table','title'=>'Table','points'=>1,'worksheetImport'=>true,'approved'=>true,
        'prompt'=>$prompt,'table'=>['rows'=>[['Sample',$header],['Item',$cell]]]];
}

// Absent, blank, zero and a deliberate tolerance.
$five=['pass'=>['5','5.0','5.00'],'fail'=>['5.005','4.995','5.001','6','']];
$wide=['pass'=>['5','5.005','5.01','4.99'],'fail'=>['5.011','4.989']];
foreach (['absent'=>[[],$five],'blank'=>[['tolerance'=>''],$five],'zero'=>[['tolerance'=>'0'],$five],
    'nonzero'=>[['tolerance'=>'0.01'],$wide]] as $name=>[$setting,$want]) {
    tolCases(card('5','What is the reading? ___',$setting),$want['pass'],$want['fail'],"$name card");
    tolCases(parts([['prompt'=>'Reading ___','number'=>'5']+$setting]),$want['pass'],$want['fail'],"$name part",0);
    tolCases(parts([['prompt'=>'First','number'=>'5']+$setting,['prompt'=>'Second','number'=>'9']+$setting],
        'Find each value.',['bestOf'=>1]),$want['pass'],array_values(array_diff($want['fail'],[''])),"$name best-of",0);
}
// Scientific entry.
foreach (['absent'=>[],'blank'=>['tolerance'=>''],'zero'=>['tolerance'=>'0']] as $name=>$setting)
    tolCases(parts([['prompt'=>'Give the rate.','number'=>'2e-3','scientificInput'=>true]+$setting]),
        ['2e-3','0.002','2.0e-3'],['2.001e-3','0.0020001','2e-2'],"$name scientific",0);
tolCases(parts([['prompt'=>'Give the rate.','number'=>'2e-3','scientificInput'=>true,'tolerance'=>'0.00001']]),
    ['2e-3','0.002005'],['0.00202'],'nonzero scientific',0);
// Required units: equal conversions still match exactly, nothing near does.
foreach (['absent'=>[],'blank'=>['tolerance'=>''],'zero'=>['tolerance'=>'0']] as $name=>$setting)
    tolCases(card('16','How long was the trip? Include units.',$setting+['units'=>'min']),
        ['16 min','960 s'],['16.001 min','959.999 s','16','960'],"$name required units");
tolCases(card('16','How long was the trip? Include units.',['units'=>'min','tolerance'=>'0.01']),
    ['16.01 min','960 s'],['16.011 min'],'nonzero required units');
foreach ([['5','cm',['5 cm','0.05 m','50 mm'],['5.001 cm','0.0501 m','5 m']],
    ['36','km/hr',['36 km/hr','10 m/s'],['10.001 m/s','36.01 km/hr']],
    ['2.3','g',['2.3 g','2300 mg','0.0023 kg'],['2.3001 g','2301 mg']],
    ['0.1','m',['0.1 m','10 cm','100 mm'],['10.001 cm']],
    ['100','degC',['100 degC'],['100.1 degC']]] as [$number,$unit,$pass,$fail])
    tolCases(card($number,'Measure it. Include units.',['units'=>$unit]),$pass,$fail,"conversion $number $unit");

// Table cells: exact unless the teacher chooses a number rule.
tolCases(sheet('Reading',['answer'=>'1.59']),['1.59','1.590'],['1.6','1.594','1.5905'],'default cell',0);
tolCases(sheet('Reading',['answer'=>'1.59','grading'=>'number','tolerance'=>'0']),['1.59'],['1.591'],'zero cell',0);
tolCases(sheet('Reading',['answer'=>'1.59','grading'=>'number','tolerance'=>'0.01']),['1.59','1.6'],['1.61'],'nonzero cell',0);
foreach ([[],['tolerance'=>'']] as $setting) {
    $refused=false;
    try { stemStudioCompileQuestion(sheet('Reading',$setting+['answer'=>'1.59','grading'=>'number']),true); }
    catch (InvalidArgumentException $e) { $refused=true; }
    tolCheck($refused,'A number cell rule was saved without a tolerance');
}
// Hand-written questions keep the engine default.
foreach ([[],['tolerance'=>'']] as $setting)
    tolCases(card('5','What is the reading?',$setting+['worksheetImport'=>false]),['5','5.005'],['5.02'],'hand-written');
tolCases(card('5','What is the reading?',['worksheetImport'=>false,'tolerance'=>'0']),['5'],['5.005'],'hand-written zero');

// A tolerance the worksheet states is honoured; the teacher's own wins.
tolCases(card('5','Give the mass. Accept answers within 0.1. ___'),['5','5.1','4.9'],['5.11','4.89'],'stated');
tolCases(card('5','Give the mass. Accept answers within 0.1. ___',['tolerance'=>'0']),['5'],['5.05'],'teacher over stated');
tolCases(parts([['prompt'=>'Mass ___','number'=>'5']],'Accept answers within 0.1.'),['5.1'],['5.11'],'stated shared',0);
tolCases(parts([['prompt'=>'Mass ___','number'=>'5'],['prompt'=>'Height ___','number'=>'5']],
    'In part a, accept answers within 0.1.'),['5'],['5.05'],'stated for another part',1);

// Approving a held key leaves it exact.
$held=card('1.59','Solve for x.',['sourceWarning'=>stemStudioPrecisionNotice('number')]);
tolCheck(stemStudioPrecisionHeld($held),'A held key was not recognised');
tolCases($held,['1.59'],['1.5901','1.592','1.588'],'approved held key');
if (function_exists('stemStudioEarlierPrecisionNotice')) {
    foreach (['number','quantity'] as $kind) {
        $old=card('1.59','Solve for x.',['sourceWarning'=>stemStudioEarlierPrecisionNotice($kind)]);
        tolCheck(stemStudioPrecisionHeld($old),"An earlier $kind notice released its hold");
        stemStudioRenewPrecisionNotice($old);
        tolCheck($old['sourceWarning']===stemStudioPrecisionNotice($kind),"An earlier $kind notice was not reworded");
    }
} else tolCheck(false,'Earlier notices are not recognised');

// The unit printed on a key, when the question does not ask for units.
$yes=['5','5.0','5 cm','5cm','5 centimeters',' 5 cm '];
$no=['5 kg','5 m','50 mm','0.05 m','5.005','5.005 cm','6 cm','cm','5 cm 3','5 CM'];
tolCases(sheet('Length',['answer'=>'5 cm']),$yes,$no,'cell 5 cm',0);
tolCases(card('5','How long is the pencil? ___ cm'),$yes,$no,'card ___ cm');
tolCases(parts([['prompt'=>'The pencil is ___ cm long.','number'=>'5']]),$yes,$no,'part ___ cm',0);
tolCases(parts([['type'=>'string','prompt'=>'Length of the pencil ___','blankanswer'=>'5 cm']]),
    ['5','5 cm','5cm'],['5 kg','5 m','50 mm','5.005'],'text part 5 cm',0);
tolCases(['type'=>'string','title'=>'Card','points'=>1,'worksheetImport'=>true,'approved'=>true,
    'prompt'=>'Length of the pencil ___','blankanswer'=>'5 cm'],['5','5 cm','5cm'],['5 kg','5 m','50 mm'],'text card 5 cm');
foreach ([
    ['12 m/s^2',['12','12 m/s^2','12 m/s²','12m/s^2'],['12 m/s','12 m','12.01 m/s^2']],
    ['4 cm²',['4','4 cm²','4 cm^2'],['4 cm','4 m²','4 cm³']],
    ['25%',['25','25%','25 %'],['25 kg','0.26']],
    ['90°',['90','90°'],['90 m','91°']],
    ['$5',['5','$5'],['5 kg','€5','$6']],
    ['3 kg',['3','3 kg','3kg','3 kilograms'],['3 g','3000 g','3 Kg','3 mg']],
] as [$key,$pass,$fail]) tolCases(sheet('Amount',['answer'=>$key]),$pass,$fail,"cell $key",0);

// The unit may be followed by what it measures, but not by more unit.
foreach (['___ cm in length.','___ cm of ribbon.','___ cm above the ground.'] as $text)
    tolCases(card('5','The pencil is '.$text),['5','5 cm'],['5 m','5.005'],$text);
tolCases(card('5','There are ___ g of salt per L.'),['5'],['5 g','5 kg'],'compound unit after the blank');
// A lettered chemistry key keeps its unit in the importer's wording.
foreach (['mol'=>['0.749 mol','0.749 moles'],'g'=>['0.749 g','0.749 grams'],'molecules'=>['0.749 molecules'],
    'g/mol'=>['0.749 g/mol']] as $unit=>$forms)
    tolCases(parts([['prompt'=>"a. 12 g of carbon Enter the number in $unit.",'number'=>'0.749']]),
        array_merge(['0.749'],$forms),['0.749 kg','0.7490001','0.75'],"lettered $unit",0);

// A rounding instruction the worksheet states is met by the rounded key.
foreach (['Round to the nearest tenth.','Round your answer to one decimal place.'] as $rounding) {
    tolCases(card('3.3',"Find the speed. $rounding"),['3.3','3.30'],['3.33','3.34'],"$rounding card");
    tolCases(parts([['prompt'=>'Speed ___','number'=>'3.3']],$rounding),['3.3'],['3.33'],"$rounding part",0);
    tolCases(sheet('Speed',['answer'=>'3.3'],"Find the speed. $rounding"),['3.3'],['3.33'],"$rounding cell",0);
}
// A finer key in those places also takes its rounded value.
foreach (['Round to the nearest tenth.','Round your answer to one decimal place.'] as $rounding) {
    tolCases(card('3.33',"Find the speed. $rounding"),['3.3','3.33'],['3.34'],"$rounding finer card");
    tolCases(sheet('Speed',['answer'=>'3.33'],"Find the speed. $rounding"),['3.3','3.33'],['3.34'],"$rounding finer cell",0);
    tolCheck(!str_contains(implode(' ',tolPanel(card('3.30',"Find the speed. $rounding"))['rules']),'is accepted as well'),
        "A rounded key gained a second value: $rounding");
}
// "Numbers only" does not switch a stated tolerance off; "only" about which
// answers are meant still does.
foreach (['Accept answers within 0.1. Enter numbers only.','Enter only the number. Accept answers within 0.1.'] as $text)
    tolCases(parts([['prompt'=>'Mass ___','number'=>'5']],$text),['5','5.1'],['5.11'],$text,0);
tolCases(parts([['prompt'=>'Mass ___','number'=>'5']],'For the masses only, accept answers within 0.1.'),
    ['5'],['5.05'],'only some answers',0);

// Following the panel's advice for a written quantity widens it.
tolCases(card('3.33','Speed? ___ m/s',['tolerance'=>'0.005']),['3.3333','3.33 m/s','3.3333 m/s'],
    ['3.34','3.33 m','3.33 km/s'],'widened quantity');
// Listed versions are literal keys and take no margin either.
tolCases(card('0.3','Find {{value}} times 3.',['variants'=>"0.1,0.3\n0.2,0.3000"]),['0.3','0.30'],
    ['0.3000001','0.3003'],'versions');

// Where units are asked for, or forbidden, grading is as before.
tolCases(card('5','How long is it? Include units. ___',['units'=>'cm']),['5 cm','0.05 m'],['5','5 kg'],'units asked card');
// A table asking for units leaves the cell for the teacher, so nothing is auto-accepted.
$asked=sheet('Length',['answer'=>'5 cm'],'Complete the chart. Include units in your answers.');
tolCheck(str_contains(stemStudioCompileQuestion($asked,true)['control'],'$anstypes = "essay"') &&
    stemStudioTableInstructionNotice($asked)!==null,'A cell asking for units was graded automatically');
tolCases(card('5','How long is it in cm? Enter the number only.'),['5'],['5 cm','5 kg'],'number only');
tolCases(card('5','How long is the pencil? ___ cm',['worksheetImport'=>false]),['5'],['5 cm'],'hand-written unit');

// Expression keys: equal forms count, close values and near-miss expressions do not.
function expression(string $key,string $prompt='Simplify.',string $variables='x',array $extra=[]): array {
    return $extra+['type'=>'numfunc','title'=>'Card','points'=>1,'worksheetImport'=>true,'approved'=>true,
        'prompt'=>$prompt,'expression'=>$key,'variables'=>$variables];
}
foreach ([
    'radical'=>['sqrt(13)',['sqrt(13)','13^(1/2)'],['3.606','3.6056','3.605551','3.605551275']],
    'quartic near zero'=>['(x-10)^4',['(x-10)^4','x^4-40x^3+600x^2-4000x+10000'],['(x-10)^4+0.001','(x-10.0001)^4']],
    'sextic near zero'=>['(x-10)^6',['x^6-60x^5+1500x^4-20000x^3+150000x^2-600000x+1000000'],['(x-10)^6+0.001']],
    'large values'=>['(x+1)^10',['x^10+10x^9+45x^8+120x^7+210x^6+252x^5+210x^4+120x^3+45x^2+10x+1','(x^2+2x+1)^5'],
        ['(x+1)^10+0.000001','(x+1.0000001)^10']],
    'high power'=>['x^20',['(x^10)^2','(x^4)^5'],['x^20+1','x^20*1.000001','x^20+0.0001']],
    'linear'=>['2x',['2x','x+x','x*2'],['2.0001x','2.000000001x','2x+0.000001','']],
    'difference of squares'=>['x^2-1',['(x+1)(x-1)'],['x^2-1.0001','x^2-1.0000001','x^2']],
    'rational'=>['(x^2-4)/(x-2)',['x+2'],['x+2.000001']],
    'identity'=>['sin(x)^2+cos(x)^2',['1'],['1.0001','1.000000001']],
    'pi'=>['pi',['pi'],['3.14159','3.14159265','22/7']],
    'exponential'=>['e^(2x)',['(e^x)^2'],['e^(2.000001x)','7.389^x']],
    'absolute value'=>['abs(x-9)',['sqrt((x-9)^2)','abs(9-x)'],['9-x','x-9']],
    'logarithm'=>['ln(x^2)',['2ln(abs(x))'],['2ln(x)','ln(x^2)+0.000001']],
    'narrow domain'=>['sqrt(x-9)',['(x-9)^(1/2)'],['sqrt(x-9.0001)','sqrt(x-9)+0.00001']],
] as $name=>[$key,$pass,$fail]) tolCases(expression($key),$pass,$fail,"expression $name");
tolCases(expression('6.626*10^(-34)*f','Simplify.','f'),['6.626*10^(-34)f','6.626f/10^34'],
    ['6.63*10^(-34)f','0','7*10^(-34)f'],'expression very small');
tolCases(expression('(a+b)^2','Expand or group.','a,b'),['a^2+2ab+b^2','(b+a)^2'],
    ['a^2+b^2','a^2+2.0001ab+b^2'],'expression two letters');
tolCases(parts([['type'=>'numfunc','prompt'=>'Value ___','expression'=>'sqrt(13)','variables'=>'x']]),
    ['sqrt(13)','13^(1/2)'],['3.606','3.6056'],'expression part',0);
tolCases(expression('sqrt(13)','Give your answer in radical form.'),['sqrt(13)'],['3.606','3.6056'],'radical form');
// A stated or typed margin is still the margin, and hand-written cards keep theirs.
tolCases(expression('sqrt(13)','Give the value. Accept answers within 0.01.'),['sqrt(13)','3.606','3.61'],['3.62'],
    'stated expression margin');
tolCases(expression('sqrt(13)','Give the value.','x',['tolerance'=>'0.001']),['sqrt(13)','3.6055'],['3.61'],
    'typed expression margin');
tolCases(expression('sqrt(13)','Give the value.','x',['worksheetImport'=>false]),['sqrt(13)','3.606'],['3.62'],
    'hand-written expression');

// A fraction problem in a part whose tolerance control was left empty still compiles.
tolCases(parts([['type'=>'numfunc','prompt'=>'1/2 + 1/3','expression'=>'5/6','variables'=>'x','tolerance'=>'']],
    'Calculate.'),['5/6','10/12'],['0.8333'],'blank tolerance fraction part',0);
// Doubled lowercase alleles are a genotype wherever the chart says so, not only in the column heading.
tolCases(sheet('Answer',['answer'=>'tt'],'Write the genotype of each short plant.'),['tt'],['Tt','TT'],
    'genotype cell',0);

// A stated rounding adds the correctly rounded value as one more exact answer.
$tenth='Find the length to the nearest tenth. ___';
tolCases(card('3.33',$tenth),['3.3','3.30','3.33'],['3.2','3.4','3.35','3.329','3.333','3',''],'rounding tenth');
foreach (['blank'=>'','zero'=>'0'] as $name=>$setting)
    tolCases(card('3.33',$tenth,['tolerance'=>$setting]),['3.3','3.33'],['3.34'],"rounding $name tolerance");
tolCases(card('3.333','Give your answer to 2 decimal places.'),['3.33','3.333'],['3.3','3.34','3.332'],'rounding places');
tolCases(card('12.96','Find x, correct to 3 significant figures.'),['13','13.0','12.96'],['12.9','12.97','13.01'],
    'rounding figures');
tolCases(card('12.566','Find the area to the nearest whole number.'),['13','12.566'],['12','12.6','14'],'rounding whole');
tolCases(card('1234','Round your answer to the nearest hundred.'),['1200','1234'],['1000','1230','1300'],'rounding hundred');
tolCases(card('-3.333','Round to the nearest hundredth.'),['-3.33','-3.333'],['3.33','-3.34'],'rounding negative');
tolCases(card('6.022e23','Give it to 3 significant figures.'),['6.02e23','6.022e23'],['6.0e23','6.03e23'],
    'rounding scientific');
tolCases(card('12.4','How long is it to the nearest cm? ___ cm'),['12','12 cm','12.4 cm'],['13 cm','12 m'],
    'rounding to a unit');
tolCases(card('3.33','Round to the nearest tenth. Include units.',['units'=>'m']),['3.3 m','3.33 m','330 cm','333 cm'],
    ['3.3','3.2 m','3.4 m','3.3 cm'],'rounding required units');
// Every multipart route: shared directions, a part's own words, forms,
// printed units, scientific entry, quantity words and optional parts.
$all='Solve. Round your answers to the nearest tenth.';
tolCases(parts([['prompt'=>'a ___','number'=>'3.33']],$all),['3.3','3.33'],['3.2','3.4'],'rounding shared part',0);
tolCases(parts([['prompt'=>'How long? ___ cm','number'=>'3.33']],$all),['3.3 cm','3.3','3.33 cm'],['3.4 cm','3.3 m'],
    'rounding printed unit part',0);
tolCases(parts([['prompt'=>'Give the rate.','number'=>'6.022e23','scientificInput'=>true]],
    'Give each to 3 significant figures.'),['6.02e23','6.022e23'],['6.0e23','6.03e23'],'rounding scientific part',0);
tolCases(parts([['type'=>'string','prompt'=>'Measure it. ___','blankanswer'=>'3.33 cm','quantityAnswer'=>'measure']],
    'Round to the nearest tenth.'),['3.3 cm','3.33 cm','33 mm'],['3.4 cm','3.2 cm'],'rounding quantity',0);
tolCases(parts([['prompt'=>'a, to 2 decimal places ___','number'=>'3.333']],$all),['3.33','3.333'],['3.3'],
    'rounding own rule over shared',0);
$own=parts([['prompt'=>'a, to the nearest tenth. ___','number'=>'3.33'],['prompt'=>'b ___','number'=>'6.67']]);
tolCases($own,['3.3','3.33'],['3.4'],'rounding own part',0);
tolCases($own,['6.67'],['6.7'],'rounding sibling untouched',1);
foreach (['Round the area to the nearest tenth.','Part a: round to the nearest tenth.',
    'Find the area to the nearest tenth.','Round each number to the nearest ten, then add.'] as $shared)
    foreach ([0,1] as $slot) tolCases(parts([['prompt'=>'Area ___','number'=>'3.33'],['prompt'=>'Edge ___','number'=>'3.33']],
        $shared),['3.33'],['3.3'],"rounding unclear: $shared",$slot);
// Expressions that are plain numbers, and no others.
function rounded(string $key,string $prompt,string $variables='x'): array {
    return ['type'=>'numfunc','title'=>'Card','points'=>1,'worksheetImport'=>true,'approved'=>true,
        'prompt'=>$prompt,'expression'=>$key,'variables'=>$variables];
}
tolCases(rounded('sqrt(13)','Give sqrt(13) to the nearest tenth.'),['sqrt(13)','13^(1/2)','3.6','3.60'],
    ['3.606','3.61','3.5','3.7'],'rounding radical');
tolCases(rounded('10/3','Give 10/3 to 2 decimal places.'),['10/3','3.33'],['3.3','3.333','3.34'],'rounding ratio');
tolCases(rounded('2.5x','Round your answer to the nearest whole number.'),['2.5x'],['3x','2x'],'rounding variable expression');
// Tables: the directions cover every cell, a heading only its own column.
foreach ([['Length','3.33','Complete the table. Round to the nearest tenth.',['3.3','3.33','3.30'],['3.2','3.4','3.35']],
    ['Length (to 1 d.p.)','3.33','Complete the table.',['3.3','3.33'],['3.4']],
    ['Length','3.333','Give answers to 2 decimal places.',['3.33','3.333'],['3.3','3.34']],
    ['Length','12.96','Complete. Use 3 significant figures.',['13','12.96'],['12.9']],
    ['Length','3.33 cm','Complete the table. Round to the nearest tenth.',['3.3','3.3 cm','3.33 cm'],['3.4 cm']],
    ['Length (cm)','3.33','Complete the table. Round to the nearest tenth.',['3.3','3.33'],['3.4']]]
    as [$head,$answer,$prompt,$pass,$fail])
    tolCases(sheet($head,['answer'=>$answer],$prompt),$pass,$fail,"rounding cell $head $answer",0);
$columns=sheet('x',['answer'=>'1'],'Complete.',['table'=>['rows'=>[['Item','A (nearest tenth)','B'],
    ['1',['answer'=>'3.33'],['answer'=>'6.67']]]]]);
tolCases($columns,['3.3','3.33'],['3.4'],'rounding one column',0);
tolCases($columns,['6.67'],['6.7'],'rounding other column',1);
// Both margins stated: a tolerance that covers the rounded value changes
// nothing, and one that excludes it wins and holds the card.
tolCases(card('3.33','Round to the nearest tenth. Accept answers within 0.1.'),['3.3','3.33','3.4'],['3.5'],
    'rounding inside tolerance');
tolCases(card('3.33','Round to the nearest tenth. Accept answers within 0.01.'),['3.33','3.34'],['3.3'],
    'rounding against tolerance');
// Held cards accept only the key, say why, and follow an edit.
foreach (['halfway'=>['3.35','Round your answer to the nearest tenth.',['3.3','3.4']],
    'too few digits'=>['3.3','Round your answer to the nearest hundredth.',['3.30001','3.31']],
    'already prints'=>['3.456','The bar is 3.456 long. Round your answer to the nearest tenth.',['3.5']],
    'cannot tell'=>['3.456','Round 3.456 to the nearest tenth.',['3.5']],
    'gives zero'=>['0.04','Round to the nearest tenth.',['0','0.0']]] as $why=>[$key,$prompt,$fail]) {
    $held=card($key,$prompt,['approved'=>false]);
    tolCases(['approved'=>true]+$held,[$key],$fail,"rounding held $why");
    $reason=stemStudioRoundingHold($held);
    tolCheck(str_contains($reason,$why==='cannot tell'?'cannot tell':$why) && stemStudioPrecisionHeld($held) &&
        stemStudioVerification($held)===null,"rounding $why not held: $reason");
    stemStudioUpdateVerification($held);
    tolCheck(str_contains($held['sourceWarning']??'',$reason),"rounding $why not shown: ".($held['sourceWarning']??''));
    $held['number']='4.444';
    $held['prompt']='Round your answer to the nearest tenth.';
    $held['sourceWarning']='Other note. '.($held['sourceWarning']??'');
    stemStudioUpdateVerification($held);
    tolCheck(($held['sourceWarning']??null)==='Other note.' && stemStudioRoundingHold($held)==='',
        "rounding $why notice kept after edit: ".($held['sourceWarning']??''));
}
// Wording Studio cannot place holds a card only when some rounding it names
// could change the key.
foreach (['Round the reading to the nearest tenth only.','State each result to exactly one decimal place.',
    'Round to the nearest tenth of a percent.'] as $text)
    tolCheck(stemStudioRoundingHold(card('8.3',$text))==='',"Held a key already rounded: $text");
tolCheck(stemStudioRoundingHold(card('35.45',
    'Round each atomic mass to the nearest whole number to estimate the mass number.'))==='',
    'Atomic mass held for the estimate rule');
tolCheck(stemStudioRoundingHold(card('99.95','Round to the nearest tenth of a percent.'))!=='','Finer percent not held');
// Only a unit may follow the number that is rounded.
foreach (['3.456 × 10^5'=>['3.5 × 10^5','nearest tenth'],'12:30'=>['10:30','nearest ten'],'33/4'=>['30/4','nearest ten'],
    '3.33, 4.44'=>['3.3, 4.44','nearest tenth']] as $key=>[$wrong,$to]) {
    $text="Give the value. Round your answer to the $to.";
    tolCases(parts([['type'=>'string','prompt'=>'Value ___','blankanswer'=>$key]],$text),[],[$wrong],"no unit part $key",0);
    // Such a table cell is scored by the teacher.
    $item=sheet('Value',['answer'=>$key],$text);
    $_POST=['qn1000'=>$wrong];
    $result=stemStudioStandalone($DBH,stemStudioCompileQuestion($item,true),7,true)->scoreQuestion(0);
    $_POST=[];
    tolCheck((float)($result['raw'][0]??0)<=0 &&
        !in_array('accept',array_column(stemStudioRoundingAnswers($item),'state'),true),"no unit cell $key");
}
foreach (['3.33 m/s','3.33 cm^2','3.33 %'] as $key)
    tolCases(parts([['type'=>'string','prompt'=>'Value ___','blankanswer'=>$key]],$all),
        [$key,str_replace('3.33','3.3',$key)],[str_replace('3.33','3.4',$key)],"unit suffix $key",0);
tolCases(parts([['type'=>'string','prompt'=>'Cost ___','blankanswer'=>'$12.346']],'Round to the nearest cent.'),
    ['$12.346','$12.35'],['$12.34','$12.4'],'money part',0);
tolCases(sheet('Cost',['answer'=>'$12.346'],'Round to the nearest cent.'),['$12.346','$12.35'],['$12.34'],'money cell',0);
// A table cell that is graded another way gains nothing and says nothing.
foreach ([['3.33 cm','Round to the nearest tenth. Include units.',[]],
    ['3.33','Show your work. Round to the nearest tenth.',[]],
    ['3.33','Round to the nearest tenth.',['accept'=>['10/3']]]] as [$key,$text,$more]) {
    $item=sheet('Length',['answer'=>$key]+$more,$text);
    tolCheck(!in_array('accept',array_column(stemStudioRoundingAnswers($item),'state'),true),"Cell promised a value: $text");
    try { $control=stemStudioCompileQuestion($item,true)['control']; }
    catch (InvalidArgumentException $e) { continue; }
    $panel=tolPanel($item);
    tolCheck(!str_contains($control,'3.3 cm') && !str_contains($control,' or 3.3') &&
        !str_contains(implode(' ',$panel['rules']),'is accepted as well'),"Panel or key changed: $text");
}
// The panel keeps every other accepted spelling beside the rounded value.
$panel=tolPanel(parts([['type'=>'string','prompt'=>'Length ___','blankanswer'=>'3.33 cm','blankalt1'=>'about 3 cm']],$all));
tolCheck(in_array('about 3 cm',$panel['also']??[],true) && in_array('3.3 cm',$panel['also']??[],true) &&
    count(array_keys($panel['also']??[],'3.3 cm'))===1,'Alternates lost: '.json_encode($panel['also']??[]));
// A long key stays exactly as typed beside the rounded one.
tolCases(card('3.141592653589793','Round your answer to the nearest hundredth.'),['3.141592653589793','3.14'],
    ['3.15','3.1415926535'],'long key');
// A key too coarse for a rounding Studio cannot place is still held.
tolCheck(str_contains(stemStudioRoundingHold(card('3.3','State each result to exactly two decimal places.')),
    'too few digits'),'Coarse key with unclear wording not held');
// A rounded value ending in zero, or written with commas, is typed that way.
foreach ([['$12.499','nearest cent',['$12.499','$12.50','$12.5'],['$12.49','$12.51'],'$12.50'],
    ['3.96 cm','nearest tenth',['3.96 cm','4.0 cm','4 cm'],['3.9 cm','4.1 cm'],'4.0 cm'],
    ['$1,234.567','nearest cent',['$1,234.567','$1,234.57'],['$1,234.56','$1,234.58'],'$1,234.57']]
    as [$key,$to,$pass,$fail,$shown]) {
    $text="Round your answer to the $to.";
    $items=['part'=>parts([['type'=>'string','prompt'=>'Value ___','blankanswer'=>$key]],$text)];
    if ($key[0]==='$') $items['cell']=sheet('Cost',['answer'=>$key],$text);
    foreach ($items as $where=>$item) {
        tolCases($item,$pass,$fail,"written $where $key",0);
        $panel=tolPanel($item);
        tolCheck(str_contains(implode(' ',$panel['rules']),"$shown is accepted as well"),
            "Natural spelling not shown: $where $key ".json_encode($panel['rules']));
    }
}
foreach (['m/s','%','cm^2','N·m'] as $unit)
    tolCases(parts([['type'=>'string','prompt'=>'Value ___','blankanswer'=>"3.96 $unit"]],'Round your answer to the nearest tenth.'),
        ["3.96 $unit","4.0 $unit","4 $unit"],["3.9 $unit","4.1 $unit"],"trailing zero $unit",0);
tolCases(card('3.96','Round your answer to the nearest tenth.',['units'=>'']),['3.96','4.0','4'],['3.9','4.1'],'number ending in zero');
tolCases(card('3.96','Length ___ cm. Round your answer to the nearest tenth.'),
    ['3.96','4.0','4.0 cm','4 cm'],['3.9','4.1 cm'],'printed unit ending in zero');
// A measured money key takes the rounded value with the same writing as the key.
$money=parts([['type'=>'string','prompt'=>'Cost ___','blankanswer'=>'$12.346','quantityAnswer'=>'measure']],
    'Round to the nearest cent.');
tolCases($money,['$12.346','$12.35'],['$12.34','$12.36'],'measured money',0);
$plain=$money;
$plain['prompt']='Give the cost.';
foreach (['12.346'=>'12.35','12.346 cm'=>'12.35 cm'] as $typed=>$rounded) {
    $score=static function (array $item,string $response) use ($DBH) {
        $_POST=['qn1000'=>$response];
        $result=stemStudioStandalone($DBH,stemStudioCompileQuestion($item,true),7,true)->scoreQuestion(0);
        $_POST=[];
        return (float)($result['raw'][0]??0);
    };
    tolCheck($score($money,$rounded)===$score($plain,$typed),
        "Money without its sign: $rounded ".$score($money,$rounded)." vs $typed ".$score($plain,$typed));
}
// The notice never disturbs an approval or a signed card.
$draft=static fn(array $item): array => ['title'=>'D','questions'=>[$item]];
$approved=stemStudioNormalizeDraft($draft(card('3.35','Round your answer to the nearest tenth.',
    ['approved'=>true,'sourcePage'=>1])));
$again=stemStudioNormalizeDraft($approved);
tolCheck(!empty($again['questions'][0]['approved']) && $again==$approved &&
    substr_count($again['questions'][0]['sourceWarning']??'','halfway')<=1,'Approval of a held card changed');
$signed=card('3.35','Round your answer to the nearest tenth.',['approved'=>false,'sourcePage'=>1,'answerCheck'=>'blind']);
$signed['answerSeal']=stemStudioAnswerSeal($signed);
$once=stemStudioNormalizeDraft($draft($signed));
$twice=stemStudioNormalizeDraft($once);
tolCheck(empty($once['questions'][0]['verified']) && empty($once['questions'][0]['answerVerified']) && $once==$twice &&
    substr_count($twice['questions'][0]['sourceWarning']??'','halfway')===1,
    'Signed held card: '.json_encode($twice['questions'][0]));
$clean=card('12.5','What is 25 / 2?',['approved'=>true,'sourcePage'=>1,'answerCheck'=>'blind']);
$clean['answerSeal']=stemStudioAnswerSeal($clean);
tolCheck((stemStudioNormalizeDraft($draft($clean))['questions'][0]['answerSeal']??'')===$clean['answerSeal'],
    'Seal lost without any rounding');
// Best-of parts are not extended; the card waits instead.
$best=parts([['prompt'=>'a ___','number'=>'3.33'],['prompt'=>'b ___','number'=>'6.67']],$all,['bestOf'=>1]);
tolCases($best,['3.33'],['3.3'],'rounding best-of',0);
tolCheck(str_contains(stemStudioRoundingHold($best),'Part 1. Studio cannot add'),'Best-of not held: '.stemStudioRoundingHold($best));
// An edited key or instruction changes what is accepted.
tolCases(card('4.44',$tenth),['4.4','4.44'],['3.3','4.5'],'rounding edited key');
tolCases(card('4.44','Find the length to the nearest whole number. ___'),['4','4.44'],['4.4','5'],
    'rounding edited instruction');
// Hand-written questions get nothing added.
foreach ([card('3.33',$tenth,['worksheetImport'=>false]),['worksheetImport'=>false]+rounded('sqrt(13)','To the nearest tenth, what is it?')] as $hand) {
    tolCheck(!str_contains(stemStudioCompileQuestion($hand,true)['control'],' or ') &&
        stemStudioRoundingHold($hand)==='','Hand-written rounding changed');
}
// The panel lists both values for every kind of box.
foreach (['card'=>[card('3.33',$tenth),'3.3',0],'part'=>[parts([['prompt'=>'a ___','number'=>'3.33']],$all),'3.3',0],
    'unit cell'=>[sheet('Length',['answer'=>'3.33 cm'],'Round to the nearest tenth.'),'3.3 cm',0],
    'cell'=>[sheet('Length',['answer'=>'3.33'],'Round to the nearest tenth.'),'3.3',0],
    'radical'=>[rounded('sqrt(13)','Give sqrt(13) to the nearest tenth.'),'3.6',0],
    'quantity'=>[parts([['type'=>'string','prompt'=>'Measure it. ___','blankanswer'=>'3.33 cm','quantityAnswer'=>'measure']],
        'Round to the nearest tenth.'),'3.3 cm',0]] as $name=>[$item,$other,$slot]) {
    $panel=tolPanel($item,$slot);
    $rules=implode(' ',$panel['rules']);
    tolCheck(str_contains($rules,'the nearest tenth') && str_contains($rules,"$other is accepted") &&
        in_array($other,$panel['also']??[],true) && !str_contains($rules,'does not accept this key') &&
        !in_array($other,$panel['rejected']??[],true),"$name panel: $rules ".json_encode([$panel['key']??'',$panel['also']??[]]));
}
$rules=implode(' ',tolPanel(card('3.35','Round your answer to the nearest tenth.'))['rules']);
tolCheck(str_contains($rules,'halfway'),'Held reason not on the panel: '.$rules);

// The approval panel says what will be accepted.
function tolPanel(array $item,int $slot=0): array {
    global $DBH;
    try { return stemStudioAcceptance($DBH,$item,true)['fields'][$slot]; }
    catch (Throwable $e) { tolCheck(false,'No panel: '.$e->getMessage()); return ['rules'=>[],'accepted'=>[],'rejected'=>[]]; }
}
$panel=tolPanel(card('12.5','What is 25 / 2?'));
$rules=implode(' ',$panel['rules']);
tolCheck(str_contains($rules,'Exact value only') && str_contains($rules,'To accept close answers') &&
    !str_contains($rules,'%'),'Exact default not stated: '.$rules);
tolCheck(in_array('12.53',$panel['rejected'],true),'No longer decimal shown as refused: '.json_encode($panel['rejected']));
$rules=implode(' ',tolPanel(card('12.5','What is 25 / 2?',['tolerance'=>'0.1']))['rules']);
tolCheck(str_contains($rules,'±0.1') && !str_contains($rules,'To accept close answers'),'Teacher margin not stated: '.$rules);
foreach (['card'=>card('5','How long is the pencil? ___ cm'),'cell'=>sheet('Length',['answer'=>'5 cm'])] as $name=>$item) {
    $panel=tolPanel($item);
    $listed=array_merge($panel['accepted']??[],$panel['also']??[],$panel['added']??[]);
    tolCheck(str_contains(implode(' ',$panel['rules']),'may be typed after the number') &&
        str_contains(implode(' ',$panel['rules']),'To accept close answers'),
        "$name rules: ".implode(' ',$panel['rules']));
    tolCheck(in_array('5 cm',$listed,true) && in_array('5 kg',$panel['rejected'],true),
        "$name lists ".json_encode([$listed,$panel['rejected']]));
}

$rules=implode(' ',tolPanel(expression('sqrt(13)'))['rules']);
tolCheck(str_contains($rules,'Only the key') && str_contains($rules,'The form is not checked') &&
    str_contains($rules,'write it into the question') &&
    !str_contains($rules,'%'),'Exact expression rule not stated: '.$rules);
tolCheck(in_array('(sqrt(13))*1.00001',tolPanel(expression('sqrt(13)'))['rejected'],true),
    'No close value shown as refused: '.json_encode(tolPanel(expression('sqrt(13)'))['rejected']));
$rules=implode(' ',tolPanel(expression('sqrt(13)','Give the value.','x',['tolerance'=>'0.001']))['rules']);
tolCheck(str_contains($rules,'0.001') && !str_contains($rules,'Only the key'),'Typed expression margin: '.$rules);
if ($failures) {
    echo implode("\n",$failures),"\n",count($failures)." of $checks import tolerance checks failed.\n";
    exit(1);
}
echo "$checks import tolerance and printed unit checks passed\n";
