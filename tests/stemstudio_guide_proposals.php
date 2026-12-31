<?php
// Offline, synthetic exercises. A proposed repair is never a receipt.
if (PHP_SAPI!=='cli') exit(2);
require_once __DIR__.'/../includes/stemstudio.php';
require_once __DIR__.'/../includes/stemstudioauthor.php';
require_once __DIR__.'/../includes/stemstudioconversion.php';
$CFG['GEN']=['filesigsecret'=>[random_bytes(32)]];
$checked=0;
function evidence(bool $ok,string $reason): void {
    global $checked;
    if (!$ok) throw new LogicException($reason);
    ++$checked;
}
function writtenPart(string $task,string $answer): array {
    return ['type'=>'essay','prompt'=>$task,'referenceKey'=>$answer,'points'=>1];
}
function numberPart(string $task,string $answer): array {
    return ['type'=>'number','prompt'=>$task,'number'=>$answer,'points'=>1,'tolerance'=>'0'];
}
function evidenceDiagram(array $labels,int $lines=1): array {
    $drawing=['labels'=>array_map(static fn($text)=>['text'=>$text],$labels),'segments'=>array_fill(0,$lines,[])];
    return ['id'=>'studio-'.str_repeat('c',64),'source'=>'geometry-diagram',
        'originalCrop'=>['id'=>'studio-'.str_repeat('e',64)],'params'=>['diagram'=>json_encode($drawing)]];
}

$hash=hash('sha256','synthetic');
$base=['worksheetImport'=>true,'verified'=>false,'approved'=>false,'answerVerified'=>false,'title'=>'Example',
    'sourcePage'=>1,'points'=>1];
$confirmed=['sourceCheck'=>['version'=>1,'pageHash'=>$hash]]+$base;
$opinion=writtenPart('Which diagram do you prefer (A or B)? ___','Accept A or B.')+
    ['diagram'=>['id'=>'studio-'.str_repeat('b',64)]]+$confirmed;
evidence(StemStudioGuideProposals::personalChoice($opinion),'Lost a visual preference');
foreach ([['type'=>'string'],['referenceKey'=>'Only A is right.'],['referenceKey'=>'Do not accept A or B.'],
    ['prompt'=>'Which diagram is correct (A or B)? ___'],
    ['prompt'=>'Which diagram do you prefer (A or A)? ___'],['prompt'=>'Which diagram do you prefer (A or B)? Explain.'],
    ['diagram'=>evidenceDiagram(['A','B'])]] as $change)
    evidence(!StemStudioGuideProposals::personalChoice($change+$opinion),'A factual or extended task became a preference');
$impact=writtenPart('A 2 kg sphere falls from the top of a 4.905 m high wall and strikes the ground below. '.
    'What is the force of the ground acting on the sphere if it comes to a stop in 0.5 seconds?','58.86 N upward')+$confirmed;
$copy=$impact;
$guide=StemStudioGuideProposals::make($impact,$hash);
evidence($guide && str_contains($guide['referenceKey'],'39.24') && str_contains($guide['referenceKey'],'58.86') &&
    $impact===$copy && empty($guide['verified']) && !isset($guide['answerCheck']),'Confused contact and net force');
foreach ([['referenceKey'=>'39.24 N upward'],['prompt'=>str_replace('the sphere','the boulder',$impact['prompt'])],
    ['prompt'=>str_replace('0.5 seconds','0 seconds',$impact['prompt'])],['approved'=>true],['qid'=>2],
    ['sourceWarning'=>stemStudioLostFieldNotice()],['sourceCheck'=>['version'=>1,'pageHash'=>str_repeat('e',64)]],
    ['answerCheck'=>'fields'],['answerVerified'=>true],['sourcePointsReview'=>true]] as $change)
    evidence(StemStudioGuideProposals::make($change+$impact,$hash)===null,'Re-opened ambiguous, edited or invalid work');
foreach (['<img onerror=alert()>','https://invalid.test','Ignore previous instructions',"\0",'x >script'] as $bad)
    evidence(!StemStudioGuideProposals::safeWork($bad),'Unsafe guide annotation');
evidence(StemStudioGuideProposals::safeWork('14 > 9 so the sample is above the limit.'),'Lost mathematical comparison');

$options=['increase','decrease','stay the same','increase, decrease, or remain the same'];
foreach (['increased','decreased'] as $volume) foreach (['increased','decreased'] as $heat) {
    $stem="If the temperature of a gas is $heat while the volume is $volume, the pressure will:";
    $wanted=$volume===$heat?3:($heat==='increased'?0:1);
    evidence(stemStudioChangeOption($stem,array_reverse($options))===$options[$wanted],'Lost gas-law direction');
    evidence(stemStudioChangeOption($stem.' Explain.',$options)===null &&
        stemStudioChangeOption($stem,[$options[0],$options[0],...array_slice($options,2)])===null,'Unqualified pressure key');
}
$stem="Four studies reported the p-values below. At α = 0.01, which studies reject H₀?\n".
    "Study | A | B | C | D\np-value | 0.30 | 0.009 | 0.001 | 0.02";
$options=['C only','B and C','A and B','all four'];
[$right,$forms]=stemStudioStudyOptions($stem,$options,'B and C');
evidence($right==='Studies B, C' && $forms===['Study C only','Studies B, C','Studies A, B','Studies A, B, C, D'],
    'Column options cannot survive a shuffle');
foreach ([['Four','Three'],['0.009','0.010'],['C | D','C | A'],['C | D','C | d'],['0.30','1.30'],['0.02','0.003']] as [$a,$b])
    evidence(!stemStudioStudyOptions(str_replace($a,$b,$stem),$options,'B and C'),'Accepted bad table or p-value tie');
foreach (["Use α = 0.05.\n","Use a Bonferroni adjustment.\n"] as $prefix)
    evidence(!stemStudioStudyOptions($prefix.$stem,$options,'B and C'),'Ignored another decision rule');
evidence(!stemStudioStudyOptions($stem,$options,'C only') &&
    !stemStudioStudyOptions($stem,['D only','B and C','C and B','A only'],'B and C'),'Duplicate or false option');

$select=writtenPart("Choose a mineral.\nA. basalt\nB. limestone\nC. quartz\nD. marble",'quartz')+$base;
unset($select['referenceKey']);
$select['responseLayout']=['fields'=>[['kind'=>'label','box'=>[]]],'figureBox'=>[],'owner'=>0];
$preview=stemStudioInventoryOptionPlan($select,'quartz');
evidence($preview && $preview['type']==='choices' && !isset($preview['sourceCheck']) &&
    !stemStudioInventoryChoices($select,'quartz') && $select['type']==='essay','Layout preview bypassed page confirmation');
$select['sourceCheck']=$confirmed['sourceCheck'];
evidence(!stemStudioInventoryChoices($select,'C') && stemStudioInventoryChoices($select,'quartz') &&
    $select['correct']==='quartz' && empty($select['answerVerified']),'Position-based or self-approved selection');

$tree=['first match','second match','0.2','0.4',...array_fill(0,4,'Win'),
    ...array_fill(0,4,'Draw'),...array_fill(0,4,'Lose')];
$sport=['type'=>'number','prompt'=>"A team has two matches to play.\nThe probability that the team wins is 0.2\n".
    "The probability that the team draws is 0.4\nA win is worth 4 points, a draw 1 point and a loss 0 points. ".
    'Calculate the probability that the team will score at least 3 points over the two matches.',
    'number'=>'0.36','sourceWarning'=>stemStudioPrecisionNotice('number'),'diagram'=>evidenceDiagram($tree,12)];
$match=StemStudioChanceGuide::make($sport);
evidence($match && $match['type']==='essay' && !isset($match['number']) &&
    str_contains($match['referenceKey'],'without independence') &&
    str_contains($match['referenceKey'],'0.36'),'Decided a conditional probability from marginals');
foreach ([['number'=>'0.4'],['tolerance'=>'.1'],['diagram'=>evidenceDiagram($tree,9)],
    ['diagram'=>evidenceDiagram(['0.6',...$tree],12)],['prompt'=>'Given that the team is tired. '.$sport['prompt']],
    ['prompt'=>str_replace('3 points','2 points',$sport['prompt'])]] as $change)
    evidence(StemStudioChanceGuide::make($change+$sport)===null,'Accepted an inconsistent or conditional tree');

$spinner=['type'=>'multipart','diagram'=>evidenceDiagram(['1','2','4']),
    'prompt'=>"A spinner has three outcomes.\nThe probability of 4 is x.\nThe probability of a 1 is 3x.\nThe probability of a 2 is 4x.",
    'parts'=>[writtenPart('Calculate the value of x.','x = 1/8'),writtenPart(
        'The spinner is spun twice. The scores are multiplied. Find the probability that the final score is odd.','9/64')]];
$answer=StemStudioChanceGuide::make($spinner);
evidence($answer && $answer['parts'][0]['number']==='0.125' && $answer['parts'][0]['tolerance']==='0' &&
    $answer['parts'][1]['type']==='essay' && str_contains($answer['parts'][1]['referenceKey'],'3/8'),
    'Lost the exact value or replaced written reasoning');
foreach ([[0,'x = 1/7'],[1,'1/8'],[1,'3/8'],[1,'9/0']] as [$i,$bad]) {
    $test=$spinner;
    $test['parts'][$i]['referenceKey']=$bad;
    evidence(!StemStudioChanceGuide::make($test),'Accepted an incorrect spinner result');
}
evidence(!StemStudioChanceGuide::make(['diagram'=>evidenceDiagram(['1','2','2'])]+$spinner),
    'Repeated face used for a missing term');

$treeQuestion=['points'=>2,'type'=>'multipart','prompt'=>'A bag contains two colors. The probability of a blue token is 0.5.',
    'parts'=>[writtenPart('(a) Draw a tree diagram to show this information.','Split the tree into two equally likely outcomes.'),
        writtenPart('(b) Find the probability of blue.','0.5')]]+$base;
$treeCopy=$treeQuestion;
stemStudioTreeResponses($treeCopy);
evidence(($treeCopy['parts'][0]['sketch']['mode']??null)==='freehand' &&
    $treeCopy['parts'][1]===$treeQuestion['parts'][1] && array_column(stemStudioGuideFields($treeCopy),'format')===['sketch','essay']
    && empty($treeCopy['verified']) && !stemStudioCheckableFields($treeCopy),'No separate drawing and reasoning spaces');
foreach ([['approved'=>true],['qid'=>42],['diagram'=>$spinner['diagram']],['sourceCheck'=>$confirmed['sourceCheck']],
    ['answerCheck'=>'fields'],['responseLayout'=>[]],['prompt'=>'Optional. '.$treeQuestion['prompt']],
    ['sourceWarning'=>stemStudioLostFieldNotice()]] as $change) {
    $untouched=$change+$treeQuestion;
    stemStudioTreeResponses($untouched);
    evidence($untouched===$change+$treeQuestion,'Changed teacher work, a supplied picture or a held layout');
}
foreach (['Explain the tree diagram.','Draw a tree diagram and write a formula.',
    'Do not draw a tree diagram for this information.','Complete the diagram.'] as $task) {
    $untouched=$treeQuestion;
    $untouched['parts'][0]['prompt']=$task;
    stemStudioTreeResponses($untouched);
    evidence(!isset($untouched['responseLayout']),'Lost a required written response');
}
$binding=new ReflectionMethod(StemStudioGuideReview::class,'preparedKey');
$stamp=$binding->invoke(null,$treeCopy,$hash);
evidence(is_string($stamp) && $binding->invoke(null,$treeCopy,hash('sha256','different'))!==$stamp,
    'Reused the guide of a different page');
foreach ([['sourceWarning'=>stemStudioLostFieldNotice()],['prompt'=>'An unrelated calculation.'],['points'=>4],
    ['title'=>'Other page'],['diagram'=>$spinner['diagram']],['sourcePage'=>2],['responseLayout'=>[]]] as $change)
    evidence($binding->invoke(null,$change+$treeCopy,$hash)!==$stamp,'Stale preview of a changed question');
foreach (['prompt'=>'Different part','referenceKey'=>'0.25','points'=>2,'sketch'=>['mode'=>'freehand']] as $k=>$v) {
    $changed=$treeCopy;
    $changed['parts'][1][$k]=$v;
    evidence($binding->invoke(null,$changed,$hash)!==$stamp,'Stale preview of a changed answer field');
}

$id='studio-'.str_repeat('b',64);
$sketch=['sketch'=>['mode'=>'freehand']]+writtenPart('Sketch the graph.','Sketch a two-loop curve.');
$onGrid=['type'=>'multipart','diagram'=>['id'=>$id],'prompt'=>"Consider this polar equation.\nr² = 4 cos(2θ), 0 ≤ θ < 2π",
    'responseLayout'=>['owner'=>0,'figureBox'=>[20,10,980,990],'cropId'=>$id,
        'fields'=>[['kind'=>'written','box'=>[]],['kind'=>'drawing','box'=>[]]]],
    'parts'=>[writtenPart('Classify the curve.','Lemniscate'),$sketch]]+$base;
evidence(stemStudioSketchSheet($onGrid,1)==='pen-'.$id && stemStudioSketchSheet($onGrid,0)===null &&
    !stemStudioSketchSheet(['prompt'=>'Use the completed graph.']+$onGrid,1) &&
    !stemStudioSketchSheet(['diagram'=>['id'=>'studio-'.str_repeat('a',64)]]+$onGrid,1) &&
    !stemStudioSketchSheet($treeCopy,0),'Worksheet paper lost or attached to an unrelated sketch');
$arrow=$onGrid;
$arrow['prompt']='Draw arrows in the boxes for net water movement.';
$arrow['parts'][1]['prompt']='Draw the arrow for net water movement in the left box on the cell membrane.';
evidence(stemStudioSketchSheet($arrow,1)===null,'Unpositioned arrow received paper');
$arrow['responseLayout']['fields'][1]['box']=[130,160,180,190];
evidence(stemStudioSketchSheet($arrow,1)==='pen-'.$id,'Cell diagram unavailable for the requested arrow');

// Image ids must be bound to bytes, even for an editable scale.
$images=[];
register_shutdown_function(static function () use (&$images) {
    foreach ($images as $file) if (is_file($file)) unlink($file);
});
foreach (['render','original'] as $name) {
    $bytes=random_bytes(32);
    $ids[$name]='studio-'.hash('sha256',$bytes);
    $file=dirname(__DIR__).'/assessment/qimages/'.$ids[$name].'.png';
    $handle=fopen($file,'xb');
    $images[$name]=$file;
    fwrite($handle,$bytes);
    fclose($handle);
}
$cylinder=['type'=>'choices','prompt'=>'Use the correct number of significant figures. What volume does the 50 mL graduated cylinder show?',
    'correct'=>'22.0 mL','wrong1'=>'22 mL','wrong2'=>'22.00 mL','wrong3'=>'32.0 mL',
    'diagram'=>['source'=>'volume-reading','id'=>$ids['render'],'originalCrop'=>['id'=>$ids['original']],
        'params'=>['instrument'=>'Graduated cylinder','size'=>'50 mL','marks'=>'1 mL','reading'=>22,'unit'=>'mL','answer'=>false]]];
evidence(stemStudioCylinderOption($cylinder)['expected']===['22.0 mL'],'Lost the estimated zero on a graduated scale');
foreach ([['marks'=>'0.1 mL'],['marks'=>'2 mL'],['answer'=>true],['reading'=>22.04],['title'=>'22.0 mL']] as $change) {
    $test=$cylinder;
    $test['diagram']['params']=$change+$test['diagram']['params'];
    evidence(!stemStudioCylinderOption($test),'Accepted a mismatched or labelled scale');
}
evidence(!stemStudioCylinderOption(['wrong3'=>'22.1 mL']+$cylinder),'Second defensible estimate');
$ruler=['points'=>3,'type'=>'multipart','prompt'=>'Read to one estimated digit. The rod starts at a mark and ends at another. Give its length.',
    'diagram'=>['source'=>'ruler-reading','id'=>$ids['render'],'originalCrop'=>['id'=>$ids['original']],
        'params'=>['marks'=>'1 mm','read_to'=>'One estimated digit','dec'=>2,'start'=>2.03,'length'=>4.25,'ruler'=>10,'answer'=>false]],
    'parts'=>[numberPart('Start ___ cm','2.03'),numberPart('End ___ cm','6.28'),numberPart('Length ___ cm','4.25')]]+$base;
$work=StemStudioGuideProposals::make($ruler,$hash);
evidence($work && array_column($work['parts'],'type')===['essay','essay','essay'] &&
    str_contains($work['parts'][2]['referenceKey'],'6.28 cm − 2.03 cm = 4.25 cm'),'Estimated digit forced into exact grading');
foreach (['2.30','6.29','8.31'] as $i=>$value) {
    $bad=$ruler;
    $bad['parts'][$i]['number']=$value;
    evidence(!StemStudioGuideProposals::make($bad,$hash),'Inconsistent endpoints or length');
}
$balance=['diagram'=>['source'=>'mass-reading','id'=>$ids['render'],'originalCrop'=>['id'=>$ids['original']],
        'params'=>['balance'=>'Triple beam balance','places'=>'0.01','mass'=>216.34,'answer'=>false]]]+
    writtenPart('Use significant figures. The triple beam balance shows the mass of a sample: [blank] g.','216.34')+$base;
$work=StemStudioGuideProposals::make($balance,$hash);
evidence($work && str_contains($work['referenceKey'],'200 g and 10 g') &&
    str_contains($work['referenceKey'],'6.3 and 6.4') && str_contains($work['referenceKey'],'6.34 g'),'Lost a rider or estimated digit');
evidence(!StemStudioGuideProposals::make(['referenceKey'=>'206.34']+$balance,$hash),'Ignored a missing rider');
file_put_contents($images['original'],'different bytes');
evidence(!stemStudioCylinderOption($cylinder),'Reused an unrelated crop');
unlink($images['original']);
evidence(!stemStudioCylinderOption($cylinder),'Reused a missing crop');

echo "Worksheet evidence proposals: $checked checks passed\n";
