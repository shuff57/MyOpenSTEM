<?php
if (PHP_SAPI!=='cli') exit(2);
require_once __DIR__.'/../includes/stemstudioconversion.php';
require_once __DIR__.'/../includes/worksheetpracticeticks.php';

function practiceTickCheck(bool $ok,string $case): void {
    if (!$ok) throw new LogicException($case);
}

foreach ([[42,0,0,0,155],[165,0,0,0,32],[70,50,50,115]] as $row)
    practiceTickCheck(stemStudioPracticeMinusRow($row),'continuous negative sign');
foreach ([[0,0,155,0,0],[165,0,0,0,160],[0,0,0,166],[0,0,0,0,190],[120,120,120,120,160]] as $row)
    practiceTickCheck(!stemStudioPracticeMinusRow($row),'short, faded or broken minus');

function practiceTickProfiles(GdImage $image): ?array {
    if (!stemStudioPracticeGridSpec($image,$geometry)) return null;
    [$xs,$ys]=$geometry;
    $x=stemStudioPracticeGridProfile($image,$xs,$ys,true);
    $y=stemStudioPracticeGridProfile($image,$ys,$xs,false);
    return $x && $y?[$geometry,$x,$y]:null;
}

function practiceTickPrint(string $font,?callable $label=null,int $ink=0): GdImage {
    $image=imagecreatetruecolor(393,393);
    imagefill($image,0,0,0xffffff);
    $center=196;
    $pitch=32;
    $half=5;
    foreach (range(-$half,$half) as $tick) {
        $at=$center+$pitch*$tick;
        $color=$tick?0xc0c0c0:$ink;
        imageline($image,$at,36,$at,356,$color);
        imageline($image,36,$at,356,$at,$color);
    }
    foreach (['x','y'] as $axis) foreach (range(-$half,$half) as $tick) {
        if (!$tick) continue;
        $text=$label?$label($axis,$tick):(string)$tick;
        if ($text==='') continue;
        $box=imagettfbbox(14,0,$font,$text);
        $i=$axis==='x'?$center+$pitch*$tick-intdiv($box[0]+$box[2],2):$center-6-$box[2];
        $j=$axis==='x'?$center+21:$center-$pitch*$tick-intdiv($box[1]+$box[7],2);
        imagettftext($image,14,0,$i,$j,$ink,$font,$text);
    }
    return $image;
}

$font=stemStudioFlowFonts()[0]??null;
practiceTickCheck((bool)$font,'A local test font is required');
$good=practiceTickPrint($font);
$profiles=practiceTickProfiles($good);
practiceTickCheck($profiles && stemStudioPracticeReadTicks($good,...$profiles),'printed ticks');
foreach ([
    'both axes count by twos'=>static fn($axis,$tick)=>(string)(2*$tick),
    'one axis counts by twos'=>static fn($axis,$tick)=>(string)($axis==='y'?2*$tick:$tick),
    'origin shifted'=>static fn($axis,$tick)=>(string)($tick+1),
    'axis signs reversed'=>static fn($axis,$tick)=>(string)($axis==='y'?-$tick:$tick),
    'horizontal minus erased'=>static fn($axis,$tick)=>$axis==='x' && $tick===-1?'1':(string)$tick,
    'vertical minus erased'=>static fn($axis,$tick)=>$axis==='y' && $tick===-1?'1':(string)$tick,
    'terminal digit replaced'=>static fn($axis,$tick)=>$axis==='y' && $tick===-5?'-6':(string)$tick,
    'tick label erased'=>static fn($axis,$tick)=>$axis==='x' && $tick===-2?'':(string)$tick,
    'additional plus sign'=>static fn($axis,$tick)=>$axis==='x' && $tick===2?'+2':(string)$tick,
    'substituted lowercase L'=>static fn($axis,$tick)=>$axis==='y' && $tick===1?'l':(string)$tick,
    'substituted uppercase I'=>static fn($axis,$tick)=>$axis==='x' && $tick===1?'I':(string)$tick,
    'substituted uppercase S'=>static fn($axis,$tick)=>$axis==='x' && $tick===5?'S':(string)$tick,
    'decimal tick'=>static fn($axis,$tick)=>$axis==='y' && $tick===1?'1.0':(string)$tick,
] as $case=>$replace) {
    $image=practiceTickPrint($font,$replace);
    practiceTickCheck(!stemStudioPracticeReadTicks($image,...$profiles),$case);
}

foreach ([
    'detached dot in the digit columns'=>[228,222,0x000000],
    'very faint detached dot'=>[229,222,0xf0f0f0],
    'period in a label window near the shared corner'=>[171,222,0x000000],
    'extra ink in an outside label window'=>[39,222,0x000000],
    'missing grid pixel inside a label window'=>[228,222,0xffffff],
] as $case=>[$i,$j,$tone]) {
    $image=practiceTickPrint($font);
    imagesetpixel($image,$i,$j,$tone);
    practiceTickCheck(!stemStudioPracticeReadTicks($image,...$profiles),$case);
}

// Remove only the first separated stroke of an original archived -1.
function practiceTickEraseArchivedMinus(GdImage $image,array $profiles,int $axis): void {
    [$geometry,$x,$y]=$profiles;
    $columns=[];
    foreach ($x['profile'] as $i=>$column) foreach ($y['profile'] as $j=>$row) {
        if (stemStudioPracticeTickRegion($geometry,$i,$j)!==[$axis,-1]) continue;
        $horizontal=$i>=$x['start'] && $i<=$x['end']?$row:255;
        $vertical=$j>=$y['start'] && $j<=$y['end']?$column:255;
        $background=min($horizontal,$vertical);
        if ($background-(imagecolorat($image,$i,$j)&255)>5) $columns[$i][$j]=$background;
    }
    $started=false;
    $previous=null;
    foreach ($columns as $i=>$column) {
        if ($started && $i!==$previous+1) return;
        foreach ($column as $j=>$background) imagesetpixel($image,$i,$j,$background*0x010101);
        $started=true;
        $previous=$i;
    }
    throw new LogicException('Expected a separated minus sign and digit in the archive');
}

$directory=$argv[1]??null;
if ($directory!==null) {
    $names=glob(rtrim($directory,'/').'/*.png');
    practiceTickCheck(count($names)===4,'Expected four archived graph crops');
    foreach ($names as $name) {
        $image=imagecreatefrompng($name);
        $profiles=practiceTickProfiles($image);
        practiceTickCheck($profiles && stemStudioPracticeReadTicks($image,...$profiles),basename($name));
        foreach ([0,1] as $axis) {
            $changed=imagecreatefrompng($name);
            practiceTickEraseArchivedMinus($changed,$profiles,$axis);
            practiceTickCheck(!stemStudioPracticeReadTicks($changed,...$profiles),
                basename($name).' axis '.$axis.' with only the minus sign erased');
        }
    }
    echo "Four archived crops passed and eight archived minus erasures were rejected\n";
}
echo "Printed signed ticks, alterations, and residual marks passed\n";
