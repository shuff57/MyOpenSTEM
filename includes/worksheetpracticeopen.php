<?php
require_once __DIR__.'/worksheetpracticeticks.php';

function stemStudioPracticeOpenBackground(array $x,array $y,int $i,int $j): int {
    $horizontal=$i>=$x['start'] && $i<=$x['end']?$y['profile'][$j]:255;
    $vertical=$j>=$y['start'] && $j<=$y['end']?$x['profile'][$i]:255;
    if (($horizontal<255 && abs($j-$y['center'])<=2) ||
        ($vertical<255 && abs($i-$x['center'])<=2)) {
        $ink=$x['axisInk'];
        return $ink+(int)round(($horizontal-$ink)*($vertical-$ink)/(255-$ink));
    }
    return min($horizontal,$vertical);
}

// Fit each stroke of an open-ended chevron independently. Coordinates are
// measured outwards from the end of a rule and across from the axis. Work
// with residual ink so the already measured axis cannot supply either arm.
function stemStudioPracticeOpenArrow(array $pixels,float $pitch,int $ink): bool {
    if (!$pixels) return false;
    $tip=max(array_column($pixels,0));
    if ($tip<0 || $tip>.22*$pitch+1) return false;
    $starts=[];
    $slopes=[];
    $core=.31*(255-$ink);
    $points=[];
    foreach ($pixels as [$along,$across,$tone,$difference]) {
        if ($tone<$ink-5) return false;
        if ($difference>=$core) $points[$along][$across]=$tone;
    }
    foreach ($pixels as [$along,$across,$tone,$difference]) {
        if ($difference>=$core || ($along<=0 && abs($across)<=2)) continue;
        for ($a=$along-1;$a<=$along+1;$a++) for ($b=$across-1;$b<=$across+1;$b++)
            if (isset($points[$a][$b])) continue 3;
        return false;
    }
    foreach ([-1,1] as $side) {
        $slices=[];
        $darkest=255;
        foreach ($points as $along=>$row) {
            if ($along>=-.18*$pitch) continue;
            $arm=[];
            foreach ($row as $across=>$tone) {
                if ($side*$across<=0) continue;
                $arm[]=$side*$across;
                $darkest=min($darkest,$tone);
            }
            if (!$arm) continue;
            if (max($arm)-min($arm)>1+.16*$pitch || count($arm)!==max($arm)-min($arm)+1) return false;
            $slices[$along]=(min($arm)+max($arm))/2;
        }
        if (count($slices)<.24*$pitch || $darkest>$ink+5) return false;
        $start=min(array_keys($slices));
        if ($start>-.37*$pitch || $start<-.77*$pitch ||
            max(array_keys($slices))-$start+1!==count($slices)) return false;
        $starts[]=$start;
        // A radius-one antialiasing fringe may skew the first or last
        // sample. Fit the full stroke using the centers of its slices.
        $meanAlong=array_sum(array_keys($slices))/count($slices);
        $meanAcross=array_sum($slices)/count($slices);
        $covariance=0.;
        $variance=0.;
        foreach ($slices as $along=>$across) {
            $covariance+=($along-$meanAlong)*($across-$meanAcross);
            $variance+=($along-$meanAlong)**2;
        }
        if (!$variance) return false;
        $slope=-$covariance/$variance;
        if ($slope<.42 || $slope>.88) return false;
        $slopes[]=$slope;
        $intercept=$meanAcross+$slope*$meanAlong;
        $crossing=$intercept/$slope;
        if ($crossing<-.08*$pitch || $crossing>$tip+1.5 || $tip-$crossing>1+.12*$pitch) return false;
        for ($along=max(array_keys($slices))+1;$along<=0;$along++) {
            $expected=$intercept-$slope*$along;
            if ($expected<=2.5) break;
            foreach ($points[$along]??[] as $across=>$_)
                if (abs($side*$across-$expected)<=1.7) continue 2;
            return false;
        }
        foreach ($pixels as [$along,$across,$tone,$difference]) {
            if ($side*$across<0) continue;
            $radius=$difference>=$core?1+.047*$pitch:1+.079*$pitch;
            if ($along<$start-1 || abs($side*$across-($intercept-$slope*$along))>$radius) return false;
        }
    }
    if (abs($starts[0]-$starts[1])>max(1,.08*$pitch) || abs($slopes[0]-$slopes[1])>.16) return false;
    // The tip joins the axis. Past the edge, the dark center must reach
    // the tip up to its final antialiased fringe.
    for ($along=1;$along<$tip;$along++) if (!isset($points[$along][0])) return false;
    return isset($points[$tip][0]) || isset($points[$tip-1][0]) || isset($points[$tip-2][0]);
}

// Axis names must be isolated single glyphs beyond the physical frame.
// Check the split strokes of x and the split top and descending tail of y.
function stemStudioPracticeOpenAxisLetter(array $pixels,string $letter,float $pitch,int $ink): bool {
    if (!$pixels) return true;
    $left=min(array_column($pixels,0));
    $top=min(array_column($pixels,1));
    $w=max(array_column($pixels,0))-$left+1;
    $h=max(array_column($pixels,1))-$top+1;
    if ($h<6 || $h>1+.85*$pitch || $w<4 || $w>1+.68*$pitch) return false;
    $core=[];
    $seen=[];
    $rows=array_fill(0,$h,[]);
    foreach ($pixels as [$i,$j,$tone]) {
        if ($tone<$ink-5) return false;
        $seen[$j][$i]=true;
        if (255-$tone<.22*(255-$ink)) continue;
        $core[$j][$i]=true;
        $rows[$j-$top][]=$i-$left;
    }
    foreach ($pixels as [$i,$j,$tone]) {
        if ($tone<=255-.22*(255-$ink)) continue;
        for ($y=$j-1;$y<=$j+1;$y++) for ($x=$i-1;$x<=$i+1;$x++)
            if (isset($core[$y][$x])) continue 3;
        return false;
    }
    [$i,$j]=$pixels[0];
    $pending=[[$i,$j]];
    unset($seen[$j][$i]);
    for ($n=0;$n<count($pending);$n++) {
        [$i,$j]=$pending[$n];
        for ($y=$j-1;$y<=$j+1;$y++) for ($x=$i-1;$x<=$i+1;$x++) {
            if (!isset($seen[$y][$x])) continue;
            unset($seen[$y][$x]);
            $pending[]=[$x,$y];
        }
    }
    if (count($pending)!==count($pixels)) return false;
    $split=static function(array $row) use ($w): bool {
        if (count($row)<2 || max($row)-min($row)<.48*$w) return false;
        sort($row);
        for ($i=1;$i<count($row);$i++) if ($row[$i]-$row[$i-1]>=.16*$w) return true;
        return false;
    };
    $third=max(2,intdiv($h,3));
    $topSplit=count(array_filter(array_slice($rows,0,$third+1),$split));
    if ($topSplit<2) return false;
    if ($letter==='x') {
        $bottomSplit=count(array_filter(array_slice($rows,-$third-1),$split));
        $middle=$rows[intdiv($h,2)];
        return $bottomSplit>=2 && $middle && min($middle)>=.18*$w && max($middle)<=.82*$w &&
            max($middle)-min($middle)<=.5*$w;
    }
    $tail=array_merge(...array_slice($rows,-$third));
    $mid=array_merge(...array_slice($rows,intdiv($h,2),2));
    return $tail && $mid && max($tail)<=.65*$w && min($tail)<min($mid)-.12*$w;
}

// The rule ends and arrows extend one unnumbered square on each of four
// sides. The interactive bounds come from geometry[0/1]['half'] after
// stemStudioPracticeReadTicks certifies every signed label. Both checks
// use stemStudioPracticeTickRegion for the exact inclusive pixel set:
// x labels below the horizontal axis and y labels left of the vertical
// axis, split beside the origin and tapered at the terminal ticks.
function stemStudioPracticeOpenFrame(GdImage $image,array $geometry,array $x,array $y): bool {
    if (!imageistruecolor($image) || $x['axisInk']!==$y['axisInk'] || $x['axisInk']>140) return false;
    [$xs,$ys]=$geometry;
    $w=imagesx($image);
    $h=imagesy($image);
    $ends=[];
    foreach ([[$x,$xs,$y,$w],[$y,$ys,$x,$h]] as $axis=>[$profile,$bands,$cross,$limit]) {
        foreach ([-1,1] as $side) {
            $end=$profile[$side<0?'start':'end'];
            $expected=$bands['first']+($side<0?-1:2*$bands['half']+1)*$bands['pitch'];
            if (abs($expected-$end)>1.5 || $end<3 || $end>=$limit-3) return false;
            $ends[]=[$axis,$side,$end,$cross['center'],$bands['pitch']];
        }
    }

    $endInk=[];
    $ink=$x['axisInk'];
    for ($j=0;$j<$h;$j++) for ($i=0;$i<$w;$i++) {
        $rgb=imagecolorat($image,$i,$j);
        $tone=$rgb&255;
        if ($rgb!==$tone*0x010101) return false;
        $background=stemStudioPracticeOpenBackground($x,$y,$i,$j);
        $difference=$background-$tone;
        if (abs($difference)<=5) continue;
        if ($difference<0) return false;
        if (stemStudioPracticeTickRegion($geometry,$i,$j)!==null) continue;

        foreach ($ends as $n=>[$axis,$side,$end,$center,$pitch]) {
            $along=(($axis?$j:$i)-$end)*$side;
            $across=($axis?$i:$j)-$center;
            $arrowWindow=abs($across)<=.55*$pitch && $along>=-.81*$pitch && $along<=.22*$pitch+1;
            $letterWindow=abs($across)<=.45*$pitch && $along>0 && $along<=1.25*$pitch;
            if ($arrowWindow || $letterWindow) {
                if (min($i,$j,$w-1-$i,$h-1-$j)<2) return false;
                $endInk[$n][$along][]=[$along,$across,$tone,$difference];
                continue 2;
            }
        }
        // A header may be clipped by the top edge of the crop. It must
        // end above the grid and clear of the top arrow and axis name.
        if ($j<=$y['start']-2 && abs($i-$x['center'])>.55*$xs['pitch']) continue;
        return false;
    }
    foreach ($ends as $n=>[$axis,$side,$end,$center,$pitch]) {
        // Use a blank slice beyond the rule to separate the chevron from
        // its axis name. A letter can begin before the maximum arrow tip
        // distance when the measured tip is short.
        $slices=$endInk[$n]??[];
        $gap=1;
        while (isset($slices[$gap])) $gap++;
        $arrow=$letter=[];
        foreach ($slices as $along=>$pixels) {
            if ($along<$gap) {
                array_push($arrow,...$pixels);
                continue;
            }
            foreach ($pixels as [,$across,$tone]) {
                if (abs($across)>.45*$pitch) return false;
                $out=$end+$along*$side;
                $cross=$center+$across;
                $letter[]=$axis?[$cross,$out,$tone]:[$out,$cross,$tone];
            }
        }
        if (!stemStudioPracticeOpenArrow($arrow,$pitch,$ink) ||
            !stemStudioPracticeOpenAxisLetter($letter,$axis?'y':'x',$pitch,$ink)) return false;
    }
    return true;
}
