<?php
// Synthetic split from a second reading of a worksheet. Exercise the
// student form and the teacher's scoring path, not just the layout tags.
if (PHP_SAPI!=='cli') exit(2);
define('SIM_NAME','figurepoints');
require __DIR__.'/sim_engine.php';
require_once __DIR__.'/../includes/stemstudiotrial.php';
require_once __DIR__.'/../includes/stemstudioconversion.php';
require_once __DIR__.'/../includes/worksheetresponseguide.php';
$CFG['GEN']['filesigsecret']=[random_bytes(32)];
$checks=0;
function plotCheck(bool $ok,string $message): void {
    global $checks;
    ++$checks;
    if (!$ok) throw new LogicException($message);
}

$instruction='Plot the points on a set of axes and label them.';
$exercise="A tank starts at 24 L and loses 2 L each minute. Make a table. $instruction Describe the trend.";
$base=['type'=>'essay','worksheetImport'=>true,'title'=>'Page 1 · 9.','sourcePage'=>1,'points'=>5,
    'prompt'=>"Use units throughout.\n".str_replace('set of',"set\nof",$exercise)];
$graph='Question 9: graph of the plotted and labeled points on labeled axes ___';
$spaces=[
    ['prompt'=>'Question 9: volume at each minute ___','answer'=>'24, 22, 20'],
    ['prompt'=>$graph,'answer'=>'Plot (0,24), (1,22) and (2,20) with labels.'],
    ['prompt'=>'Question 9: description of the shape of the graph ___','answer'=>'Linear decrease.']
];
$read=['prompt'=>$exercise,'spaces'=>$spaces];
$q=stemStudioSpaceRepair($base,$read)[0];
plotCheck($q['prompt']===$base['prompt'] && $q['parts'][1]['prompt']===$instruction,'Lost a shared requirement');
plotCheck($q['type']==='multipart' && $q['sourceWarning']===stemStudioSpaceNotice() && !$q['verified'] &&
    !$q['answerVerified'] && empty($q['approved']) && !isset($q['answerSeal']),'A repair cannot verify a key');
plotCheck(array_column($q['parts'],'referenceKey')===array_column($spaces,'answer') &&
    array_column($q['parts'],'points')===stemStudioShareCredit(5,3),'Changed a key or points');
plotCheck(array_column(stemStudioGuideFields($q),'format')===['essay','sketch','essay'] &&
    array_column($q['responseLayout']['fields'],'kind')===['written','drawing','written'],'Wrong part got a board');
plotCheck(stemStudioSpaceRepair($q,$read)===null,'Duplicated a board on a repeat read');
$scale='On graphs, choose a scale and label both axes.';
$scaled=['prompt'=>"$scale\n$exercise"]+$base;
$plot=stemStudioSpaceRepair($scaled,$read)[0];
plotCheck($plot['parts'][1]['referenceKey']===$spaces[1]['answer']."\n".$scale &&
    $plot['parts'][0]===$q['parts'][0] && $plot['parts'][2]===$q['parts'][2] &&
    $plot['prompt']===$scaled['prompt'] && !$plot['verified'],'Lost a printed criterion or changed a sibling');
$keyed=$read;
$keyed['spaces'][1]['answer'].=' Use a scale of 1 min and 2 L.';
plotCheck(stemStudioSpaceRepair($scaled,$keyed)[0]['parts'][1]['referenceKey']===$keyed['spaces'][1]['answer'],
    'Duplicated an existing scale');
$cells=$read;
$cells['spaces']=[
    ['prompt'=>'Question 9: first volume (table entry) ___','answer'=>'1,250'],
    ['prompt'=>'Question 9: next volume (table entry) ___','answer'=>'500'],
    ['prompt'=>'Question 9: last volume (table entry) ___','answer'=>'200'],
    ['prompt'=>$graph,'answer'=>'(0,1250), (1,500), (2,200)'],
    $spaces[2]
];
$cells['prompt']="The initial volume of 1,250 L drops to 40% each minute. Make a table. $instruction Describe the trend.";
$table=stemStudioSpaceRepair(['prompt'=>$cells['prompt']]+$base,$cells)[0];
plotCheck(array_column($table['responseLayout']['fields'],'kind')===['value','value','value','drawing','written'] &&
    array_column(stemStudioGuideFields($table),'format')===['essay','essay','essay','sketch','essay'] &&
    array_column($table['parts'],'referenceKey')===array_column($cells['spaces'],'answer') && !$table['verified'],
    'Numeric table cells must retain their values without automatic scoring');
$saved=stemStudioNormalizeDraft(json_decode(json_encode(['questions'=>[$q]]),true))['questions'][0];
plotCheck($saved['parts']===$q['parts'] && $saved['responseLayout']===$q['responseLayout'],'Lost the board on reopen');
$saved['approved']=true;
$view=stemStudioCheckDraft($DBH,['questions'=>[$saved]],true)[0];
plotCheck($view['scoredParts']===0 && substr_count($view['html'],'data-studio-sketch="freehand"')===1 &&
    str_contains($view['html'],'name="qn1001"') && str_contains($view['html'],'name="qn1000"') &&
    str_contains($view['html'],'name="qn1002"'),'Missing drawing, table or explanation field');
foreach (array_column($spaces,'answer') as $answer)
    plotCheck(!str_contains($view['html'],$answer),'A private reference appeared on the student form');
$answers=['qn1000'=>'24, 22, 20','qn1001'=>'(29,197),(77,149);(0,250),(250,0);;;;;;;;','qn1002'=>'It decreases.'];
$trial=stemStudioTrial($DBH,$saved,$answers,true);
plotCheck(array_column($trial['parts'],'credit')===[null,null,null] &&
    array_map(static fn($v)=>round($v,2),array_column($trial['parts'],'points'))===array_column($q['parts'],'points'),
    'Automatic credit or changed weights');

foreach (['Question 9: the plotted and labeled graph of both tanks’ points ___','Question 9: graph of points ___'] as $caption) {
    $alt=$read;
    $alt['spaces'][1]['prompt']=$caption;
    $alt['spaces'][1]['answer']='(-1, 26), (0, 24.0), (1, 22)';
    $parts=stemStudioSpaceRepair($base,$alt)[0]['parts'];
    plotCheck(($parts[1]['sketch']['mode']??null)==='freehand','Missed an unambiguous graph caption');
}
foreach ([
    [[],['prompt'=>str_replace('24 L','96 L',$exercise)]],
    [['prompt'=>'Write down your data.'],[]],
    [['prompt'=>"A graph is optional. $exercise"],[]],
    [['prompt'=>"Draw a second curve. $exercise"],[]],
    [['prompt'=>"Use the provided axes. $exercise"],[]],
    [['diagram'=>['id'=>'studio-'.str_repeat('b',64),'alt'=>'tank']],[]],
    [['sourceWarning'=>'Check the scale.'],[]],
    [[],[],['prompt'=>str_replace('9:','8:',$graph)]],
    [[],[],['prompt'=>'Question 9: graph of the points and explanation ___']],
    [[],[],['answer'=>'Plot a decreasing line.']],
    [[],[],['answer'=>'Just (0,24).']],
    [[],[],['answer'=>'']],
    [[],['spaces'=>[...$spaces,['prompt'=>'Question 9: graph of points ___','answer'=>'(0,24) and (1,22)']]]],
] as $case) {
    [$card,$second]=$case;
    $second+=$read;
    if (isset($case[2])) $second['spaces'][1]=$case[2]+$second['spaces'][1];
    $held=stemStudioSpaceRepair($card+$base,$second)[0];
    plotCheck(!array_column($held['parts'],'sketch') && !isset($held['responseLayout']) && !$held['verified'],
        'Replaced an ambiguous or combined written field');
}
foreach ([['approved'=>true],['qid'=>14],['rubric'=>'Original scoring rule']] as $locked)
    plotCheck(stemStudioSpaceRepair($locked+$base,$read)===null,'Rewrote a teacher-controlled card');
echo "$checks recovered plot checks passed\n";
