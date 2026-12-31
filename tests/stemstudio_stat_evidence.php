<?php
// Synthetic statistical tables, including an observed/expected printout.
if (PHP_SAPI!=='cli') exit(2);
require_once __DIR__.'/../includes/stemstudioauthor.php';
require_once __DIR__.'/../includes/stemstudioconversion.php';
require_once __DIR__.'/../includes/worksheetprintout.php';
require_once __DIR__.'/../includes/worksheettableproof.php';
$CFG['GEN']['filesigsecret']=[random_bytes(32)];
$checks=0;
function statsCheck(bool $result,string $why): void {
    global $checks;
    if (!$result) throw new LogicException($why);
    ++$checks;
}
function statWrite(string $task,string $key): array {
    return ['type'=>'essay','prompt'=>$task,'points'=>1,'referenceKey'=>$key];
}
function statNumber(string $task,string $key): array {
    return ['type'=>'number','prompt'=>$task,'points'=>1,'number'=>$key,'tolerance'=>'0'];
}
function statDiagram(array $labels): array {
    return ['id'=>'studio-'.str_repeat('a',64),'source'=>'geometry-diagram','alt'=>'Frequency table',
        'params'=>['diagram'=>json_encode(['labels'=>array_map(static fn($v)=>['text'=>$v],$labels)])]];
}
function statGrid(string $name,array $keys): array {
    $parts=[];
    foreach (['Red','Blue'] as $row) foreach (['East','West'] as $col)
        $parts[]=statWrite("$name table, $row row, $col column: ___",array_shift($keys));
    return ['points'=>4,'parts'=>$parts,'prompt'=>"Chi-square test\nObserved counts\n".
        "Color | East | West | Total\nRed | 10 | 20 | 30\nBlue | 30 | 20 | 50\nTotal | 40 | 40 | 80\n".
        "$name\n | East | West\nRed | | \nBlue | | \nFill in the missing values."];
}
$base=['type'=>'multipart','title'=>'Survey','sourcePage'=>1,'sourceCheck'=>['version'=>1,'pageHash'=>hash('sha256','table')],
    'worksheetImport'=>true,'diagram'=>statDiagram(explode(' ','Color East West Total Red 10 20 30 Blue 30 20 50 Total 40 40 80'))];
$expected=statGrid('Expected counts',['15','15','25','25'])+$base;
$exact=StemStudioStatGuide::make($expected);
statsCheck($exact && StemStudioStatGuide::proved($exact) &&
    array_column($exact['parts'],'number')===['15','15','25','25'] &&
    array_column($exact['parts'],'tolerance')===array_fill(0,4,'0'),'Expected counts at the wrong addresses');
$receipt=$exact;
$receipt['answerCheck']='response-guide';
$receipt['answerSeal']=stemStudioAnswerSeal($receipt);
statsCheck(stemStudioGuideReceipt($receipt) && !stemStudioChartReadingConflict($receipt),'Failed checked expectation');
foreach (['number'=>'10','tolerance'=>'1','prompt'=>'East and West','points'=>2,'units'=>'g'] as $key=>$value) {
    $wrong=$receipt;
    $wrong['parts'][0][$key]=$value;
    statsCheck(!stemStudioGuideReceipt($wrong) && !StemStudioStatGuide::proved($wrong),'Stale key or unrecognized field');
}
foreach ([['10','11'],['Red | 10','Blue | 10'],['80','81'],['East | West','West | East'],
    ['Blue | |','Blue | 7 |'],['Expected counts','Computed numbers']] as [$old,$new]) {
    $other=$expected;
    $other['prompt']=str_replace($old,$new,$other['prompt']);
    statsCheck(!StemStudioStatGuide::make($other),'Accepted an inconsistent grid');
}
$other=$expected;
$other['parts'][1]['referenceKey']='20';
statsCheck(!StemStudioStatGuide::make($other),'Observed value copied into expected answer');
statsCheck(!StemStudioStatGuide::make(['diagram'=>statDiagram(['detached'])]+$expected),'Detached drawing');

$inference=['parts'=>[statWrite('State the null and alternative hypotheses.','The null is independence.'),
    statNumber('Find the expected frequency for Blue in West.','25'),statNumber('Find the degrees of freedom.','1')],
    'points'=>3,'prompt'=>explode("\nExpected counts",$expected['prompt'])[0]]+$base;
statsCheck(StemStudioStatGuide::proved(StemStudioStatGuide::make($inference)),'Mixed inference fields');
foreach ([[1,'prompt','Find the expected count for Blue in West and East.'],[1,'number','20'],[2,'number','2']] as [$i,$k,$v]) {
    $wrong=$inference;
    $wrong['parts'][$i][$k]=$v;
    statsCheck(!StemStudioStatGuide::make($wrong),'Ambiguous address or wrong expectation');
}
$parts=statGrid('Contribution of each cell',['1.667','1.67','1','1.0'])+$base;
$variance=StemStudioStatGuide::make($parts);
statsCheck($variance && str_contains($variance['parts'][0]['referenceKey'],'(10 − 15)² / 15') &&
    !in_array('number',array_column($variance['parts'],'type'),true),'Rounding forced onto a written contribution');
$parts['parts'][1]['referenceKey']='1.66';
statsCheck(!StemStudioStatGuide::make($parts),'Badly rounded contribution');

$warning=_('Several worksheet blanks share one response field. Check which answers earn credit and split the field or approve it as written.');
$interval=['prompt'=>'Compute confidence intervals for percentages. Of 400 adults, 50% answered yes. '.
    'The 400 adults were chosen as a simple random sample.','sourceWarning'=>$warning.' '.stemStudioLostFieldNotice(),
    'parts'=>[statNumber('At 50% the SE was estimated to be about ___%.','2.5'),
        statWrite('50% ± ___%','Any margin needs a confidence level.'),
        statWrite('Use a normal curve. To be about 95% sure, how many SE? This means: [picture]','About two.'),
        statWrite("Find the limits.\n90% confidence interval = 50% ± ___ × ___% = (___% – ___%)",'Compute.'),
        statWrite("Find the limits.\n95% confidence interval = 50% ± ___ × ___% = (___% – ___%)",'Compute.'),
        statWrite("Which of the following statements is true?\nThe interval varies.\nThe interval is fixed.",'The interval varies.')],
    'points'=>6]+$base;
$split=StemStudioStatGuide::intervals($interval);
statsCheck($split && count($split['parts'])===13 && count(stemStudioGuideFields($split))===13 &&
    abs(array_sum(array_column($split['parts'],'points'))-6)<1e-9 &&
    str_contains($split['parts'][3]['referenceKey'],'95%') &&
    str_contains($split['parts'][8]['referenceKey'],'1.96') &&
    str_contains($split['parts'][10]['referenceKey'],'45.1%') && str_contains($split['parts'][11]['referenceKey'],'54.9%'),
    'Lost a confidence level, an explanation, a blank or credit');
foreach ([[0,'number','2.4'],[3,'points',0.03],[3,'prompt',$interval['parts'][4]['prompt']],
    [2,'prompt','How many SE do you need?'],[5,'referenceKey','Something else.']] as [$i,$k,$v]) {
    $wrong=$interval;
    $wrong['parts'][$i][$k]=$v;
    statsCheck(!StemStudioStatGuide::intervals($wrong),'Unfounded interval reconstruction');
}

// Single synthetic printout with two observations per rectangle. Text
// and word geometry come from different PDF passes in the importer.
$lines=['Practice','1. Use the table to test for an association.','Region','Group 1 2 3 All',
    'A 8 10 12 30','10.0 10.0 10.0 30.0','B 12 10 8 30','10.0 10.0 10.0 30.0',
    'All 20 20 20 60','20.0 20.0 20.0 60.0','Chi-square = 1.600 with d.f. = 2',
    '(a) Find the critical value for α = 0.05.','(b) State your conclusion.',
    '(c) State your hypotheses.','(d) What is the contribution of the top left data cell?'];
$words=[];
foreach ($lines as $i=>$line) {
    $top=[20,60,110,170,225,252,285,312,345,372,427,475,512,566,602][$i];
    if ($i<3 || $i>9) $words[]=[110,$top,590,$top+16,$line];
    else {
        $col=(int)($i>3 && $i%2);
        foreach (explode(' ',$line) as $text) {
            $x=110+$col++*100;
            $words[]=[$x,$top,$x+46,$top+16,$text];
        }
    }
}
$border=[array_map(static fn($y)=>[$y,100,600],[150,210,270,330,390]),
    array_map(static fn($x)=>[$x,150,390],[100,200,300,400,500,600])];
$inventory=static fn($l,$w,$b)=>StemStudioPrintout::inventory(implode("\n",$l),$w,700,800,[$b]);
$page=$inventory($lines,array_reverse($words),$border);
statsCheck($page && $page['count']===1 && $page['captions']===['Region'] &&
    $page['printout'][0]['parts']===array_slice($lines,-4) &&
    str_contains($page['printout'][0]['prompt'],'A | 8 10.0 | 10 10.0 | 12 10.0 | 30 30.0'),
    'Lost printout geometry, body or digits');
foreach ([[5,0,295],[9,1,290],[15,4,'13'],[3,2,210],[4,2,301]] as [$i,$k,$bad]) {
    $other=$words;
    $other[$i][$k]=$bad;
    statsCheck(!$inventory($lines,$other,$border),"Accepted bad word coordinates or reading at word $i");
}
$bad=$border;
$bad[0][2][2]=540;
statsCheck(!$inventory($lines,$words,$bad),'Accepted a broken table frame');
foreach ([[1,'1.','2.'],[4,'30','31'],[6,'B ','A '],[8,'20 20','21 19'],[12,'(b)','(a)']] as [$index,$a,$b]) {
    $copy=$lines;
    $copy[$index]=str_replace($a,$b,$copy[$index]);
    $moved=$words;
    $at=0;
    for ($i=0;$i<$index;++$i) $at+=($i<3 || $i>9)?1:count(explode(' ',$lines[$i]));
    foreach (($index<3 || $index>9)?[$copy[$index]]:explode(' ',$copy[$index]) as $v) $moved[$at++][4]=$v;
    statsCheck(!$inventory($copy,$moved,$border),'Accepted broken numbering, duplicated labels or totals');
}

$labels=explode(' ','Region Group 1 2 3 All A 8 10.0 10 10.0 12 10.0 30 30.0 B 12 10.0 10 10.0 8 10.0 30 30.0 All 20 20.0 20 20.0 20 20.0 60 60.0');
$paired=['prompt'=>$page['printout'][0]['prompt'],'diagram'=>statDiagram($labels),'points'=>4,
    'parts'=>[statNumber($lines[11],'5.991'),statWrite($lines[12],'Fail to reject independence.'),
        statWrite($lines[13],'The null is independence.'),statWrite($lines[14],'0.4')]]+$base;
$proved=StemStudioStatGuide::make($paired);
statsCheck($proved && str_contains($proved['parts'][0]['referenceKey'],'5.991') && $proved['parts'][0]['type']==='essay',
    'Chi-square upper tail or unstated precision');
foreach ([[0,'number','5.992'],[0,'prompt','Find the critical value for α = 0.01.']] as [$i,$k,$v]) {
    $bad=$paired;
    $bad['parts'][$i][$k]=$v;
    statsCheck(!StemStudioStatGuide::make($bad),'Accepted wrong critical value');
}
foreach (['1.600'=>'1.601','d.f. = 2'=>'d.f. = 3','10.0'=>'10.1'] as $a=>$b) {
    $bad=$paired;
    $bad['prompt']=str_replace($a,$b,$bad['prompt']);
    $bad['diagram']=statDiagram(str_replace($a,$b,$labels));
    statsCheck(!StemStudioStatGuide::make($bad),'Accepted wrong test summary or expected count');
}
echo "Statistical table evidence: $checks checks passed\n";
