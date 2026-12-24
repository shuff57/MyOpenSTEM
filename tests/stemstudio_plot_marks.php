<?php
// Offline. Run with GD, native simulation and a disposable Studio image store.
if (PHP_SAPI!=='cli') exit(2);
define('SIM_NAME','figuregrid');
require __DIR__.'/sim_engine.php';
require_once __DIR__.'/../includes/stemstudioauthor.php';
require_once __DIR__.'/../includes/stemstudioconversion.php';
require_once __DIR__.'/../includes/stemstudiotrial.php';
$CFG['GEN']['filesigsecret']=[random_bytes(32)];
$count=0;
function markExpect(bool $ok,string $reason): void {
    global $count;
    ++$count;
    if (!$ok) throw new LogicException($reason);
}
function markCard(string $prompt,string $kind='value'): array {
    return ['worksheetImport'=>true,'sourcePage'=>1,'sourceCheck'=>['version'=>1,'pageHash'=>str_repeat('b',64)],
        'sourceLabel'=>'Count','verified'=>false,'answerVerified'=>false,'type'=>'essay','prompt'=>$prompt,
        'diagram'=>['id'=>'studio-'.str_repeat('b',64),'alt'=>'A printed figure.'],
        'responseLayout'=>['owner'=>0,'figureBox'=>[0,0,1000,1000],'fields'=>[['kind'=>$kind,'box'=>[]]]]];
}
function markBounds(GdImage $image): array {
    return ['x'=>0,'y'=>0,'width'=>imagesx($image),'height'=>imagesy($image)];
}
function markGraph(int $n=9,int $pitch=58,bool $omitTick=false): GdImage {
    $width=($n-1)*$pitch+100;
    $page=imagecreatetruecolor($width,300);
    imagefill($page,0,0,0xffffff);
    imagefilledrectangle($page,41,204,$width-40,206,0x242b39);
    for ($i=0;$i<$n;++$i) {
        $x=50+$pitch*$i;
        if (!$omitTick || $i!==3) imagefilledrectangle($page,$x-1,195,$x+1,215,0x142334);
        imagestring($page,3,$x-5,223,(string)(-28+7*$i),0);
    }
    imagestring($page,3,intdiv($width,2)-25,265,'Wind (mph)',0);
    return $page;
}
function markChain(string $style,bool $vertical=false,bool $reverse=false): GdImage {
    $page=imagecreatetruecolor(730,185);
    imagefill($page,0,0,0xffffff);
    for ($i=0;$i<4;++$i) {
        $x=20+190*$i;
        imagerectangle($page,$x,65,$x+111,119,0x133958);
        imagestring($page,5,$x+20,82,['Alpha','Fox','Lake','Port'][$i],0x221211);
        if ($style==='absent' || $i===3) continue;
        $to=$x+183;
        $from=$x+117;
        if ($reverse) [$from,$to]=[$to,$from];
        $sign=$reverse?-1:1;
        imagefilledrectangle($page,min($from,$to),91,max($from,$to),93,0x133958);
        if ($style==='branch') imageline($page,$x+154,71,$x+154,92,0x133958);
        if ($style==='plain' || ($style==='part' && $i)) continue;
        $color=$style==='pale'?0xe8e9ee:0x133958;
        $arrow=[$to,92,$to-$sign*17,84,$to-$sign*17,100];
        if ($style==='open') {
            imageline($page,$arrow[0],92,$arrow[2],84,$color);
            imageline($page,$arrow[0],92,$arrow[4],100,$color);
        } else {
            imagefilledpolygon($page,$arrow,$color);
            if ($style==='double') imagefilledpolygon($page,[$from,92,$from+$sign*17,84,$from+$sign*17,100],$color);
        }
    }
    if (!$vertical) return $page;
    return imagerotate($page,-90,0xffffff);
}
$prompt='Read the printed dot plot Q. At least one sample was recorded. What is the total number of dots?';
$graph=markCard($prompt);
$arrow='Study diagram BD. The arrows indicate the direction of liquid flow. Name the first station.';
$flow=markCard($arrow,'label');
$chart=markGraph();
foreach ([5,8,11] as $n) {
    $page=markGraph($n,49);
    $q=[$graph];
    stemStudioReviewChartCrops($q,$page);
    markExpect(!isset($q[0]['sourceCheck']) && str_contains($q[0]['sourceWarning']??'','recorded marks'),
        'Bare tick scale needs review at '.$n);
    foreach ([0,2,$n-1] as $index) {
        $x=50+$index*49;
        foreach (['dot','point','cross','faint','ring','lifted'] as $shape) {
            $marked=markGraph($n,49);
            match ($shape) {
                'dot'=>imagefilledellipse($marked,$x,191,6,6,0x114278),
                'point'=>imagesetpixel($marked,$x+4,186,0x561010),
                'cross'=>imageline($marked,$x-6,180,$x+6,192,0) && imageline($marked,$x-6,192,$x+6,180,0),
                'faint'=>imagefilledellipse($marked,$x,187,6,6,0xefeefe),
                'ring'=>imageellipse($marked,$x,187,11,11,0),
                'lifted'=>imagefilledellipse($marked,$x,156,9,9,0x204812)
            };
            $q=[$graph];
            stemStudioReviewChartCrops($q,$marked);
            markExpect($q===[$graph],'Suppressed real mark '.$n.' '.$shape.' '.$index);
        }
    }
}
$broken=markGraph(9,58,true);
markExpect(!stemStudioBarePlot($broken,markBounds($broken)),'Guessed absent data on an irregular axis');
$fields=[
    markCard('Use the dot plot. There may be no cases today. Enter zero for an unused site.'),
    markCard('Study the dot plot. Were any marks placed on the chart?'),
    markCard('Use the dot plot. Was at least one observation recorded?'),
    markCard('Use the dot plot. Place at least one sample above each number.'),
    markCard('Read the dot plot you made. At least one sample was recorded.'),
    markCard('Draw a line plot. At least one mark represents each response.','drawing'),
    markCard('Use the dot plot. It shows 15 samples. Describe the sampling plan.','written'),
    markCard('Use the chart. At least one sample was recorded with a scale. Find the greatest weight.'),
    ['approved'=>true]+$graph,['verified'=>true]+$graph,['sourceCheck'=>null]+$graph,
    ['answerSeal'=>'previously reviewed']+$graph,['worksheetImport'=>false]+$graph,['qid'=>54]+$graph
];
$q=[$graph,...$fields,$graph];
stemStudioReviewChartCrops($q,$chart);
markExpect(array_slice($q,1,-1)===$fields && isset($q[0]['sourceWarning']) && $q[0]===end($q),
    'Shared scale applied the wrong prompt or disturbed a reviewed record');
foreach (['plain','absent','arrow','open','double','pale','part','branch'] as $style) {
    foreach ([false,true] as $vertical) foreach ([false,true] as $reverse) {
        $page=markChain($style,$vertical,$reverse);
        $geometry=stemStudioArrowGeometry($page,markBounds($page));
        $statuses=array_column($geometry['paths']??[],'mark');
        $tag=$style.' '.($vertical?'vertical':'horizontal').' '.($reverse?'reverse':'forward');
        $expected=in_array($style,['plain','absent'],true);
        $q=[$flow];
        stemStudioReviewChartCrops($q,$page);
        markExpect($expected?(!isset($q[0]['sourceCheck']) && str_contains($q[0]['sourceWarning']??'','arrows')):$q===[$flow],
            'Inappropriate decision for '.$tag);
        if ($expected || $style==='arrow') {
            $state=$style==='absent'?'missing':($style==='plain'?'plain':($reverse?'reverse':'forward'));
            markExpect($statuses===array_fill(0,3,$state),'Connector evidence '.$tag.' '.json_encode($statuses));
            markExpect(count($geometry['boxes'])===4 && $geometry['axis']===($vertical?'y':'x') &&
                array_column($geometry['paths'],'from')===[0,1,2] && array_column($geometry['paths'],'to')===[1,2,3],
                'Endpoint order '.$tag);
        } elseif ($style!=='part') markExpect(!array_intersect($statuses,['forward','reverse']),'Guessed direction '.$tag);
    }
}
$nodes=markChain('plain');
$unchanged=[];
foreach ([
    'Study the diagram. Name any two connected stations.',
    'Use the diagram. Lines give an undirected relationship. What is next to Lake?',
    'Use the diagram. Do arrows indicate direction?',
    'Use the diagram. Arrows show direction. No relationships may be shown. State whether any are present.',
    'Use the diagram. Arrows show direction if present. Name a pair without a relationship.',
    'Draw the arrows to connect the stations. The arrows show direction.',
    'Use the diagram. Follow the arrows you drew. What do you notice?',
    'Use the diagram. Add arrows to show direction. The arrows show direction.',
    'Use the diagram. The arrows indicate the path. How many arrows are missing?',
] as $text) $unchanged[]=markCard($text,'label');
$q=[$flow,...$unchanged];
stemStudioReviewChartCrops($q,$nodes);
markExpect(array_slice($q,1)===$unchanged && !isset($q[0]['sourceCheck']),'Directionless or authored task held');
$other=markChain('absent');
imageline($other,73,64,73,20,0);
imageline($other,73,20,263,20,0);
imageline($other,263,20,263,63,0);
imagefilledpolygon($other,[263,63,255,45,271,45],0);
$q=[$flow];
stemStudioReviewChartCrops($q,$other);
markExpect($q===[$flow],'Routed arrow ignored');
$big=imagecreatetruecolor(840,500);
imagefill($big,0,0,0xffffff);
imagecopy($big,$nodes,51,218,0,0,730,185);
$region=['x'=>51,'y'=>218,'width'=>730,'height'=>185];
$geo=stemStudioArrowGeometry($big,$region);
markExpect($geo['boxes'][0]===[71,283,112,55] && $geo['boxes'][3]===[641,283,112,55],'Page-relative node locations');
markExpect(stemStudioArrowGeometry($big,['width'=>900]+$region)===null,'Read outside page');
markExpect(stemStudioMarkRows($big,['x'=>-1]+$region)===null,'Negative bounds');
imagealphablending($big,false);
imagesetpixel($big,53,219,0x7f111111);
markExpect(stemStudioMarkRows($big,$region)===null,'Unknown alpha');
// Parallel pathways share the same crop but have independent endpoint order.
$pair=imagecreatetruecolor(830,460);
imagefill($pair,0,0,0xffffff);
imagecopy($pair,markChain('arrow'),60,10,0,0,730,185);
imagecopy($pair,markChain('arrow',false,true),60,260,0,0,730,185);
$two=stemStudioArrowGeometry($pair,markBounds($pair));
markExpect(count($two['boxes']??[])===8 && array_column($two['paths'],'from')===[0,1,2,4,5,6] &&
    array_column($two['paths'],'mark')===['forward','forward','forward','reverse','reverse','reverse'],
    'Combined the endpoints of separate chains');
// The same source can answer a direction-neutral exercise. No decision
// from the first task may leak across a repeated image, in either order.
$separate=markCard('Study diagram A. Count the labeled rectangles.','value');
$qs=[$separate,$flow,$separate,$flow];
stemStudioReviewChartCrops($qs,$nodes);
markExpect($qs[0]===$separate && $qs[2]===$separate && $qs[1]===$qs[3] &&
    !isset($qs[1]['sourceCheck']),'Shared direction question cross-talk');
$otherPart=$flow;
$otherPart['responseLayout']['owner']=1;
$forLater=[$otherPart];
stemStudioReviewChartCrops($forLater,$nodes);
markExpect($forLater===[$otherPart],'Used another part to demand a mark');
$limit=imagecreatetruecolor(2601,80);
markExpect(stemStudioMarkRows($limit,markBounds($limit))===null,'Long strip processed');

// A confident answer pass still cannot issue a new response without its
// source. A teacher can restore the omitted details and deliberately approve.
$credit=['total'=>'5','parts'=>['2','3']];
$source=['kind'=>'schematic','label'=>'K','settings'=>'','owner'=>0,'directions'=>'','box'=>[0,0,1000,1000],
    'prompt'=>'Read plot Z. At least one sample was recorded. Each dot indicates one day.',
    'parts'=>['(a) Days in the sample: ___','(b) Most frequent value: ___'],
    'responses'=>[['kind'=>'value','box'=>[]],['kind'=>'value','box'=>[]]],'credit'=>$credit];
$question=stemStudioInventoryQuestion($source,1,'Read a dot plot',$chart);
stemStudioApplyPrintedCredit($question,$source,['credit'=>$credit]);
$question['sourceCheck']=['version'=>1,'pageHash'=>str_repeat('d',64)];
$sourceId=$question['diagram']['id'];
$questions=[$question];
stemStudioReviewChartCrops($questions,$chart);
$item=$questions[0];
stemStudioApplyFieldKeys($item,['type'=>'multipart','answer'=>'','fields'=>[
    ['field'=>2,'type'=>'number','answer'=>'7'],['field'=>1,'type'=>'number','answer'=>'4']
]],stemStudioPendingFields($item));
stemStudioRecordCheck($item,'fields');
$normalize=static fn($q)=>stemStudioNormalizeDraft(json_decode(json_encode(['questions'=>[$q]],JSON_THROW_ON_ERROR),true));
$gate=static fn($q)=>stemStudioCheckDraft($DBH,$normalize($q),true)[0];
$saved=$normalize($item)['questions'][0];
markExpect(isset($gate($saved)['error']) && !empty($item['answerSeal']) && !stemStudioSourceReady($saved) && empty($saved['verified']),
    'An answer check overrode missing marks');
markExpect($saved['diagram']['id']===$sourceId && $saved['points']===5 && array_column($saved['parts'],'number')===['4','7'],
    'The hold changed the points, figure or teacher answers');
unset($saved['answerCheck'],$saved['answerSeal'],$saved['verification']);
$saved['approved']=$saved['verified']=$saved['answerVerified']=false;
$saved['prompt']='The observed values were 0, 7, 7 and 21.';
markExpect(isset($gate($saved)['error']),'Editing the text silently approved the item');
$saved['approved']=true;
$again=$normalize($saved)['questions'][0];
markExpect(!isset($gate($again)['error']) && $again['points']===5,'Teacher could not recover a held item');
$score=static fn($a,$b)=>stemStudioTrial($DBH,$again,['qn1000'=>$a,'qn1001'=>$b],true)['parts'];
markExpect(array_column($score('4','7'),'credit')===[1.,1.] && array_column($score('7','4'),'credit')===[0.,0.] &&
    array_column($score('4','1'),'credit')===[1.,0.] && array_map('floatval',array_column($score('4','1'),'points'))===[2.,3.],
    'Revised item lost its separate keys or point weights');

echo "$count chart, direction, source and geometry controls passed.\n";
