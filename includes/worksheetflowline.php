<?php
require_once __DIR__.'/worksheetplotmarks.php';
require_once __DIR__.'/worksheetflowovals.php';

// A filled arrow touching both rims joins the entire chain into one ink
// component. Split that component only. Never use label order or an answer
// to locate a cut, choose an axis or decide which way an arrow points.
function stemStudioOvalLineGeometry(GdImage $page,array $bounds): ?array {
    foreach (['x','y','width','height'] as $k) if (!is_int($bounds[$k]??null)) return null;
    $rows=stemStudioMarkRows($page,$bounds);
    if (!$rows || !($parts=stemStudioFlowComponents($rows))) return null;
    // Accept a one-pixel antialias fringe, but not pale extra paths,
    // annotations or heads which the dark component did not account for.
    foreach ($rows as $y=>$row) {
        $x=0;
        while (($x=strpos($row,'+',$x))!==false) {
            $left=max(0,$x-1);
            if (!str_contains(substr($row,$left,3),'#') &&
                !str_contains(substr($rows[$y-1]??'',$left,3),'#') &&
                !str_contains(substr($rows[$y+1]??'',$left,3),'#')) return null;
            ++$x;
        }
    }
    $chain=null;
    foreach ($parts as $key=>$part) {
        $w=$part['r']-$part['l']+1;
        $h=$part['b']-$part['t']+1;
        if (max($w,$h)<218 || $w<76 || $h<46) continue;
        if ($chain || $part['l']<3 || $part['t']<3 ||
            $part['r']>=$bounds['width']-3 || $part['b']>=$bounds['height']-3) return null;
        $chain=$part;
        $vertical=$h>$w;
        unset($parts[$key]);
    }
    if (!$chain) return null;
    $segments=stemStudioOvalLineCuts($chain,$vertical);
    if (!$segments) return null;
    $paths=$boxes=$ovals=[];
    foreach ($segments as $i=>$part) {
        if ($i%2) continue;
        if (!($oval=stemStudioFlowOval($part)) || !stemStudioOvalLineClosed($part)) return null;
        [$x,$y,$w,$h]=$oval;
        $prev=count($ovals)-1;
        if ($prev>=0) {
            $a=$ovals[$prev];
            if (abs(($vertical?$x:$y)-$a[$vertical?0:1])>1) return null;
            $mark=stemStudioOvalArrow($segments[$i-1],$a,$oval);
            if (!$mark || ($paths && $paths[0]['mark']!==$mark)) return null;
            $paths[]=['from'=>$prev,'to'=>$prev+1,'mark'=>$mark];
        }
        $ovals[]=$oval;
        $dx=(int)round(.39*$w);
        $dy=(int)round(.32*$h);
        $boxes[]=[(int)round($x)+$bounds['x']-$dx,(int)round($y)+$bounds['y']-$dy,$dx*2+1,$dy*2+1];
        // Name strokes must lie wholly inside the area sampled by
        // stemStudioFlowInk. Require ink in every node, even an unasked one.
        $pad=max(3,(int)round(min(2*$dx+1,2*$dy+1)*.12));
        foreach ($part['runs'] as [$line,$l,$r]) {
            if (abs($line-round($y))<=$dy-$pad && $r>=round($x)-$dx+$pad && $l<=round($x)+$dx-$pad) return null;
        }
        $named=false;
        foreach ($parts as $key=>$letter) {
            if ($letter['l']>round($x)-$dx+$pad && $letter['r']<round($x)+$dx-$pad &&
                $letter['t']>round($y)-$dy+$pad && $letter['b']<round($y)+$dy-$pad) {
                $named=true;
                unset($parts[$key]);
            }
        }
        if (!$named) return null;
    }
    // Allow a short, isolated panel ID in the upper left margin only.
    // Nothing else can remain unassigned beside or between the stations.
    if ($parts) {
        $r=max(array_column($parts,'r'));
        $b=max(array_column($parts,'b'));
        $height=$b-min(array_column($parts,'t'))+1;
        if (count($parts)<2 || count($parts)>5 || $height<10 || $height>48 ||
            $r>.22*$bounds['width'] || $b>.18*$bounds['height'] ||
            $r-min(array_column($parts,'l'))>4.5*$height ||
            ($r+2*$height>=$chain['l'] && $b+2*$height>=$chain['t'])) return null;
        usort($parts,static fn($a,$b)=>$a['l']<=>$b['l']);
        $end=null;
        foreach ($parts as $letter) {
            if ($letter['b']-$letter['t']+1<.65*$height || $letter['r']-$letter['l']>1.2*$height ||
                ($end!==null && ($letter['l']<=$end || $letter['l']-$end>.5*$height))) return null;
            $end=$letter['r'];
        }
    }
    return ['axis'=>$vertical?'y':'x','boxes'=>$boxes,'paths'=>$paths];
}

// In an aligned chain the ovals, unlike the shafts, span most of the
// transverse extent. Find the broad bands, then cut at the narrow stroke
// touching each rim. Recheck the complete, unscaled ink on both sides.
function stemStudioOvalLineCuts(array $part,bool $vertical): ?array {
    $cross=$vertical?$part['r']-$part['l']+1:$part['b']-$part['t']+1;
    $start=$vertical?$part['t']:$part['l'];
    $stop=$vertical?$part['b']:$part['r'];
    $lo=$hi=$mass=[];
    foreach ($part['runs'] as [$y,$l,$r]) {
        for ($x=$l;$x<=$r;++$x) {
            $u=$vertical?$y:$x;
            $v=$vertical?$x:$y;
            $lo[$u]=min($lo[$u]??$v,$v);
            $hi[$u]=max($hi[$u]??$v,$v);
            $mass[$u]=($mass[$u]??0)+1;
        }
    }
    $bands=$width=[];
    for ($i=$start;$i<=$stop;++$i) {
        $width[$i]=$hi[$i]-$lo[$i]+1;
        if ($width[$i]<.5*$cross) continue;
        $n=count($bands);
        if ($n && $bands[$n-1][1]===$i-1) $bands[$n-1][1]=$i;
        elseif ($n>=8) return null;
        else $bands[]=[$i,$i];
    }
    if (count($bands)<3) return null;
    $cuts=[];
    foreach ($bands as $i=>[$left,$right]) {
        if ($right-$left<20) return null;
        if (!$i) continue;
        $a=$bands[$i-1][1]+1;
        $b=$left-1;
        if ($b-$a<39) return null;
        $shaft=min(array_slice($width,$a-$start,$b-$a+1));
        if ($shaft<2 || $shaft>12) return null;
        while ($a<$b && $width[$a]>$shaft+1) ++$a;
        while ($a<$b && $width[$b]>$shaft+1) --$b;
        if ($b-$a<39) return null;
        // A split arrowhead, extra stroke or missing ink cannot be merged
        // into a solid profile just because it has the same envelope.
        for ($j=$a;$j<=$b;++$j) if ($mass[$j]!==$width[$j]) return null;
        $cuts[]=$a-1;
        $cuts[]=$b;
    }
    $cuts[]=$stop;
    $out=[];
    foreach ($cuts as $end) {
        $sub=['l'=>PHP_INT_MAX,'r'=>0,'t'=>PHP_INT_MAX,'b'=>0,'ink'=>0,'runs'=>[]];
        foreach ($part['runs'] as [$y,$l,$r]) {
            if ($vertical) {
                if ($y<$start || $y>$end) continue;
            } else {
                $l=max($start,$l);
                $r=min($end,$r);
                if ($l>$r) continue;
            }
            $sub['runs'][]=[$y,$l,$r];
            $sub['ink']+=$r-$l+1;
            $sub['l']=min($sub['l'],$l);
            $sub['r']=max($sub['r'],$r);
            $sub['t']=min($sub['t'],$y);
            $sub['b']=max($sub['b'],$y);
        }
        $out[]=$sub;
        $start=$end+1;
    }
    return $out;
}

// An intact rim has one cap, two sides enclosing white space, then one cap.
// A broken contour can otherwise look elliptical at all sampled angles.
function stemStudioOvalLineClosed(array $part): bool {
    $lines=[];
    $mid=($part['l']+$part['r'])/2;
    foreach ($part['runs'] as [$y,$l,$r]) $lines[$y][]=[$l,$r];
    $open=$closed=false;
    $previous=null;
    foreach ($lines as $line) {
        if (count($line)>2 || $line[0][0]>$mid || end($line)[1]<$mid) return false;
        if (count($line)===2) {
            if (!$previous || $closed || $line[0][1]>=$mid || $line[1][0]<=$mid) return false;
            $open=true;
        } elseif ($open) $closed=true;
        $sides=[$line[0],end($line)];
        if ($previous) foreach ($sides as $i=>[$l,$r]) {
            if ($previous[$i][0]>$r+1 || $previous[$i][1]<$l-1) return false;
        }
        $previous=$sides;
    }
    return $closed;
}
