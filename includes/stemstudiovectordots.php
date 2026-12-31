<?php
// Some PDF charts paint each filled marker as a black-circle character,
// immediately followed by the same outline as a stroke. Keep that layer
// and its exact path, never substitute a font or estimate a point position.
trait StemStudioPdfDots {
    private ?DOMElement $nextDotStroke=null;
    private array $dotPairs=[];

    // Keep one pending path. Identity checks in stroke() prevent
    // a skipped or clipped object from pairing with a later, similar mark.
    private function dotOutlineAfter(DOMElement $group,?array $clip): ?DOMElement {
        if (!$this->raster || $clip || $group->localName!=='g' || $group->childElementCount!==1) return null;
        $next=$group->nextElementSibling;
        return $next?->localName==='path' ? $next : null;
    }

    // Reserve all verified fills before testing the visibility of *any*
    // label. A label behind a marker must not resurface inside its outline.
    private function printedDots(DOMElement $sheet,array $printed): array {
        $this->nextDotStroke=null;
        $dots=$used=[];
        foreach ($sheet->getElementsByTagName('word') as $index=>$word) {
            $text=trim($word->textContent);
            if (!preg_match('/^●+$/uD',$text)) continue;
            $l=self::num($word->getAttribute('xMin'))*$this->scaleX-$this->x;
            $r=self::num($word->getAttribute('xMax'))*$this->scaleX-$this->x;
            $t=self::num($word->getAttribute('yMin'))*$this->scaleY-$this->y;
            $b=self::num($word->getAttribute('yMax'))*$this->scaleY-$this->y;
            if ($this->outside([$l,$t,$r,$b])) continue;
            if (!$this->raster || ($printed[$index]??null)!==true || ($text!=='●' && $text!=='●●') ||
                $l<0 || $t<0 || $r>$this->width || $b>$this->height || $l>=$r || $t>=$b) self::unsupported();

            $first=null;
            foreach ($this->glyphs as $i=>[$gx,$gy,$ink,$layer,$ref,$clip]) {
                if ($gx<$l-1 || $gx>=$r || $gy<$t-1 || $gy>$b+1) continue;
                if (!isset($this->dotPairs[$i],$this->glyphDefinitions[$ref],$this->paths[$layer]) ||
                    $clip || isset($used[$i])) self::unsupported();
                if (!$first) {
                    if (abs($gx-$l)>0.05) self::unsupported();
                    $first=[$gx,$gy,$ref];
                } elseif ($gx<=$first[0] || abs($gy-$first[1])>0.05 || $ref!==$first[2]) self::unsupported();
                $this->checkDot($this->glyphDefinitions[$ref],$this->paths[$layer],$gx,$gy,$ink,[$l,$t,$r,$b],mb_strlen($text));
                $this->paths[$layer]['fill']=$ink;
                $used[$i]=$dots[$index][$i]=true;
            }
            if (count($dots[$index]??[])!==mb_strlen($text)) self::unsupported();
        }
        return $dots;
    }

    private function checkDot(DOMElement $symbol,array $path,float $gx,float $gy,
            string $ink,array $word,int $count): void {
        if ($path['fill']!==null || $path['stroke']!==$ink || $path['cap']!=='round' || $path['join']!=='round' ||
            isset($path['clip']) || isset($path['strokeOpacity']) || isset($path['dash']) || $path['lineWidth']<1)
            self::unsupported();
        $parent=$symbol->parentNode;
        if ($parent?->localName==='g' && !$parent->hasAttributes()) $parent=$parent->parentNode;
        if ($parent?->localName!=='defs' || $symbol->childElementCount!==1 ||
            trim($symbol->textContent)!=='') self::unsupported();
        foreach ($symbol->attributes as $attr) {
            if ($attr->name!=='id' && !($attr->name==='overflow' && $attr->value==='visible')) self::unsupported();
        }
        $shape=$symbol->firstElementChild;
        if ($shape->localName!=='path' || $shape->hasChildNodes() || strlen($shape->getAttribute('d'))>2048)
            self::unsupported();
        foreach ($shape->attributes as $attr) {
            if ($attr->name!=='d' && !($attr->name==='style' && $attr->value==='stroke:none;')) self::unsupported();
        }

        // Compare every control point after applying the glyph origin.
        // The reader rounds each encoding to 0.01 px. Even a full unit of
        // rounding difference remains inside an opaque stroke >=1 px.
        $shape=$shape->cloneNode(false);
        $x=($gx+$this->x)/$this->scaleX;
        $y=($gy+$this->y)/$this->scaleY;
        $shape->setAttribute('transform',"matrix(1,0,0,1,$x,$y)");
        [$filled,$bounds]=$this->commands($shape);
        $d=$path['d'];
        if (count($d)!==count($filled) || !in_array(implode('',array_column($d,0)),['MCCCCZ','MCCCCZM'],true))
            self::unsupported();
        foreach ($filled as $j=>$cmd) {
            if ($cmd[0]!==$d[$j][0]) self::unsupported();
            for ($k=1;$k<count($cmd);$k++) if (abs($cmd[$k]-$d[$j][$k])>0.010001) self::unsupported();
        }
        foreach ([$filled,$d] as $cmds) {
            if ($cmds[4][5]!==$cmds[0][1] || $cmds[4][6]!==$cmds[0][2] ||
                (isset($cmds[6]) && $cmds[6]!==$cmds[0])) self::unsupported();
        }
        [$l,$t,$r,$b]=$bounds;
        if ($l<$word[0]-0.05 || $t<$word[1]-0.05 || $r>$word[2]+0.05 || $b>$word[3]+0.05)
            self::unsupported();

        // Verify four circular quadrants, including the Bezier handles.
        // These numbers only gate eligibility. Never draw a replacement.
        $cx=($d[0][1]+$d[2][5])/2;
        $cy=($d[0][2]+$d[2][6])/2;
        $u=$d[0][1]-$cx;
        $v=$d[0][2]-$cy;
        $radius=hypot($u,$v);
        if ($radius<2.5 || $radius>12 || $path['lineWidth']>0.8*$radius ||
            $word[3]-$word[1]>4*$radius || $word[2]-$word[0]>3*$count*$radius) self::unsupported();
        $turn=$u*($d[1][6]-$cy)>$v*($d[1][5]-$cx) ? 1 : -1;
        $handle=4/3*tan(M_PI/8);
        for ($j=1;$j<=4;$j++) {
            [$a,$b]=[-$turn*$v,$turn*$u];
            $expected=[$cx+$u+$handle*$a,$cy+$v+$handle*$b,$cx+$a+$handle*$u,$cy+$b+$handle*$v,$cx+$a,$cy+$b];
            foreach ($expected as $k=>$value) if (abs($d[$j][$k+1]-$value)>0.08) self::unsupported();
            [$u,$v]=[$a,$b];
        }

        // The edge-contrast test also accepts an empty ring. Require ink
        // across the centre as independent evidence of a printed fill.
        $this->pixelBudget-=5;
        if ($this->pixelBudget<0) self::limit();
        $rgb=hexdec(substr($ink,1));
        foreach ([[0,0],[1,0],[-1,0],[0,1],[0,-1]] as [$a,$b]) {
            $x=(int)floor($cx+$a*$radius/3);
            $y=(int)floor($cy+$b*$radius/3);
            if ($x<0 || $x>=$this->width || $y<0 || $y>=$this->height) self::unsupported();
            $pixel=imagecolorat($this->raster,$this->x+$x,$this->y+$y);
            foreach ([0,8,16] as $shift) if (abs((($pixel>>$shift)&255)-(($rgb>>$shift)&255))>32) self::unsupported();
        }
    }
}
