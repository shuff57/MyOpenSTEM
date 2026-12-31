<?php
require_once __DIR__.'/worksheetlabelboxes.php';
require_once __DIR__.'/worksheetscalenumber.php';

// A crop can suggest a grid for teacher review. Its spacing alone cannot
// establish the values on the axes, even when the image is perfectly clean.
function stemStudioPracticeBands(array $counts,?array $dark,int $span): ?array {
    $bands=[];
    foreach ($counts as $i=>$n) {
        if ($n<0.67*$span) continue;
        $last=count($bands)-1;
        if ($last<0 || $bands[$last][1]!==$i-1) $bands[]=[$i,$i];
        else $bands[$last][1]=$i;
    }
    $n=count($bands);
    if ($n<9 || $n>31 || $n%2===0) return null;
    $half=intdiv($n,2);
    $first=array_sum($bands[0])/2;
    $pitch=(array_sum($bands[$n-1])/2-$first)/($n-1);
    if ($pitch<12) return null;
    $line=[];
    foreach ($bands as $j=>[$a,$b]) {
        if ($b-$a>4 || abs(($a+$b)/2-$first-$j*$pitch)>1.5) return null;
        if ($dark!==null) {
            $peak=max(array_slice($dark,$a,$b-$a+1));
            if ($j===$half ? $peak<0.65*$span : $peak>0.2*$span) return null;
        }
        // The one-pixel fringe may carry antialiasing. On black grids
        // distinguish it from the actual rule so a dark tick is visible.
        for ($k=$a-1;$k<=$b+1;$k++) $line[$k]=$dark!==null || ($k>=$a && $k<=$b);
    }
    $center=array_sum($bands[$half])/2;
    $axis=compact('half','pitch','first','center','line');
    if ($dark===null) $axis['bands']=$bands;
    return $axis;
}

function stemStudioPracticeGridBands(GdImage $image): ?array {
    $w=imagesx($image);
    $h=imagesy($image);
    if (min($w,$h)<180 || max($w,$h)>1200) return null;
    $cols=$xDark=array_fill(0,$w,0);
    $rows=$yDark=array_fill(0,$h,0);
    for ($y=0;$y<$h;$y++) for ($x=0;$x<$w;$x++) {
        $rgb=imagecolorat($image,$x,$y);
        $r=$rgb>>16&255;
        $g=$rgb>>8&255;
        $b=$rgb&255;
        if ($rgb>>24 || max($r,$g,$b)-min($r,$g,$b)>10) return null;
        if ($g>=230) continue;
        $cols[$x]++;
        $rows[$y]++;
        if ($g<160) {
            $xDark[$x]++;
            $yDark[$y]++;
        }
    }
    $xs=stemStudioPracticeBands($cols,$xDark,$h);
    $ys=stemStudioPracticeBands($rows,$yDark,$w);
    if (!$xs || !$ys || abs($xs['pitch']-$ys['pitch'])>1.5) return null;
    return [$xs,$ys];
}

function stemStudioPracticeGridSpec(GdImage $image,?array &$geometry=null): ?array {
    $geometry=null;
    $bands=stemStudioPracticeGridBands($image);
    if (!$bands) return null;
    [$xs,$ys]=$bands;
    $w=imagesx($image);
    $h=imagesy($image);
    // Ignore header fragments above the grid. Allow labels beside the
    // axes and arrows at their ends. Reject ink in the open quadrants,
    // including a dark plot directly on top of a light grid line.
    $x0=$xs['center'];
    $y0=$ys['center'];
    $p=max($xs['pitch'],$ys['pitch']);
    // A normal arrowhead on a compact open grid can reach within a
    // quarter square of the last rule. Only the suggestion uses this
    // window. Automatic grading still requires the full stroke proof.
    $arrowInset=$p<25 && stemStudioPracticeOpenExtent($image,[$xs,$ys])!==null ? 0.2 : 0.3;
    $labels=[[],[]];
    for ($y=max(0,(int)($ys['first']-$p));$y<$h;$y++) for ($x=0;$x<$w;$x++) {
        $ink=imagecolorat($image,$x,$y)&255;
        if ($ink>=230) continue;
        $dx=($x-$x0)/$xs['pitch'];
        $dy=($y-$y0)/$ys['pitch'];
        if (abs($x-$x0)<=2 || abs($y-$y0)<=2) continue;
        if ((abs($dx)>$xs['half']+$arrowInset && abs($dy)<1) ||
            (abs($dy)>$ys['half']+$arrowInset && abs($dx)<1)) continue;
        if ($dy>0 && $dy<0.9 && abs($dx-round($dx))<0.47 && round($dx)!=0) {
            if ($ink<160) $labels[0][(int)round($dx)]=true;
        } elseif ($dx<0 && $dx> -0.9 && abs($dy-round($dy))<0.47 && round($dy)!=0) {
            if ($ink<160) $labels[1][(int)round($dy)]=true;
        } elseif ($ink<160 || (!isset($xs['line'][$x]) && !isset($ys['line'][$y]))) return null;
    }
    // Every nonzero tick needs a visible mark in the label area.
    foreach ([$xs,$ys] as $axis=>$bands) {
        for ($i=1;$i<=$bands['half'];$i++)
            if (!isset($labels[$axis][$i],$labels[$axis][-$i])) return null;
    }
    $geometry=[$xs,$ys];
    return stemStudioBlankGridSpec(['allBlankUnitGrids'=>true,'numbered'=>true,
        'xHalf'=>$xs['half'],'yHalf'=>$ys['half']]);
}

// Take matching profiles on opposite sides of the origin, midway between
// ticks. Read the ends from two further rules to distinguish a closed grid
// from lines that merely run through the last visible labels.
function stemStudioPracticeGridProfile(GdImage $image,array $axis,array $cross,bool $vertical): ?array {
    $limit=$vertical?imagesx($image):imagesy($image);
    $pixel=static fn(int $i,int $j)=>(imagecolorat($image,$vertical?$i:$j,$vertical?$j:$i)&255);
    $a=(int)round($cross['center']-2.5*$cross['pitch']);
    $b=(int)round($cross['center']+2.5*$cross['pitch']);
    $profile=[];
    for ($i=0;$i<$limit;$i++) {
        $tone=$pixel($i,$a);
        if ($tone!==$pixel($i,$b) || ($tone<250 && !isset($axis['line'][$i]))) return null;
        $profile[$i]=$tone;
    }
    $ends=[];
    $mid=(int)round($axis['center']+2.5*$axis['pitch']);
    foreach ([-3,3] as $tick) {
        $center=$cross['center']+$tick*$cross['pitch'];
        $best=(int)round($center);
        for ($j=(int)ceil($center-2);$j<=$center+2;$j++)
            if ($pixel($mid,$j)<$pixel($mid,$best)) $best=$j;
        $edge=[];
        for ($i=0;$i<$limit;$i++) if ($pixel($i,$best)<230) $edge[]=$i;
        if (!$edge) return null;
        $ends[]=[$edge[0],end($edge)];
    }
    if ($ends[0]!==$ends[1]) return null;
    [$start,$end]=$ends[0];
    $axisInk=min($profile);
    $center=(int)round($axis['center']);
    if ($axisInk>140 || $axisInk!==$profile[$center]) return null;
    return compact('axisInk','center','start','end','profile');
}

function stemStudioPracticeTickNumber(array $pixels): ?int {
    if (!$pixels) return null;
    $cols=array_column($pixels,0);
    $rows=array_column($pixels,1);
    $left=min($cols);
    $top=min($rows);
    $width=max($cols)-$left+7;
    $height=max($rows)-$top+7;
    $label=imagecreatetruecolor($width,$height);
    imagefill($label,0,0,0xffffff);
    foreach ($pixels as [$x,$y,$tone]) imagesetpixel($label,$x-$left+3,$y-$top+3,$tone*0x010101);
    // The scale reader drops the faintest antialiasing. Require any such
    // residual to touch the label ink so it cannot hide an isolated mark.
    foreach ($pixels as [$x,$y,$tone]) {
        if ($tone<=235) continue;
        $i=$x-$left+3;
        $j=$y-$top+3;
        for ($b=$j-1;$b<=$j+1;$b++) for ($a=$i-1;$a<=$i+1;$a++)
            if ((imagecolorat($label,$a,$b)&255)<=235) continue 3;
        return null;
    }
    return stemStudioScaleNumber($label,['x'=>0,'y'=>0,'width'=>$width,'height'=>$height]);
}

// Reconstruct the blank lattice from measured rules. Compare on the rules
// and axes too, since a plotted segment can follow a rule exactly.
function stemStudioPracticeUnitGrid(GdImage $image,array $geometry): bool {
    [$xs,$ys]=$geometry;
    $x=stemStudioPracticeGridProfile($image,$xs,$ys,true);
    $y=stemStudioPracticeGridProfile($image,$ys,$xs,false);
    if (!$x || !$y || $x['axisInk']!==$y['axisInk']) return false;
    // Some printed grids leave exactly one unnumbered square for the
    // arrows. Check the entire frame and all signed labels separately.
    // Only numbered intersections become selectable student coordinates.
    if ($xs['first']-$x['start']>2) {
        require_once __DIR__.'/worksheetpracticeopen.php';
        return stemStudioPracticeOpenFrame($image,$geometry,$x,$y) &&
            stemStudioPracticeReadTicks($image,$geometry,$x,$y);
    }
    // For a closed grid every final tick must coincide with the border.
    foreach ([[$xs,$x],[$ys,$y]] as [$bands,$profile]) {
        if ($profile['start']<2 || $profile['end']>=count($profile['profile'])-2 ||
            abs($profile['start']-$bands['first'])>2 ||
            abs($profile['end']-($bands['first']+2*$bands['half']*$bands['pitch']))>2) return false;
    }
    $ink=$x['axisInk'];
    $w=imagesx($image);
    $h=imagesy($image);
    $labels=[[],[]];
    foreach ($y['profile'] as $j=>$row) foreach ($x['profile'] as $i=>$column) {
        $rgb=imagecolorat($image,$i,$j);
        $actual=$rgb&255;
        if ($rgb!==$actual*0x010101) return false;
        $horizontal=$i>=$x['start'] && $i<=$x['end']?$row:255;
        $vertical=$j>=$y['start'] && $j<=$y['end']?$column:255;
        $background=min($horizontal,$vertical);
        // At crossings, antialiased axes are drawn over the lighter
        // lattice. Use their measured opacity against white.
        if (($horizontal<255 && abs($j-$y['center'])<=2) ||
            ($vertical<255 && abs($i-$x['center'])<=2)) {
            $background=$ink+(int)round(($horizontal-$ink)*($vertical-$ink)/(255-$ink));
        }
        if (abs($background-$actual)<=5) continue;
        if ($actual>$background || $background<=$ink ||
            $i<2 || $j<2 || $i>=$w-2 || $j>=$h-2) return false;
        $dx=($i-$xs['center'])/$xs['pitch'];
        $dy=($j-$ys['center'])/$ys['pitch'];
        $tx=(int)round($dx);
        $ty=(int)round(-$dy);
        if ($j>$y['center']+2 && $dy<.9 && abs($dx-$tx)<.47 && $tx && abs($tx)<=$xs['half']) {
            $axis=0;
            $tick=$tx;
        } elseif ($i<$x['center']-2 && $dx>-.9 && abs($dy+$ty)<.47 && $ty && abs($ty)<=$ys['half']) {
            $axis=1;
            $tick=$ty;
        } else return false;
        // Undo the contrast lost when a label overlaps a gray rule.
        $strength=min(255,(int)round(255*($background-$actual)/($background-$ink)));
        $labels[$axis][$tick][]=[$i,$j,255-$strength];
    }
    foreach ($geometry as $axis=>$bands) {
        for ($tick=-$bands['half'];$tick<=$bands['half'];$tick++) {
            if ($tick===0) continue;
            if (stemStudioPracticeTickNumber($labels[$axis][$tick]??[])!==$tick) return false;
        }
    }
    return true;
}

// Keep the selectable range separate from the unnumbered extension of
// the printed strokes. Derive it from an immutable source image only.
// Cache the result during normalization, signing, preview and compilation.
function stemStudioPracticeOpenMargin(array $diagram): bool {
    static $frames=[];
    $id=$diagram['originalCrop']['id']??null;
    $params=$diagram['params'];
    if (!$id || $params['xnum']!=='Every line') return false;
    if (!array_key_exists($id,$frames)) {
        $image=stemStudioLabelImage($id);
        if (!$image) return false;
        $frames[$id]=stemStudioPracticeOpenExtent($image);
    }
    return $frames[$id]===[$params['xmax'],$params['ymax']];
}

// Measure only the rule extent. The independent review still has to
// establish scale and absence of marks. Static crops still need full
// pixel verification, including all signed ticks and arrowheads.
function stemStudioPracticeOpenExtent(GdImage $image,?array $geometry=null): ?array {
    $geometry??=stemStudioPracticeGridBands($image);
    if (!$geometry) return null;
    [$xs,$ys]=$geometry;
    foreach ([[$xs,$ys,true],[$ys,$xs,false]] as [$axis,$cross,$vertical]) {
        $profile=stemStudioPracticeGridProfile($image,$axis,$cross,$vertical);
        $pitch=$axis['pitch'];
        $last=$axis['first']+2*$axis['half']*$pitch;
        if (!$profile || $profile['start']<2 || $profile['end']>=count($profile['profile'])-2 ||
            abs($axis['first']-$profile['start']-$pitch)>1.5 ||
            abs($profile['end']-$last-$pitch)>1.5) return null;
    }
    return [$xs['half'],$ys['half']];
}

// A proposed crop sometimes ends at the last label, clipping the rule
// extensions. Expand only clipped sides and only within the same measured
// grid. The expanded region becomes the actual source box before review.
function stemStudioLineCropRow(GdImage $page,array $row): array {
    if (($row['kind']??null)!=='grid' || ($row['owner']??null)!==0 || ($row['parts']??null)!==[] ||
        ($row['responses'][0]['kind']??null)!=='drawing' || !is_string($row['settings']??null) ||
        !is_array($row['box']??null) || !($bounds=stemStudioTaskCropBounds($page,$row['box'])) ||
        max($bounds['width'],$bounds['height'])>1200) return $row;
    $settings=json_decode($row['settings'],true,8);
    if (($settings['numbered']??null)!==true || ($settings['numberEvery']??1)!==1) return $row;
    $image=imagecrop($page,$bounds);
    if (!$image || !($bands=stemStudioPracticeGridBands($image))) return $row;
    $extent=[$settings['xHalf']??null,$settings['yHalf']??null];
    if (array_column($bands,'half')!==$extent) return $row;
    $box=$row['box'];
    foreach ($bands as $axis=>$band) {
        $span=$axis?imagesy($page):imagesx($page);
        $size=$axis?imagesy($image):imagesx($image);
        $margin=$band['pitch']+5;
        $after=$size-1-$band['first']-2*$band['half']*$band['pitch'];
        $box[$axis]=max(0,$box[$axis]-(int)ceil(max(0,$margin-$band['first'])*1000/$span));
        $box[$axis+2]=min(1000,$box[$axis+2]+(int)ceil(max(0,$margin-$after)*1000/$span));
    }
    if ($box===$row['box']) return $row;
    $expanded=imagecrop($page,stemStudioTaskCropBounds($page,$box));
    if ($expanded && stemStudioPracticeOpenExtent($expanded)===$extent) $row['box']=$box;
    return $row;
}

// Before carrying an existing answer check over to a different response
// type, verify its example points against the original printed equation.
// Unrecognized prose stays available to the teacher for review.
function stemStudioPracticeLineReference(string $key,array $family): bool {
    if (strlen($key)>1000) return false;
    $key=trim(str_replace('−','-',$key));
    $scale=$family['subdivisions']??1;
    $value=$scale===2?'([+-]?\d{1,2}(?:\.5)?)':'([+-]?\d{1,2})';
    $point='~\( *'.$value.' *, *'.$value.' *\)~';
    if (preg_match_all($point,$key,$points,PREG_SET_ORDER)<2) return false;
    $text=preg_replace($point,'@',$key);
    if (str_contains($key,'@')) return false;
    ['m'=>$m,'d'=>$d,'b'=>$b]=$family['rows'][0];
    if ($m!==0 && stripos($text,'horizontal')!==false) return false;
    $labeled=false;
    if (preg_match('~^Draw a straight line through @ and @\. Label the y-intercept @\.?$~iD',$text)) {
        // A repeated intercept label is an annotation, not a third point
        // defining the line. Verify it even if the first two points agree.
        [,$x,$y]=array_pop($points);
        if ((float)$x!=0 || (float)$y!==(float)$b) return false;
        $labeled=true;
    } elseif (!preg_match('~^(?:Plot )?@(?:(?:, *|,? and |; *)@)+'.
        '(?:\. Draw a (?:straight|solid|horizontal(?: solid)?) line through them(?:, extending in both directions| with arrows at both ends)?)?\.?$~iD',$text)) return false;
    $seen=[];
    foreach ($points as [,$x,$y]) {
        // The grammar permits only exact halves and bounded integers.
        $x=(int)($scale*(float)$x);
        $y=(int)($scale*(float)$y);
        if (isset($seen[$x]) || abs($x)>$scale*$family['xmax'] || abs($y)>$scale*$family['ymax'] ||
            ($y-$scale*$b)*$d!==$m*$x) return false;
        $seen[$x]=true;
    }
    return !$family['requireIntercept'] || $labeled || isset($seen[0]);
}

// A closed, unnumbered classroom grid can have every rule printed in
// black. Its spacing gives a candidate board, never evidence of the unit.
// Look for the origin and axis labels and reject marks in the working area.
function stemStudioPracticeUnnumberedGrid(GdImage $image,?bool &$axisEnds=null): ?array {
    $axisEnds=false;
    $w=imagesx($image);
    $h=imagesy($image);
    if (min($w,$h)<120 || max($w,$h)>1000) return null;
    $cols=array_fill(0,$w,0);
    $rows=array_fill(0,$h,0);
    for ($y=0;$y<$h;$y++) for ($x=0;$x<$w;$x++) {
        $color=imagecolorat($image,$x,$y);
        if ($color>>24) return null;
        if (($color>>8&255)>=180) continue;
        $cols[$x]++;
        $rows[$y]++;
    }
    $xs=stemStudioPracticeBands($cols,null,$h);
    $ys=stemStudioPracticeBands($rows,null,$w);
    if (!$xs || !$ys || abs($xs['pitch']-$ys['pitch'])>1.5) return null;
    foreach ([[$xs,$ys,$w],[$ys,$xs,$h]] as $horizontal=>[$axis,$cross,$span]) {
        $margin=$span-1-$axis['first']-2*$axis['half']*$axis['pitch'];
        if (min($axis['first'],$margin)<1 || max($axis['first'],$margin)>0.8*$axis['pitch']) return null;
        // Long marks alone are not a grid. Follow every printed rule from
        // one edge of the frame to the other and reject missing segments.
        $end=$cross['bands'][2*$cross['half']][0];
        foreach ($axis['bands'] as [$a,$b]) {
            if ($b-$a>2) return null;
            for ($i=$cross['bands'][0][1];$i<=$end;$i++) {
                for ($j=$a;$j<=$b;$j++) {
                    $pixel=$horizontal?imagecolorat($image,$i,$j):imagecolorat($image,$j,$i);
                    if (($pixel>>8&255)<205) continue 2;
                }
                return null;
            }
        }
    }
    $marks=['origin'=>0,'x'=>0,'y'=>0];
    for ($y=0;$y<$h;$y++) for ($x=0;$x<$w;$x++) {
        $dx=($x-$xs['center'])/$xs['pitch'];
        $dy=($y-$ys['center'])/$ys['pitch'];
        // Ignore scanner/page borders only outside the measured frame.
        if (abs($dx)>$xs['half'] || abs($dy)>$ys['half']) continue;
        $color=imagecolorat($image,$x,$y);
        $r=$color>>16&255;
        $g=$color>>8&255;
        $b=$color&255;
        if (max($r,$g,$b)-min($r,$g,$b)>30) return null;
        if ($g>=203 || !empty($xs['line'][$x]) || !empty($ys['line'][$y])) continue;
        if ($g>=120 && (isset($xs['line'][$x]) || isset($ys['line'][$y]))) continue;
        // Four arrowheads, within one square of the ends of the axes.
        if ((abs($dx)>$xs['half']-0.8 && abs($dy)<0.22) ||
            (abs($dy)>$ys['half']-0.8 && abs($dx)<0.22)) continue;
        if ($dx<0 && $dx>-1 && $dy>0 && $dy<1) $marks['origin']++;
        elseif ($dx>$xs['half']-1 && $dy>0 && $dy<1) $marks['x']++;
        elseif ($dy<1-$ys['half'] && $dx>0 && $dx<1) $marks['y']++;
        else return null;
    }
    $area=$xs['pitch']*$ys['pitch'];
    if (min($marks)<0.035*$area || max($marks)>0.42*$area) return null;
    $axisEnds=stemStudioPracticeAxisEnds($image,$xs,$ys);
    return stemStudioBlankGridSpec(['allBlankUnitGrids'=>true,'numbered'=>false,
        'xHalf'=>$xs['half'],'yHalf'=>$ys['half']]);
}

// Require all four ends to widen on both sides for consecutive pixels
// and then narrow back to the shaft. Small scans can round an entire
// wing to one pixel. At least two ends must still show a visible taper.
function stemStudioPracticeAxisEnds(GdImage $image,array $xs,array $ys): bool {
    $tapered=0;
    foreach ([[$xs,$ys],[$ys,$xs]] as $vertical=>[$along,$across]) {
        [$low,$high]=$across['bands'][$across['half']];
        $pitch=$along['pitch'];
        foreach ([1,-1] as $direction) {
            $edge=$direction===1?$along['bands'][0][1]:$along['bands'][2*$along['half']][0];
            $run=$previous=0;
            $wide=$taper=false;
            for ($d=(int)ceil(.08*$pitch);$d<=.65*$pitch;$d++) {
                $u=$edge+$direction*$d;
                $wings=[];
                foreach ([-1,1] as $side) {
                    for ($r=1;$r<=.22*$pitch;$r++) {
                        $v=($side===-1?$low:$high)+$side*$r;
                        $color=$vertical?imagecolorat($image,$v,$u):imagecolorat($image,$u,$v);
                        if (($color>>8&255)>=170) break;
                    }
                    $wings[]=$r-1;
                }
                $width=array_sum($wings);
                if ($previous && $width>$previous) $taper=true;
                $previous=$width;
                $run=$d>=.16*$pitch && min($wings)>0?$run+1:0;
                if ($run>=2 && $d>=.32*$pitch) $wide=true;
                if ($wide && !$width) break;
            }
            if (!$wide || $width) return false;
            if ($taper) $tapered++;
        }
    }
    return $tapered>=2;
}

// Only a construction with both givens in the text is independent of the
// printed scale. Reading a line, estimating a slope or following a printed
// scale is a different task. The full direction parser runs on the family.
function stemStudioPrintedLineTask(array $item): bool {
    $crop=$item['diagram']??null;
    return ($item['worksheetImport']??null)===true && ($item['type']??null)==='essay' && empty($item['approved']) &&
        !array_intersect(array_keys($item),['linePractice','lineVersions','sourceDetached','missingImage','responseLayout',
            'sourcePointsReview','sketch','compileHold']) &&
        is_array($crop) && count($crop)===2 && is_string($crop['id']??null) && is_string($crop['alt']??null) &&
        is_string($item['prompt']??null) && preg_match('/\b(?:using|given) (?:the )?slope and (?:the )?y[- ]intercept\b/i',$item['prompt']) &&
        in_array($item['sourceWarning']??'',['',_('This image is a source crop. Check for visible answers.')],true);
}

function stemStudioLineConstructionKey(?array $family): ?string {
    if (!$family || !$family['requireIntercept']) return null;
    $pair=stemStudioLineExample($family['rows'][0],$family['ymax']);
    $key='Plot ('.str_replace(';',') and (',$pair).'). Draw a straight line through them.';
    return stemStudioPracticeLineReference($key,$family)?$key:null;
}

function stemStudioPrintedLineKey(array $item): ?string {
    if (!stemStudioPrintedLineTask($item) || !($image=stemStudioLabelImage($item['diagram']['id'])) ||
        !($spec=stemStudioPracticeUnnumberedGrid($image))) return null;
    $item['diagram']=['source'=>$spec['id'],'params'=>$spec['params'],'originalCrop'=>$item['diagram']];
    return stemStudioLineConstructionKey(stemStudioLinearFamily($item));
}

function stemStudioOfferGridReview(array &$item): bool {
    $crop=$item['diagram']??null;
    if (($item['type']??null)!=='essay' || !is_array($crop) || count($crop)!==2 ||
        !is_string($crop['id']??null) || !is_string($crop['alt']??null) ||
        ($item['sourceCheck']['version']??null)!==1 || !is_string($item['sourceCheck']['pageHash']??null) ||
        !preg_match('/^[a-f0-9]{64}$/D',$item['sourceCheck']['pageHash']) || !stemStudioSourceReady($item) ||
        !is_string($item['prompt']??null) || !preg_match('/\b(?:y|slope)\s*=/i',$item['prompt'])) return false;
    $image=stemStudioLabelImage($crop['id']);
    if (!$image) return false;
    $spec=stemStudioPracticeGridSpec($image,$geometry);
    $unnumbered=$spec===null;
    if ($unnumbered && !($spec=stemStudioPracticeUnnumberedGrid($image,$axisEnds))) return false;
    $candidate=$item;
    $candidate['diagram']=['source'=>$spec['id'],'params'=>$spec['params'],'originalCrop'=>$crop,
        'alt'=>_('Blank coordinate grid')];
    $family=stemStudioLinearFamily($candidate);
    if (!$family) return false;
    try {
        $candidate['diagram']['id']=stemStudioRenderFigure($spec);
    } catch (Throwable $error) {
        return false;
    }
    if ($unnumbered) {
        // The student board explicitly defines one unit per square. Transfer
        // the checked construction only when the original page and the blind
        // comparison passed and the proposed points are exactly the ones
        // independently generated for this measured grid.
        if ($axisEnds && stemStudioPrintedLineTask($item) && stemStudioPageConfirmed($item) &&
            ($item['answerCheck']??null)==='blind' && !empty($item['verified']) && !empty($item['answerVerified']) &&
            stemStudioVerifiedArithmetic($item) && ($key=stemStudioLineConstructionKey($family))!==null &&
            ($item['referenceKey']??null)===$key) {
            unset($candidate['sourceWarning']);
        } else {
            stemStudioHoldResponseLayout($candidate,_('The printed axes have no numbers. Compare the original grid and confirm one square is one unit on both axes before approving.'));
        }
        $item=$candidate;
        return true;
    }
    $warning=$item['sourceWarning']??'';
    $pointsOK=is_string($item['referenceKey']??null) && stemStudioPracticeLineReference($item['referenceKey'],$family);
    if (!empty($item['sourceDetached']) ||
        !in_array($warning,['',_('This image is a source crop. Check for visible answers.')],true) ||
        !is_string($item['answerSeal']??null) || !$pointsOK || !stemStudioVerifiedArithmetic($item) ||
        !stemStudioPracticeUnitGrid($image,$geometry)) {
        if (!$pointsOK) stemStudioHoldResponseLayout($candidate,_('Check the reference points against the printed equation.'));
        stemStudioHoldResponseLayout($candidate,_('Compare the original grid before approving. Check that it is blank, the bounds match and each square is one unit on both axes.'));
    } else {
        unset($candidate['sourceWarning']);
    }
    $item=$candidate;
    return true;
}
