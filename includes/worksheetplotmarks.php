<?php
require_once __DIR__.'/worksheetreferences.php';

// This is negative evidence only. A bare scale can be intentional, and the
// absence of an arrow need not mean a relationship was intended. Require a
// reading task that positively depends on printed marks, never a drawing task.
function stemStudioPrintedMarkDemand(array $q): string {
    $layout=$q['responseLayout']??[];
    $fields=$layout['fields']??[];
    if (!is_array($fields) || !$fields || ($layout['owner']??0)!==0) return '';
    $kinds=array_column($fields,'kind');
    if (array_diff($kinds,['value','label','response'])) return '';
    $text=stemStudioEvidenceText($q['prompt']??null);
    foreach ($q['parts']??[] as $p) $text.=' '.stemStudioEvidenceText($p['prompt']??null);
    // "Name in each blank" describes answer spaces. "A blank chart"
    // describes the diagram. Zero may name one tick on a populated plot.
    $text=preg_replace('~\b(?:for|in|on) (?:each|the) (?:answer )?blank(?=$|[.?!;,])~iu','',$text);
    $text=preg_replace('~\b(?:count|frequency|number of (?:dots|samples|marks)) at zero(?=\s*[:?])~iu','',$text);
    if (preg_match('~\||\b(?:draw|sketch|add|connect|construct|create|fill in|place|your own|you (?:drew|made|plotted)|'.
        'no|zero|none|never|not|without|unless|if|could|might|absent|missing|removed|blank|empty|'.
        'directionless|undirected|bidirectional|compare|both|versus|how many arrows?)\b~iu',$text)) return '';
    $use='\b(?:read|study|use|using|from|look at|refer to|according to|inspect|examine) (?:the )?(?:(?:printed|given|provided) )?';
    $sample='(?:samples?|observations?|measurements?|readings?|records?|data points?|dots?|marks?|cross(?:es)?)';
    if (preg_match('~\b(?:are|is|were|was|can|will|did|does|do) (?:there |the )?(?:at least|any|one or more|arrows?|arrowheads?)\b~iu',$text))
        return '';
    $graph='(?:(?:dot|line) )?(?:graph|plot|chart)';
    if (in_array('value',$kinds,true) && preg_match('~'.$use.$graph.'\b~iu',$text) &&
        preg_match('~\b(?:dot plot|line plot|(?:each|every) (?:dot|cross|mark|x)|dots?|crosses)\b~iu',$text) &&
        preg_match('~\b(?:(?:at least (?:one|1)|one or more) '.$sample.' (?:was |were |is |are )?(?:recorded|plotted|shown|measured|marked)|'.
            '(?:recorded|shows?|plots?|displays?) (?:exactly )?[1-9]\d{0,3} '.$sample.'|'.
            '(?:most common|most frequent) (?:value|measurement|reading|offset|score|height|weight|time|length|distance) *[:?]|'.
            'value (?:occurring|appearing) most often *[:?])(?=\W|$)~iu',$text)) return 'plot';
    if (preg_match('~'.$use.'(?:(?:flow|food|energy) )?(?:diagram|figure|picture|arrows?|web|chain|chart|model)\b~iu',$text) &&
        preg_match('~\b(?:(?:arrows?|arrowheads?) (?:show|give|indicate|mark|represent|point|depict|go|run)s? '.
            '(?:(?:the|a|which|to|from) )?(?:flow|order|direction|path|way|sequence|movement|food|producer|consumer)\b|'.
            '(?:trace|follow|read) (?:the )?(?:direction of (?:the )?)?(?:arrows?|arrowheads?)\b)~iu',$text)) return 'arrows';
    return '';
}

// Keep the native grid. Downsampling can erase the very point or arrowhead
// being checked. Limit the work even for long skinny strips or repeated crops.
// Keep faint pixels distinct so a low-contrast detail can veto a finding.
function stemStudioMarkRows(GdImage $page,array $bounds): ?array {
    ['x'=>$x,'y'=>$y,'width'=>$w,'height'=>$h]=$bounds;
    if (!imageistruecolor($page) || min($w,$h)<48 || max($w,$h)>2600 || $w*$h>2500000 ||
        min($x,$y)<0 || $x+$w>imagesx($page) || $y+$h>imagesy($page)) return null;
    $rows=[];
    for ($i=$y;$i<$y+$h;++$i) {
        $row='';
        for ($j=$x;$j<$x+$w;++$j) {
            $rgb=imagecolorat($page,$j,$i);
            if ($rgb>>24) return null;
            $ink=min($rgb&255,($rgb>>8)&255,($rgb>>16)&255);
            $row.=$ink<=184?'#':($ink<249?'+':'.');
        }
        $rows[]=$row;
    }
    return $rows;
}

// Restrict this to a single long baseline with a regular row of narrow,
// symmetric ticks. Do not assume all axes use the same length or tick pitch.
function stemStudioBarePlot(GdImage $page,array $bounds): bool {
    $rows=stemStudioMarkRows($page,$bounds);
    if (!$rows) return false;
    $long=max(100,(int)ceil(.35*$bounds['width']));
    $top=$end=$left=$right=null;
    foreach ($rows as $y=>$row) {
        if (!preg_match('/#{'.$long.',}/',$row,$m,PREG_OFFSET_CAPTURE)) continue;
        [$rule,$x]=$m[0];
        // Disregard a card rule only if it is near the very edge and
        // crosses nearly the entire picture. It cannot have room for
        // the required ticks there. Keep every pixel in the ink audit.
        if (strlen($rule)>.93*$bounds['width'] && min($y,count($rows)-1-$y)<min(12,.02*count($rows))) continue;
        if ($top===null) {
            $top=$y;
            $left=$x;
            $right=$x+strlen($rule);
        } elseif ($end!==$y || abs($left-$x)>10 || abs($right-$x-strlen($rule))>10) return false;
        $end=$y+1;
    }
    if ($top===null) return false;
    $span=$right-$left;
    $thick=$end-$top;
    $margin=intdiv($span,10);
    if ($thick>min(12,.02*$span) || $top<$margin || $end+$margin>=count($rows)) return false;
    $probe=$rows[$end+intdiv($thick,2)];
    preg_match_all('/#+/',$probe,$matches,PREG_OFFSET_CAPTURE);
    $ticks=$depths=[];
    foreach ($matches[0] as [$stroke,$x]) {
        if ($x<$left || $x>=$right || strlen($stroke)>1.5*$thick) continue;
        $at=$x+intdiv(strlen($stroke),2);
        for ($depth=0;$depth<$margin && $rows[$end+$depth][$at]==='#';++$depth) {}
        if ($depth<$thick || $depth>=$margin/2) return false;
        $ticks[]=$at;
        $depths[]=$depth;
    }
    $count=count($ticks);
    if ($count<5 || $count>60 || max($depths)-min($depths)>$thick || max($ticks)-min($ticks)<.78*$span) return false;
    $pitch=(max($ticks)-min($ticks))/($count-1);
    if ($pitch<max(12,6*$thick)) return false;
    foreach ($ticks as $i=>$x) {
        if (abs($x-$ticks[0]-$i*$pitch)>max(2,.035*$pitch)) return false;
        if ($rows[$top-1][$x]!=='#' || $rows[$top-max(1,$depths[$i]-$thick)][$x]!=='#') return false;
    }
    $depth=max($depths);
    $a=$ticks[0]-$depth;
    $b=$ticks[$count-1]+$depth+1;
    if ($a<0 || $b>$bounds['width']) return false;
    // The first stack is against the scale. Include both outside ticks
    // but exclude the axis caps. Even a faint extra symbol means abstain.
    for ($dy=1;$dy<=min($top,intdiv($span,3));++$dy) {
        $above=substr($rows[$top-$dy],$a,$b-$a);
        if ($dy>$depth+1) {
            if (trim($above,'.')!=='') return false;
        } else {
            $below=substr($rows[$end+min($dy,$depth)-1],$a,$b-$a);
            preg_match_all('/[^.]+/',$above,$segments,PREG_OFFSET_CAPTURE);
            foreach ($segments[0] as [$ink,$pos]) {
                if (strlen($ink)>2*$thick+1) return false;
                if (trim(substr($below,$pos,strlen($ink)),'.')!=='') continue;
                // Resampling can leave a one-pixel halo just beside a tick.
                // Require mirrored ink nearby on both sides of the axis.
                $near=max(0,$pos-2);
                if ($ink!=='+' || !str_contains(substr($below,$near,$pos+3-$near),'#') ||
                    !str_contains(substr($above,$near,$pos+3-$near),'#')) return false;
            }
        }
    }
    return true;
}

// Find a small number of labeled rectangular nodes by opposing horizontal
// rules and matching vertical sides. Reject partial, nested or crowded boxes.
function stemStudioMarkBoxes(array $rows): ?array {
    $rules=[];
    $w=strlen($rows[0]);
    foreach ($rows as $y=>$row) {
        if (!preg_match_all('/#{24,}/',$row,$spans,PREG_OFFSET_CAPTURE)) continue;
        foreach ($spans[0] as [$run,$x]) {
            $right=$x+strlen($run)-1;
            foreach ($rules as $i=>$line) {
                if ($line[3]===$y-1 && abs($line[0]-$x)<=10 && abs($line[1]-$right)<=10) {
                    $rules[$i]=[min($x,$line[0]),max($right,$line[1]),$line[2],$y];
                    continue 2;
                }
            }
            if (count($rules)>=64) return null;
            $rules[]=[$x,$right,$y,$y];
        }
    }
    $boxes=[];
    foreach ($rules as $i=>[$a,$b,$top,$end]) {
        if ($end-$top>8) continue;
        foreach ($rules as $j=>[$c,$d,$start,$bottom]) {
            $height=$bottom-$top+1;
            if ($j<=$i || abs($a-$c)>5 || abs($b-$d)>5 || $bottom-$start>8 ||
                $height<24 || $height>2.5*($b-$a) || $height>500 || $height<.21*($b-$a)) continue;
            $middle=$top+intdiv($height,2);
            $delta=min(24,intdiv($b-$a,4));
            $left=$a;
            while ($left>=0 && $left>=$a-$delta && $rows[$middle][$left]!=='#') --$left;
            $right=$b;
            while ($right<$w && $right<=$b+$delta && $rows[$middle][$right]!=='#') ++$right;
            if ($left<1 || $right>=$w-1 || $left<$a-$delta || $right>$b+$delta) continue;
            $rail=(int)floor(.22*$height);
            $ink=0;
            for ($y=$middle-$rail;$y<=$middle+$rail;++$y) {
                if ($rows[$y][$left]!=='#' || $rows[$y][$right]!=='#') continue 2;
                $ink+=substr_count($rows[$y],'#',$left+9,$right-$left-17);
            }
            if ($ink<10 || $top<=0 || $bottom>=count($rows)-1) continue;
            while ($left>0 && $rows[$middle][$left-1]==='#' && $rows[$middle-$rail][$left-1]==='#' &&
                $rows[$middle+$rail][$left-1]==='#') --$left;
            while ($right<$w-1 && $rows[$middle][$right+1]==='#' && $rows[$middle-$rail][$right+1]==='#' &&
                $rows[$middle+$rail][$right+1]==='#') ++$right;
            if (!$left || $right===$w-1 || $left<$a-$delta || $right>$b+$delta) return null;
            foreach ($boxes as [$x,$y,$bw,$bh]) {
                if ($x<=$right && $left<$x+$bw && $y<=$bottom && $top<$y+$bh) return null;
            }
            $boxes[]=[$left,$top,$right-$left+1,$height];
            if (count($boxes)>8) return null;
            break;
        }
    }
    return count($boxes)>=3?$boxes:null;
}

// Profile one clear gap, looking from the left/top node toward the next
// one. A gap containing unrelated ink, a branch or an open head is unknown.
function stemStudioConnectorMark(array $rows,array $a,array $b,bool $vertical): string {
    $u=(int)$vertical;
    $v=1-$u;
    $start=$a[$u]+$a[$u+2]+1;
    $stop=$b[$u]-2;
    $lo=min($a[$v],$b[$v]);
    $hi=max($a[$v]+$a[$v+2],$b[$v]+$b[$v+2]);
    $gap=$stop-$start+1;
    if ($gap<16 || $gap>800) return 'unknown';
    $profile=[];
    $faint=[];
    for ($j=$start;$j<=$stop;++$j) {
        $slice='';
        if (!$vertical) {
            for ($i=$lo;$i<$hi;++$i) $slice.=$rows[$i][$j];
        } else $slice=substr($rows[$j],$lo,$hi-$lo);
        if (($l=strpos($slice,'#'))===false) {
            if (trim($slice,'.')!=='') $faint[$j]=[strpos($slice,'+'),strrpos($slice,'+')];
            continue;
        }
        $r=strrpos($slice,'#');
        if ($r-$l+1!==substr_count($slice,'#') ||
            strspn($slice,'.')<$l-2 || strlen(rtrim($slice,'.'))>$r+3) return 'unknown';
        $profile[$j]=[$l,$r];
    }
    if (!$profile) return $faint?'unknown':'missing';
    $length=count($profile);
    $first=array_key_first($profile);
    $last=array_key_last($profile);
    if ($last-$first+1!==$length || $length<.62*$gap) return 'unknown';
    $mid=$first+intdiv($length,2);
    [$left,$right]=$profile[$mid];
    $shaft=$right-$left+1;
    $center=($left+$right)/2;
    if ($shaft>8 || $shaft*6>$length || abs($center-($hi-$lo)/2)>.15*($hi-$lo)) return 'unknown';
    foreach ($faint as $j=>[$l,$r]) {
        // Antialiasing at an outline edge or the very end of the line.
        if (($j===$start || $j===$stop) && $l===$r) continue;
        if (min(abs($first-$j),abs($last-$j))>2 || $r-$l>$shaft+1) return 'unknown';
    }
    $leftCenter=array_sum($profile[$first])/2;
    $slope=(array_sum($profile[$last])/2-$leftCenter)/($length-1);
    if (abs($slope)>.10) return 'unknown';
    $widths=[];
    $flat=true;
    foreach ($profile as $j=>[$l,$r]) {
        if (abs(($l+$r)/2-$leftCenter-($j-$first)*$slope)>1.5) return 'unknown';
        $widths[]=$r-$l+1;
        $endpoint=($j===$first || $j===$last);
        if (($l!==$left || $r!==$right) && !($endpoint && $l>=$left && $r<=$right && $r-$l===$shaft-2))
            $flat=false;
    }
    if ($flat) {
        foreach ($faint as $j=>[$l,$r]) {
            if (($j===$start || $j===$stop) && $l===$r) continue;
            if ($l<$left-1 || $r>$right+1) return 'unknown';
        }
        return 'plain';
    }
    // A single filled wedge with a centered tip and long straight shaft.
    // Isolated thick patches, double heads or mere tapering do not suffice.
    $peak=max($widths);
    if ($peak<max(3*$shaft,6)) return 'unknown';
    $index=array_search($peak,$widths,true);
    $reverse=$index<$length/2;
    if ($reverse) $widths=array_reverse($widths);
    $base=array_search($peak,$widths,true);
    if ($base<.58*$length || $base>$length-4 || end($widths)>max($shaft+1,.4*$peak)) return 'unknown';
    for ($i=0;$i<$base-1;++$i) if (abs($widths[$i]-$shaft)>1) return 'unknown';
    for ($i=$base+1;$i<$length;++$i) if ($widths[$i]>$widths[$i-1]+1) return 'unknown';
    return $reverse?'reverse':'forward';
}

// Page pixel boxes are in spatial order. Paths name zero-based endpoints,
// never inferred labels or answers. Decline an ambiguous axis or extra node.
function stemStudioArrowGeometry(GdImage $page,array $bounds): ?array {
    $rows=stemStudioMarkRows($page,$bounds);
    if (!$rows || !($nodes=stemStudioMarkBoxes($rows))) return null;
    $result=null;
    foreach (['x','y'] as $u=>$axis) {
        $v=1-$u;
        $chains=[];
        $boxes=$nodes;
        usort($boxes,static fn($a,$b)=>($a[$v]+$a[$v+2]/2)<=>($b[$v]+$b[$v+2]/2));
        foreach ($boxes as $box) {
            $k=count($chains)-1;
            if ($k>=0) {
                $anchor=$chains[$k][0];
                if (abs($anchor[$v]+$anchor[$v+2]/2-$box[$v]-$box[$v+2]/2)<=.2*min($anchor[$v+2],$box[$v+2])) {
                    $chains[$k][]=$box;
                    continue;
                }
                if (count($chains)>=2 || $anchor[$v]+$anchor[$v+2]>=$box[$v]) continue 2;
            }
            $chains[]=[$box];
        }
        $boxes=$paths=[];
        foreach ($chains as $chain) {
            if (count($chain)<3) continue 2;
            usort($chain,static fn($a,$b)=>$a[$u]<=>$b[$u]);
            foreach ($chain as $i=>$box) {
                if ($i) {
                    $prev=$chain[$i-1];
                    if ($prev[$u]+$prev[$u+2]+16>=$box[$u]) continue 3;
                    $mark=stemStudioConnectorMark($rows,$prev,$box,(bool)$u);
                    $to=count($boxes);
                    $paths[]=['from'=>$to-1,'to'=>$to,'mark'=>$mark];
                }
                $boxes[]=[$box[0]+$bounds['x'],$box[1]+$bounds['y'],$box[2],$box[3]];
            }
        }
        if ($result!==null) return null;
        $result=compact('axis','boxes','paths');
    }
    if ($result && array_intersect(['plain','missing'],array_column($result['paths'],'mark'))) {
        // A straight gap can be empty because the real path bends outside
        // it. Require clear paper everywhere else before claiming absence.
        $clear=static function(array $b) use (&$rows) {
            [$x,$y,$w,$h]=$b;
            for ($j=max(0,$y-2);$j<min(count($rows),$y+$h+2);++$j) {
                $left=max(0,$x-2);
                $size=min(strlen($rows[$j]),$x+$w+2)-$left;
                $rows[$j]=substr_replace($rows[$j],str_repeat('.',$size),$left,$size);
            }
        };
        foreach ($nodes as $node) $clear($node);
        foreach ($result['paths'] as $edge) {
            $a=$result['boxes'][$edge['from']];
            $b=$result['boxes'][$edge['to']];
            $left=min($a[0],$b[0]);
            $top=min($a[1],$b[1]);
            $clear([$left-$bounds['x'],$top-$bounds['y'],max($a[0]+$a[2],$b[0]+$b[2])-$left,
                max($a[1]+$a[3],$b[1]+$b[3])-$top]);
        }
        foreach ($rows as $row) if (trim($row,'.')!=='') return null;
    }
    return $result;
}
