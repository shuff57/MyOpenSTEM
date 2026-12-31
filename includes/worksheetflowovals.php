<?php
// Read only simple, separate oval stations with straight filled arrows.
// A diagram may wrap or zigzag. Do not infer direction from the row,
// the colour, or the order in which the reader found the labels.
function stemStudioFlowComponents(array $rows): ?array {
    // Connected runs, including diagonal contact. Bound the work on
    // photographs, noisy scans and text pages before constructing points.
    $runs=$parent=$previous=[];
    $root=static function(int $i)use(&$parent): int {
        while ($parent[$i]!==$i) {
            $parent[$i]=$parent[$parent[$i]];
            $i=$parent[$i];
        }
        return $i;
    };
    $ink=0;
    foreach ($rows as $y=>$row) {
        preg_match_all('/#+/',$row,$pieces,PREG_OFFSET_CAPTURE);
        $now=[];
        $k=0;
        foreach ($pieces[0] as [$text,$left]) {
            $id=count($runs);
            $ink+=strlen($text);
            if ($id>=14000 || $ink>140000) return null;
            $right=$left+strlen($text)-1;
            $runs[]=[$y,$left,$right];
            $now[]=$id;
            $parent[]=$id;
            while (isset($previous[$k]) && $runs[$previous[$k]][2]<$left-1) ++$k;
            for ($j=$k;isset($previous[$j]) && $runs[$previous[$j]][1]<=$right+1;++$j) {
                $p=$root($previous[$j]);
                $r=$root($id);
                if ($r!==$p) $parent[max($p,$r)]=min($p,$r);
            }
        }
        $previous=$now;
    }
    $parts=[];
    foreach ($runs as $i=>[$y,$l,$r]) {
        $k=$root($i);
        $parts[$k]??=['l'=>$l,'t'=>$y,'r'=>$r,'b'=>$y,'ink'=>0,'runs'=>[]];
        if (count($parts)>256) return null;
        $parts[$k]['l']=min($l,$parts[$k]['l']);
        $parts[$k]['r']=max($r,$parts[$k]['r']);
        $parts[$k]['b']=$y;
        $parts[$k]['ink']+=$r-$l+1;
        $parts[$k]['runs'][]=[$y,$l,$r];
    }
    return $parts;
}

function stemStudioFlowOval(array $part): ?array {
    $w=$part['r']-$part['l']+1;
    $h=$part['b']-$part['t']+1;
    if ($w<76 || $h<46 || $w>800 || $h>380 || $w<.7*$h || $w>3.5*$h ||
        $part['ink']<1.25*($w+$h) || $part['ink']>.26*$w*$h) return null;
    $cx=$part['l']+($w-1)/2;
    $cy=$part['t']+($h-1)/2;
    // Require a continuous rim all the way around, no joined stem,
    // handwritten check or other ink intruding into the name.
    $outer=$inner=[];
    foreach ($part['runs'] as [$y,$l,$r]) {
        $v=2*($y-$cy)/$h;
        for ($x=$l;$x<=$r;++$x) {
            $u=2*($x-$cx)/$w;
            $rho=hypot($u,$v);
            if ($rho<.80 || $rho>1.04) return null;
            $k=((int)floor(72*(atan2($v,$u)/M_PI/2+1)))%72;
            $outer[$k]=max($outer[$k]??0,$rho);
            $inner[$k]=min($inner[$k]??1,$rho);
        }
    }
    if (count($outer)!==72 || min($outer)<.955 || max($inner)-min($inner)>.105) return null;
    return [$cx,$cy,$w,$h];
}

// Project each ink pixel onto the line between a pair of centres. Full
// coverage of a thin shaft plus one filled, tapering head must agree.
function stemStudioOvalArrow(array $part,array $a,array $b): ?string {
    $length=hypot($b[0]-$a[0],$b[1]-$a[1]);
    if ($length<80 || $part['ink']<125 || $part['ink']>18000) return null;
    $dx=($b[0]-$a[0])/$length;
    $dy=($b[1]-$a[1])/$length;
    $r1=.5/hypot($dx/$a[2],$dy/$a[3]);
    $r2=.5/hypot($dx/$b[2],$dy/$b[3]);
    if ($length-$r1-$r2<42) return null;
    $low=$high=$area=[];
    foreach ($part['runs'] as [$y,$l,$r]) {
        for ($x=$l;$x<=$r;++$x) {
            $t=(int)round(($x-$a[0])*$dx+($y-$a[1])*$dy);
            $v=($y-$a[1])*$dx-($x-$a[0])*$dy;
            if (abs($v)>min(42,.45*min($r1,$r2)) || $t<$r1-1 || $t>$length-$r2+1) return null;
            $low[$t]=min($low[$t]??$v,$v);
            $high[$t]=max($high[$t]??$v,$v);
            $area[$t]=($area[$t]??0)+1;
        }
    }
    $l=min(array_keys($area));
    $r=max(array_keys($area));
    $span=$r-$l+1;
    if ($span<40 || count($area)!==$span || $l-$r1>min(60,.58*$r1) || $length-$r2-$r>min(60,.58*$r2)) return null;
    $width=$eccentric=[];
    for ($j=$l;$j<=$r;++$j) {
        $size=$high[$j]-$low[$j]+1;
        if (abs($low[$j]+$high[$j])>max(5,.27*$size)) $eccentric[]=$j-$l;
        $width[]=$size;
    }
    $max=max($width);
    $peak=array_search($max,$width,true);
    // One boundary bin can split the two shoulders of a diagonal head
    // across adjacent pixel rows. The shaft and the tip must stay central.
    if ($max<10 || $max>.52*$span || count($eccentric)>2) return null;
    foreach ($eccentric as $p) if (abs($p-$peak)>2) return null;
    if ($peak<$span/2) {
        $width=array_reverse($width);
        $peak=$span-1-$peak;
        $mark='reverse';
    } else $mark='forward';
    $head=$span-$peak;
    if ($head<.55*$max || $head>2.4*$max || $head>.43*$span || $width[$span-1]>.42*$max) return null;
    $stem=array_slice($width,3,$peak-6);
    sort($stem,SORT_NUMERIC);
    $shaft=$stem[intdiv(count($stem),2)];
    if ($shaft<1.8 || $shaft>.42*$max || min($stem)<max(1,.38*$shaft) ||
        max($stem)>min(.56*$max,$shaft+2.2) || max(array_slice($width,0,3))>.55*$max) return null;
    $sum=0;
    for ($j=$peak;$j<$span;++$j) {
        $expected=max($shaft,$max*($span-1-$j)/($head-1));
        if (abs($width[$j]-$expected)>max(3.8,.19*$max)) return null;
        $sum+=$expected;
    }
    $coverage=$part['ink']/($sum+$shaft*$peak);
    return $coverage>=.8 && $coverage<=1.22?$mark:null;
}

// Keep the printed names inside the rim and away from the corners.
// Unassigned ink has to be one isolated arrow for a unique pair.
function stemStudioOvalGeometry(GdImage $page,array $bounds): ?array {
    $rows=stemStudioMarkRows($page,$bounds);
    if (!$rows || !($parts=stemStudioFlowComponents($rows))) return null;
    $ovals=$boxes=[];
    foreach ($parts as $k=>$part) {
        $oval=stemStudioFlowOval($part);
        if (!$oval) continue;
        [$x,$y,$w,$h]=$oval;
        if (count($ovals)>=8 || $part['l']<3 || $part['t']<3 ||
            $part['r']>=$bounds['width']-3 || $part['b']>=$bounds['height']-3) return null;
        foreach ($ovals as [$cx,$cy,$cw,$ch]) {
            if (abs($cx-$x)<($cw+$w)/2 && abs($cy-$y)<($ch+$h)/2) return null;
        }
        $ovals[]=$oval;
        $dx=(int)round(.43*$w);
        $dy=(int)round(.35*$h);
        $boxes[]=[(int)round($x)+$bounds['x']-$dx,(int)round($y)+$bounds['y']-$dy,$dx*2+1,$dy*2+1];
        unset($parts[$k]);
    }
    if (count($ovals)<3) return null;
    $paths=[];
    foreach ($parts as $part) {
        foreach ($ovals as [$x,$y,$w,$h]) {
            if ($part['l']>$x-.38*$w && $part['r']<$x+.38*$w &&
                $part['t']>$y-.27*$h && $part['b']<$y+.27*$h) continue 2;
        }
        if (count($paths)>=count($ovals)-1) return null;
        $path=null;
        foreach ($ovals as $i=>$a) for ($j=$i+1;$j<count($ovals);++$j) {
            $mark=stemStudioOvalArrow($part,$a,$ovals[$j]);
            if (!$mark) continue;
            if ($path) return null;
            $path=['from'=>$i,'to'=>$j,'mark'=>$mark];
        }
        if (!$path) return null;
        $paths[]=$path;
    }
    if (count($paths)!==count($ovals)-1) return null;
    return ['axis'=>'x','boxes'=>$boxes,'paths'=>$paths];
}
