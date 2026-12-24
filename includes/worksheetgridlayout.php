<?php
require_once __DIR__.'/worksheetgridvisibility.php';
require_once __DIR__.'/worksheetgridtask.php';

// A diagram can be useful with partial lines and nearby labels. Recovering
// graded cells needs a much stronger claim: the ENTIRE page has one lattice,
// every ruling survives the render, and all remaining ink is accounted for.
final class StemStudioGridLayout {
    // Separate ruled strokes from light paper. Never turn the bounds of an
    // arbitrary path, open polygon, dash, or clipping region into a border.
    private static function edges(array $paths): ?array {
        $horizontal=$vertical=$paper=[];
        $count=0;
        foreach ($paths as $path) {
            if (array_diff_key($path,array_flip(['d','stroke','fill','lineWidth','cap','join','rule']))) return null;
            $d=$path['d'];
            if ($path['fill']!==null) {
                if ($path['stroke']!==null || count($d)<5 || count($d)>6 ||
                    array_column(array_slice($d,0,5),0)!==['M','L','L','L','Z'] ||
                    (isset($d[5]) && $d[5]!==$d[0])) return null;
                $xs=array_column($d,1);
                $ys=array_column($d,2);
                for ($i=0;$i<4;$i++) {
                    $j=($i+1)%4;
                    if (($xs[$i]===$xs[$j])===($ys[$i]===$ys[$j]) ||
                        ($xs[$i]===$xs[($i+2)%4] || $ys[$i]===$ys[($i+2)%4])) return null;
                }
                if (min(array_map('hexdec',str_split(substr($path['fill'],1),2)))<220) return null;
                $paper[]=[min($xs),min($ys),max($xs),max($ys)];
                continue;
            }
            if (!$path['stroke'] || $path['lineWidth']<.7 || $path['lineWidth']>5) return null;
            $point=null;
            foreach ($d as $command) {
                if ($command[0]==='M') {
                    $point=$start=[$command[1],$command[2]];
                    continue;
                }
                if (!$point || !in_array($command[0],['L','Z'],true) || ++$count>1500) return null;
                [$x,$y]=$point;
                [$u,$v]=$point=$command[0]==='Z'?$start:[$command[1],$command[2]];
                if ($x===$u && $y===$v) continue;
                if ($x===$u) $vertical[(int)round($x*100)][]=[min($y,$v),max($y,$v)];
                elseif ($y===$v) $horizontal[(int)round($y*100)][]=[min($x,$u),max($x,$u)];
                else return null;
            }
        }
        ksort($vertical);
        ksort($horizontal);
        return [$vertical,$horizontal,$paper];
    }

    // Join a border made out of touching cell sides. Never bridge a gap.
    private static function spans(array $segments,float $first,float $last): bool {
        sort($segments);
        if (abs($segments[0][0]-$first)>.03) return false;
        $end=$first;
        foreach ($segments as [$a,$b]) {
            if ($a>$end+.03) return false;
            $end=max($end,$b);
        }
        return abs($end-$last)<=.03;
    }

    private static function inside(array $lines,float $a,float $b): ?int {
        foreach ($lines as $i=>$line) {
            if ($line>=$b) return $i && $a>$lines[$i-1]+2 && $b<$line-2?$i-1:null;
        }
        return null;
    }

    private static function axis(array $lines,int $max): bool {
        $last=-16;
        foreach ($lines as $line) {
            if ($line-$last<16 || $line<4 || $line>$max-4) return false;
            $last=$line;
        }
        return true;
    }

    // A stroke in the PDF stream alone cannot prove a visible boundary.
    private static function rule(GdImage $image,bool $vertical,float $at,float $a,float $b): bool {
        $center=(int)floor($at);
        for ($i=(int)ceil($a);$i<(int)floor($b);$i++) {
            for ($j=$center-1;$j<=$center+1;$j++) {
                $rgb=$vertical?imagecolorat($image,$j,$i):imagecolorat($image,$i,$j);
                if (299*($rgb>>16)+587*(($rgb>>8)&255)+114*($rgb&255)<190000) continue 2;
            }
            return false;
        }
        return true;
    }

    // Never mistake a stray minus, decimal, or unrecognized mark for a
    // missing response. Work in a separate mask, leaving the page intact.
    private static function accounted(GdImage $image,array $xs,array $ys,array $words,array $marks): bool {
        $w=imagesx($image);
        $h=imagesy($image);
        $mask=imagecreate($w,$h);
        imagecolorallocate($mask,0,0,0);
        $ink=imagecolorallocate($mask,255,255,255);
        $mark=static function ($a,$b,$c,$d,int $pad) use ($mask,$ink) {
            imagefilledrectangle($mask,(int)floor($a)-$pad,(int)floor($b)-$pad,(int)ceil($c)+$pad,(int)ceil($d)+$pad,$ink);
        };
        foreach ($xs as $x) $mark($x,$ys[0],$x,end($ys),3);
        foreach ($ys as $y) $mark($xs[0],$y,end($xs),$y,3);
        // Poppler's word rectangle uses font metrics. The painted outline
        // (e.g. an ascender in a bold heading) can extend just beyond it.
        foreach ($words as [$a,$b,$c,$d]) {
            $pad=min(6,(int)ceil(($d-$b)/8));
            // A tall ascender may sit above the metric box. Extend only
            // within the word width and never into an adjacent row.
            $top=$b-min(10,ceil(($d-$b)/3));
            foreach ($ys as $y) if ($y<$b) $top=max($top,$y);
            $mark($a,$top,$c,$d,0);
            $mark($a,$b,$c,$d,$pad);
        }
        foreach ($marks as [$a,$y,$b]) $mark($a,$y,$b,$y,3);
        for ($y=0;$y<$h;$y++) for ($x=0;$x<$w;$x++) {
            $p=imagecolorat($image,$x,$y);
            if ($p===0xffffff) continue;
            if (($p>>24)!==0 || ((($p>>16)<216 || (($p>>8)&255)<216 || ($p&255)<216) &&
                !imagecolorat($mask,$x,$y))) return false;
        }
        return true;
    }

    // Compare with the independent layout extractor in actual reading
    // order, including titles, page numbers and split column headings.
    private static function readingOrder(array $words): array {
        usort($words,static fn($a,$b)=>($a[1]+$a[3])<=>($b[1]+$b[3]));
        $lines=[];
        foreach ($words as $word) {
            $mid=($word[1]+$word[3])/2;
            $height=$word[3]-$word[1];
            if (!$lines || $mid-$center>min($height,$size)*.32) {
                $lines[]=[];
                $center=$mid;
                $size=$height;
            }
            $lines[array_key_last($lines)][]=$word;
        }
        return array_map(static function ($line) {
            sort($line);
            return implode(' ',array_column($line,4));
        },$lines);
    }

    // Keep one baseline in a body cell, and order the instructions visually.
    // Bbox extraction can interleave adjacent columns or sort by PDF object.
    private static function lines(array $words,bool $multiple): ?string {
        usort($words,static fn($a,$b)=>($a[1]+$a[3])<=>($b[1]+$b[3]));
        $lines=[];
        $bottom=-1;
        $center=-1;
        foreach ($words as $word) {
            $mid=($word[1]+$word[3])/2;
            if (abs($center-$mid)>2) {
                if ($word[1]<$bottom || (!$multiple && $lines)) return null;
                $lines[]=[];
                $center=$mid;
            }
            $lines[array_key_last($lines)][]=$word;
            $bottom=max($bottom,$word[3]);
        }
        $result=[];
        foreach ($lines as $line) {
            sort($line);
            $right=null;
            foreach ($line as [$x,$y,$u,$v,$text]) {
                if ($right!==null && ($x<$right || $x-$right>2*($v-$y))) return null;
                if ($text==='' || preg_match('/[|\p{C}]/u',$text)) return null;
                $right=$u;
            }
            $result[]=implode(' ',array_column($line,4));
        }
        return implode("\n",$result);
    }

    // The only ruled lines above a table we can discard are unused
    // identification fields and a divider in the page heading. No such
    // marks can sit inside the task, beside an answer or under a prompt.
    private static function instructions(array $intro,array $rules,int $width,?string &$heading): ?string {
        $heading=null;
        $start=null;
        foreach ($intro as $word) {
            if (!preg_match('/^\d{1,4}[.)]$/D',$word[4])) continue;
            // A number at the end of an expression can also take a period.
            // Only a line-leading number can open a task.
            foreach ($intro as $other) {
                if ($other[2]<$word[0] && $other[3]>$word[1] && $other[1]<$word[3]) continue 2;
            }
            if ($start!==null) return null;
            $start=$word;
        }
        if (!$start) return !$rules?self::lines($intro,true):null;
        $task=$title=$identifiers=[];
        $height=$start[3]-$start[1];
        $practice=false;
        foreach ($intro as $word) {
            [$x,$y,$u,$v,$text]=$word;
            if ($v>=$start[1]-$height*.4) $task[]=$word;
            elseif (preg_match('/^(?:name|date|class|period):?$/iD',$text)) $identifiers[]=$word;
            elseif ($text==='Practice' && $x>.65*$width && $v-$y<$height && !$practice) $practice=true;
            else $title[]=$word;
        }
        $used=[];
        foreach ($identifiers as [$x,$y,$u,$v,$text]) {
            $found=false;
            foreach ($rules as $i=>[$a,$at,$b]) {
                if ($a<$u || $a-$u>2*($v-$y) || $at<$y || $at>$v+5 || $b-$a<60) continue;
                if ($found || isset($used[$i])) return null;
                $found=$used[$i]=true;
            }
            if (!$found) return null;
        }
        $divider=false;
        foreach ($rules as $i=>[$a,$y,$b]) {
            if ($y>=$start[1]-$height*.4) return null;
            if (isset($used[$i])) continue;
            if ($divider || !$title || $b-$a<$width*.6 || $y<=max(array_column($title,3))) return null;
            $divider=true;
        }
        if ($title) {
            $heading=self::lines($title,false);
            if (!$heading || count($title)>7 ||
                min(array_map(static fn($w)=>$w[3]-$w[1],$title))<$height*1.15) return null;
        }
        return self::lines($task,true);
    }

    public static function read(GdImage $image,array $words,array $paths): ?array {
        $edges=self::edges($paths);
        if (!$edges) return null;
        [$vertical,$horizontal,$paper]=$edges;
        if (count($vertical)<3 || count($vertical)>STEM_STUDIO_TABLE_MAX_COLUMNS+1 || count($horizontal)<4) return null;
        $xs=array_map(static fn($i)=>$i/100,array_keys($vertical));
        if (!self::axis($xs,imagesx($image))) return null;
        $top=min(array_column(array_merge(...array_values($vertical)),0));
        $ys=$marks=$lead=[];
        foreach ($horizontal as $at=>$segments) {
            if ($at/100<$top-4) {
                foreach ($segments as [$a,$b]) {
                    if ($a<1 || $b>imagesx($image)-1 || $at<200 ||
                        !self::rule($image,false,$at/100,$a,$b)) return null;
                    $lead[]=[$a,$at/100,$b];
                }
            } elseif (self::spans($segments,$xs[0],end($xs))) $ys[]=$at/100;
            else foreach ($segments as [$a,$b]) $marks[]=[$a,$at/100,$b];
        }
        if (count($ys)<4 || count($ys)>42 || !self::axis($ys,imagesy($image))) return null;
        foreach ($paper as [$x,$y,$u,$v]) {
            // Only a uniform heading tint. Shading a body cell or selected
            // columns can determine which blanks the student should fill.
            if ($x!=$xs[0] || $u!=end($xs) || $y!=$ys[0] || $v!=$ys[1]) return null;
        }
        foreach ($vertical as $at=>$segments) {
            if (!self::spans($segments,$ys[0],end($ys)) || !self::rule($image,true,$at/100,$ys[0],end($ys))) return null;
        }
        foreach ($ys as $y) if (!self::rule($image,false,$y,$xs[0],end($xs))) return null;
        $cells=array_fill(0,count($ys)-1,array_fill(0,count($xs)-1,[]));
        $intro=[];
        $footer=[];
        foreach ($words as $word) {
            [$x,$y,$u,$v]=$word;
            if ($v<$ys[0]-4) {
                $intro[]=$word;
                continue;
            }
            if ($y>max(end($ys)+40,.93*imagesy($image)) && $v-$y<28) {
                $footer[]=$word;
                continue;
            }
            $r=self::inside($ys,$y,$v);
            $c=self::inside($xs,$x,$u);
            if ($r===null || $c===null) return null;
            $cells[$r][$c][]=$word;
        }
        // A solitary page number at centre or a small "Page N" at the
        // bottom right. An extra label, score or reference is not a footer.
        if ($footer) {
            $caption=self::lines($footer,false);
            $width=imagesx($image);
            $centered=count($footer)===1 && abs($footer[0][0]+$footer[0][2]-$width)<.04*$width;
            $right=min(array_column($footer,0))>.8*$width;
            if (!(($centered && preg_match('/^[1-9]\d{0,2}$/D',$caption??'')) ||
                ($right && preg_match('/^Page [1-9]\d{0,2}$/iD',$caption??'')))) return null;
        }
        $directions=self::instructions($intro,$lead,imagesx($image),$heading);
        if (!$directions || mb_strlen($directions)>1900) return null;
        $ruled=[];
        foreach ($marks as [$a,$y,$b]) {
            $r=self::inside($ys,$y,$y);
            $c=self::inside($xs,$a,$b);
            if (!$r || $c===null || $cells[$r][$c] || isset($ruled[$r][$c]) ||
                $b-$a<16 || !self::rule($image,false,$y,$a,$b)) return null;
            $ruled[$r][$c]=true;
        }
        $rows=$blanks=$styles=[];
        foreach ($cells as $r=>$row) {
            $given=0;
            foreach ($row as $c=>$box) {
                $value=self::lines($box,!$r);
                if ($value===null || mb_strlen($value)>120) return null;
                if (!$r) $value=str_replace("\n",' ',$value);
                elseif (preg_match('/\d +[.\d]|(?:^| )[-+−.] +\d/u',$value)) return null;
                if ($value==='' || preg_match('/^_{2,}$/D',$value)) {
                    if (!$r) return null;
                    $styles[isset($ruled[$r][$c])?'line':($value===''?'empty':'underscore')]=true;
                    $blanks[]=[$r,$c];
                    $value='___';
                } else {
                    if (str_contains($value,'_')) return null;
                    $given++;
                }
                $rows[$r][$c]=$value;
            }
            if (!$given) return null;
        }
        if (count($blanks)<2 || count($styles)!==1 ||
            ($heading!==null && !stemStudioGridPageTitle($heading,$directions.' '.implode(' ',$rows[0]))) ||
            !self::accounted($image,$xs,$ys,$words,[...$lead,...$marks])) return null;
        return compact('directions','rows','blanks')+['style'=>array_key_first($styles),'lines'=>self::readingOrder($words)];
    }
}
