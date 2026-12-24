<?php
// CLI only, in a disposable image store. No provider, course or login.
// The ordinary run also requires the local verSHion renderer for exact axes.
// For the GD-only fallback use php -d disable_functions=proc_open ... --no-renderer.
if (PHP_SAPI!=='cli') exit(2);
define('SIM_NAME','figuregrid');
require __DIR__.'/sim_engine.php';
require_once __DIR__.'/../includes/stemstudioauthor.php';
require_once __DIR__.'/../includes/stemstudioconversion.php';
require_once __DIR__.'/../includes/stemstudiotrial.php';
require_once __DIR__.'/../includes/worksheetreadingreview.php';
$CFG['GEN']['filesigsecret']=[random_bytes(32)];
$checks=0;
function countProof(bool $ok,string $why): void {
    global $checks;
    ++$checks;
    if (!$ok) throw new LogicException($why);
}
function countCard(GdImage $page,string $total,string $mode,string $symbol='dot'): array {
    $credit=['total'=>'5','parts'=>['2','3']];
    $data=['kind'=>'schematic','label'=>'Q','settings'=>'','owner'=>0,'directions'=>'','box'=>[0,0,1000,1000],
        'prompt'=>'Study the printed dot plot. Each '.$symbol.' represents one reading.',
        'parts'=>['(a) Which value appears most often? ___','(b) Total number of readings: ___'],
        'responses'=>[['kind'=>'value','box'=>[]],['kind'=>'value','box'=>[]]],'credit'=>$credit];
    $item=stemStudioInventoryQuestion($data,1,'Observation counts',$page);
    stemStudioApplyPrintedCredit($item,$data,['credit'=>$credit]);
    $item['sourceCheck']=['version'=>1,'pageHash'=>str_repeat('b',64)];
    stemStudioApplyFieldKeys($item,['type'=>'multipart','answer'=>'','fields'=>[
        ['field'=>2,'type'=>'number','answer'=>$total],['field'=>1,'type'=>'number','answer'=>$mode]
    ]],stemStudioPendingFields($item));
    stemStudioRecordCheck($item,'fields');
    return $item;
}
function countReview(array $q,GdImage $page): array {
    stemStudioReviewPlotCounts($q,$page,['x'=>0,'y'=>0,'width'=>imagesx($page),'height'=>imagesy($page)]);
    return $q;
}
function countRender(int $start,int $step,array $counts,string $shape='Dots',array $params=[]): GdImage {
    $points=[];
    foreach ($counts as $i=>$count) for ($j=0;$j<$count;++$j) $points[]=$start+$step*$i;
    $png=stemStudioRenderPng(['id'=>'dot-plot','params'=>$params+[
        'axis_auto'=>false,'axis_min'=>$start,'axis_max'=>$start+$step*(count($counts)-1),'axis_step'=>$step,
        'mark_shape'=>$shape,'show_answers'=>true,'data'=>implode(', ',$points),'x_title'=>'Rate']]);
    $src=imagecreatefromstring($png);
    $image=imagecreatetruecolor(imagesx($src),imagesy($src));
    imagefill($image,0,0,0xffffff);
    imagecopy($image,$src,0,0,0,0,imagesx($src),imagesy($src));
    return $image;
}
function countEvidence(GdImage $page,string $shape): ?array {
    $bounds=['x'=>0,'y'=>0,'width'=>imagesx($page),'height'=>imagesy($page)];
    $rows=stemStudioMarkRows($page,$bounds);
    $axis=$rows?stemStudioPlotAxis($rows):null;
    return $axis?stemStudioPlotSymbols($rows,$axis,$shape):null;
}
$sheet=imagecreatetruecolor(460,280);
imagefill($sheet,0,0,0xffffff);
imagefilledrectangle($sheet,25,198,435,200,0);
$truth=[1,0,2,1,3,1];
foreach ($truth as $i=>$n) {
    $x=50+72*$i;
    imagefilledrectangle($sheet,$x-1,190,$x+1,208,0);
    imagestring($sheet,3,$x-3,222,(string)($i-3),0);
    for ($k=0;$k<$n;++$k) imagefilledellipse($sheet,$x,181-18*$k,14,14,0x132533);
}
countProof(countEvidence($sheet,'dot')===$truth,'Single and stacked dots');
$wrong=countCard($sheet,'2','1');
$before=$wrong;
$held=countReview($wrong,$sheet);
countProof(!empty($wrong['verified']) && empty($held['verified']) && empty($held['answerVerified']) &&
    str_contains($held['sourceWarning']??'','Part 2') && !isset($held['sourceCheck'],$held['answerSeal']),
    'A unanimous but contradictory total needs review');
countProof($wrong===$before && $held['parts']===$before['parts'] && $held['points']===5 &&
    $held['diagram']===$before['diagram'],'Hold altered a key, source or point weight');
$good=countCard($sheet,'8','1');
countProof(countReview($good,$sheet)===$good,'Correct total');
foreach (['+8.0','8.00'] as $value) {
    $q=$good;
    $q['parts'][1]['number']=$value;
    countProof(countReview($q,$sheet)===$q,'Equivalent count held');
}
foreach ([
    'Use the plot. Each dot represents two readings.',
    'Use the dot plot. Each dot represents one reading. Each cross represents one reading.',
    'Use the dot plot. Each dot represents one reading in the first group.',
    'Use the plot. Each dot represents one reading. Count only the last group.',
    'Use the plot. Each dot represents one reading. Draw the missing marks.',
    'Use the plot. Each dot represents one reading. Compare both samples.',
    'Use the plot. A dot may represent one or two readings.'
] as $prompt) {
    $q=['prompt'=>$prompt]+$wrong;
    countProof(countReview($q,$sheet)===$q,'Assumed unit frequency in an ambiguous prompt');
}
foreach (['(b) Number of readings above 0: ___','(b) Number of students: ___',
    '(b) How many readings were recorded in July?', '(b) Estimate the number of readings.'] as $text) {
    $q=$wrong;
    $q['parts'][1]['prompt']=$text;
    countProof(countReview($q,$sheet)===$q,'Read a subset as a total');
}
foreach ([['qid'=>15],['approved'=>true],['sourceCheck'=>null],['worksheetImport'=>false],
    ['diagram'=>['id'=>'studio-'.str_repeat('a',64)]],['diagram'=>['source'=>'dot-plot']+$wrong['diagram']]] as $prior) {
    $q=$prior+$wrong;
    countProof(countReview($q,$sheet)===$q,'Changed a teacher or stale source record');
}
foreach ([['number'=>'002'],['units'=>'mg'],['tolerance'=>'1'],['sigfigs'=>1],['variants'=>[]],['type'=>'essay']] as $entry) {
    $q=$wrong;
    $q['parts'][1]=$entry+$q['parts'][1];
    countProof(countReview($q,$sheet)===$q,'Changed teacher precision or grading');
}
foreach (['floating','faint','incomplete','displaced','series','edge','alpha','split'] as $alter) {
    $im=imagecreatetruecolor(460,280);
    imagecopy($im,$sheet,0,0,0,0,460,280);
    imagealphablending($im,false);
    match ($alter) {
        'floating'=>imagefilledellipse($im,122,58,14,14,0),
        'faint'=>imagefilledellipse($im,122,178,14,14,0xf0f0f0),
        'incomplete'=>imagefilledrectangle($im,41,172,49,185,0xffffff),
        'displaced'=>imagefilledellipse($im,138,179,14,14,0),
        'series'=>imageline($im,30,132,379,124,0x123456),
        'edge'=>imagefilledellipse($im,4,172,14,14,0),
        'alpha'=>imagesetpixel($im,135,176,0x7f345678),
        'split'=>imagefilledrectangle($im,33,198,332,200,0xffffff)
    };
    countProof(countEvidence($im,'dot')===null,'Guessed a reading from a damaged or ambiguous source: '.$alter);
}
$one=['prompt'=>'Read the plot. Each dot stands for one reading. How many readings are shown? ___',
    'type'=>'number','number'=>'4','tolerance'=>'0']+$wrong;
unset($one['parts']);
$one['responseLayout']['fields']=[$one['responseLayout']['fields'][0]];
countProof(isset(countReview($one,$sheet)['sourceWarning']),'Single total missed');
// Use an actual original-page receipt. The caller decides whether an
// inconclusive result must be sent to the teacher. A stale source always
// remains untouched by this check.
function countFromPage(GdImage $image,array $record,bool $stale=false): array {
    $file=tempnam(sys_get_temp_dir(),'plot-check-');
    try {
        if (!imagepng($image,$file)) throw new RuntimeException('Could not save test page');
        if (!$stale) $record['sourceCheck']['pageHash']=hash_file('sha256',$file);
        $questions=[$record];
        stemStudioReviewSourceReadings($questions,[1=>$file]);
        return $questions[0];
    } finally {
        unlink($file);
    }
}
countProof(countFromPage($sheet,$good,true)===$good,'Re-audited a stale page');
countProof(empty(countFromPage($sheet,$good)['verified']),'Unreadable scale received approval');
$onlyTotal=$good;
$onlyTotal['parts'][0]['prompt']='Which feature matters most?';
countProof(!empty(countFromPage($sheet,$onlyTotal)['verified']),'Required a scale for an independent total');
$font=stemStudioFlowFonts()[0]??null;
countProof($font!==null,'A supported local font must be present');
$print=static function(array $values,int $offset=0,?string $font=null,int $size=14)use($sheet) {
    // The bundled face gives a portable, unambiguous small-print control.
    $font??=__DIR__.'/../katex/fonts/KaTeX_SansSerif-Regular.ttf';
    $copy=imagecreatetruecolor(460,280);
    imagecopy($copy,$sheet,0,0,0,0,460,280);
    imagefilledrectangle($copy,0,217,459,279,0xffffff);
    foreach ($values as $i=>$n) {
        if ($n===null) continue;
        $bb=imagettfbbox($size,0,$font,(string)$n);
        $x=50+72*$i-(int)round(($bb[0]+$bb[2])/2)+$offset;
        imagettftext($copy,$size,0,$x,231,0x132533,$font,(string)$n);
    }
    return $copy;
};
$values=[-8,-5,-2,1,4,7];
// With some fonts a 13pt hyphen is only twice as wide as high. Keep
// this case explicit: a doubtful scale must hold *both* proposed modes.
$tiny=$print($values,0,$font,13);
$bounds=['x'=>0,'y'=>0,'width'=>imagesx($tiny),'height'=>imagesy($tiny)];
$rows=stemStudioMarkRows($tiny,$bounds);
$axis=stemStudioPlotAxis($rows);
countProof($axis && stemStudioPlotSymbols($rows,$axis,'dot')===$truth,'13pt plot changed');
$read=stemStudioSmallPlotScale($tiny,$bounds,$rows,$axis);
$correct=countFromPage($tiny,countCard($tiny,'8','4'));
$wrong=countFromPage($tiny,countCard($tiny,'8','1'));
countProof(empty($wrong['verified']) && empty($wrong['answerVerified']) && !isset($wrong['sourceCheck']) && !isset($wrong['answerSeal']) &&
    $wrong['parts'][0]['number']==='1' && $wrong['points']===5,'13pt mismatch retained approval or changed evidence');
if ($read===null) {
    foreach ([$correct,$wrong] as $out) countProof(empty($out['verified']) && empty($out['answerVerified']) &&
        !isset($out['sourceCheck']) && !isset($out['answerSeal']) &&
        str_contains($out['sourceWarning']??'','could not be confirmed from the printed plot'),
        'An uncertain 13pt scale did not request an explicit review');
} else {
    countProof($read===$values && !empty($correct['verified']) &&
        str_contains($wrong['sourceWarning']??'','Part 1'),'13pt scale did not distinguish the two modes');
}
$small=$print($values);
$right=countCard($small,'8','4');
$held=countFromPage($small,countCard($small,'8','1'));
countProof(!empty(countFromPage($small,$right)['verified']),'Small signed scale was not confirmed');
countProof(str_contains($held['sourceWarning']??'','Part 1') && empty($held['verified']) &&
    $held['parts'][0]['number']==='1' && $held['points']===5,'A position was used as a scale value');
foreach ([$print([1,3,5,7,10,11]),$print([-8,null,-2,1,4,7]),$print($values,8),
    $print([10,9,8,7,6,5]),$print([0,0,0,0,0,0])] as $uncertain) {
    $out=countFromPage($uncertain,countCard($uncertain,'8','4'));
    countProof(empty($out['verified']) && str_contains($out['sourceWarning']??'','could not be confirmed'),
        'Inconsistent, incomplete or displaced labels used as evidence');
}
$badImage=$print($values);
imagefilledellipse($badImage,75,139,14,14,0x132533);
countProof(empty(countFromPage($badImage,countCard($badImage,'8','4'))['verified']),
    'An unaligned mark retained verification');
if (($argv[1]??'')==='--no-renderer') {
    countProof(!function_exists('proc_open') && stemStudioPlotScaleReference(-1,9,1,false)===null,'Absent renderer unsafe');
    echo "$checks renderer-independent observation checks passed.\n";
    exit;
}
$gate=static fn($q)=>stemStudioCheckDraft($DBH,stemStudioNormalizeDraft(['questions'=>[$q]]),true)[0];
countProof(!isset($gate($good)['error']) && isset($gate($held)['error']),'Release gate did not honor review');
$held['parts'][1]['number']='8';
countProof(isset($gate($held)['error']),'Editing a key silently approved it');
$held['approved']=true;
countProof(!isset($gate($held)['error']),'Explicit teacher approval failed');
$score=static fn($a,$b)=>array_column(stemStudioTrial($DBH,$held,['qn1000'=>$a,'qn1001'=>$b],true)['parts'],'credit');
countProof($score('1','8')===[1.,1.] && $score('8','1')===[0.,0.] && $score('1','2')===[1.,0.],
    'Repaired key order or partial credit changed');
$series=[1,3,0,2,0,1,1];
foreach ([[-4,1,'Dots','dot'],[5,5,"X's",'cross']] as [$start,$step,$shape,$legend]) {
    $im=countRender($start,$step,$series,$shape);
    countProof(countEvidence($im,$legend)===$series,'Real verSHion mark order');
    $ok=countCard($im,'8',(string)($start+$step),$legend);
    countProof(countReview($ok,$im)===$ok,'Held a genuine signed or spaced scale');
    $bad=countCard($im,'8','1',$legend);
    $out=countReview($bad,$im);
    countProof(str_contains($out['sourceWarning']??'','Part 1') && $out['parts']===$bad['parts'] &&
        empty($out['verified']) && isset($gate($out)['error']),'Unanimous wrong scale accepted');
    $bad['parts'][0]['number']=(string)($start+5*$step);
    countProof(isset(countReview($bad,$im)['sourceWarning']),'Mirrored reading accepted');
    $swapped=countCard($im,'8',(string)($start+$step),$legend);
    $swapped['parts']=array_reverse($swapped['parts']);
    $swapped['parts'][0]['number']='1';
    countProof(str_contains(countReview($swapped,$im)['sourceWarning']??'','Part 1'),'Inferred answer slot by order');
    $b=['x'=>0,'y'=>0,'width'=>imagesx($im),'height'=>imagesy($im)];
    $rows=stemStudioMarkRows($im,$b);
    $a=stemStudioPlotAxis($rows);
    countProof(stemStudioPlotScale($im,$b,$rows,$a)===range($start,$start+6*$step,$step),'Signed axis proof');
    // One altered pixel is enough to invalidate exact RGB evidence. The
    // proposed answer still cannot be used to reconstruct a tick position.
    $pos=$a['ticks'][1]-22;
    for ($y=$a['end']+$a['depth']+3;$y<$b['height'];++$y) {
        $offset=strpos(substr($rows[$y],$pos,44),'#');
        if ($offset!==false) break;
    }
    countProof($y<$b['height'],'Label pixel absent');
    $x=$pos+$offset;
    imagesetpixel($im,$x,$y,imagecolorat($im,$x,$y)^1);
    $changed=countCard($im,'8','1',$legend);
    countProof(countReview($changed,$im)===$changed,'One altered label pixel still counted as exact');
    countProof(empty(countFromPage($im,$changed)['verified']),'Altered native strip fell through to small print');
    countProof(countReview($bad,$im)===$bad,'Stale receipt accepted');
}
$tie=countRender(-4,1,[2,0,0,2,1,1,1]);
$maybe=countCard($tie,'7','5');
countProof(countReview($maybe,$tie)===$maybe,'A tied maximum has no unique position');
countProof(empty(countFromPage($tie,$maybe)['verified']),'An unresolved tie was released');
$unnumbered=countRender(-4,1,$series,'Dots',['numbers'=>'No numbers']);
$unknown=countCard($unnumbered,'8','1');
countProof(countReview($unknown,$unnumbered)===$unknown,'An unlabeled axis supplied a key');
$unknown['parts'][1]['number']='3';
countProof(isset(countReview($unknown,$unnumbered)['sourceWarning']),'A count unnecessarily required scale text');
echo "$checks exact observations, label evidence, teacher recovery and verSHion scale controls passed.\n";
