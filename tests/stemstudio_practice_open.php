<?php
if (PHP_SAPI!=='cli') exit(2);
require_once __DIR__.'/../includes/stemstudioconversion.php';
require_once __DIR__.'/../includes/worksheetpracticeopen.php';

function practiceOpenSynthetic(?callable $arrow=null,int $rightInset=0): GdImage {
    $im=imagecreatetruecolor(535,421);
    imagefill($im,0,0,0xffffff);
    $x=260;
    $y=209;
    $p=29;
    [$left,$right,$top,$bottom]=[28,492-$rightInset,35,383];
    $ink=0x696969;
    for ($k=-7;$k<=7;$k++) if ($k) imageline($im,$x+$k*$p,$top,$x+$k*$p,$bottom,0xcccccc);
    for ($k=-5;$k<=5;$k++) if ($k) imageline($im,$left,$y+$k*$p,$right,$y+$k*$p,0xcccccc);
    imageline($im,$x,$top,$x,$bottom,$ink);
    imageline($im,$left,$y,$right,$y,$ink);
    imageantialias($im,true);
    foreach ([[$left-2,$y,-1,0],[$right+2,$y,1,0],[$x,$top-2,0,-1],[$x,$bottom+2,0,1]] as $n=>[$i,$j,$dx,$dy]) {
        foreach ([-1,1] as $side) {
            if ($arrow && !$arrow($n,$side)) continue;
            imageline($im,$i,$j,$i-19*$dx+12*$side*$dy,$j-19*$dy+12*$side*$dx,$ink);
        }
    }
    imageantialias($im,false);
    $font=stemStudioFlowFonts()[0];
    foreach (['x'=>7,'y'=>5] as $axis=>$half) {
        for ($k=-$half;$k<=$half;$k++) {
            if (!$k) continue;
            $label=(string)$k;
            $box=imagettfbbox(12,0,$font,$label);
            $i=$axis==='x'?$x+$p*$k-intdiv($box[0]+$box[2],2):$x-5-$box[2];
            $j=$axis==='x'?$y+21:$y-$p*$k-intdiv($box[1]+$box[7],2);
            imagettftext($im,12,0,$i,$j,$ink,$font,$label);
        }
    }
    imagestring($im,4,22,0,'Graph the equation.',0x202020);
    return $im;
}

function practiceVerifyOpen(GdImage $im,bool $readTicks=false): ?array {
    $spec=stemStudioPracticeGridSpec($im,$geometry);
    if ($spec===null) return null;
    [$xs,$ys]=$geometry;
    $x=stemStudioPracticeGridProfile($im,$xs,$ys,true);
    $y=stemStudioPracticeGridProfile($im,$ys,$xs,false);
    return $x && $y && stemStudioPracticeOpenFrame($im,$geometry,$x,$y) &&
        (!$readTicks || stemStudioPracticeReadTicks($im,$geometry,$x,$y)) ?
        [$spec['params']['xmax'],$spec['params']['ymax']] : null;
}

$printed=practiceOpenSynthetic();
if (practiceVerifyOpen($printed)!==[7,5]) throw new LogicException('Lost the numbered bounds of the open grid');
stemStudioPracticeGridSpec($printed,$geometry);
[$xs,$ys]=$geometry;
$x=stemStudioPracticeGridProfile($printed,$xs,$ys,true);
$y=stemStudioPracticeGridProfile($printed,$ys,$xs,false);

foreach ([
    'plot in a quadrant'=>[65,125,159,152,0x303030],
    'plot over a light rule'=>[71,122,140,122,0x303030],
    'plot along a dark axis'=>[331,209,382,209,0x303030],
    'plot just beside an axis'=>[259,94,259,130,0x696969],
    'faint mark over a light rule'=>[66,122,85,122,0xbababa],
    'colored mark with the same blue tone as the rule'=>[66,122,85,122,0xdecccc],
    'missing piece of a rule'=>[72,122,92,122,0xffffff],
    'mark in the unnumbered outer square'=>[33,118,47,109,0x696969],
    'mark near an arrow but off the shaft and arms'=>[35,201,36,202,0x696969],
    'ink below the header and inside the unnumbered square'=>[115,39,120,43,0x696969],
    'ink obscuring the tip'=>[28,210,26,211,0x303030],
    'extra ink in the axis letter margin'=>[12,207,16,207,0x696969],
] as $description=>$stroke) {
    $im=imagecrop($printed,['x'=>0,'y'=>0,'width'=>535,'height'=>421]);
    imageline($im,...$stroke);
    if (stemStudioPracticeOpenFrame($im,$geometry,$x,$y) || practiceVerifyOpen($im)!==null)
        throw new LogicException('Accepted '.$description);
}
$darkAxes=imagecrop($printed,['x'=>0,'y'=>0,'width'=>535,'height'=>421]);
imageline($darkAxes,260,35,260,383,0x303030);
imageline($darkAxes,28,209,492,209,0x303030);
foreach ([
    'darker ink over both axes'=>$darkAxes,
    'no arrows'=>practiceOpenSynthetic(static fn()=>false),
    'one missing arrow'=>practiceOpenSynthetic(static fn($n)=>$n!==3),
    'one missing arm'=>practiceOpenSynthetic(static fn($n,$side)=>$n!==2 || $side===1),
    'a shortened frame with a matching shortened arrow'=>practiceOpenSynthetic(null,4),
    'a clipped tip'=>imagecrop($printed,['x'=>26,'y'=>0,'width'=>509,'height'=>421]),
] as $description=>$im) {
    if (practiceVerifyOpen($im)!==null) throw new LogicException('Accepted '.$description);
}
echo "Synthetic open frame bounds and adverse raster checks passed\n";

if (isset($argv[1])) {
    $files=glob(rtrim($argv[1],'/').'/studio-*.png');
    if (count($files)!==4) throw new LogicException('Expected four archived classroom crops');
    foreach ($files as $file) {
        $im=imagecreatefrompng($file);
        if (!$im || practiceVerifyOpen($im,true)!==[9,9]) throw new LogicException('Could not verify '.basename($file));
    }
    echo "Four archived classroom frames and all signed ticks passed\n";
}

$clipped=['kind'=>'grid','owner'=>0,'parts'=>[],'responses'=>[['kind'=>'drawing','box'=>[]]],
    'settings'=>'{"numbered":true,"xHalf":7,"yHalf":5,"numberEvery":1}','box'=>[80,115,892,885]];
$page=practiceOpenSynthetic();
$corrected=stemStudioLineCropRow($page,$clipped);
if ($clipped===$corrected || stemStudioPracticeOpenExtent(imagecrop($page,stemStudioTaskCropBounds($page,$corrected['box'])))!==[7,5])
    throw new LogicException('Lost the unnumbered grid extension');
if (stemStudioLineCropRow(practiceOpenSynthetic(null,8),$clipped)!==$clipped ||
    stemStudioLineCropRow($page,$corrected)!==$corrected)
    throw new LogicException('Changed an asymmetric or already complete frame');
