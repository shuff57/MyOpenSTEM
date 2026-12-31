<?php
// Follow straight pointers on clear monochrome cell diagrams. A pointer
// confirms a position, never the name of a structure. The optional ER
// subtype also needs attached beads on both sides of a nearby fold.
final class StemStudioCellArrow {
    private function __construct(private GdImage $image,private int $w,private int $h) {}

    // Numbered circles on opposite margins, with straight lines running
    // into a figure above the answer spaces. A detail row always includes
    // the actual number and shaft. Never assign numbers by position.
    public static function leaderDetails(GdImage $image,int $bottom,int $count): array {
        $w=imagesx($image);
        $h=imagesy($image);
        if ($w<600 || $w>1600 || $h>1600 || $bottom<200 || $bottom>$h ||
            $count<13 || $count>18 || !imageistruecolor($image)) return [];
        // Use the same thin-line fit as the vertical pointers. A clockwise
        // rotation maps (x,y) to (height - 1 - y,x) without interpolation.
        $rotated=imagerotate($image,-90,0);
        if (!$rotated) return [];
        $scan=new self($rotated,$h,$w);
        $panels=[];
        foreach ([1,-1] as $step) {
            $rows=$scan->marginRings($step,$bottom);
            if (count($rows)<3 || count($rows)>10) return [];
            foreach ($rows as [$x,$y,$r]) {
                $end=$scan->leaderEnd($x,$y,$r,$step);
                if (!$end) return [];
                [$u,$v]=$end;
                $left=max(0,min($x-$r-6,$u-42));
                $top=max(0,min($y-$r-6,$v-36));
                $width=min($w,max($x+$r+7,$u+43))-$left;
                $height=min($h,max($y+$r+7,$v+37))-$top;
                if ($width>1100 || $height>440 || min($u,$v,$w-1-$u,$h-1-$v)<30) return [];
                if (min($x,$y,$w-1-$x,$h-1-$y)<$r+3) return [];
                $panels[]=[$left,$top,$width,$height,$u,$v,$x,$y,$r];
            }
        }
        if (count($panels)!==$count) return [];
        $out=[];
        foreach (array_chunk($panels,7) as $rows) {
            // Keep the original geometry intact. The adjacent square is
            // a magnified copy of the pixels around the estimated tip.
            $width=max(array_column($rows,2));
            $height=array_sum(array_map(static fn($p)=>max($p[3],183)+12,$rows));
            if ($height>1600) return [];
            $sheet=imagecreatetruecolor($width+311,$height);
            imagefill($sheet,0,0,0xffffff);
            $top=6;
            foreach ($rows as [$x,$y,$w0,$h0,$u,$v,$cx,$cy,$radius]) {
                $row=max($h0,183);
                $r=$radius+3;
                imagecopyresized($sheet,$image,6,$top+intdiv($row-92,2),$cx-$r,$cy-$r,92,92,2*$r+1,2*$r+1);
                imagecopy($sheet,$image,110,$top+intdiv($row-$h0,2),$x,$y,$w0,$h0);
                imagecopyresized($sheet,$image,$width+122,$top+intdiv($row-183,2),$u-30,$v-30,183,183,61,61);
                $top+=$row+12;
                imageline($sheet,0,$top-6,$width+310,$top-6,0xcccccc);
            }
            ob_start();
            imagepng($sheet);
            $png=ob_get_clean();
            if (!$png || strlen($png)>1000000) return [];
            $out[]=$png;
        }
        return $out;
    }

    private function marginRings(int $step,int $bottom): array {
        $edge=$this->h;
        $limits=[];
        $pad=(int)round($this->h*.025);
        for ($y=0;$y<$bottom;$y++) {
            for ($d=0;$d<min($this->h*.4,$edge+$pad);$d++) {
                if (!$this->ink($this->w-1-$y,$step>0?$d:$this->h-1-$d)) continue;
                $limits[$y]=$d;
                $edge=min($edge,$d);
                break;
            }
        }
        $rings=[];
        for ($y=0;$y<$bottom;$y++) {
            if (($limits[$y]??PHP_INT_MAX)>=$edge+$pad) continue;
            $start=$y;
            while (($limits[$y+1]??PHP_INT_MAX)<$edge+$pad) ++$y;
            $radius=(int)round(($y-$start)/2);
            if ($radius<8 || $radius>$pad || ($rings && abs($radius-$rings[0][2])>2)) return [];
            $cx=$step>0?$edge+$radius:$this->h-1-$edge-$radius;
            $cy=$start+$radius;
            // Sample the outline all the way around, allowing for rounding.
            for ($k=0;$k<16;$k++) {
                $angle=$k*M_PI/8;
                for ($r=$radius-2;$r<=$radius+1;$r++) {
                    if ($this->ink($this->w-1-$cy-(int)round($r*sin($angle)),$cx+(int)round($r*cos($angle)))) continue 2;
                }
                return [];
            }
            $rings[]=[$cx,$cy,$radius];
            if (count($rings)>10) return [];
        }
        return $rings;
    }

    private function leaderEnd(int $cx,int $cy,int $r,int $step): ?array {
        $mid=$this->w-1-$cy;
        $start=$cx+($r+4)*$step;
        $tip=null;
        foreach ($this->runs($start,$mid-7,$mid+8,4) as $x) {
            foreach ($this->runs($start+24*$step,$mid-28,$mid+29,4) as $next) {
                $slope=($next-$x)/24;
                if (abs($slope)>.85 || abs($x-4*$slope-$mid)>3) continue;
                $end=$this->follow($x,$start,$slope,$step,4,true);
                if (!$end) continue;
                if ($tip) return null;
                $tip=[$end[1],$this->w-1-(int)round($end[0])];
            }
        }
        return $tip;
    }

    public static function studdedFold(GdImage $image,int $left,int $right,int $top,?array $expected=null): bool {
        $w=imagesx($image);
        $h=imagesy($image);
        if ($w<600 || $h<500 || $w*$h>4000000 || !imageistruecolor($image) ||
            $left<1 || $right>=$w || $left>=$right || $top<250 || $top>=$h) return false;
        $scan=new self($image,$w,$h);
        $tip=$scan->arrow($left,$right,$top);
        // Both tracings must reach the same head, allowing for rounding
        // at its point. A nearby dotted structure is not enough.
        return $tip && (!$expected || hypot($tip[0]-$expected[0],$tip[1]-$expected[1])<=3) && $scan->fold(...$tip);
    }

    // All lines must have a unique nearby tail and lead to distinct heads.
    // The names at those positions were checked against the original page
    // and crop before the written keys became fields.
    public static function pointerTips(GdImage $image,array $lines): ?array {
        $w=imagesx($image);
        $h=imagesy($image);
        if ($w<600 || $h<500 || $w*$h>4000000 || !imageistruecolor($image) ||
            count($lines)<4 || count($lines)>12) return null;
        $scan=new self($image,$w,$h);
        $tips=[];
        foreach ($lines as $i=>$line) {
            $tip=$scan->pointer($lines,$i);
            if (!$tip) return null;
            foreach ($tips as [$x,$y]) if (hypot($x-$tip[0],$y-$tip[1])<24) return null;
            $tips[$i]=$tip;
        }
        return $tips;
    }

    private function pointer(array $lines,int $i): ?array {
        [$left,$right,$top]=$lines[$i];
        $gap=(int)min(.09*$this->h,.34*($right-$left));
        $pad=(int)min(.055*$this->w,.14*($right-$left));
        $found=null;
        $attempts=0;
        for ($y=max(1,$top-$gap);$y<=min($this->h-2,$top+$gap);$y++) {
            foreach ($this->runs($y,max(0,$left-$pad),min($this->w,$right+$pad),7) as $x) {
                // The tail must end in white space. At a corner the tail
                // can sit just beyond the writing line rather than above it.
                $distance=hypot(max($left-$x,0,$x-$right),$y-$top);
                if ($distance<5 || $distance>$gap) continue;
                foreach ([-1,1] as $step) {
                    for ($j=(int)$x-4;$j<=$x+4;$j++) if ($this->ink($j,$y-$step)) continue 2;
                    foreach ($this->runs($y+28*$step,(int)$x-62,(int)$x+63,7) as $next) {
                        if (++$attempts>128) return null;
                        $end=$this->follow($x,$y,($next-$x)/28,$step,6);
                        if (!$end || !($tip=$this->pointerHead($end,$step))) continue;
                        foreach ($lines as $k=>[$l,$r,$t]) {
                            if ($k===$i) continue;
                            $other=hypot(max($l-$x,0,$x-$r),$y-$t);
                            if (abs($distance-$other)<12) return null;
                            if ($other<$distance) continue 2;
                        }
                        if ($found) return null;
                        $found=$tip;
                    }
                }
            }
        }
        return $found;
    }

    // The tip may touch a thin outline. Walk back at most six pixels to
    // the last gap, then look for the taper, filled wings and narrow shaft
    // in the pointer's own coordinate system.
    private function pointerHead(array $end,int $step): ?array {
        [$x,$y,$slope,$length]=$end;
        $norm=hypot(1,$slope);
        if ($length*$norm<120) return null;
        $dx=-$slope/$norm;
        $dy=-$step/$norm;
        for ($offset=0;$offset<=6;$offset++) {
            $u=$x+$dx*$offset;
            $v=$y+$dy*$offset;
            $hit=fn($d,$r)=>$this->ink((int)round($u+$dx*$d-$dy*$r),(int)round($v+$dy*$d+$dx*$r));
            if ($hit(-2,0)) continue;
            foreach ([1,.8,1.2] as $scale) {
                foreach ([-$scale,$scale] as $side) {
                    if ($hit(2*$scale,4*$side) || !$hit(7*$scale,2*$side) || !$hit(11*$scale,4*$side) ||
                        $hit(9*$scale,8*$side) || $hit(24*$scale,4*$side)) continue 2;
                }
                for ($d=2;$d<=24;$d++) if (!$hit($d*$scale,0)) continue 2;
                return [$u,$v];
            }
        }
        return null;
    }

    private function ink(int $x,int $y): bool {
        if ($x<0 || $x>=$this->w || $y<0 || $y>=$this->h) return false;
        $c=imagecolorat($this->image,$x,$y);
        return ($c>>24)<16 && max(($c>>16)&255,($c>>8)&255,$c&255)<150;
    }

    // Centers of narrow strokes with white space on both sides.
    private function runs(int $y,int $left,int $right,int $maxWidth=5): Generator {
        for ($x=$left;$x<$right;$x++) {
            if (!$this->ink($x,$y)) continue;
            $l=$x;
            while ($x<$right && $this->ink($x,$y)) $x++;
            if ($x-$l<=$maxWidth && $l>$left && $x<$right) yield ($l+$x-1)/2;
        }
    }

    // The lower endpoint must actually terminate above this writing
    // line. Follow the shaft in its own direction, even across the cell
    // outline. A second candidate means the intended pointer is unclear.
    private function arrow(int $left,int $right,int $top): ?array {
        $found=null;
        $attempts=0;
        for ($y=$top-6;$y>=$top-min(80,$this->h*.055);$y--) {
            foreach ($this->runs($y,$left,$right) as $x) {
                for ($u=(int)$x-3;$u<=$x+3;$u++) if ($this->ink($u,$y+1)) continue 2;
                foreach ($this->runs($y-96,(int)$x-120,(int)$x+120) as $above) {
                    if (++$attempts>48) return null;
                    $end=$this->follow($x,$y,($above-$x)/96,-1,5);
                    if (!$end || $end[3]<150 || $end[1]<=100) continue;
                    $tip=[(int)round($end[0]),$end[1]];
                    if (!$this->head($tip[0],$tip[1],$end[2])) continue;
                    if ($found) return null;
                    $found=$tip;
                }
            }
        }
        return $found;
    }

    private function follow(float $x,int $y,float $slope,int $step,int $maxWidth,bool $leader=false): ?array {
        $n=$t=$xx=$tt=$tx=0;
        $solid=0;
        $limit=min(1000,$step===1?$this->h-1-$y:$y);
        for ($d=1;$d<$limit;$d++) {
            $mid=(int)round($x+$slope*$d);
            $row=$y+$step*$d;
            if (!$this->ink($mid,$row)) {
                if ($this->ink($mid-1,$row)) --$mid;
                elseif ($this->ink($mid+1,$row)) ++$mid;
                else {
                    if ($d<($leader?36:70) || $n<.72*$d) return null;
                    return [$x+$slope*($d-1),$row-$step,$slope,$d];
                }
            }
            $a=$b=$mid;
            while ($a>$mid-$maxWidth && $this->ink($a-1,$row)) $a--;
            while ($b<$mid+$maxWidth && $this->ink($b+1,$row)) $b++;
            // A thin leader can terminate on a dark filled shape. Center
            // its detail at first contact, not the far edge of the shape.
            if ($leader) {
                $solid=$b-$a>=2*$maxWidth?$solid+1:0;
                if ($solid===8 && $d>=43 && $n>=.72*($d-7))
                    return [$x+$slope*($d-7),$row-7*$step,$slope,$d-7];
            }
            // Exclude intersections and the head from the line fit.
            if ($b-$a>=$maxWidth) continue;
            $v=($a+$b)/2;
            $n++;
            $t+=$d;
            $xx+=$v;
            $tt+=$d*$d;
            $tx+=$d*$v;
            if ($n>=16 && $n%8===0) {
                $slope=($n*$tx-$t*$xx)/($n*$tt-$t*$t);
                $x=($xx-$slope*$t)/$n;
            }
        }
        return null;
    }

    // A filled, tapering head, with a thin shaft behind it and a gap
    // beyond the point. Reject crossings, ordinary strokes and circles.
    private function head(int $x,int $y,float $slope): bool {
        $c=1/hypot(1,$slope);
        $s=-$slope*$c;
        $hit=fn($d,$r)=>$this->ink((int)round($x+$s*$d-$c*$r),(int)round($y+$c*$d+$s*$r));
        if ($hit(-2,0)) return false;
        foreach ([-1,1] as $side) {
            if ($hit(2,4*$side) || !$hit(7,2*$side) || !$hit(12,4*$side) ||
                $hit(12,9*$side) || $hit(20,4*$side)) return false;
        }
        for ($d=2;$d<=20;$d++) if (!$hit($d,0)) return false;
        return true;
    }

    // Follow a narrow white channel between two continuous black
    // outlines. Measure the width of the ink attached to each edge.
    private function fold(int $x,int $y): bool {
        for ($j=$y-4;$j>=$y-20;$j-=2) {
            for ($i=$x-22;$i<=$x+22;$i++) {
                if (!$this->ink($i,$j) || $this->ink($i+1,$j)) continue;
                $middle=$i+2;
                $start=null;
                $left=$right=[];
                for ($k=$j;$k>$j-68;$k--) {
                    if ($this->ink($middle,$k)) break;
                    $a=$b=$middle;
                    while ($middle-$a<12 && !$this->ink(--$a,$k)) {}
                    while ($b-$middle<12 && !$this->ink(++$b,$k)) {}
                    if ($middle-$a>=12 || $b-$middle>=12 || $b-$a<4 || $b-$a>20) break;
                    if ($k===$j && (hypot(($a+$b)/2-$x,$y-$j)>23 || $b-$a>12)) break;
                    $middle=(int)round(($a+$b)/2);
                    $start??=$middle;
                    $l=$a;
                    $r=$b;
                    while ($a-$l<9 && $this->ink($l-1,$k)) $l--;
                    while ($r-$b<9 && $this->ink($r+1,$k)) $r++;
                    if ($a-$l>7 || $r-$b>7) break;
                    $left[]=$a-$l+1;
                    $right[]=$r-$b+1;
                }
                if (!self::beads($left) || !self::beads($right)) continue;
                // The two contours must close near the tip. Parallel
                // dotted rules and unrelated marks don't form a fold.
                for ($k=$j+1;$k<$y-1;$k++)
                    if ($this->ink($start-1,$k) && $this->ink($start,$k) && $this->ink($start+1,$k) &&
                        !$this->ink($start,$y-1)) return true;
            }
        }
        return false;
    }

    private static function beads(array $widths): bool {
        $last=null;
        $count=0;
        $n=count($widths);
        for ($i=1;$i<$n;$i++) {
            if ($widths[$i]<4 || $widths[$i-1]>=4) continue;
            $end=$i;
            while ($end<$n && $widths[$end]>=4) $end++;
            if ($end===$n || $end-$i<2 || $end-$i>6) continue;
            if ($last===null || $i-$last<6 || $i-$last>12) $count=0;
            $last=$i;
            if (++$count>=5) return true;
        }
        return false;
    }
}
