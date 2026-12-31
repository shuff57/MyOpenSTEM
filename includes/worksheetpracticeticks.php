<?php
require_once __DIR__.'/worksheetscalenumber.php';

// Assign each part of the two label strips to a single tick. At a terminal
// tick the outside half of the window stops short of the axis arrow. The
// diagonal in the shared corner separates the labels' different alignments.
function stemStudioPracticeTickRegion(array $geometry,int $i,int $j): ?array {
    [$xs,$ys]=$geometry;
    $left=($xs['center']-$i)/$xs['pitch'];
    $down=($j-$ys['center'])/$ys['pitch'];
    $horizontal=($i-$xs['first'])/$xs['pitch']-$xs['half'];
    $vertical=$ys['half']-($j-$ys['first'])/$ys['pitch'];
    $tx=(int)round($horizontal);
    $ty=(int)round($vertical);
    $xOuter=$horizontal<0 && $down>=.5?.36:.30;
    $xLabel=$j>round($ys['center'])+2 && $down<.9 && $tx && abs($tx)<=$xs['half'] &&
        abs($horizontal-$tx)<.47 && abs($horizontal)<$xs['half']+$xOuter;
    $yLabel=$i<round($xs['center'])-2 && $left<.93 && $ty && abs($ty)<=$ys['half'] &&
        abs($vertical-$ty)<.47 && abs($vertical)<$ys['half']+.34;
    if ($xLabel && (!$yLabel || $left+.10>=$down)) return [0,$tx];
    return $yLabel?[1,$ty]:null;
}

function stemStudioPracticeReadTicks(GdImage $image,array $geometry,array $x,array $y): bool {
    if ($x['axisInk']!==$y['axisInk']) return false;
    $ink=$x['axisInk'];
    [$xs,$ys]=$geometry;
    $width=count($x['profile']);
    $yStripStart=max(0,(int)floor($xs['center']-.93*$xs['pitch']));
    $yStripEnd=(int)round($xs['center'])-2;
    $xStripStart=(int)round($ys['center'])+2;
    $xStripEnd=$ys['center']+.9*$ys['pitch'];
    $labels=[[],[]];
    foreach ($y['profile'] as $j=>$row) {
        $inXStrip=$j>$xStripStart && $j<$xStripEnd;
        $first=$inXStrip?0:$yStripStart;
        $last=$inXStrip?$width:$yStripEnd;
        for ($i=$first;$i<$last;$i++) {
            $region=stemStudioPracticeTickRegion($geometry,$i,$j);
            if ($region===null) continue;
            $rgb=imagecolorat($image,$i,$j);
            $actual=$rgb&255;
            if ($rgb!==$actual*0x010101) return false;
            $column=$x['profile'][$i];
            $horizontal=$i>=$x['start'] && $i<=$x['end']?$row:255;
            $vertical=$j>=$y['start'] && $j<=$y['end']?$column:255;
            // The label windows exclude the darker axis strokes.
            $background=min($horizontal,$vertical);
            if (abs($background-$actual)<=5) continue;
            if ($actual>$background || $background<=$ink) return false;
            [$axis,$tick]=$region;
            $strength=min(255,(int)round(255*($background-$actual)/($background-$ink)));
            $labels[$axis][$tick][]=[$i,$j,$strength];
        }
    }
    foreach ($geometry as $axis=>$bands) {
        for ($tick=-$bands['half'];$tick<=$bands['half'];$tick++) {
            if ($tick===0) continue;
            if (stemStudioPracticeReadTick($labels[$axis][$tick]??[])!==$tick) return false;
        }
    }
    return true;
}

// One antialiased endpoint may be slightly lighter. It must touch an
// uninterrupted core at least four pixels wide. A gap or two faded ends
// cannot turn detached punctuation into a negative sign.
function stemStudioPracticeMinusRow(array $tones): bool {
    if (!$tones) return false;
    if (max($tones)<=150) return true;
    if (count($tones)<5 || max($tones)>170) return false;
    if ($tones[0]>150) array_shift($tones);
    elseif (end($tones)>150) array_pop($tones);
    else return false;
    return max($tones)<=150 && min($tones)<=75;
}

function stemStudioPracticeReadTick(array $pixels): ?int {
    if (!$pixels) return null;
    $cols=array_column($pixels,0);
    $rows=array_column($pixels,1);
    $left=min($cols);
    $top=min($rows);
    $width=max($cols)-$left+7;
    $height=max($rows)-$top+7;
    $label=imagecreatetruecolor($width,$height);
    imagefill($label,0,0,0xffffff);
    foreach ($pixels as [$x,$y,$strength]) imagesetpixel($label,$x-$left+3,$y-$top+3,(255-$strength)*0x010101);
    $bounds=['x'=>0,'y'=>0,'width'=>$width,'height'=>$height];
    $run=stemStudioScaleRun($label,$bounds);
    if (!$run || !stemStudioPracticeTickInk($label,$pixels,$left,$top,$run)) return null;
    $minus=null;
    if ($run[0]['w']>=2*$run[0]['h']) $minus=array_shift($run);
    if (!$run || count($run)>2) return null;
    $h=max(array_column($run,'h'));
    $top=min(array_column($run,'y'));
    if ($h<10 || max(array_column($run,'y'))-$top>max(1,.09*$h) ||
        min(array_column($run,'h'))<$h-max(1,.10*$h)) return null;
    if ($minus) {
        $gap=$run[0]['x']-$minus['x']-$minus['w'];
        $mid=($minus['y']+$minus['h']/2-$top)/$h;
        if ($minus['w']<.22*$h || $minus['w']>1.1*$h || $minus['h']>.20*$h ||
            $mid<.38 || $mid>.72 || $gap>.5*$h) return null;
        // A minus needs a dark horizontal stroke across its whole width.
        // The second raster row may be lighter where a gridline crosses.
        $bar=false;
        for ($j=$minus['y'];$j<$minus['y']+$minus['h'];$j++) {
            $tones=[];
            for ($i=$minus['x'];$i<$minus['x']+$minus['w'];$i++)
                $tones[]=imagecolorat($label,$i,$j)&255;
            if (stemStudioPracticeMinusRow($tones)) $bar=true;
        }
        if (!$bar) return null;
    }
    $digits='';
    foreach ($run as $i=>$glyph) {
        if ($i && $glyph['x']-$run[$i-1]['x']-$run[$i-1]['w']>.52*$h) return null;
        $digit=stemStudioScaleDigit($glyph);
        if ($digit===null || ($digit==='5' && $glyph['h']<=16))
            $digit=stemStudioPracticeSmallTickDigit($glyph);
        if ($digit===null) return null;
        $digits.=$digit;
    }
    if ($digits[0]==='0') return null;
    return (int)$digits*($minus?-1:1);
}

// Each glyph must be connected. Permit antialiased fringes alongside
// the glyphs and in the gaps. A detached dot in the same columns
// as a numeral must not become part of that numeral's stencil.
function stemStudioPracticeTickInk(GdImage $image,array $pixels,int $left,int $top,array $run): bool {
    $width=imagesx($image);
    $columns=[];
    foreach ($run as $n=>$glyph) {
        for ($i=$glyph['x'];$i<$glyph['x']+$glyph['w'];$i++) $columns[$i]=$n;
    }
    $ink=[];
    foreach ($pixels as [$x,$y,$strength]) {
        $i=$x-$left+3;
        $j=$y-$top+3;
        if ($strength>=20 && isset($columns[$i])) {
            $ink[$columns[$i]][$j*$width+$i]=true;
            continue;
        }
        for ($b=$j-1;$b<=$j+1;$b++) for ($a=$i-1;$a<=$i+1;$a++)
            if ((imagecolorat($image,$a,$b)&255)<=235) continue 3;
        return false;
    }
    $neighbors=[-$width-1,-$width,-$width+1,-1,1,$width-1,$width,$width+1];
    foreach ($ink as $glyph) {
        $seed=array_key_first($glyph);
        unset($glyph[$seed]);
        $pending=[$seed];
        for ($k=0;$k<count($pending);$k++) {
            $point=$pending[$k];
            foreach ($neighbors as $offset) {
                $next=$point+$offset;
                if (!isset($glyph[$next])) continue;
                unset($glyph[$next]);
                $pending[]=$next;
            }
        }
        if ($glyph) return false;
    }
    return true;
}

// At small sizes a footless one and a five with a flat cap can be a poor
// fit for the available font stencils. Check their distinguishing strokes
// in the normalized raster before accepting either glyph.
function stemStudioPracticeSmallTickDigit(array $glyph): ?string {
    if ($glyph['h']>16) return null;
    $ratio=$glyph['w']/$glyph['h'];
    $rows=[];
    $cut=.36*max($glyph['v']);
    for ($j=0;$j<20;$j++) {
        $row=[];
        for ($i=0;$i<14;$i++) if ($glyph['v'][14*$j+$i]>=$cut) $row[]=$i;
        $rows[]=$row;
    }
    if ($ratio>=.27 && $ratio<=.46 &&
        $rows[0] && min($rows[0])>=6 &&
        array_filter(array_slice($rows,1,6),static fn($row)=>$row && min($row)<=2)) {
        // The angled flag projects left near the top. Below it the stem
        // stays straight, with no foot or additional stroke.
        for ($j=7;$j<20;$j++) {
            if (!$rows[$j] || min($rows[$j])<6 || max($rows[$j])<11) return null;
        }
        return '1';
    }
    if ($ratio<.48 || $ratio>.75 || count($rows[0])<8 ||
        min($rows[0])>4 || max($rows[0])<10) return null;
    for ($j=3;$j<=6;$j++) {
        if (!$rows[$j] || min($rows[$j])>4 || max($rows[$j])>5) return null;
    }
    foreach (stemStudioScaleSamples($glyph['h'])[5]??[] as $sample) {
        $difference=abs($ratio-$sample['w']/$sample['h']);
        if ($difference>.14) continue;
        $sum=0;
        foreach ($sample['v'] as $i=>$value) $sum+=$value*$glyph['v'][$i];
        if ($sum/($sample['norm']*$glyph['norm'])-.45*$difference>=.865) return '5';
    }
    return null;
}
