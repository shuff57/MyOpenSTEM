<?php
// Structured readers describe printed givens only. The page comparison must
// still confirm the actual render, including each scale and arrow.
function stemStudioScienceLayout(string $text): ?string {
    if (preg_match('/\bnet[\s\p{Z}]+force[\s\p{Z}]+worksheet\b/iu',$text)) return 'blocks';
    if (preg_match('/\bfree[- ]body diagrams?\b/i',$text) && preg_match('/\bnet force\b/i',$text)) return 'forces';
    if (preg_match('/\bgraduated cylinders?\b/i',$text) && preg_match('/\bm[lL]\b/i',$text)) return 'cylinders';
    return null;
}

function stemStudioScienceFields(string $kind): array {
    if ($kind==='blocks') {
        $arrow=['type'=>'object','additionalProperties'=>false,'required'=>['side','inward','label','length'],
            'properties'=>['side'=>['type'=>'string','enum'=>['left','right']],'inward'=>['type'=>'boolean'],
            'label'=>['type'=>'string'],'length'=>['type'=>'integer']]];
        $fields=['arrows'=>['type'=>'array','items'=>$arrow]];
        $instructions=<<<'TASK'
Only numbered questions with one square block and one to four horizontal force arrows. Give one panel per question.
Record every arrow separately from top to bottom on each side. Side means where the printed arrow is located relative to the block.
Set inward true if its arrowhead touches the block, false if it points away. Read each label including units.
Record length as percentage of the longest arrow in this question (100 for longest). Never combine parallel arrows.
TASK;
    } elseif ($kind==='forces') {
        $fields=array_fill_keys(['title','left','right','up','down','caption'],['type'=>'string']);
        $fields['lengths']=['type'=>'array','items'=>['type'=>'integer']];
        $instructions=<<<'TASK'
Only isolated rectangular block diagrams with axis-aligned forces. One row per numbered exercise, keeping all its panels together in reading order. Each panel has title above and caption below (including any printed net force), and left,right,up,down containing the exact arrow labels (including unknowns and units). Use plain text, e.g. Fgrav = 30 N. Use empty strings for absent arrows, titles and captions. Give relative arrow lengths as four integers left,right,up,down normalized to 100 for the longest in the panel, 0 for absent. Never infer missing forces.
TASK;
    } else {
        $fields=array_fill_keys(['first','last','minor','medium','major','level','depth'],['type'=>'number']);
        $fields['title']=['type'=>'string'];
        $instructions=<<<'TASK'
Only upright graduated cylinders measuring mL with a flat or concave liquid boundary and a single uniform scale increasing upwards from zero. One row per complete question in reading order, keeping paired cylinders together. Each panel is one cylinder. Read first and last visible tick values (not first printed number), minor increment, medium interval (0 if absent), major numbered interval and actual liquid level in mL. Measure at the center bottom of a meniscus. Give depth in mL from center to wall, zero if flat. Inspect endpoint marks carefully. Title is a printed identifying letter or empty. Never put an inferred reading in the prompt. Reject uncertain scales, extra markings, convex menisci, nonzero origins or empty cylinders.
TASK;
    }
    $panel=['type'=>'object','additionalProperties'=>false,'required'=>array_keys($fields),'properties'=>$fields];
    return [['type'=>'array','items'=>$panel],$instructions];
}

function stemStudioScienceDrawing(string $kind,array $panels): ?array {
    if (!array_is_list($panels) || !$panels || count($panels)>4) return null;
    if ($kind==='blocks') return stemStudioBlockDrawing($panels);
    $forces=$kind==='forces';
    $w=$forces?480:260;
    $cols=$forces && count($panels)===4?2:count($panels);
    $g=['nodes'=>[],'segments'=>[],'labels'=>[]];
    $line=static function($a,$b,$arrow=false) use (&$g,&$offset) {
        $a[1]+=$offset; $b[1]+=$offset;
        $i=count($g['segments']);
        $g['nodes']["a$i"]=$a;
        $g['nodes']["b$i"]=$b;
        $g['segments'][]=['from'=>"a$i",'to'=>"b$i",'width'=>3,'arrows'=>$arrow?'end':'none'];
    };
    $label=static function($text,$x,$y,$size=21) use (&$g,&$offset) {
        if ($text!=='') $g['labels'][]=['text'=>$text,'at'=>[$x,$y+$offset],'size'=>$size];
    };
    foreach ($panels as $i=>$p) {
        $x=(int)($w*($i%$cols+.5))-($forces?0:31);
        $offset=intdiv($i,$cols)*414;
        if (!is_array($p) || !is_string($p['title']??null) || mb_strlen($p['title'])>25) return null;
        if ($forces) {
            if (!is_string($p['caption']??null) || mb_strlen($p['caption'])>34 ||
                !is_array($p['lengths']??null) || !array_is_list($p['lengths']) || count($p['lengths'])!==4) return null;
            $label($p['title'],$x,28);
            $label($p['caption'],$x,385);
            $box=[[$x-55,145],[$x+55,145],[$x+55,255],[$x-55,255]];
            foreach ($box as $j=>$a) $line($a,$box[($j+1)%4]);
            foreach (['left','right','up','down'] as $j=>$key) {
                $v=$p[$key]??null;
                $n=$p['lengths'][$j];
                if (!is_int($n) || !is_string($v) || mb_strlen($v)>16 || ($n===0)!==($v==='')) return null;
                if (!$n) continue;
                if ($n<10 || $n>100) return null;
                $d=$j%2?1:-1;
                $end=$d*(55+round($n*.85));
                if ($j<2) {
                    $line([$x+$d*55,200],[$x+$end,200],true);
                    $label($v,$x+$d*146,172,18);
                } else {
                    $line([$x,200+$d*55],[$x,200+$end],true);
                    $label($v,$x+101,200+$d*95,18);
                }
            }
            if (max($p['lengths'])!==100) return null;
        } elseif ($kind==='cylinders') {
            $p['depth']??=0;
            foreach (['first','last','minor','medium','major','level','depth'] as $k) {
                if (!is_float($p[$k]??null) && !is_int($p[$k]??null)) return null;
                if (!is_finite($p[$k]) || $p[$k]<0 || $p[$k]>10000) return null;
            }
            $top=$p['last'];
            if ($p['minor']<.01 || $p['major']<$p['minor'] || $p['first']>$p['minor'] ||
                $p['level']<$p['first'] || $p['level']+$p['depth']>$top || $top/$p['minor']>100 || $top/$p['minor']<3 ||
                $top/$p['major']>15 || mb_strlen($p['title'])>3) return null;
            $l=$x-68; $r=$x+68;
            $label('mL',$x,50);
            $label($p['title'],$r+22,45);
            $line([$l,27],[$l,500]); $line([$r,27],[$r,500]);
            $line([$l-12,27],[$r+12,27]); $line([$l,500],[$r,500]);
            $line([$l,500],[$l-14,512]); $line([$r,500],[$r+14,512]);
            $line([$l-14,512],[$r+14,512]);
            $g['nodes']["lo$i"]=[$r,500-420*$p['first']/$top];
            $g['nodes']["hi$i"]=[$r,80];
            $g['scales'][]=['from'=>"lo$i",'to'=>"hi$i",'start'=>$p['first'],'end'=>$top,
                'minor'=>$p['minor'],'medium'=>$p['medium'],'major'=>$p['major'],
                'minor_length'=>22,'medium_length'=>31,'major_length'=>42,'labels'=>'none',
                'side'=>'right','column_offset'=>-136,'width'=>1.8,'level'=>$p['level'],'column_width'=>136,
                'fill'=>'#57d8ea','meniscus'=>$p['depth']?'concave':'flat','meniscus_depth'=>$p['depth']];
            if ($p['first']>0) {
                $y=$g['nodes']["lo$i"][1];
                $names=[];
                foreach ([[$l,$y],[$r,$y],[$r,500],[$l,500]] as $j=>$point) {
                    $names[]=$name="foot{$i}_$j";
                    $g['nodes'][$name]=$point;
                }
                $g['paths'][]=['nodes'=>$names,'fill'=>'#57d8ea','color'=>'#57d8ea','width'=>1];
            }
            for ($j=1;$j*$p['major']<=$top+1e-7;$j++) {
                $v=$j*$p['major'];
                $label((string)$v,$r+61,round(500-420*$v/$top)+6,19);
            }
        } else return null;
    }
    return ['id'=>'geometry-diagram','params'=>['width'=>$w*$cols,'height'=>$forces?(int)ceil(count($panels)/$cols)*414:530,
        'font'=>'Sans','diagram'=>json_encode($g,JSON_THROW_ON_ERROR)]];
}

// A damaged PDF text layer may omit the exercise numbers. Count isolated
// square outlines independently of the reader before taking this shortcut.
function stemStudioBlockCount(string $scan): int {
    $im=@imagecreatefromstring($scan);
    if (!$im || !imageistruecolor($im) || imagesx($im)*imagesy($im)>4000000) return 0;
    $w=imagesx($im);
    $h=imagesy($im);
    $last=[];
    $count=0;
    for ($y=0;$y<$h;$y++) {
        $left=0;
        for ($x=0;$x<=$w;$x++) {
            if ($x<$w && (imagecolorat($im,$x,$y)&255)<160) continue;
            $side=$x-$left;
            if ($side>$w*.035 && $side<$w*.16 && $y+$side+3<$h && $left>2 && $x<$w-2 &&
                $y-($last[$left]??-100)>5) {
                $square=true;
                foreach ([.15,.35,.65,.85] as $fraction) {
                    $row=$y+(int)round($fraction*$side);
                    foreach ([$left,$x-1] as $edge) {
                        for ($dx=-2;$dx<=2;$dx++) if ((imagecolorat($im,$edge+$dx,$row)&255)<160) break;
                        if ($dx>2) $square=false;
                    }
                    $col=$left+(int)round($fraction*$side);
                    for ($dy=-5;$dy<=3;$dy++) if ((imagecolorat($im,$col,$y+$side+$dy)&255)<160) break;
                    if ($dy>3) $square=false;
                }
                if ($square) {
                    $count++;
                    for ($i=-2;$i<=2;$i++) $last[$left+$i]=$y;
                }
            }
            $left=$x+1;
        }
    }
    return $count;
}

function stemStudioBlockDrawing(array $panels): ?array {
    $arrows=$panels[0]['arrows']??null;
    if (count($panels)!==1 || !is_array($arrows) || !array_is_list($arrows) || !$arrows || count($arrows)>4) return null;
    $g=['nodes'=>['a'=>[210,40],'b'=>[330,40],'c'=>[330,160],'d'=>[210,160]],'labels'=>[]];
    foreach (['a'=>'b','b'=>'c','c'=>'d','d'=>'a'] as $a=>$b) $g['segments'][]=['from'=>$a,'to'=>$b,'width'=>3];
    $sides=[];
    foreach ($arrows as $a) {
        if (!in_array($a['side']??null,['left','right'],true) || !is_bool($a['inward']??null) ||
            !is_int($a['length']??null) || $a['length']<10 || $a['length']>100 ||
            !is_string($a['label']??null) || !preg_match('/^\d+(?:\.\d+)?\h*N$/iD',$a['label'])) return null;
        $sides[$a['side']][]=$a;
    }
    if (max(array_column($arrows,'length'))!==100) return null;
    foreach ($sides as $side=>$list) {
        if (count($list)>2) return null;
        $d=$side==='left'?-1:1;
        foreach ($list as $j=>$a) {
            $y=count($list)===1?100:70+60*$j;
            $x=270+60*$d;
            $u=$side.$j;
            $v=$u.'end';
            $g['nodes'][$u]=[$x,$y];
            $g['nodes'][$v]=[$x+$d*$a['length'],$y];
            $g['segments'][]=['from'=>$a['inward']?$v:$u,'to'=>$a['inward']?$u:$v,'arrows'=>'end','width'=>4];
            $g['labels'][]=['at'=>[$x+$d*($a['length']+54),$y],'text'=>$a['label'],'size'=>23];
        }
    }
    return ['id'=>'geometry-diagram','params'=>['width'=>540,'height'=>200,'font'=>'Sans','diagram'=>json_encode($g,JSON_THROW_ON_ERROR)]];
}

// Measure a narrow class of upright, evenly graduated vessels. The model
// still reads the printed units and maximum, and a separate reader checks
// the rendered student version. Return no measurements on ambiguous rows.
function stemStudioCylinderMarks(string $scan,int $expected): array {
    $im=@imagecreatefromstring($scan);
    if (!$im || !imageistruecolor($im) || imagesx($im)*imagesy($im)>4000000) return [];
    $w=imagesx($im);
    $h=imagesy($im);
    $found=[];
    $dark=static function($x,$y) use ($im) {
        $c=imagecolorat($im,$x,$y);
        return ($c&255)<140 && (($c>>8)&255)<140 && (($c>>16)&255)<140;
    };
    for ($x=40;$x<$w;$x++) {
        $top=0;
        for ($y=0;$y<=$h;$y++) {
            if ($y<$h && $dark($x,$y)) continue;
            $start=$top;
            $top=$y+1;
            $height=$y-$start;
            if ($height<140 || $height>$h*.75) continue;
            $ticks=[];
            for ($r=$start+6;$r<$y-4;$r++) {
                $n=0;
                while ($n<40 && $dark($x-1-$n,$r)) $n++;
                if ($n<8) continue;
                $key=array_key_last($ticks);
                if ($key!==null && $r-$key<4) $ticks[$key]=max($ticks[$key],$n);
                else $ticks[$r]=$n;
            }
            $count=count($ticks);
            if ($count<5 || $count>100) continue;
            $dy=(array_key_last($ticks)-array_key_first($ticks))/($count-1);
            $zero=array_key_last($ticks)+$dy;
            if (abs($zero-$y)>$dy*.5) continue;
            foreach (array_keys($ticks) as $k=>$r) if (abs($zero-($count-$k)*$dy-$r)>2) continue 2;
            $major=$medium=0;
            foreach (array_values($ticks) as $k=>$n) {
                if ($k && !$major && $n>=max($ticks)-2) $major=$k;
                if ($k && !$medium && $n>min($ticks)+2 && $n<max($ticks)-2) $medium=$k;
            }
            if (!$major || $count%$major || max($ticks)-min($ticks)<5) continue;
            foreach (array_values($ticks) as $k=>$n) {
                $type=$n>=max($ticks)-2?3:($n>min($ticks)+2?2:1);
                if ($type!==($k%$major===0?3:($medium && $k%$medium===0?2:1))) continue 2;
            }
            $level=null;
            for ($r=$start;$r<$y-4;$r++) {
                $c=imagecolorat($im,$x-25,$r);
                if (($c&255)-(($c>>16)&255)>100 && (($c>>8)&255)-(($c>>16)&255)>100) {
                    $v=($zero-$r)/$dy;
                    if (abs(round($v)-$v)<.21 && $v>0 && $v<=$count) $level=(int)round($v);
                    break;
                }
            }
            if (!$level) continue;
            $found[]=['right'=>$x,'base'=>$y,'top'=>$start,'ticks'=>$count,'perMajor'=>$major,'perMedium'=>$medium,'levelTick'=>$level];
            $x+=3;
            break;
        }
    }
    if (count($found)!==$expected) return [];
    usort($found,fn($a,$b)=>$a['base']<=>$b['base']);
    $out=[];
    while ($found) {
        $base=$found[0]['base'];
        $row=[];
        while ($found && $found[0]['base']-$base<$h*.07) $row[]=array_shift($found);
        usort($row,fn($a,$b)=>$a['right']<=>$b['right']);
        array_push($out,...$row);
    }
    return $out;
}

function stemStudioMeasuredCylinder(array $p,array $m): ?array {
    foreach (['last','depth'] as $key) {
        if ((!is_int($p[$key]??null) && !is_float($p[$key]??null)) || !is_finite($p[$key])) return null;
    }
    if ($p['last']<=0 || $p['depth']<0 || $p['depth']>1 || !is_string($p['title']??null) ||
        !preg_match('/^[A-Za-z]?$/D',$p['title'])) return null;
    $step=$p['last']/$m['ticks'];
    return ['first'=>$step,'last'=>$p['last'],'minor'=>$step,'medium'=>$m['perMedium']*$step,
        'major'=>$m['perMajor']*$step,'level'=>$m['levelTick']*$step,'title'=>$p['title'],'depth'=>$p['depth']*$step];
}

// The two visual counts must also agree with the independently measured
// graduations and the actual level requested from the renderer.
function stemStudioCylinderReviewMatches(array $row,array $marks,array $panels): bool {
    $expected=[0,count($marks)];
    $values=$row['sourceReadings']??[];
    if (count($values)!==count($marks) || count($panels)!==count($marks)) return false;
    foreach ($marks as $j=>$m) {
        if (abs($values[$j]-$panels[$j]['level'])>1e-6) return false;
        $n=$m['ticks'];
        $major=intdiv($n,$m['perMajor']);
        $medium=$m['perMedium']?intdiv($n,$m['perMedium'])-$major:0;
        array_push($expected,$n-$major-$medium,$medium,$major,1,3);
    }
    return $expected===($row['sourceCounts']??null);
}

// Observe the actual output PNG independently. Sample the outer scale in
// diagram units, away from the wall and the numerals. Menisci stay inside.
function stemStudioRenderedCylinders(string $path,array $marks): bool {
    $im=@imagecreatefrompng($path);
    if (!$im || !$marks) return false;
    $sx=imagesx($im)/(260*count($marks));
    $sy=imagesy($im)/530;
    if ($sx<.8 || $sy<.8 || abs($sx-$sy)>.02) return false;
    foreach ($marks as $i=>$m) {
        $center=(int)round((99+260*$i)*$sx);
        $pos=(int)round((99+260*$i+72)*$sx);
        $ticks=[];
        $level=null;
        for ($y=(int)(70*$sy);$y<495*$sy;$y++) {
            $color=imagecolorat($im,$center,$y);
            if ($level===null && ($color&255)-(($color>>16)&255)>85) $level=$y/$sy;
            $w=0;
            while ($w<44*$sx && (imagecolorat($im,$pos+$w,$y)&255)<145) $w++;
            if ($w<12*$sx) continue;
            $key=array_key_last($ticks);
            if ($key!==null && $y-$key<3*$sy) $ticks[$key]=max($ticks[$key],$w/$sx);
            else $ticks[$y]=$w/$sx;
        }
        $n=count($ticks);
        if ($n!==$m['ticks'] || $level===null || abs((500-$level)*$n/420-$m['levelTick'])>.31) return false;
        foreach (array_keys($ticks) as $j=>$y) {
            $index=$n-$j;
            $length=$index%$m['perMajor']===0?42:($m['perMedium'] && $index%$m['perMedium']===0?31:22);
            if (abs($y/$sy-(500-420*$index/$n))>2 || abs($ticks[$y]+4-$length)>2.5) return false;
        }
    }
    return true;
}
