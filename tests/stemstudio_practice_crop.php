<?php
// Test the signed static-crop fallback separately from native grid inventory.
if (PHP_SAPI!=='cli') exit(2);
require_once __DIR__.'/../includes/sanitize.php';
require_once __DIR__.'/../includes/stemstudiotrial.php';
require_once __DIR__.'/../includes/stemstudioconversion.php';
$CFG['GEN']['filesigsecret']=random_bytes(32);
$myrights=40;
$_SESSION=['graphdisp'=>1,'mathdisp'=>9,'userprefs'=>['graphdisp'=>1,'drawentry'=>1]];
$_SERVER['HTTP_HOST']='localhost';
$_SERVER['REMOTE_ADDR']='127.0.0.1';
$imasroot='';
$DBH=new PDO('sqlite::memory:');

// Render the actual glyphs into the crop independently of the grid reader.
// Give the axes different bounds so a swapped scale cannot pass.
function practicePrintedGrid(?callable $labels=null): GdImage {
    $im=imagecreatetruecolor(432,525);
    imagefill($im,0,0,0xffffff);
    $font=stemStudioFlowFonts()[0];
    $x0=215; $y0=260; $pitch=45;
    foreach (range(-4,4) as $k) {
        $x=$x0+$pitch*$k;
        if ($k) imageline($im,$x,35,$x,485,0xcccccc);
    }
    foreach (range(-5,5) as $k) {
        $y=$y0+$pitch*$k;
        if ($k) imageline($im,35,$y,395,$y,0xcccccc);
    }
    imageline($im,$x0,35,$x0,485,0);
    imageline($im,35,$y0,395,$y0,0);
    foreach (['x'=>4,'y'=>5] as $axis=>$half) {
        foreach (range(-$half,$half) as $k) {
            if (!$k) continue;
            $label=$labels?$labels($axis,$k):(string)$k;
            if ($label==='') continue;
            $box=imagettfbbox(18,0,$font,$label);
            $x=$axis==='x'?$x0+$pitch*$k-intdiv($box[0]+$box[2],2):$x0-7-$box[2];
            $y=$axis==='x'?$y0+23:$y0-$pitch*$k-intdiv($box[1]+$box[7],2);
            imagettftext($im,18,0,$x,$y,0,$font,$label);
        }
    }
    return $im;
}

function practiceCropPng(GdImage $image): string {
    ob_start();
    imagepng($image);
    return ob_get_clean();
}

$read=static function(GdImage $image): bool {
    return stemStudioPracticeGridSpec($image,$geometry)!==null && stemStudioPracticeUnitGrid($image,$geometry);
};
$printed=practicePrintedGrid();
if (!$read($printed)) throw new LogicException('Failed to read the signed tick labels on a closed grid');
foreach ([
    'same misleading scale on both axes'=>static fn($axis,$k)=>(string)(2*$k),
    'only the vertical scale changes'=>static fn($axis,$k)=>(string)($axis==='y'?2*$k:$k),
    'shifted origin'=>static fn($axis,$k)=>(string)($k+1),
    'missing tick'=>static fn($axis,$k)=>$axis==='x' && $k===2?'':(string)$k,
    'changed endpoint'=>static fn($axis,$k)=>$axis==='y' && $k===-5?'-6':(string)$k,
    'reversed labels'=>static fn($axis,$k)=>(string)($axis==='x'?-$k:$k),
    'dropped minus sign'=>static fn($axis,$k)=>$axis==='x' && $k===-3?'3':(string)$k,
    'ambiguous letter'=>static fn($axis,$k)=>$axis==='y' && $k===5?'S':(string)$k,
    'decimal scale'=>static fn($axis,$k)=>$axis==='y' && $k===1?'.1':(string)$k,
] as $case=>$labels)
    if ($read(practicePrintedGrid($labels))) throw new LogicException('Verified '.$case);

foreach ([
    'plot in a quadrant'=>[55,120,160,90,0x333333],
    'dark segment over a grid rule'=>[55,125,160,125,0x333333],
    'dark mark along the axis'=>[280,258,300,258,0],
    'faint mark by a tick label'=>[269,293,271,293,0xdddddd],
    'very faint mark in a label area'=>[269,293,271,293,0xf3f3f3],
    'break in a grid rule'=>[55,125,100,125,0xffffff],
    'colored segment with the same blue channel as the rule'=>[55,125,100,125,0xd5cccc],
    'extra ink beyond an axis end'=>[17,251,30,251,0],
] as $case=>$stroke) {
    $bad=practicePrintedGrid();
    imageline($bad,...$stroke);
    if ($read($bad)) throw new LogicException('Verified '.$case);
}
$clipped=imagecrop($printed,['x'=>35,'y'=>0,'width'=>397,'height'=>525]);
if ($read($clipped)) throw new LogicException('Verified a clipped grid');

$im=imagecreatetruecolor(361,361);
imagefill($im,0,0,0xffffff);
foreach (range(-6,6) as $k) {
    $i=180+25*$k;
    $ink=$k===0?0x333333:0xcccccc;
    imageline($im,$i,10,$i,350,$ink);
    imageline($im,10,$i,350,$i,$ink);
}
if (stemStudioPracticeGridSpec($im)) throw new LogicException('Assumed labels on unnumbered grid');
foreach (range(-6,6) as $k) {
    if (!$k) continue;
    $i=180+25*$k;
    imagestring($im,2,$i-5,185,(string)$k,0);
    imagestring($im,2,163,$i-6,(string)-$k,0);
}
$spec=stemStudioPracticeGridSpec($im);
if (($spec['params']['xmax']??null)!==6) throw new LogicException('Grid dimensions');
$png=practiceCropPng($im);
foreach ([[50,300,315,40,0],[60,155,290,155,0],[30,200,180,140,0xff0000],[40,192,310,192,0]] as $line) {
    $bad=imagecreatefromstring($png);
    imageline($bad,...$line);
    if (stemStudioPracticeGridSpec($bad)) throw new LogicException('Plot discarded');
}
$printedPng=practiceCropPng($printed);
$misleadingPng=practiceCropPng(practicePrintedGrid(static fn($axis,$k)=>$axis==='y' && $k===3?'6':(string)$k));
$printedSpec=stemStudioPracticeGridSpec($printed);
$cleanup=[];
foreach ([$png,$printedPng,$misleadingPng,stemStudioRenderPng($spec),stemStudioRenderPng($printedSpec)] as $bytes) {
    $file=__DIR__.'/../assessment/qimages/studio-'.hash('sha256',stemStudioImagePng($bytes)).'.png';
    if (!file_exists($file)) $cleanup[]=$file;
}
try {
    $crop=['id'=>stemStudioSaveImage($png),'alt'=>'Original grid'];
    $source=['worksheetImport'=>true,'type'=>'essay','diagram'=>$crop,'sourcePage'=>1,'points'=>1,
        'sourceCheck'=>['version'=>1,'pageHash'=>hash('sha256',$png)],'answerCheck'=>'blind',
        'answerVerified'=>true,'verified'=>true,'referenceKey'=>'(0,2) and (2,-1)',
        'prompt'=>"Graph each linear equation.\n\n\(y = (-3)/(2)x + 2\)"];
    $source['answerSeal']=stemStudioAnswerSeal($source);
    foreach (['approved'=>true,'answerSeal'=>'expired','prompt'=>'Graph y = 2x','linePractice'=>false] as $field=>$value) {
        $copy=[$field=>$value]+$source;
        stemStudioOfferPractice($copy);
        if ($copy!==[$field=>$value]+$source) throw new LogicException('Changed existing choice or stale draft');
    }
    $checked=$source;
    $checked['diagram']=['id'=>stemStudioSaveImage($printedPng),'alt'=>'Original numbered grid'];
    $checked['sourceCheck']['pageHash']=hash('sha256',$printedPng);
    $checked['sourceWarning']='This image is a source crop. Check for visible answers.';
    $checked['answerSeal']=stemStudioAnswerSeal($checked);
    foreach (['(0,2) and (2,1)', '(0,2) and (0,2)', '(0,2) and (-4,8)',
        '(0,2) and (2,-1) with slope 3', 'Plot (0,2), (2,-1), and (-2,4).'] as $key) {
        $wrong=['referenceKey'=>$key]+$checked;
        $wrong['answerSeal']=stemStudioAnswerSeal($wrong);
        stemStudioOfferPractice($wrong);
        if (isset($wrong['answerSeal']) || stemStudioVerifiedArithmetic($wrong) ||
            !str_contains($wrong['sourceWarning'],'reference points')) throw new LogicException('Accepted a conflicting reference');
    }
    $ready=$checked;
    stemStudioOfferPractice($ready);
    $ready=stemStudioNormalizeDraft(json_decode(json_encode(['questions'=>[$ready]]),true))['questions'][0];
    if (empty($ready['verified']) || !empty($ready['approved']) || empty($ready['linePractice']) ||
        !empty($ready['sourceWarning']) ||
        $ready['diagram']['originalCrop']!==$checked['diagram'] ||
        $ready['diagram']['params']['xmax']!==4 || $ready['diagram']['params']['ymax']!==5 ||
        ($ready['answerSeal']??null)!==stemStudioAnswerSeal($ready) || $ready['answerSeal']===$checked['answerSeal'])
        throw new LogicException('Lost current proof on reopen');
    $native=stemStudioCompileQuestion($ready,true);
    $family=stemStudioLinearFamily($ready);
    if (!stemStudioPracticeLineReference('Plot (-2, 5), (0, 2), and (2, −1). Draw a straight line through them, extending in both directions.',$family)
        || !stemStudioPracticeLineReference('Plot (0, 2) and (2, −1). Draw a straight line through them with arrows at both ends.',$family)
        || stemStudioPracticeLineReference('Plot (0, 2) and (2, −1). Draw a straight line through them with an arrow at one end.',$family)
        || !stemStudioPracticeLineReference('Draw a straight line through (0, 2) and (2, -1). Label the y-intercept (0, 2).',$family)
        || !stemStudioPracticeLineReference('Draw a straight line through (-2, 5) and (2, -1). Label the y-intercept (0, 2).',['requireIntercept'=>true]+$family)
        || stemStudioPracticeLineReference('Draw a straight line through (-2, 5) and (2, -1). Label the y-intercept (2, -1).',$family)
        || stemStudioPracticeLineReference('Draw a straight line through (0, 2) and (2, -1). Label the y-intercept (0, -2).',$family)
        || stemStudioPracticeLineReference('Draw a straight line through (0, 2) and (0, 2). Label the y-intercept (0, 2).',$family)
        || stemStudioPracticeLineReference('Plot (0, 2) and (2, -1). Draw a horizontal line through them.',$family)
        || !stemStudioPracticeLineReference('(-2, 5) and (2, -1)',$family)
        || stemStudioPracticeLineReference('(-2, 5) and (2, -1)',['requireIntercept'=>true]+$family))
        throw new LogicException('Reference points or intercept requirement');
    $rows=$family['rows'];
    if ($native['isrand']!==1 || count($rows)<2) throw new LogicException('Lost randomized grading');
    $choose='$pick = rand(0,'.(count($rows)-1).')';
    foreach ($rows as $i=>$row) {
        $version=['control'=>str_replace($choose,'$pick = '.$i,$native['control'],$replaced)]+$native;
        if ($replaced!==1) throw new LogicException('Missing version selector');
        $html=stemStudioRender($DBH,$version,7,true,false)['html'];
        if (!str_contains($html,$row['equation'])) throw new LogicException('Wrong displayed version');
        foreach ([stemStudioLineExample($row,5), '0,0;0,0', ''] as $trial=>$response) {
            $_POST=['qn0'=>$response];
            $grade=stemStudioStandalone($DBH,$version,7,true)->scoreQuestion(0);
            if ((float)$grade['raw'][0]!==($trial===0?1.0:0.0)) throw new LogicException('Wrong version score');
        }
    }
    $_POST=[];
    foreach (['answerCheck'=>'unknown','sourceWarning'=>'Check the source task boundaries.',
        'sourceDetached'=>true,'referenceKey'=>''] as $field=>$value) {
        $held=[$field=>$value]+$checked;
        $held['answerSeal']=stemStudioAnswerSeal($held);
        stemStudioOfferPractice($held);
        if (!isset($held['diagram']['originalCrop']) || empty($held['linePractice']) || isset($held['answerSeal']) ||
            stemStudioVerifiedArithmetic($held)) throw new LogicException('Transferred unrelated or missing evidence');
    }
    foreach (['answerSeal'=>null,'sourceCheck'=>['version'=>1,'pageHash'=>'invalid']] as $field=>$value) {
        $held=[$field=>$value]+$checked;
        if ($field==='sourceCheck') $held['answerSeal']=stemStudioAnswerSeal($held);
        stemStudioOfferPractice($held);
        if (isset($held['diagram']['originalCrop']) || isset($held['linePractice']))
            throw new LogicException('Offered a grid without a current receipt');
    }
    $edited=$ready;
    $edited['linePractice']=false;
    stemStudioOfferPractice($edited);
    if ($edited['linePractice'] || stemStudioVerifiedArithmetic($edited)) throw new LogicException('Kept approval after a teacher changed practice');
    $misleading=$checked;
    $misleading['diagram']['id']=stemStudioSaveImage($misleadingPng);
    $misleading['answerSeal']=stemStudioAnswerSeal($misleading);
    stemStudioOfferPractice($misleading);
    if (!isset($misleading['diagram']['originalCrop']) || isset($misleading['answerSeal']) ||
        !str_contains($misleading['sourceWarning'],'one unit')) throw new LogicException('Numbered non-unit grid skipped review');
    try { stemStudioCompileQuestion($misleading,true); throw new LogicException('Compiled non-unit grid'); }
    catch (InvalidArgumentException $e) {}
    stemStudioOfferPractice($source);
    $q=stemStudioNormalizeDraft(['questions'=>[$source]])['questions'][0];
    if (empty($q['linePractice']) || $q['diagram']['originalCrop']!==$crop || !empty($q['verified']) ||
        isset($q['answerSeal']) || !str_contains($q['sourceWarning'],'one unit')) throw new LogicException('Unreviewed scale');
    try { stemStudioCompileQuestion($q,true); throw new LogicException('Published without approval'); }
    catch (InvalidArgumentException $e) {}
    $q['approved']=true;
    $q=stemStudioNormalizeDraft(json_decode(json_encode(['questions'=>[$q]]),true))['questions'][0];
    $native=stemStudioCompileQuestion($q,true);
    foreach (stemStudioLinearFamily($q)['rows'] as $i=>$row) {
        $v=$native;
        $v['control']=str_replace('$pick = rand(0,'.($q['lineVersions']['count']-1).')','$pick = '.$i,$v['control']);
        $html=stemStudioRender($DBH,$v,7,true,false)['html'];
        if (!str_contains($html,$row['equation']) || str_contains($html,'\/')) throw new LogicException('Fraction display');
        if (!$i && $row['equation']!=='y = -3/2x + 2') throw new LogicException('Wrong source slope');
    }
} finally {
    foreach ($cleanup as $file) if (is_file($file)) unlink($file);
}
echo "Printed unit scales, unsafe rasters, source receipts, teacher review and fractional line versions passed\n";
