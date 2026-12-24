<?php
if (PHP_SAPI!=='cli') exit(2);
require_once __DIR__.'/../includes/stemstudioconversion.php';

function practiceLetterGrid(string $xName='x',string $yName='y',bool $leftArrow=true): GdImage {
    $image=imagecreatetruecolor(370,468);
    imagefill($image,0,0,0xffffff);
    $x=185;
    $y=228;
    $pitch=29;
    [$left,$right,$top,$bottom]=[40,330,25,431];
    $ink=0x696969;
    for ($tick=-4;$tick<=4;$tick++) {
        if (!$tick) continue;
        $i=$x+$pitch*$tick;
        imageline($image,$i,$top,$i,$bottom,0xcccccc);
    }
    for ($tick=-6;$tick<=6;$tick++) {
        if (!$tick) continue;
        $j=$y+$pitch*$tick;
        imageline($image,$left,$j,$right,$j,0xcccccc);
    }

    imageline($image,$x,$top,$x,$bottom,$ink);
    imageline($image,$left,$y,$right,$y,$ink);

    imageantialias($image,true);
    foreach ([[$left-2,$y,-1,0],[$right+2,$y,1,0],[$x,$top-2,0,-1],[$x,$bottom+2,0,1]] as [$i,$j,$dx,$dy]) {
        if ($dx===-1 && !$leftArrow) continue;
        foreach ([-1,1] as $side) {
            imageline($image,$i,$j,$i-19*$dx+12*$side*$dy,$j-19*$dy+12*$side*$dx,$ink);
        }
    }
    imageantialias($image,false);
    $font=stemStudioFlowFonts()[0];
    foreach ([4,6] as $axis=>$half) {
        for ($tick=-$half;$tick<=$half;$tick++) {
            if (!$tick) continue;
            $label=(string)$tick;
            $box=imagettfbbox(12,0,$font,$label);
            $i=$axis?$x-5-$box[2]:$x+$pitch*$tick-intdiv($box[0]+$box[2],2);
            $j=$axis?$y-$pitch*$tick-intdiv($box[1]+$box[7],2):$y+21;
            imagettftext($image,12,0,$i,$j,$ink,$font,$label);
        }
    }
    // The glyphs begin inside the maximum arrow window, with blank space
    // between each glyph and the actual arrow tip.
    if ($xName!=='') {
        $box=imagettfbbox(14,0,$font,$xName);
        imagettftext($image,14,0,$left-5-$box[2],$y+5,$ink,$font,$xName);
    }
    if ($yName!=='') {
        $box=imagettfbbox(14,0,$font,$yName);
        imagettftext($image,14,0,$x-intdiv($box[0]+$box[2],2),$bottom+5-$box[7],$ink,$font,$yName);
    }
    return $image;
}

function practiceLetterBounds(GdImage $image): ?array {
    $spec=stemStudioPracticeGridSpec($image,$geometry);
    if (!$spec || !stemStudioPracticeUnitGrid($image,$geometry)) return null;
    return [$spec['params']['xmax'],$spec['params']['ymax']];
}

foreach ([
    'both axis names'=>practiceLetterGrid(),
    'x alone'=>practiceLetterGrid('x',''),
    'y alone'=>practiceLetterGrid('','y'),
    'no axis names'=>practiceLetterGrid('',''),
] as $case=>$image) {
    if (practiceLetterBounds($image)!==[4,6]) throw new LogicException('Lost the numbered bounds with '.$case);
}

foreach ([
    'an incorrect x label'=>practiceLetterGrid('z'),
    'an incorrect y label'=>practiceLetterGrid('x','x'),
    'a label in place of an arrow'=>practiceLetterGrid('x','y',false),
] as $case=>$image) {
    if (practiceLetterBounds($image)!==null) throw new LogicException('Accepted '.$case);
}

foreach ([
    'a bridge from the x letter to the arrow'=>[32,228,38,228,0x696969],
    'a detached mark in the letter window'=>[27,215,28,215,0x696969],
    'ink beyond the width of the letter window'=>[34,242,35,242,0x696969],
    'a faint mark in the gap'=>[37,222,37,222,0xf5f5f5],
] as $case=>$stroke) {
    $image=practiceLetterGrid();
    imageline($image,...$stroke);
    if (practiceLetterBounds($image)!==null) throw new LogicException('Accepted '.$case);
}
echo "Open grids with closely spaced axis names and altered rasters passed\n";
