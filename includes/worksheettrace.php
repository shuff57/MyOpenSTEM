<?php
require_once __DIR__.'/worksheetplotmarks.php';
require_once __DIR__.'/worksheetresponseplan.php';
require_once __DIR__.'/worksheetscalenumber.php';

// A direct reading at a named time (or x-coordinate). No search for a time,
// no inference from wording about rates, differences, estimates or drawing.
// Keep field addresses even when the printed times are out of order.
function stemStudioTraceRequests(array $q): array {
    $layout=$q['responseLayout']??[];
    $parts=($q['type']??null)==='multipart'?($q['parts']??[]):[$q];
    $fields=$layout['fields']??[];
    if (($layout['owner']??0)!==0 || !is_array($parts) || !$parts || count($parts)>12 ||
        !array_is_list($parts) || !is_array($fields) || count($fields)!==count($parts)) return [];
    $stem=stemStudioEvidenceText($q['prompt']??null);
    $use='(?:read|study|use|using|inspect|from|look at|refer to|according to|examine) (?:the )?'.
        '(?:(?:printed|given|provided) )?(?:(?:line|time|time-series) )?(?:graph|chart|plot)';
    if (!preg_match('~\b'.$use.'\b~iu',$stem)) return [];
    $all=$stem;
    foreach ($parts as $part) $all.=' '.stemStudioEvidenceText($part['prompt']??null);
    // "At the 15-second mark" names a time; it is not a request to mark the graph.
    $all=preg_replace('~\bat the \d{1,5}[- ](?:second|minute|hour|day|week|month|year) mark\b~iu','',$all);
    if (preg_match('~\||\b(?:draw|sketch|make|construct|create|add|mark|connect|complete|place|plot the|'.
        'your own|you (?:drew|made|plotted)|if|would|could|might|assume|suppose|unless|estimate|about|'.
        'approximately|round|nearest|predict|compare|both|between|difference|total|change|increase|decrease|'.
        'faster|longer|higher|lower|above|below|more|less|average|slope|rate|interpolate|convert|before|'.
        'each (?:dot|cross|mark)|dot plot|line plot|bar (?:chart|graph)|histogram|pictograph|'.
        'drawn by you|not|without|missing|empty|blank (?:plot|chart|graph)|logarithmic)\b~iu',$all)) return [];
    $measurement='(?:cm|mm|km|m|kg|g|ml|l|°[cf]|[cf]elsius|met(?:er|re)s?|centimet(?:er|re)s?|degrees?)';
    $quantity='(?:value|height|level|position|temperature|pressure|volume|reading|mass|length|distance|'.
        'depth|altitude|concentration|speed|velocity|weight|population|amount|number|y|y-coordinate)';
    $label='(?:(?:what (?:is|was)|read|find|record|give|write|state) )?(?:the )?'.$quantity.
        '(?: of (?:the )?[a-z]+)?(?: \([a-z°]+\)| in '.$measurement.')?';
    $unit='(?:seconds?|secs?|s|minutes?|mins?|hours?|hrs?|h|days?|weeks?|months?|years?)';
    $requests=[];
    foreach ($parts as $i=>$part) {
        if (!in_array($fields[$i]['kind']??'',['value','response'],true) || ($part['type']??null)!=='number' ||
            !in_array($part['tolerance']??'',['','0'],true) ||
            array_intersect_key($part,array_flip(['variants','sigfigs','units','exactUnit','sourceRoundPlaces']))) continue;
        $s=stemStudioEvidenceText($part['prompt']??null);
        if (count($parts)===1) $s=preg_replace('~^.*?\b'.$use.'\b(?: [a-z]\d{0,3}\b)?[,.:]?\s*~iu','',$s);
        $s=trim(preg_replace('~^(?:\([a-z0-9]+\)|[a-z0-9]+[.)])\s*|[:?._ ]+$~iu','',$s));
        $s=preg_replace('~[:? ]*_{2,} *'.$measurement.'$~iuD','',$s);
        $s=str_replace('−','-',$s);
        $time='([+-]?(?:\d{1,12}(?:\.\d{1,12})?|\.\d{1,12}))';
        if (preg_match('~^(?:'.$label.' )?(?:(?:after|at) '.$time.' *'.$unit.'|at the '.$time.'[- ]'.$unit.' mark|'.
            '(?:at )?'.$unit.' '.$time.'|(?:(?:at|when) )?(?:x|t) *= *'.$time.'(?: *'.$unit.')?)'.
            '(?:,? '.$label.')?$~iuD',$s,$m)) {
            // A fractional reading is still a direct request. Keep the
            // exact position for review, never truncate to a nearby tick.
            $position=stemStudioExactDecimal(end($m));
            $requests[$i]=preg_match('/^-?\d{1,5}$/D',$position)?(int)$position:$position;
        }
    }
    return $requests;
}

// Combine adjacent rows of one rule. Require exactly one long, dark axis in
// the lower part of the image, and a perpendicular rule reaching its left end.
function stemStudioTraceFrame(array $rows): ?array {
    $h=count($rows);
    $w=strlen($rows[0]);
    $span=max(125,(int)ceil(.44*$w));
    $left=$right=$top=$base=null;
    $a=$b=$end=null;
    $starts=[];
    for ($y=(int)floor(.54*$h);$y<$h;++$y) {
        if (!preg_match('/#{'.$span.',}/',$rows[$y],$m,PREG_OFFSET_CAPTURE)) continue;
        [$bar,$x]=$m[0];
        if ($x<32 || $x>.32*$w) continue;
        $last=$x+strlen($bar)-1;
        if ($base!==null && ($y!==$b+1 || $y-$base>9 || abs($last-$right)>3)) return null;
        $base??=$y;
        $b=$y;
        $starts[]=$x;
        $left=min($left??$x,$x);
        $right??=$last;
    }
    if ($base===null || $b-$base>9 || $b>$h-22) return null;
    $span=max(96,(int)ceil(.36*$h));
    for ($x=$left;$x<=$left+min(45,(int)floor(.10*$w));++$x) {
        $y=$base-1;
        while ($y>=0 && $rows[$y][$x]==='#') --$y;
        if ($base-$y<$span) continue;
        if ($a!==null && ($x!==$end+1 || abs($y+1-$top)>3)) return null;
        $a??=$x;
        $end=$x;
        $top=$y+1;
    }
    if ($a===null || $end-$a>9 || $top<8) return null;
    // A lower graduation sometimes extends past the axis, one scanline
    // thinner than the baseline. Its two starts must both belong to the
    // same corner. Reject extra spurs, detached segments and stepped bars.
    if (max($starts)-$left>3) {
        if ($a-$left>min(24,.04*$w) || abs(max($starts)-$a)>max(2,$end-$a)) return null;
        $stub=[];
        foreach ($starts as $x) {
            if ($x-$left<=2) $stub[]='t';
            elseif ($x>=$a-2 && $x<=$end+1) $stub[]='a';
            else return null;
        }
        if (!preg_match('/^a*t+a*$/D',implode('',$stub))) return null;
    }
    return [(int)floor(($a+$end)/2),$top,$right,(int)floor(($base+$b)/2),max($end-$a,$b-$base)+2];
}

// Only continuous grid rules with regular spacing are suitable. Use pale
// grid ink as a witness, separate from the strongly printed data series.
function stemStudioTraceGrid(array $rows,array $frame,bool $horizontal): ?array {
    [$x0,$y0,$x1,$y1,$pad]=$frame;
    [$start,$end,$u0,$u1]=$horizontal?[$y0,$y1-$pad,$x0+$pad,$x1]:[$x0+$pad,$x1,$y0,$y1-$pad];
    $ticks=[];
    $last=null;
    for ($i=$start;$i<=$end;++$i) {
        $longest=$n=0;
        for ($u=$u0;$u<=$u1;++$u) {
            $ink=$horizontal?$rows[$i][$u]:$rows[$u][$i];
            $n=$ink==='.'?0:$n+1;
            $longest=max($longest,$n);
        }
        if ($longest<.68*($u1-$u0)) continue;
        if ($last===null || $i!==$last+1) $ticks[]=[$i,$i];
        else $ticks[array_key_last($ticks)][1]=$i;
        $last=$i;
        if (count($ticks)>16) return null;
    }
    $centers=[];
    foreach ($ticks as [$a,$b]) {
        if ($b-$a>4) return null;
        $centers[]=(int)floor(($a+$b)/2);
    }
    if ($horizontal) $centers[]=$y1;
    $n=count($centers);
    if ($n<3) return null;
    $step=(end($centers)-$centers[0])/($n-1);
    if ($step<24 || $centers[0]-$start>$step || $end-end($centers)>$step) return null;
    foreach ($centers as $i=>$p) if (abs($centers[0]+$i*$step-$p)>1.05) return null;
    return $centers;
}

// Trim just the attached tick stubs. Every label must be individually
// legible and in register. Never fill missing numbers from their neighbors.
function stemStudioTraceScale(GdImage $page,array $bounds,array $rows,array $frame,array $ticks,bool $vertical): ?array {
    [$left,$top,$right,$bottom,$pad]=$frame;
    $pitch=(end($ticks)-$ticks[0])/(count($ticks)-1);
    $limit=$vertical?$left-$pad:$bottom+$pad;
    foreach ($ticks as $tick) {
        for ($d=-3;$d<=3;++$d) {
            if ($vertical) {
                $x=$left;
                while ($x>0 && $rows[$tick+$d][$x-1]!=='.') --$x;
                $limit=min($limit,$x);
            } else {
                $y=$bottom;
                while ($y+1<count($rows) && $rows[$y+1][$tick+$d]!=='.') ++$y;
                $limit=max($limit,$y+1);
            }
        }
    }
    if ($vertical) {
        $half=min(60,(int)floor($pitch*.45));
        if ($limit<12 || $limit>320) return null;
    } else {
        $half=min(149,(int)floor($pitch*.44));
        $a=max(0,$ticks[0]-$half);
        $width=end($ticks)+$half-$a;
        $start=$end=null;
        for ($y=$limit;$y<count($rows) && $y<$limit+95;++$y) {
            if (trim(substr($rows[$y],$a,$width),'.')==='') {
                if ($start!==null) break;
                continue;
            }
            $start??=$y;
            $end=$y;
        }
        if ($end===null || $start<$limit+2 || $end+2>=count($rows)) return null;
    }
    $values=[];
    foreach ($ticks as $i=>$tick) {
        [$x,$y,$w,$h]=$vertical ? [0,$tick-$half,$limit,2*$half+1] :
            [$tick-$half,$start-2,2*$half+1,$end-$start+5];
        if ($x<0 || $y<0 || $x+$w>$bounds['width'] || $y+$h>$bounds['height']) return null;
        $box=['x'=>$bounds['x']+$x,'y'=>$bounds['y']+$y,'width'=>$w,'height'=>$h];
        $v=stemStudioScaleNumber($page,$box);
        if ($v===null) return null;
        $ink=stemStudioScaleRun($page,$box);
        $center=$vertical?$y+$ink[0]['y']+($ink[0]['h']-1)/2:
            $x+($ink[0]['x']+end($ink)['x']+end($ink)['w']-1)/2;
        if (abs($center-$tick)>min(9,.15*$pitch)) return null;
        $values[]=$v;
        if ($i===1) {
            $step=$v-$values[0];
            if ($vertical?$step>=0:$step<=0) return null;
        }
        if ($i>1 && $v!==$values[0]+$i*$step) return null;
    }
    return $values;
}

// Require one complete point on each time line. A sloping segment passing
// through a tick is insufficient: each center needs a filled disk, uniform
// size, and an uninterrupted stroke to its neighbor. Account for other ink
// too, including unrelated points and a second series.
function stemStudioTraceMarkers(array $rows,array $frame,array $xs,array $ys): ?array {
    [$left,$top,$right,$bottom,$pad]=$frame;
    $start=$left+$pad;
    $end=$bottom-$pad;
    $max=min(26,(int)floor(.30*min($xs[1]-$xs[0],$ys[1]-$ys[0])));
    $markers=[]; $radius=null;
    foreach ($xs as $i=>$x) {
        $a=$b=null;
        for ($y=$top;$y<=$end;++$y) {
            if ($rows[$y][$x]!=='#') continue;
            if ($b!==null && $y!==$b+1) return null;
            $a??=$y;
            $b=$y;
        }
        if ($a===null) return null;
        $r=($b-$a)/2;
        $mid=($a+$b)/2;
        if ($r<4 || $r>$max || $radius!==null && abs($radius-$r)>1 ||
            $x-$r<=$start || $x+$r>=$right || $a<=$top || $b>=$end) return null;
        $radius??=$r;
        $idx=null;
        foreach ($ys as $j=>$mark) if (abs($mark-$mid)<=1) $idx=$j;
        if ($idx===null) return null;
        $center=$ys[$idx];
        $markers[$i]=$idx;
        for ($dy=(int)(1-$r);$dy<=$r-1;++$dy) {
            $half=(int)floor(sqrt(($r-1)**2-$dy*$dy));
            if (strspn($rows[$center+$dy],'#',$x-$half,2*$half+1)!==2*$half+1) return null;
        }
    }
    $segments=[];
    for ($i=0;$i<count($xs)-1;++$i) {
        $x=$xs[$i]; $y=$ys[$markers[$i]];
        $dx=$xs[$i+1]-$x; $dy=$ys[$markers[$i+1]]-$y;
        $steps=max($dx,abs($dy));
        for ($k=0;$k<=$steps;++$k) {
            if ($rows[$y+(int)round($dy*$k/$steps)][$x+(int)round($dx*$k/$steps)]!=='#') return null;
        }
        $segments[]=[$dx,$dy,($dx*$dx+$dy*$dy)*(.5*$radius+1)**2];
    }
    $r2=($radius+1.8)**2;
    $vertical=$horizontal=[];
    foreach ($xs as $x) for ($d=-2;$d<=2;++$d) $vertical[$x+$d]=true;
    foreach ($ys as $y) for ($d=-2;$d<=2;++$d) $horizontal[$y+$d]=true;
    // Narrow inward tips are part of the y-axis ticks only if the
    // same short rule crosses the axis on *every* visible grid line.
    $tips=[];
    $length=null;
    foreach (array_slice($ys,0,-1) as $mark) {
        $n=0;
        for ($y=max($top,$mark-2);$y<=min($end,$mark+2);++$y) {
            if ($rows[$y][$start]!=='#') continue;
            $x=$left-min(8,$pad+1);
            $width=strspn($rows[$y],'#',$x);
            if ($x+$width<=$start || $x+$width>$start+min($pad,5)) return null;
            $tips[$y]=$x+$width;
            $n=max($n,$x+$width-$start);
        }
        if ($length!==null && $n!==$length) return null;
        $length=$n;
    }
    for ($y=$top;$y<=$end;++$y) {
        $i=0;
        for ($x=$start;$x<=$right;++$x) {
            $v=$rows[$y][$x];
            if ($v==='.' || $x<($tips[$y]??0) ||
                $v==='+' && (isset($vertical[$x]) || isset($horizontal[$y]))) continue;
            while (isset($xs[$i+1]) && $x>$xs[$i+1]) ++$i;
            if (($x-$xs[$i])**2+($y-$ys[$markers[$i]])**2<=$r2) continue;
            if (!isset($segments[$i]) || $x<$xs[$i]) return null;
            if (($x-$xs[$i+1])**2+($y-$ys[$markers[$i+1]])**2<=$r2) continue;
            [$dx,$dy,$limit]=$segments[$i];
            if ((($x-$xs[$i])*$dy-($y-$ys[$markers[$i]])*$dx)**2>$limit) return null;
        }
    }
    return $markers;
}

function stemStudioTraceValues(GdImage $page,array $bounds): ?array {
    foreach (['x','y','width','height'] as $name) if (!is_int($bounds[$name]??null)) return null;
    if (!($rows=stemStudioMarkRows($page,$bounds)) || !($frame=stemStudioTraceFrame($rows)) ||
        !($xs=stemStudioTraceGrid($rows,$frame,false)) || !($ys=stemStudioTraceGrid($rows,$frame,true)) ||
        !($indices=stemStudioTraceMarkers($rows,$frame,$xs,$ys)) ||
        !($xticks=stemStudioTraceScale($page,$bounds,$rows,$frame,$xs,false)) ||
        !($yticks=stemStudioTraceScale($page,$bounds,$rows,$frame,$ys,true))) return null;
    $values=[];
    foreach ($indices as $i=>$j) $values[$xticks[$i]]=$yticks[$j];
    return $values;
}

// Called only after proving the page and crop against their original
// receipts. A successful comparison is never an approval or a replacement.
function stemStudioReviewTrace(array &$q,GdImage $image,array $bounds,array $requests): void {
    if (!$requests || empty($q['worksheetImport']) || !empty($q['approved']) || isset($q['qid']) ||
        $requests!==stemStudioTraceRequests($q)) return;
    $values=stemStudioTraceValues($image,$bounds);
    foreach ($requests as $i=>$x) {
        $key=($q['parts'][$i]??$q)['number']??null;
        $part=$i+1;
        if (!is_int($x) || !isset($values[$x])) {
            stemStudioHoldResponseLayout($q,sprintf(
                _('Check part %d against the original graph. Make sure the two scales and the plotted point are readable before approving.'),$part));
            return;
        }
        if (!is_string($key) || stemStudioExactDecimal($key)!==(string)$values[$x]) {
            stemStudioHoldResponseLayout($q,sprintf(
                _('Check part %d. The answer does not match the plotted point. Check the selected time or x value, the units and the answer order.'),$part));
            return;
        }
    }
}
