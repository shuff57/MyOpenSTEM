<?php
// Detect complete, regularly spaced Cartesian grids. Treat the result only as
// additional evidence. An independent visual comparison is still required.
function stemStudioGridIntervals(array $positions): ?int {
    $lines=[];
    $last=-10;
    foreach ($positions as $p) {
        if ($p>$last+1) $lines[]=$p;
        $last=$p;
    }
    $n=count($lines)-1;
    if ($n<4 || $n>30 || $n%2) return null;
    $step=($lines[$n]-$lines[0])/$n;
    if ($step<8) return null;
    foreach ($lines as $i=>$p) if (abs($lines[0]+$i*$step-$p)>2) return null;
    return intdiv($n,2);
}

function stemStudioGridDimensions(string $scan,int $count): ?array {
    $im=@imagecreatefromstring($scan);
    if (!$im || !imageistruecolor($im) || imagesx($im)*imagesy($im)>4000000) return null;
    $w=imagesx($im);
    $h=imagesy($im);
    $groups=[];
    for ($y=0;$y<$h;$y++) {
        $left=0;
        for ($x=0;$x<=$w;$x++) {
            if ($x<$w && (imagecolorat($im,$x,$y)&255)<220) continue;
            if ($x-$left>=80) {
                $key="$left:$x";
                foreach ([-1,1,-2,2] as $delta) {
                    $near=($left+$delta).':'.($x-$delta);
                    if (isset($groups[$near])) {
                        $key=$near;
                        break;
                    }
                }
                $groups[$key][]=$y;
            }
            $left=$x+1;
        }
    }
    $found=[];
    foreach ($groups as $bounds=>$ys) {
        if (count($ys)<5) continue;
        [$left,$right]=array_map('intval',explode(':',$bounds));
        $bands=[];
        $gaps=[];
        foreach ($ys as $j=>$y) if ($j && $y-$ys[$j-1]>2) $gaps[]=$y-$ys[$j-1];
        if (!$gaps) continue;
        sort($gaps);
        $maxGap=$gaps[intdiv(count($gaps),2)]*2.5;
        $prev=-10000;
        foreach ($ys as $y) {
            if ($y-$prev>$maxGap) $bands[]=[];
            $bands[count($bands)-1][]=$y;
            $prev=$y;
        }
        foreach ($bands as $lines) {
            if (!($vertical=stemStudioGridIntervals($lines))) continue;
            $xs=[];
            $bottom=end($lines);
            for ($x=max(0,$left-2);$x<min($w,$right+2);$x++) {
                for ($y=$lines[0]+2;$y<=$bottom-2;$y++) {
                    if ((imagecolorat($im,$x,$y)&255)>=220) continue 2;
                }
                $xs[]=$x;
            }
            if (!($horizontal=stemStudioGridIntervals($xs))) continue;
            if (abs($xs[0]-$left)>3 || abs(end($xs)-$right)>3) continue;
            if (abs(($right-$left)/$horizontal-($bottom-$lines[0])/$vertical)>2) continue;
            $found[]=['xHalf'=>$horizontal,'yHalf'=>$vertical];
        }
    }
    return $count>0 && count($found)===$count && count(array_unique($found,SORT_REGULAR))===1?$found[0]:null;
}
// Faint grids with shadows can break the continuous line detector. Locate
// long axes crossing at their midpoints, then measure horizontal and vertical
// intervals separately. No inference of units, contents or question ownership.
function stemStudioFaintGrids(string $scan,int $expected): ?array {
    $im=@imagecreatefromstring($scan);
    if (!$im || !imageistruecolor($im) || $expected<1 || imagesx($im)*imagesy($im)>4000000) return null;
    $width=imagesx($im);
    $height=imagesy($im);
    $segments=[];
    foreach ([0,1] as $vertical) {
        $limit=$vertical?$height:$width;
        $segments[$vertical]=[];
        for ($i=0;$i<($vertical?$width:$height);$i++) {
            $start=0;
            for ($j=0;$j<=$limit;$j++) {
                if ($j<$limit && ((imagecolorat($im,$vertical?$i:$j,$vertical?$j:$i)&255)<110)) continue;
                if ($j-$start>=96) {
                    $segments[$vertical][]=[$i,($start+$j-1)/2,($j-$start)/2];
                    if (count($segments[$vertical])>400) return null;
                }
                $start=$j+1;
            }
        }
    }
    $matches=[];
    foreach ($segments[0] as [$cy,$mx,$rx]) foreach ($segments[1] as [$cx,$my,$ry]) {
        if (abs($cx-$mx)>3 || abs($cy-$my)>3 || abs($rx-$ry)>6) continue;
        foreach ($matches as [$x,$y]) if (abs($x-$cx)<8 && abs($y-$cy)<8) continue 2;
        $r=(int)round(max($rx,$ry));
        if (min($cx,$cy,$width-1-$cx,$height-1-$cy)<$r+6) continue;
        $a=$b=[];
        for ($dy=-$r-6;$dy<=$r+6;$dy++) {
            $h=$v=0;
            for ($dx=5-$r;$dx<=$r-5;$dx++) {
                if ((imagecolorat($im,$cx+$dx,$cy+$dy)&255)<245) $h++;
                if ((imagecolorat($im,$cx+$dy,$cy+$dx)&255)<245) $v++;
            }
            if ($h>1.55*$r) $a[]=$dy+$r+6;
            if ($v>1.55*$r) $b[]=$dy+$r+6;
        }
        $half=stemStudioGridIntervals($a);
        if (!$half || $half!==stemStudioGridIntervals($b)) continue;
        foreach ([$a,$b] as $marks) if (abs($marks[0]-6)>6 || abs(end($marks)-2*$r-6)>6) continue 2;
        $matches[]=[$cx,$cy,$half];
        if (count($matches)>$expected) return null;
    }
    if (count($matches)!==$expected || count(array_unique(array_column($matches,2)))!==1) return null;
    return ['xHalf'=>$matches[0][2],'yHalf'=>$matches[0][2]];
}
