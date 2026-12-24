<?php
if (PHP_SAPI!=='cli') exit(2);
define('SIM_NAME','units');
require __DIR__.'/sim_engine.php';
require_once __DIR__.'/../includes/stemstudiotrial.php';
require_once __DIR__.'/../includes/stemstudioconversion.php';
$CFG['GEN']['filesigsecret']=[random_bytes(32)];
$checks=0;
function ruledCheck(bool $ok,string $name): void {
    global $checks;
    if (!$ok) throw new LogicException($name);
    ++$checks;
}
function ruledCard(string $change=''): array {
    $im=imagecreatetruecolor(900,700);
    imagefill($im,0,0,0xffffff);
    imagefilledellipse($im,450,315,240,280,0x555555);
    imagesetpixel($im,450,315,random_int(1,0xfffffe));
    foreach ([[40,120],[18,170],[120,520],[644,105],[691,220],[570,579]] as $i=>[$x,$y]) {
        if ($change==='missing' && $i===4) continue;
        if ($change==='center' && $i===2) $x=323;
        if ($change==='close' && $i===1) $y=130;
        $width=$change==='short' && $i===5?125:180;
        imagefilledrectangle($im,$x,$y,$x+$width-1,$y+1,0);
        if ($change==='ink' && $i===4) imagestring($im,2,$x+15,$y-18,'A',0);
    }
    if ($change==='extra') imageline($im,20,50,199,50,0);
    ob_start();
    imagepng($im);
    $id=stemStudioSaveImage(ob_get_clean());
    $file=__DIR__.'/../assessment/qimages/'.$id.'.png';
    register_shutdown_function(static function() use ($file) {if (is_file($file)) unlink($file);});
    return ['type'=>'essay','worksheetImport'=>true,'prompt'=>'Label the parts of a flower.',
        'points'=>2,'diagram'=>['id'=>$id,'alt'=>'Synthetic drawing'],
        'referenceKey'=>"Right side, top to bottom: ovary, style, flower stalk (stem).\nLeft side, top to bottom: sepal, petal, filament."];
}
$q=$base=ruledCard();
ruledCheck(StemStudioRuledLabels::recover($q),'Did not locate all six rules');
$copy=$q;
ruledCheck(!StemStudioRuledLabels::recover($q) && $q===$copy,'Non-idempotent');
$q=stemStudioNormalizeDraft(['questions'=>[$q]])['questions'][0];
$answers=['sepal','petal','filament','ovary','style','flower stalk'];
ruledCheck(array_column($q['parts'],'blankanswer')===$answers && $q['parts'][5]['blankalt1']==='stem' && $q['parts'][5]['blankalt2']==='pedicel','Key order or alternate');
ruledCheck($q['referenceKey']===$base['referenceKey'] && !empty($q['sourceWarning']) && !empty($q['sourcePointsReview']) &&
    empty($q['approved']) && empty($q['verified']) && array_sum(array_column($q['parts'],'points'))==2,'Key, points or hold lost');
foreach ($q['parts'] as $i=>$part) {
    $x=[130,108,210,734,781,660][$i];
    $y=[120,170,520,105,220,579][$i];
    ruledCheck($part['pin']['width']==20 && abs($part['pin']['x']*9-$x)<.1 && abs($part['pin']['y']*7-($y-10.5))<.1 &&
        str_contains($part['prompt'],($i<3?'Left':'Right').' side, '.(1+$i%3).' of 3'),'Pin mismatch');
}
$q['approved']=true;
$html=stemStudioCompileQuestion($q,true)['text'];
ruledCheck(substr_count($html,'studio-answer-pin')===6 && !preg_match('/sepal|ovary|stalk|petal|filament/iu',$html),'Student fields or exposed answers');
foreach ([$answers,array_merge(array_slice($answers,0,5),['stem']),array_reverse($answers),array_fill(0,6,'')] as $k=>$values) {
    $post=[];
    foreach ($values as $i=>$v) $post['qn'.(1000+$i)]=$v;
    $result=stemStudioTrial($DBH,$q,$post,true);
    ruledCheck(array_column($result['parts'],'credit')===array_fill(0,6,$k<2?1.0:0.0),'Score mismatch');
}
foreach (['ink','missing','extra','short','center','close','duplicate','no side','sequence','ambiguous',
    'redraw','teacher','approved','work','weight','rubric','pin','another task','layout',
    'shared figure','two fields','label field','other crop','no order'] as $change) {
    $q=in_array($change,['ink','missing','extra','short','center','close'],true)?ruledCard($change):$base;
    switch ($change) {
        case 'duplicate': $q['referenceKey']=str_replace('style','petal',$q['referenceKey']);break;
        case 'no side': $q['referenceKey']=str_replace('Left','Right',$q['referenceKey']);break;
        case 'sequence': $q['referenceKey']=str_replace('top to bottom','bottom to top',$q['referenceKey']);break;
        case 'ambiguous': $q['referenceKey']=str_replace('style','style or stigma',$q['referenceKey']);break;
        case 'redraw': $q['diagram']['source']='geometry-diagram';break;
        case 'teacher': $q['qid']=7;break;
        case 'approved': $q['approved']=true;break;
        case 'work': $q['prompt'].=' Explain each function.';break;
        case 'weight': $q['points']=0;break;
        case 'rubric': $q['rubric']='private';break;
        case 'pin': $q['pin']=['x'=>30,'y'=>50];break;
        case 'another task': $q['referenceKey'].="\nAlso label the stem.";break;
        case 'layout': $q['responseLayout']=['owner'=>0];break;
        case 'shared figure': $q['responseLayout']=['owner'=>1,'fields'=>[['kind'=>'written','box'=>[]]]];break;
        case 'two fields': $q['responseLayout']=['owner'=>0,'fields'=>array_fill(0,2,['kind'=>'written','box'=>[]])];break;
        case 'label field': $q['responseLayout']=['owner'=>0,'fields'=>[['kind'=>'label','box'=>[1,1,9,9]]]];break;
        case 'other crop': $q['responseLayout']=['owner'=>0,'fields'=>[['kind'=>'written','box'=>[]]],
            'cropId'=>'studio-'.str_repeat('0',64)];break;
        case 'no order': $q['referenceKey']=str_replace(', top to bottom','',$q['referenceKey']);break;
    }
    $copy=$q;
    ruledCheck(!StemStudioRuledLabels::recover($q) && $q===$copy,'Changed '.$change);
}
// Stamps the reader and the answer check leave on a first upload. Splitting
// removes each of them, so nothing carries approval to the separate fields.
$layout=['owner'=>0,'fields'=>[['kind'=>'written','box'=>[]]],'figureBox'=>[0,0,1000,1000],'cropId'=>$base['diagram']['id']];
foreach (['inventory'=>['responseLayout'=>$layout,'sourceCheck'=>['version'=>1]],
    'checked'=>['verified'=>true,'answerVerified'=>true,'verification'=>'seal','answerSeal'=>'seal','answerCheck'=>['x'=>1]]] as $name=>$stamps) {
    $q=array_replace($base,$stamps);
    ruledCheck(StemStudioRuledLabels::recover($q),'Kept one field: '.$name);
    ruledCheck(!isset($q['responseLayout']) && !isset($q['sourceCheck']) && !isset($q['answerSeal']) &&
        !isset($q['answerCheck']) && !$q['verified'] && !$q['answerVerified'] && $q['verification']==='' &&
        empty($q['approved']),'Kept a check: '.$name);
}
$q=$base;
$q['diagram']['pdfObjects']=['paths'=>[],'labels'=>[]];
ruledCheck(StemStudioRuledLabels::recover($q) && count($q['parts'])===6,'Vector source kept one field');
foreach (['Left (top to bottom):','Left side (from top to bottom):','Left column, top to bottom:'] as $heading) {
    $q=$base;
    $q['referenceKey']=str_replace('Left side, top to bottom:',$heading,$q['referenceKey']);
    $q['prompt']='Name the parts of this flower.';
    ruledCheck(StemStudioRuledLabels::recover($q) && $q['parts'][0]['blankanswer']==='sepal','Heading: '.$heading);
}
// A second instruction is a different task.
foreach (['Label the parts of a flower and explain','Label the parts of a flower in Spanish'] as $prompt) {
    $q=$base;
    $q['prompt']=$prompt;
    $copy=$q;
    ruledCheck(!StemStudioRuledLabels::recover($q) && $q===$copy,'Changed '.$prompt);
}
$q=$base;
StemStudioRuledLabels::recover($q);
ruledCheck(str_contains($q['sourceWarning'],'Alternate names added'),'Alternates added silently');
// A botanical name is only added when no other position could mean it.
$q=$base;
$q['referenceKey']=str_replace('flower stalk (stem)','flower stalk',$q['referenceKey']);
ruledCheck(StemStudioRuledLabels::recover($q) && $q['parts'][5]['blankalt1']==='pedicel' &&
    !isset($q['parts'][5]['blankalt2']),'Missing botanical name');
$q=$base;
$q['referenceKey']=str_replace(['flower stalk (stem)','style'],['flower stalk','pedicel'],$q['referenceKey']);
ruledCheck(StemStudioRuledLabels::recover($q) && !isset($q['parts'][5]['blankalt1']),'One name for two positions');
echo "$checks ruled label checks passed\n";
