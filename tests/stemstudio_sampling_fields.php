<?php
if (PHP_SAPI!=='cli') exit(2);
define('SIM_NAME','figurepoints');
require __DIR__.'/sim_engine.php';
require_once __DIR__.'/../includes/stemstudioconversion.php';
require_once __DIR__.'/../includes/worksheetfieldkeys.php';
$checks=0;
function samplingCheck(bool $ok,string $case): void {
    global $checks;
    if (!$ok) throw new RuntimeException($case);
    ++$checks;
}
$context="Write probabilities as decimals or percents.\nSurvey table\nWalks to school\n".
    "Team | Yes | No | Total\nFoxes | 4 | 6 | 10\nOwls | 3 | 5 | 8\nTotal | 7 | 11 | 18";
$question='(a) Find P(walks to school | owl).';
$whole='Find P(walks to school).';
$both=str_replace(['4 | 6','7 | 11'],['6 | 4','9 | 9'],$context);
samplingCheck(stemStudioProbabilityGuide($context,$question,'0.375')==='0.375 or 37.5%','Conditional');
samplingCheck(stemStudioProbabilityGuide($both,$whole,'0.50')==='0.50 or 50%','Marginal');
foreach (['0.37','0.37501','0.625','0.4','37.5','0.375%','-0.375','3.75e-1'] as $bad)
    samplingCheck(stemStudioProbabilityGuide($context,$question,$bad)===null,'Different probability '.$bad);
foreach ([['Owls','Robins'],['Foxes','Owl'],['Yes | No','No | Yes'],['11 | 18','12 | 19'],
    ['3 | 5','3 | 6'],['4 | 6','4.0 | 6'],['decimals or percents','percents only'],
    ['Survey table','Round to tenths.'],['Foxes','Owls']] as [$from,$to])
    samplingCheck(stemStudioProbabilityGuide(str_replace($from,$to,$context),$question,'0.375')===null,'Unsafe '.$to);
samplingCheck(stemStudioProbabilityGuide($context,$whole,'0.38888889')===null,'Rounded count');
samplingCheck(stemStudioProbabilityGuide($both,'P(walks to school | total)','0.5')===null,'Total as condition');
$base=['worksheetImport'=>true,'sourceCheck'=>['version'=>1,'pageHash'=>str_repeat('f',64)]];
$label=['kind'=>'label','box'=>[]];
$field=['type'=>'essay','prompt'=>$question,'points'=>1];
$item=$base+['type'=>'multipart','prompt'=>$context,'responseLayout'=>['fields'=>[['kind'=>'value','box'=>[]]]],
    'parts'=>[$field]];
$p=stemStudioKeyedPart($field,'value','number','0.375',$item,0);
samplingCheck($p['type']==='essay' && $p['referenceKey']==='0.375 or 37.5%' && !isset($p['number']),'Two valid formats');
$claim=$base+['type'=>'string','prompt'=>"The standard deviation of the sample mean is σ/√n.\nT\nF ___",
    'blankanswer'=>'T','responseLayout'=>['fields'=>[$label]]];
samplingCheck(!stemStudioStatisticsConflict($claim),'Symbolic claim');
foreach (["Data: 5, 8\n","Find s\n","Explain\n"] as $extra)
    samplingCheck(stemStudioStatisticsConflict(['prompt'=>$extra.$claim['prompt']]+$claim),'Extra request '.$extra);
samplingCheck(stemStudioStatisticsConflict(['sourceCheck'=>[]]+$claim),'Missing audit');
$match=$base+['type'=>'multipart','prompt'=>"Match each symbol to its meaning.\nA. sample size\nB. population standard deviation\nC. sample mean",
    'parts'=>[['prompt'=>'___ a. σ','type'=>'essay','referenceKey'=>'B. population standard deviation'],
        ['prompt'=>'___ b. n','type'=>'essay','referenceKey'=>'A. sample size']],'responseLayout'=>['fields'=>[$label,$label]]];
samplingCheck(!stemStudioStatisticsConflict($match),'Statistics bank');
foreach (['prompt'=>'___ b. σ','referenceKey'=>'B. population standard deviation','type'=>'number'] as $k=>$value) {
    $bad=$match;
    $bad['parts'][1][$k]=$value;
    samplingCheck(stemStudioStatisticsConflict($bad),'Unmatched '.$k);
}
samplingCheck(stemStudioStatisticsConflict(['prompt'=>$match['prompt']."\nFind the mean of 7 and 9."]+$match),'Calculation');
$value=['kind'=>'value','box'=>[]];
$quantities=['kind'=>'none','owner'=>0,'box'=>[],'responses'=>[$value,$value],
    'prompt'=>'A cart has an initial speed of ___ m/s and a final speed of ___ m/s.',
    'parts'=>['Initial speed: ___ m/s','Final speed: ___ m/s']];
$slots=stemStudioSharedQuantitySlots($quantities);
samplingCheck(substr_count($slots['prompt'],'(blank)')===2 && $slots['parts']===$quantities['parts'] &&
    stemStudioInventoryExpectations([$slots+['directions'=>'']])[0]['fields']===2,'Repeated measures');
foreach ([['parts'=>array_reverse($quantities['parts'])],['prompt'=>$quantities['prompt'].' Find ___ m/s.'],
    ['prompt'=>str_replace('m/s','m',$quantities['prompt'])],['owner'=>1],['responses'=>[$value,$label]]] as $change) {
    $bad=$change+$quantities;
    samplingCheck(stemStudioSharedQuantitySlots($bad)===$bad,'Unmatched quantity');
}
$gravity="Projectiles\nNeglect air resistance. Use g = 9.81 m/s².";
$vertical='Vertical acceleration: ___ m/s²';
samplingCheck(str_contains(stemStudioGravityGuide($gravity,$vertical,'−9.81'),'downward'),'Gravity direction');
foreach ([' Take positive y up.',' Include drag.',' Use g = 10 too.',' Show the magnitude.'] as $more)
    samplingCheck(stemStudioGravityGuide($gravity.$more,$vertical,'9.81')===null,'Other convention');
samplingCheck(stemStudioGravityGuide($gravity,$vertical,'9.8')===null,'Different gravity');
$acid=['prompt'=>'The molecule shown is ___ acid.','blankanswer'=>'acetic','blankalt1'=>'','blankalt2'=>''];
$chem='Name the molecule and its functional group.';
samplingCheck(stemStudioAcidSynonym($acid,$chem)==='ethanoic','Acid names');
foreach (['Use systematic names.','What is the IUPAC name?','Use the word bank.','Give common names.'] as $more)
    samplingCheck(stemStudioAcidSynonym($acid,$chem.' '.$more)===null,'Naming restriction');
samplingCheck(stemStudioAcidSynonym(['blankalt2'=>'my answer']+$acid,$chem)===null,'Changed teacher answer');
$letters=$base+['type'=>'essay','sourcePage'=>1,'title'=>'Page 1 · 13','points'=>1,
    'responseLayout'=>['fields'=>[$label],'owner'=>0,'figureBox'=>[]],
    'prompt'=>"Part A Matching\nMatch each description in Column B to the correct term in Column A\n".
        "___ proton\n\nColumn B\na. has a negative charge\nb. has a positive charge\nc. has no net charge"];
$pick=stemStudioInventoryMatchLetter($letters,'b. has a positive charge');
samplingCheck($pick && $pick['type']==='string' && $pick['blankanswer']==='b' && empty($pick['verified']) &&
    str_contains($pick['prompt'],'Write the matching letter'),'Propose a matching letter');
foreach (['b','2','charge','a. has a positive charge','b. has a positive charge or c.'] as $bad)
    samplingCheck(!stemStudioInventoryMatchLetter($letters,$bad),'Ambiguous matching key');
foreach (['c.'=>'d.','no net'=>'a positive','___'=>'___ ___','proton'=>'proton or neutron','Column A'=>'Column D'] as $from=>$to) {
    $changed=['prompt'=>str_replace($from,$to,$letters['prompt'])]+$letters;
    samplingCheck(!stemStudioInventoryMatchLetter($changed,'b. has a positive charge'),'Unclear bank '.$to);
}
foreach (['approved'=>true,'qid'=>3,'referenceKey'=>'existing','sourceCheck'=>[],'diagram'=>[]] as $k=>$value)
    samplingCheck(!stemStudioInventoryMatchLetter([$k=>$value]+$letters,'has a positive charge'),'Changed '.$k);
$passage=['kind'=>'none','owner'=>0,'settings'=>'','box'=>[],'directions'=>'Complete the passage.',
    'label'=>'4–6','parts'=>['4. ___','5. ___','6. ___'],'responses'=>array_fill(0,3,$label),
    'prompt'=>'An (4) ___ has a (5) ___ and (6) ___.'];
$pass=stemStudioNumberedPassage($passage);
$person=['prompt'=>'It was (3) (blank) who first published the result.','type'=>'multipart',
    'parts'=>[['type'=>'essay','prompt'=>'3. ___','points'=>1]],
    'responseLayout'=>['fields'=>[$label],'owner'=>0,'figureBox'=>[]]];
$name=stemStudioKeyedPart($person['parts'][0],'label','label','Ada Marshall',$person,0);
samplingCheck($name['type']==='essay' && $name['referenceKey']==='Ada Marshall','Open name in prose');
foreach (['Use the word bank. ','Give full names. ','Use the exact spelling. '] as $rule) {
    $restricted=['prompt'=>$rule.$person['prompt']]+$person;
    $name=stemStudioKeyedPart($person['parts'][0],'label','label','Ada Marshall',$restricted,0);
    samplingCheck($name['type']==='string' && $name['blankanswer']==='Ada Marshall','Explicit name format');
}
samplingCheck($pass['parts']===$passage['parts'] &&
    $pass['prompt']==='An (4) (blank) has a (5) (blank) and (6) (blank).','Numbered gap ownership');
foreach ([['label'=>'3–5'],['directions'=>'Fill in ___'],['parts'=>[0=>'5. ___']],
    ['responses'=>[1=>['kind'=>'value']]],['responses'=>[2=>['box'=>[1,2,3,4]]]],
    ['prompt'=>'(4) ___ (4) ___ (6) ___'],['prompt'=>'(5) ___ (4) ___ (6) ___'],
    ['prompt'=>$passage['prompt'].' ___'],['prompt'=>'(4) ___ (5) ___ (6) ____']] as $change) {
    $bad=array_replace_recursive($passage,$change);
    samplingCheck(stemStudioNumberedPassage($bad)===$bad,'Unconfirmed passage');
}
$series=['kind'=>'none','owner'=>0,'settings'=>'','box'=>[],'directions'=>'Show your work.',
    'parts'=>['First missing term (before 12)','Second missing term (between 24 and 96)','Give the common ratio.'],
    'responses'=>array_fill(0,3,['kind'=>'value','box'=>[]]),
    'prompt'=>"A geometric sequence. Find the two missing terms.\n___, 12, 24, ___, 96"];
$clean=stemStudioNamedTermSlots($series);
samplingCheck($clean['parts']===$series['parts'] && str_ends_with($clean['prompt'],'(blank), 12, 24, (blank), 96'),
    'Each placeholder has a named part');
foreach ([['parts'=>[1=>'Second missing term (after 24)']],['directions'=>'Find ___'],
    ['responses'=>[0=>['box'=>[0,0,10,10]]]],['parts'=>[0=>'Second missing term (before 12)']],
    ['prompt'=>str_replace('12, 24','13, 24',$series['prompt'])],['prompt'=>$series['prompt'].', ___']] as $change) {
    $bad=array_replace_recursive($series,$change);
    samplingCheck(stemStudioNamedTermSlots($bad)===$bad,'Mismatched neighbor or extra blank');
}
$table=['kind'=>'schematic','owner'=>0,'settings'=>'','box'=>[50,100,250,300],'directions'=>'Use units.',
    'prompt'=>"Which setting is better?\n(a) first\n(b) second\nT (K) | low (m/s) | high (m/s)\n".
        "250 | ___ | ___\n500 | ___ | ___\nUse the graph.\nAbove cutoff: ___ at 250 K, ___ at 500 K.",
    'parts'=>['Which setting is better? Choose (a) or (b).','250 K: low (m/s) ___','250 K: high (m/s) ___',
        '500 K: low (m/s) ___','500 K: high (m/s) ___','Above cutoff: ___ at 250 K','Above cutoff: ___ at 500 K'],
    'responses'=>[$label]];
foreach ([200,210,260] as $y) foreach ([100,200] as $x)
    $table['responses'][]=['kind'=>'value','box'=>[$x,$y,$x+40,$y+10]];
$clean=stemStudioSharedMeasurementTable($table);
$expected=$table;
$expected['prompt']=str_replace('___','(blank)',$table['prompt']);
samplingCheck($clean===$expected,'No duplicate gaps');
samplingCheck(stemStudioSharedMeasurementTable($clean)===$clean,'No second rewrite');
$CFG['GEN']['filesigsecret']=[random_bytes(32)];
$id='studio-'.str_repeat('f',64);
$why='Why is speed greater at the second setting?';
$task=$why.' Choose (a), (b), (c), or (d).';
$item=$base+['type'=>'multipart','points'=>7,'title'=>'Trial','sourcePage'=>1,
    'prompt'=>str_replace("Which setting is better?\n(a) first\n(b) second",
        "$why\n(a) larger mass\n(b) higher temperature\n(c) greater pressure\n(d) less time",$clean['prompt']),
    'diagram'=>['id'=>$id,'alt'=>'Trial'],
    'responseLayout'=>['owner'=>0,'figureBox'=>$clean['box'],'fields'=>$clean['responses'],'cropId'=>$id]];
foreach (array_replace($clean['parts'],[0=>$task]) as $i=>$part)
    $item['parts'][]=['type'=>'essay','prompt'=>$part,'points'=>1,'referenceKey'=>$i?'Sample '.$i:'higher temperature'];
samplingCheck(!stemStudioWrittenExplanationChoice($item),'An unaudited selection is not a receipt');
stemStudioRecordCheck($item,'response-guide');
samplingCheck(stemStudioWrittenExplanationChoice($item) && stemStudioLabelReadings($item)===[],'Sealed explanation');
foreach ([
    ['prompt'=>str_replace('higher temperature','lower temperature',$item['prompt'])],
    ['prompt'=>str_replace('250 | (blank)','250 | 12',$item['prompt'])],
    ['prompt'=>str_replace('larger mass','higher temperature',$item['prompt'])],
    ['parts'=>[0=>['prompt'=>'What is the name in the table?']]],
    ['parts'=>[1=>['prompt'=>'250 K: high (m/s) ___']]],
    ['parts'=>[0=>['type'=>'string','blankanswer'=>'higher temperature']]],
    ['responseLayout'=>['fields'=>[1=>['box'=>[51,110,70,115]]]]]
] as $change) {
    $bad=array_replace_recursive($item,$change);
    samplingCheck(!stemStudioWrittenExplanationChoice($bad),'Edited question must lose the receipt');
    stemStudioRecordCheck($bad,'response-guide');
    samplingCheck(!stemStudioWrittenExplanationChoice($bad),'Unmatched choice, position, value or units');
}
foreach ([['250 |','150 |'],['T (K)','T (C)'],['500 K.','250 K.'],['low (m/s)','high (m/s)'],['250 |','500 |'],
    ['cutoff','zero'],['graph','graph ___'],['graph','graph [blank]'],['250 |','250 | ___ |'],
    ['Which setting','What setting']] as [$from,$to]) {
    $bad=['prompt'=>str_replace($from,$to,$table['prompt'])]+$table;
    samplingCheck(stemStudioSharedMeasurementTable($bad)===$bad,'Unmatched table '.$to);
}
foreach ([[200,200,240,210],[70,205,90,223],[90,205,130,215],[90,191,130,201],[40,200,80,210],[]] as $box) {
    $bad=$table;
    $bad['responses'][1]['box']=$box;
    samplingCheck(stemStudioSharedMeasurementTable($bad)===$bad,'Overlapping or shifted cells');
}
echo "$checks sampling field checks passed\n";
