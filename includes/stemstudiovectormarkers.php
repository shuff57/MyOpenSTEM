<?php
// An internal part of the PDF reader. Preserve independent paint operations,
// including coincident points. Never flatten an overlapping scatter plot into
// one fill or one stroke. Small series stay separate unless a limit is reached.
trait StemStudioPdfMarkerRuns {
    private int $markerFloor=0;
    private int $markerCount=0;
    private array $markerBounds=[];

    // One axis of a four-cubic dot. Every quarter has its two handles
    // tangent to the circle at the extrema. Allow rounding in a near-circular
    // shape and retain the exact printed positions.
    private static function markerAxis(array $v): ?int {
        $e=abs($v[0])<=.025?3:0;
        $radius=abs($v[$e]);
        if ($radius<1 || $radius>6 || $v[$e+6]!==-$v[$e]) return null;
        foreach ([$e,$e+6] as $k) {
            if (abs($v[($k+3)%12])>.025) return null;
            foreach ([-1,1] as $direction) {
                if ($v[($k+12+$direction)%12]!==$v[$k]) return null;
                $ratio=$v[($k+12+2*$direction)%12]/$v[$k];
                if ($ratio<.45 || $ratio>.65) return null;
            }
        }
        return $e;
    }

    // Store M and the following eleven coordinate pairs. The last cubic
    // returns to M, as does the optional trailing move after a close.
    // Coordinates are rounded to 0.01px. Their midpoints need 0.005px
    // precision for lossless translation in either direction.
    private function markerShape(array $path): ?array {
        $d=$path['d'];
        if (!$path['stroke'] || $path['lineWidth']<.5 || $path['lineWidth']>4 ||
            $path['join']!=='round' || $path['cap']!=='round' || isset($path['dash']) ||
            isset($path['moveClip']) || isset($path['marks']) || isset($path['dx']) || isset($path['dy']) ||
            count($d)<5 || count($d)>7 ||
            !in_array(implode('',array_column($d,0)),['MCCCC','MCCCCZ','MCCCCZM'],true) ||
            $d[4][5]!==$d[0][1] || $d[4][6]!==$d[0][2] || (isset($d[6]) && $d[6]!==$d[0])) return null;
        $xs=$ys=[];
        foreach ($d as $cmd) {
            for ($i=1;$i<count($cmd) && count($xs)<12;$i+=2) {
                $xs[]=$cmd[$i];
                $ys[]=$cmd[$i+1];
            }
        }
        $cx=round((min($xs)+max($xs))/2,3);
        $cy=round((min($ys)+max($ys))/2,3);
        if ($cx<0 || $cy<0 || $cx>$this->width || $cy>$this->height) return null;
        if (isset($path['clip'])) {
            [$l,$t,$w,$h]=$path['clip'];
            if ($cx<$l || $cy<$t || $cx>$l+$w+1e-6 || $cy>$t+$h+1e-6) return null;
        }
        $xs=array_map(static fn($x)=>round($x-$cx,3),$xs);
        $ys=array_map(static fn($y)=>round($y-$cy,3),$ys);
        $ex=self::markerAxis($xs);
        $ey=self::markerAxis($ys);
        if ($ex===null || $ey===null || $ex===$ey ||
            abs(round(abs($xs[$ex])-abs($ys[$ey]),3))>.02) return null;
        return [$cx,$cy,$xs,$ys];
    }

    private static function sameMarkerPaint(array $a,array $b): bool {
        unset($a['marks'],$a['markX'],$a['markY']);
        if (count($a['d'])!==count($b['d'])) return false;
        unset($a['d'],$b['d']);
        return $a===$b;
    }

    // The two offset tables preserve every printed coordinate. Each row
    // of marks is [centre X, centre Y, X profile index, Y profile index].
    // Every instance still paints its fill and stroke in the original order.
    private function addMarker(array &$series,array $source): bool {
        $shape=$this->markerShape($source);
        if (!$shape) return false;
        [$x,$y,$xs,$ys]=$shape;
        if (!$series['marks']) {
            $j=0;
            foreach ($series['d'] as &$cmd) {
                for ($i=1;$i<count($cmd);$i+=2) {
                    $k=$j<12?$j++:0;
                    $cmd[$i]=$xs[$k];
                    $cmd[$i+1]=$ys[$k];
                }
            }
            unset($cmd);
        } else {
            // Compare with the first profile pair in units of 0.005px.
            // Bound the whole family to 0.05px and store each variation.
            for ($i=0;$i<12;$i++) {
                $dx=round(200*($series['markX'][0][$i]-$xs[$i]));
                $dy=round(200*($series['markY'][0][$i]-$ys[$i]));
                if ($dx*$dx+$dy*$dy>100) return false;
            }
        }
        $ix=array_search($xs,$series['markX'],true);
        $iy=array_search($ys,$series['markY'],true);
        if (($ix===false && count($series['markX'])>=64) ||
            ($iy===false && count($series['markY'])>=64)) return false;
        if ($ix===false) {
            $ix=count($series['markX']);
            $series['markX'][]=$xs;
        }
        if ($iy===false) {
            $iy=count($series['markY']);
            $series['markY'][]=$ys;
        }
        $series['marks'][]=[$x,$y,$ix,$iy];
        return true;
    }

    // Only compact the current tail. A glyph's layer is the number of
    // paths before it, so never change a path index across a glyph.
    private function markerRun(array $path,array $radii,array $paint): bool {
        $last=count($this->paths)-1;
        if ($last<$this->markerFloor) return false;
        if (isset($this->paths[$last]['marks'])) {
            if ($this->strokeRadii[$last]!==$radii || !self::sameMarkerPaint($this->paths[$last],$path) ||
                !$this->addMarker($this->paths[$last],$path)) return false;
            if (++$this->markerCount>3600) self::limit();
            $this->markerBounds[$last][]=$paint;
            $box=$this->paintBounds[$last];
            $this->paintBounds[$last]=[min($box[0],$paint[0]),min($box[1],$paint[1]),
                max($box[2],$paint[2]),max($box[3],$paint[3])];
            return true;
        }
        // Prefer ordinary paths below 24 dots. When the next object
        // would exceed a hard budget, allow packing an existing run of 8.
        $full=$last>=399 || $this->commands+count($path['d'])>3000;
        $needed=$full?8:23;
        if ($last-$this->markerFloor+1<$needed || !$this->markerShape($this->paths[$last])) return false;
        $start=$last;
        while ($start>$this->markerFloor && $last-$start<22 &&
            !isset($this->paths[$start-1]['marks']) && $this->strokeRadii[$start-1]===$this->strokeRadii[$last] &&
            self::sameMarkerPaint($this->paths[$start-1],$this->paths[$last])) --$start;
        $n=$last-$start+1;
        if ($n<$needed) return false;
        $series=$this->paths[$start]+['markX'=>[],'markY'=>[],'marks'=>[]];
        for ($i=$start;$i<=$last;$i++) {
            if (!$this->addMarker($series,$this->paths[$i])) return false;
        }
        $added=$this->strokeRadii[$last]===$radii && self::sameMarkerPaint($series,$path) &&
            $this->addMarker($series,$path);
        if (!$added && !$full) return false;
        $this->markerCount+=$n+(int)$added;
        if ($this->markerCount>3600) self::limit();
        $this->commands-=($n-1)*count($series['d']);
        $boxes=array_splice($this->paintBounds,$start);
        if ($added) $boxes[]=$paint;
        $this->markerBounds[$start]=$boxes;
        $this->paintBounds[]=[min(array_column($boxes,0)),min(array_column($boxes,1)),
            max(array_column($boxes,2)),max(array_column($boxes,3))];
        array_splice($this->strokeRadii,$start+1);
        array_splice($this->paths,$start,$n,[$series]);
        return $added;
    }

    // A hollow marker can surround a glyph without touching it. Rebuild
    // only the candidate stroke for the ordinary paint-order check.
    private static function markerCommands(array $series,int $index): array {
        [$x,$y,$ix,$iy]=$series['marks'][$index];
        $d=$series['d'];
        $j=0;
        foreach ($d as &$cmd) {
            for ($i=1;$i<count($cmd);$i+=2) {
                $k=$j<12?$j++:0;
                $cmd[$i]=round($x+$series['markX'][$ix][$k],2);
                $cmd[$i+1]=round($y+$series['markY'][$iy][$k],2);
            }
        }
        return $d;
    }

    // Use each original paint bound to protect later labels and to
    // establish that a light plot shade actually overlaps a mark.
    private function markerTouches(int $i,array $box,bool $interior=false): bool {
        [$l,$t,$r,$b]=$box;
        foreach ($this->markerBounds[$i] as $j=>[$x,$y,$right,$bottom]) {
            if (++$this->checks>200000) self::limit();
            if ($interior) {
                if ($x<$r && $right>$l && $y<$b && $bottom>$t) return true;
            } elseif ($x<=$r && $right>=$l && $y<=$b && $bottom>=$t) {
                if ($this->paths[$i]['fill'] ||
                    $this->strokeCovers($i,$box,self::markerCommands($this->paths[$i],$j))) return true;
            }
        }
        return false;
    }
}
