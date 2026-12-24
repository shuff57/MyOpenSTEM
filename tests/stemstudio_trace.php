<?php
// Synthetic line charts. Use a disposable image store, no provider or renderer.
if (PHP_SAPI!=='cli') exit(2);
define('SIM_NAME','figuregrid');
require __DIR__.'/sim_engine.php';
require_once __DIR__.'/../includes/stemstudioauthor.php';
require_once __DIR__.'/../includes/stemstudioconversion.php';
require_once __DIR__.'/../includes/stemstudiotrial.php';
require_once __DIR__.'/../includes/worksheettrace.php';
$CFG['GEN']['filesigsecret']=[random_bytes(32)];
$checks=0;
function traceProof(bool $ok,string $why): void {
    global $checks;
    if (!$ok) throw new LogicException($why);
    ++$checks;
}
function traceBounds(GdImage $im): array {
    return ['x'=>0,'y'=>0,'width'=>imagesx($im),'height'=>imagesy($im)];
}
function traceChart(string $case='',int $pitch=145,int $gap=46): GdImage {
    $font=stemStudioFlowFonts()[0];
    $bottom=6*$gap+96;
    $last=184+4*$pitch;
    $w=$last+128;
    $im=imagecreatetruecolor($w,$bottom+116);
    imagefill($im,0,0,0xffffff);
    $ink=0x152c48;
    $line=$case==='mono'?0:0x135f7a;
    $pale=0xd2e2ed;
    $label=static function($x,$y,$text) use ($im,$font,$ink) {
        $box=imagettfbbox(22,0,$font,$text);
        imagettftext($im,22,0,(int)round($x-($box[2]+$box[0])/2),$y+10,$ink,$font,$text);
    };
    imagettftext($im,18,0,30,36,$ink,$font,'Sensor reading');
    imagettftext($im,18,0,290,$bottom+99,$ink,$font,'Elapsed time (s)');
    for ($i=0;$i<=6;++$i) {
        $y=$bottom-$gap*$i;
        imageline($im,140,$y,$last+25,$y,$pale);
        imagefilledrectangle($im,127,$y-1,141,$y+1,$ink);
        if ($case==='yGone' || $case==='yGap' && $i===3) continue;
        $v=4*$i-8;
        if ($case==='yChanged' && $i===2) $v--;
        if ($case==='reversed') $v=-$v;
        $label(81,$y,(string)$v);
    }
    imagefilledrectangle($im,139,68,141,$bottom,$ink);
    imagefilledrectangle($im,140,$bottom-1,$last+72,$bottom+1,$ink);
    $points=[];
    foreach ([2,5,1,4,3] as $i=>$value) {
        $x=184+$i*$pitch;
        $y=$bottom-$gap*$value;
        if ($case!=='noGrid' || $i!==2) imageline($im,$x,85,$x,$bottom-2,$pale);
        imagefilledrectangle($im,$x-1,$bottom,$x+1,$bottom+10,$ink);
        if ($case!=='xGap' || $i!==2) $label($x,$bottom+36,(string)(($case==='signedX'?-6:1)+$i*3+($case==='xChanged' && $i===2?1:0)));
        $points[]=[$x+($case==='shift' && $i===3?8:0),$y+($case==='between' && $i===1?11:0)];
    }
    if ($case==='noData') return $im;
    imagesetthickness($im,3);
    foreach ($points as $i=>[$x,$y]) {
        if ($i && !($case==='break' && $i===3)) imageline($im,$points[$i-1][0],$points[$i-1][1],$x,$y,$line);
        if ($case!=='pointGone' || $i!==1) imagefilledellipse($im,$x,$y,18,18,$line);
    }
    imagesetthickness($im,1);
    if ($case==='duplicate') imagefilledellipse($im,184+$pitch,$bottom-2*$gap,18,18,$line);
    if ($case==='otherLine') imageline($im,184,$bottom-57,$last,130,0x2d9457);
    if ($case==='faint') imagefilledellipse($im,203,$bottom-74,15,15,0xeaeaea);
    if ($case==='alpha') {
        imagealphablending($im,false);
        imagesetpixel($im,173,189,0x7f334455);
    }
    return $im;
}
function traceCard(GdImage $im,array $answers): array {
    $credit=['total'=>'7','parts'=>['2','5']];
    $data=['kind'=>'schematic','label'=>'Q','settings'=>'','owner'=>0,'directions'=>'','box'=>[0,0,1000,1000],
        'prompt'=>'Study the line chart. Read the sensor at the indicated times.',
        'parts'=>['(a) At 10 seconds: ___','(b) After 7 seconds: ___'],
        'responses'=>[['kind'=>'value','box'=>[]],['kind'=>'value','box'=>[]]],'credit'=>$credit];
    $item=stemStudioInventoryQuestion($data,1,'Data collection',$im);
    stemStudioApplyPrintedCredit($item,$data,['credit'=>$credit]);
    $item['sourceCheck']=['version'=>1,'pageHash'=>str_repeat('b',64)];
    stemStudioApplyFieldKeys($item,['type'=>'multipart','answer'=>'','fields'=>[
        ['field'=>2,'type'=>'number','answer'=>$answers[1]],['field'=>1,'type'=>'number','answer'=>$answers[0]]
    ]],stemStudioPendingFields($item));
    stemStudioRecordCheck($item,'fields');
    return $item;
}
function traceReview(array $q,GdImage $im,?array $bounds=null): array {
    stemStudioReviewTrace($q,$im,$bounds??traceBounds($im),stemStudioTraceRequests($q));
    return $q;
}
if (!stemStudioFlowFonts()) {
    traceProof(in_array('--disabled',$argv,true),'FreeType and a supported font are required');
    $im=imagecreatetruecolor(800,440);
    imagefill($im,0,0,0xffffff);
    $q=traceCard($im,['8','-4']);
    traceProof(!traceReview($q,$im)['verified'],'Unsupported plot passed');
    echo "$checks unavailable chart controls passed.\n";
    exit;
}
// Uneven corner at the baseline, with the inward end of each
// graduation protruding past the y-axis. The other end must stay put.
foreach ([42,56,73] as $pitch) {
    $chart=traceChart('signedX',150,$pitch);
    $bottom=6*$pitch+96;
    $ink=0x152c48;
    for ($i=1;$i<=6;++$i) {
        $y=$bottom-$i*$pitch;
        imagefilledrectangle($chart,126,$y-1,146,$y+1,$ink);
    }
    imagefilledrectangle($chart,140,$bottom+2,856,$bottom+2,$ink);
    traceProof(stemStudioTraceValues($chart,traceBounds($chart))===
        [-6=>0,-3=>12,0=>-4,3=>8,6=>4],'Aligned side graduations and asymmetric join');
    foreach (['detached','branch','spike','step','ragged','split'] as $fault) {
        $im=imagecreatetruecolor(imagesx($chart),imagesy($chart));
        imagecopy($im,$chart,0,0,0,0,imagesx($chart),imagesy($chart));
        $y=$bottom-3*$pitch;
        switch ($fault) {
        case 'detached': imagefilledrectangle($im,142,$y-1,143,$y+1,0xffffff); break;
        case 'branch': imagefilledrectangle($im,130,$y-1,164,$y+1,$ink); break;
        case 'spike': imagesetpixel($im,145,$y+3,$ink); break;
        case 'step': imagefilledrectangle($im,133,$bottom+2,139,$bottom+2,$ink); break;
        case 'ragged': imagefilledrectangle($im,847,$bottom+2,856,$bottom+2,0xffffff); break;
        case 'split': imagefilledrectangle($im,142,$y-1,146,$y+1,0xffffff); break;
        }
        traceProof(stemStudioTraceValues($im,traceBounds($im))===null,'Misread an axis with '.$fault);
    }
}
$im=traceChart();
$good=traceCard($im,['8','-4']);
$wrong=traceCard($im,['-4','8']);
traceProof(stemStudioTraceRequests($good)===[10,7],'Request order or part number mistaken for time');
traceProof(stemStudioTraceValues($im,traceBounds($im))===[1=>0,4=>12,7=>-4,10=>8,13=>4],'Both scales and marker positions');
traceProof($good['verified'] && traceReview($good,$im)===$good,'Straightforward chart was held');
$held=traceReview($wrong,$im);
traceProof($wrong['verified'] && !$held['verified'] && !$held['answerVerified'] &&
    !isset($held['sourceCheck']) && !isset($held['answerSeal']) && !isset($held['answerCheck']) &&
    str_contains($held['sourceWarning'],'part 1'),'Reversed pair should be held');
traceProof($held['parts']===$wrong['parts'] && $held['diagram']===$wrong['diagram'] &&
    $held['points']===$wrong['points'] && traceReview($held,$im)===$held,'No answer, score, image or warning mutation');
foreach (['8','+8.00','80e-1'] as $equivalent) {
    $q=$good;
    $q['parts'][0]['number']=$equivalent;
    traceProof(traceReview($q,$im)===$q,'Equivalent spelling');
}
$q=$good;
$q['parts'][1]['number']='-4.00000000000000001';
traceProof(str_contains(traceReview($q,$im)['sourceWarning']??'','part 2'),'Near value passed or wrong affected part');
foreach ([['approved'=>true],['worksheetImport'=>false],['qid'=>13]] as $extra) {
    $q=$extra+$wrong;
    traceProof(traceReview($q,$im)===$q,'Edited a teacher decision or published work');
}
foreach (['Use the graph to draw your own curve.','Study the line chart. Compare both trials.',
    'Read the graph. Estimate the speed.','Use the chart if the temperature rises.',
    'Read the graph. Report the change in temperature.','From the graph find the average.',
    'Use the chart to predict the next measurement.','Study the dot plot. Each dot represents one sample.',
    'Make a graph.','Use the graph you drew.','Study the graph to convert times into minutes.',
    'Look at the graph. What is the total volume?','Use the chart. What might happen?',
    'Study the graph. Fill in missing information.','Read the plot. Calculate a rate.'
] as $prompt) {
    $q=['prompt'=>$prompt]+$wrong;
    traceProof(!stemStudioTraceRequests($q),'Not a direct reading');
}
foreach (['Temperature at 10 seconds: ___','After 10 s: ___ cm','What is the level at 10 s?',
    'At 10 seconds, what is the reading?','Second 10: ___','At t = 10 seconds: ___','x = +10: ___',
    'Height in centimeters at 10 seconds: ___'] as $text) {
    $q=$good;
    $q['parts'][0]['prompt']=$text;
    traceProof(stemStudioTraceRequests($q)===[10,7],'Direct request declined '.$text);
}
$q=$good;
$q['parts'][0]['prompt']='At 11 seconds: ___';
traceProof(!traceReview($q,$im)['verified'],'Interpolated answer unverified');
$q['parts'][0]['prompt']='At 10.000 seconds: ___';
traceProof(stemStudioTraceRequests($q)===[10,7] && traceReview($q,$im)===$q,'Equivalent time spellings');
foreach (['10.5','.5','−.25','10.0000001'] as $time) {
    $q['parts'][0]['prompt']='At '.$time.' seconds: ___';
    traceProof(!traceReview($q,$im)['verified'],'Non-tick cannot inherit the nearest plotted time');
}
$q=$good;
$q['parts'][0]['type']='essay';
$q['responseLayout']['fields'][0]['kind']='written';
traceProof(stemStudioTraceRequests($q)===[1=>7],'Written response interfered with exact numeric part');
$q=$good;
$q['parts'][0]['tolerance']='2';
traceProof(stemStudioTraceRequests($q)===[1=>7],'Explicit tolerance altered');
$q=$good;
$q['responseLayout']['owner']=1;
traceProof(!stemStudioTraceRequests($q),'Shared source presumed to be chart');
$one=['type'=>'number','number'=>'8','prompt'=>'Read the graph. What is the level at 10 seconds?',
    'responseLayout'=>['fields'=>[['kind'=>'value']],'owner'=>0]];
traceProof(stemStudioTraceRequests($one)===[10],'Single direct question');
foreach ([['mono',145,46],['',110,42],['',172,61]] as [$case,$pitch,$spacing]) {
    $plot=traceChart($case,$pitch,$spacing);
    traceProof(stemStudioTraceValues($plot,traceBounds($plot))===[1=>0,4=>12,7=>-4,10=>8,13=>4],'Reflow changed readings');
}
$signed=traceChart('signedX');
traceProof(stemStudioTraceValues($signed,traceBounds($signed))===[-6=>0,-3=>12,0=>-4,3=>8,6=>4],'Signed horizontal readings');
$q=$good;
$q['parts'][0]['prompt']='At x = −6: ___';
$q['parts'][0]['number']='0';
$q['parts'][1]['prompt']='At x = 0: ___';
traceProof(stemStudioTraceRequests($q)===[-6,0] && traceReview($q,$signed)===$q,'Printed zero retained');
$sheet=imagecreatetruecolor(1600,1200);
imagefill($sheet,0,0,0xffffff);
imagecopy($sheet,$im,400,350,0,0,imagesx($im),imagesy($im));
$box=['x'=>400,'y'=>350]+traceBounds($im);
traceProof(traceReview($good,$sheet,$box)===$good,'Source page offset');
foreach (['yGone','yGap','xGap','yChanged','xChanged','reversed','noData','pointGone','break','otherLine',
          'duplicate','shift','between','noGrid','alpha','faint'] as $case) {
    $plot=traceChart($case);
    traceProof(stemStudioTraceValues($plot,traceBounds($plot))===null,'Unwitnessed chart '.$case);
    $item=traceCard($plot,['8','-4']);
    $hold=traceReview($item,$plot);
    traceProof(!$hold['verified'] && !$hold['answerVerified'] && $hold['parts']===$item['parts'] &&
        str_contains($hold['sourceWarning']??'','two scales'),'Unwitnessed keys released '.$case);
}
$gate=static fn($q)=>stemStudioCheckDraft($DBH,stemStudioNormalizeDraft(['questions'=>[$q]]),true)[0];
traceProof(!isset($gate($good)['error']) && isset($gate($held)['error']),'Review gate did not honor the hold');
$held['parts']=$good['parts'];
traceProof(isset($gate($held)['error']),'Editing a key silently approved it');
$held['approved']=true;
traceProof(!isset($gate($held)['error']),'Explicit approval after correction failed');
$score=static fn($a,$b)=>array_column(stemStudioTrial($DBH,$held,['qn1000'=>$a,'qn1001'=>$b],true)['parts'],'credit');
traceProof($score('8','-4')===[1.,1.] && $score('-4','8')===[0.,0.] && $score('8','4')===[1.,0.],
    'Correct, wrong or partial credit changed');
$compiled=stemStudioCompileQuestion($held,true);
foreach ([['8','-4',[1.,1.]],['-4','8',[0.,0.]],['8','4',[1.,0.]]] as [$one,$two,$expected]) {
    $_POST=['qn1000'=>$one,'qn1001'=>$two];
    $actual=stemStudioStandalone($DBH,$compiled,7,true)->scoreQuestion(0);
    traceProof(array_map('floatval',$actual['raw'])===$expected && array_map('intval',$actual['answeights'])===[2,5],
        'Native score or weights');
}
echo "$checks chart request, ink, correction, approval and scoring controls passed.\n";
