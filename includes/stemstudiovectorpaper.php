<?php
// A worksheet may be printed on graph paper. A cut foreground line is
// still an error. Admit only full-sheet ruling behind an actual drawing,
// and keep each visible piece as an independently editable ordinary line.
trait StemStudioPdfGraphPaper {
    private array $paperSize;
    private array $paperAxes=[[],[]];
    private array $paperLines=[];
    private array $paperStyle=[];

    private function paperRule(array &$d,array &$bounds,string $stroke,float $width): bool {
        if (count($d)!==2 || $d[1][0]!=='L' || $width<0.5 || $width>1 ||
            count($this->paths)!==count($this->paperLines) || $this->glyphs) return false;
        $rgb=sscanf($stroke,'#%02x%02x%02x');
        if (min($rgb)<180 || min($rgb)>223 || max($rgb)-min($rgb)>12) return false;
        $axis=$bounds[0]===$bounds[2]?0:1;
        $along=1-$axis;
        $origin=[$this->x,$this->y];
        if ($bounds[$axis]!==$bounds[$axis+2] || abs($bounds[$along]+$origin[$along])>0.02 ||
            abs($bounds[$along+2]+$origin[$along]-$this->paperSize[$along])>0.02) return false;
        $style=[$stroke,$width];
        if (!$this->paperStyle) $this->paperStyle=$style;
        if ($style!==$this->paperStyle || count($this->paperAxes[$axis])>=256) return false;
        // Include the off-crop rules to prove that the pattern runs across
        // the entire page. The raster checks below use only the selected area.
        $pos=$bounds[$axis]+$origin[$axis];
        $this->paperAxes[$axis][]=$pos;
        if ($this->outside([$bounds[0]-0.5,$bounds[1]-0.5,$bounds[2]+0.5,$bounds[3]+0.5])) return false;
        $this->paperLines[]=$axis;
        $length=$axis?$this->width:$this->height;
        $first=$d[0][$along+1]<$d[1][$along+1]?0:1;
        $bounds[$along]=$d[$first][$along+1]=0;
        $bounds[$along+2]=$d[1-$first][$along+1]=$length;
        return true;
    }

    // Reject empty graph paper, even with stray words in the crop. Require
    // an independent dark segment printed where the vector data places it.
    private function paperForeground(): array {
        $segments=[];
        for ($i=count($this->paperLines);$i<count($this->paths);++$i) {
            $p=$this->paths[$i];
            if (!$p['stroke'] || count($p['d'])!==2 || $p['d'][1][0]!=='L' || $p['lineWidth']<1 ||
                isset($p['strokeOpacity']) || isset($p['clip']) || isset($p['dash']) ||
                max(sscanf($p['stroke'],'#%02x%02x%02x'))>128) continue;
            [[,$x,$y],[,$u,$v]]=$p['d'];
            if (hypot($u-$x,$v-$y)<12) continue;
            $hits=0;
            if (($this->pixelBudget-=11)<0) self::limit();
            for ($k=1;$k<12;++$k) {
                $a=(int)floor($x+($u-$x)*$k/12);
                $b=(int)floor($y+($v-$y)*$k/12);
                if ($a<0 || $b<0 || $a>=$this->width || $b>=$this->height) continue;
                $rgb=imagecolorat($this->raster,$a+$this->x,$b+$this->y);
                if (max(($rgb>>16)&255,($rgb>>8)&255,$rgb&255)<=150) ++$hits;
            }
            if ($hits>=9) $segments[]=$p;
        }
        return $segments;
    }

    private function verifyPaper(): void {
        $pitch=null;
        foreach ($this->paperAxes as $axis=>$positions) {
            $last=count($positions)-1;
            if ($last<5 || count(array_keys($this->paperLines,$axis,true))<2) self::unsupported();
            sort($positions,SORT_NUMERIC);
            $pitch??=($positions[$last]-$positions[0])/$last;
            if ($pitch<8 || $pitch>240 || $positions[0]<-0.02 || $positions[0]>$pitch+0.05 ||
                $positions[$last]>$this->paperSize[$axis]+0.02 ||
                $positions[$last]<$this->paperSize[$axis]-$pitch-0.05) self::unsupported();
            foreach ($positions as $i=>$pos) {
                if (abs($pos-$positions[0]-$i*$pitch)>0.05) self::unsupported();
            }
        }
        $segments=$this->paperForeground();
        if (!$segments) self::unsupported();
        $boxes=$this->paintBounds;
        foreach ($this->labels as ['x'=>$x,'y'=>$y,'width'=>$w,'height'=>$h]) {
            $boxes[]=[$x-$w/2,$y-$h/2,$x+$w/2,$y+$h/2];
        }
        foreach ($this->paperLines as $i=>$axis) {
            // Poppler snaps a thin rule to a pixel. Use that pixel's centre
            // only when a single uninterrupted one-pixel stripe is proved.
            $pos=$this->paths[$i]['d'][0][$axis+1];
            $max=$axis?$this->height:$this->width;
            $hit=null;
            for ($j=(int)ceil($pos-1.5);$j<=$pos+0.5;++$j) {
                if ($j<1 || $j>=$max-1 || !$this->printedRule($i,$axis,$j,$boxes,$segments)) continue;
                if ($hit!==null) self::unsupported();
                $hit=$j+0.5;
            }
            if ($hit===null) self::unsupported();
            $this->paths[$i]['d'][0][$axis+1]=$this->paths[$i]['d'][1][$axis+1]=$hit;
        }
    }

    private function printedRule(int $i,int $axis,int $j,array $boxes,array $segments): bool {
        $length=$axis?$this->width:$this->height;
        if (($this->pixelBudget-=3*$length)<0) self::limit();
        // Mark crossings by other rules, foreground drawing and verified
        // words. Everywhere else require matching ink with two white flanks.
        $edges=[];
        $along=1-$axis;
        foreach ($boxes as $k=>$b) {
            if ($i===$k || $j+0.5<$b[$axis]-2 || $j+0.5>$b[$axis+2]+2) continue;
            $l=max(0,(int)floor($b[$along]-2));
            $r=(int)ceil($b[$along+2]+2);
            $edges[$l]=($edges[$l]??0)+1;
            $edges[$r]=($edges[$r]??0)-1;
        }
        [$r,$g,$b]=sscanf($this->paperStyle[0],'#%02x%02x%02x');
        $depth=$clear=0;
        for ($k=0;$k<$length;++$k) {
            $x=$this->x+($axis?$k:$j);
            $y=$this->y+($axis?$j:$k);
            $rgb=imagecolorat($this->raster,$x,$y);
            $dr=(($rgb>>16)&255)-$r;
            $dg=(($rgb>>8)&255)-$g;
            $db=($rgb&255)-$b;
            // An overprint may darken the line but must never interrupt it.
            if (max($dr,$dg,$db)>1) return false;
            $depth+=$edges[$k]??0;
            if ($depth) continue;
            if (min($dr,$dg,$db)<-1) return false;
            foreach ([-1,1] as $step) {
                $side=imagecolorat($this->raster,$x+$step*$along,$y+$step*$axis);
                if (min(($side>>16)&255,($side>>8)&255,$side&255)<253) return false;
            }
            if (!$clear) $first=$k;
            $last=$k;
            ++$clear;
        }
        if ($clear<max(8,0.02*$length)) return false;
        if ($clear>=0.4*$length) return true;
        if ($last-$first<0.8*$length) return false;
        if ($clear>=0.2*$length) return true;
        // A table edge can sit on top of nearly the entire rule. Require
        // both exposed ends and an independently printed line between them.
        foreach ($segments as $segment) {
            [$a,$b]=$segment['d'];
            if ($a[$axis+1]===$b[$axis+1] && abs($a[$axis+1]-$j-0.5)<=$segment['lineWidth']/2 &&
                abs($a[$along+1]-$b[$along+1])>=0.8*$length) return true;
        }
        return false;
    }
}
