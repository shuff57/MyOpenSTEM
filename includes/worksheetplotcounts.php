<?php
require_once __DIR__.'/worksheetplotmarks.php';
require_once __DIR__.'/worksheetresponseplan.php';
require_once __DIR__.'/worksheetscalenumber.php';
require_once __DIR__.'/worksheetpaneltag.php';
require_once __DIR__.'/stemstudiostructured.php';

// Reading one signed digit, a subset, an interval or a non-unit pictogram is
// not the same as counting all the observations. Scope each check to its own
// printed field and a single legend. The answer never chooses a plot setting.
function stemStudioPlotRequests(array $q): array {
    $layout=$q['responseLayout']??[];
    $parts=($q['type']??null)==='multipart'?($q['parts']??[]):[$q];
    $fields=$layout['fields']??[];
    if (($layout['owner']??0)!==0 || !is_array($parts) || !$parts || count($parts)>12 ||
        !is_array($fields) || count($fields)!==count($parts)) return [];
    $all=$stem=stemStudioEvidenceText($q['prompt']??null);
    if (count($parts)>1) foreach ($parts as $part) $all.=' '.stemStudioEvidenceText($part['prompt']??null);
    if (!preg_match('~\b(?:read|use|study|inspect|from|look at|using) (?:the )?(?:(?:given|printed) )?(?:(?:dot|line) )?(?:plot|graph|chart)\b~iu',$stem) ||
        preg_match('~\||\b(?:draw|make|create|plot the|you drew|except|excluding|instead|additional|extra|missing|added|'.
            'if|compare|both|between|grouped|weighted|before|after|omitted|only|estimate|approximately|scale factor|legend|key|'.
            'different|remaining|ignore|exclude|subset|groups?|intervals?|thousands?|millions?)\b~iu',$all)) return [];
    $unit='(?:sample|observation|data point|measurement|reading|trial|result|record|day|student|vote|score|item)';
    $legend='~\b(?:each|every|one) (dot|cross|x) (?:represents|stands for|means|is|shows|counts as) (?:1|one) ('.$unit.')(?=[.?!;]|$)~iu';
    if (preg_match_all($legend,$stem,$captured)!==1 ||
        preg_match_all('~\b(?:represents?|stands? for|means?|counts? as|each|every)\b~iu',$all)>2 ||
        preg_match('~\b(?:dots?|cross(?:es)?|x) *(?:=|:|per)\s*\d~iu',$all)) return [];
    $shape=strtolower($captured[1][0])==='dot'?'dot':'cross';
    $noun='(?:'.strtolower($captured[2][0]).'s|'.($shape==='dot'?'dots':'crosses').')';
    $requests=[];
    foreach ($parts as $i=>$part) {
        if (($fields[$i]['kind']??null)!=='value' || ($part['type']??null)!=='number' ||
            !in_array($part['tolerance']??'',['','0'],true) ||
            array_intersect_key($part,array_flip(['variants','sigfigs','units','exactUnit','sourceRoundPlaces'])) ||
            !is_string($part['number']??null) || !preg_match('/^[+-]?(?:0|[1-9]\d{0,6})(?:\.0+)?$/D',$part['number'])) continue;
        $text=stemStudioEvidenceText($part['prompt']??null);
        if (count($parts)===1) {
            $text=rtrim($text,' :?._');
            $text=trim(preg_replace('~^.*[.!?] ~u','',$text));
        }
        $text=trim(preg_replace('~^(?:\([a-z0-9]+\)|[a-z0-9]+[.)])\s*|[:?._ ]+$~iu','',$text));
        if (preg_match('~^(?:(?:(?:what is |find |give |state |write )?(?:the )?(?:total )?number of |'.
            'count (?:all )?(?:the )?|total )'.$noun.'|how many '.$noun.' (?:are there|are shown|were recorded))'.
            '(?: in (?:all|total|the (?:entire |whole )?(?:dot )?(?:plot|graph|chart)))?$~iuD',$text)) $requests[$i]='total';
        elseif (preg_match('~^(?:(?:what is |find |give |state )?(?:the )?(?:most frequent value|mode|value occurring most often)|'.
            '(?:what|which) value (?:occurs|appears) most often)(?: in the (?:dot )?plot)?$~iuD',$text)) $requests[$i]='mode';
    }
    return $requests?[$shape,$requests]:[];
}

// A stricter positive witness than the bare-scale test. Require complete
// margins, exactly one baseline, at least five regular ticks and an
// unobstructed space on either side of every possible stack.
function stemStudioPlotAxis(array $rows): ?array {
    $w=strlen($rows[0]);
    $span=(int)max(120,ceil(.35*$w));
    $a=$b=$top=$end=null;
    foreach ($rows as $y=>$row) {
        if (!preg_match('/#{'.$span.',}/',$row,$m,PREG_OFFSET_CAPTURE)) continue;
        [$rule,$x]=$m[0];
        if ($top===null) {
            $top=$y;
            $a=$x;
            $b=$x+strlen($rule);
        } elseif ($end!==$y || abs($a-$x)>10 || abs($b-$x-strlen($rule))>10) return null;
        $end=$y+1;
    }
    if ($top===null || $a<2 || $b>$w-2 || $top<32 || $end+24>=count($rows)) return null;
    $thick=$end-$top;
    if ($thick<1 || $thick>10) return null;
    preg_match_all('/#+/',$rows[$end+intdiv($thick,2)],$runs,PREG_OFFSET_CAPTURE);
    $ticks=$depths=[];
    foreach ($runs[0] as [$run,$x]) {
        if ($x<$a || $x>=$b || strlen($run)>1.5*$thick) continue;
        $center=$x+intdiv(strlen($run),2);
        for ($d=0;$d<24 && $rows[$end+$d][$center]==='#';++$d) {}
        if ($d<max(3,$thick) || $d>=24 || $rows[$top-1][$center]!=='#') return null;
        $ticks[]=$center;
        $depths[]=$d;
    }
    $n=count($ticks);
    if ($n<5 || $n>40 || max($depths)-min($depths)>1 || max($ticks)-min($ticks)<.78*($b-$a)) return null;
    $pitch=(max($ticks)-min($ticks))/($n-1);
    if ($pitch<max(28,7*$thick)) return null;
    foreach ($ticks as $i=>$x) if (abs($x-$ticks[0]-$i*$pitch)>1.2) return null;
    $depth=max($depths);
    $lane=(int)min(36,floor(.42*$pitch),min($ticks)-$a+2,$b-max($ticks)+2);
    if ($lane<8) return null;
    return compact('ticks','top','end','depth','lane','thick','pitch','a','b');
}

// Heights ascend from the axis. At a cross the two separated arms meet
// at its centre. At a dot the circular boundary must close on both sides.
// A gap, stray ink, an unaligned symbol or a broken outline stops the audit.
function stemStudioPlotSymbols(array $rows,array $axis,string $shape,
        ?GdImage $page=null,array $bounds=[],?string $tag=null): ?array {
    ['ticks'=>$ticks,'top'=>$top,'depth'=>$depth,'lane'=>$lane,'thick'=>$stroke,'pitch'=>$pitch]=$axis;
    $span=$axis['b']-$axis['a'];
    $limit=min($top-1,(int)floor(.30*$span));
    $n=count($ticks);
    // Unexplained marks outside the scale must never disappear from a
    // total. A separate title is admissible only well above the stack area.
    $extent=[];
    for ($j=0;$j<$top-$limit;++$j) if (trim($rows[$j],'.')!=='') $extent[]=$j;
    if ($extent) {
        if (max($extent)-min($extent)>40 || max($extent)+12>=$top-$limit) return null;
        $columns=str_repeat('.',strlen($rows[0]));
        foreach ($extent as $j) for ($x=0;$x<strlen($columns);++$x) {
            if ($rows[$j][$x]==='#') $columns[$x]='#';
        }
        if (preg_match_all('/#+/',$columns,$words)<4 || strrpos($columns,'#')-strpos($columns,'#')<$pitch) {
            // Admit a short code only when all its ink is clear of the
            // stack lanes and it matches the single printed reference.
            if (!$page || !$tag || !preg_match('/^[A-Z][0-9]{1,3}$/D',$tag)) return null;
            $first=strlen($columns);
            $last=0;
            foreach ($extent as $j) {
                $first=min($first,strspn($rows[$j],'.'));
                $last=max($last,strlen(rtrim($rows[$j],'.'))-1);
            }
            if ($first<4 || min($extent)<4 || $last+4>=strlen($columns) ||
                ($last+8>=$axis['a'] && $first-8<=$axis['b'])) return null;
            $box=['x'=>$bounds['x']+$first-3,'y'=>$bounds['y']+min($extent)-3,
                'width'=>$last-$first+7,'height'=>max($extent)-min($extent)+7];
            if (stemStudioPrintedTag($page,$box)!==$tag) return null;
        }
    }
    $stripes=[];
    $diameter=0;
    for ($dy=1;$dy<=$limit;++$dy) {
        $row=$rows[$top-$dy];
        if (trim(substr($row,0,max(0,$axis['a']-8)),'.')!=='' || trim(substr($row,$axis['b']+8),'.')!=='') return null;
        $prev=max(0,$axis['a']-4);
        foreach ($ticks as $idx=>$x) {
            // Allow end caps below the stack zone, away from the first point.
            $half=$lane>20 && $dy<=$depth+2?min($lane,$depth+4):$lane;
            $l=$x-$half;
            $r=$x+$half;
            if ($dy===1 && $l>$prev && $idx && str_contains(substr($row,$prev,$l-$prev),'#')) return null;
            if ($dy>1 && $l>$prev && ($idx || $dy>$depth+2) && trim(substr($row,$prev,$l-$prev),'.')!=='') return null;
            $prev=$r+1;
            $slice=substr($row,$l,$r-$l+1);
            $i=strpos($slice,'#');
            if ($i===false) {
                if (trim($slice,'.')!=='' && ($dy>$depth || strspn($slice,'.')<$half-$stroke ||
                    strlen(rtrim($slice,'.'))>$half+$stroke+1)) $stripes[$idx][$dy]=null;
                continue;
            }
            $j=strrpos($slice,'#');
            if ($dy<=$depth && max($half-$i,$j-$half)<=$stroke/2+1 &&
                ($dy===1 || strspn($slice,'.')>=$half-$stroke && strlen(rtrim($slice,'.'))<=$half+$stroke+1)) continue;
            if ($i===0 || $j===2*$half || abs(($i+$j)/2-$half)>1.01) return null;
            $stripes[$idx][$dy]=substr($slice,$i,$j-$i+1);
            $diameter=max($diameter,$j-$i+1);
        }
        if ($dy>$depth+2 && $prev<$axis['b'] && trim(substr($row,$prev,$axis['b']-$prev),'.')!=='') return null;
    }
    if ($diameter<8 || $diameter>min(48,$pitch*.63)) return null;
    $counts=array_fill(0,$n,0);
    foreach ($stripes as $index=>$lines) {
        $width=[];
        foreach ($lines as $y=>$strip) if ($strip!==null) $width[$y]=strlen($strip);
        if (!$width || abs(max($width)-$diameter)>2 || min(array_keys($width))>$depth+$diameter*.6 ||
            max(array_keys($width))>=$limit-1) return null;
        foreach ($lines as $y=>$strip) if ($strip===null &&
            !isset($width[$y+1]) && !isset($width[$y-1])) return null;
        $groups=[];
        $threshold=$shape==='dot'?.8*$diameter:1;
        foreach ($width as $y=>$value) if ($value>=$threshold) {
            if (!$groups || end($groups)[1]!==$y-1) $groups[]=[$y,$y];
            else $groups[array_key_last($groups)][1]=$y;
        }
        if (!$groups || count($groups)>30) return null;
        $last=null;
        foreach ($groups as [$first,$end]) {
            $center=($first+$end)/2;
            $size=$end-$first+1;
            if ($last!==null && ($center-$last<.85*$diameter || $center-$last>1.6*$diameter)) return null;
            $last=$center;
            if ($shape==='cross') {
                if (abs($size-$diameter)>2) return null;
                foreach (range($first,$end) as $y) {
                    $dy=abs($y-$center);
                    $line=$lines[$y];
                    if (($dy<.09*$diameter && ($width[$y]>.65*$diameter || str_contains($line,'.'))) ||
                        ($dy>.32*$diameter && ($width[$y]<.70*$diameter || !preg_match('/^#+[^#]+#+$/D',$line))) ||
                        abs($width[$y]-min($diameter,2*$dy+.25*$diameter))>max(3,.20*$diameter)) return null;
                }
            } else {
                if ($size<.38*$diameter || $size>.84*$diameter) return null;
                // Rasterization can round the widest row and a stack's
                // vertical centre independently. One circle must fit the
                // whole core, including each shoulder and the filled rim.
                $fits=false;
                $tolerance=max(2.5,.15*$diameter);
                foreach ([$center,$center-.5,$center+.5] as $mid) {
                    for ($y=(int)ceil($center-.38*$diameter);$y<=$center+.38*$diameter;++$y) {
                        if (!isset($width[$y]) || !preg_match('/^#+[^#]*#*$/D',$lines[$y])) return null;
                        $expected=sqrt($diameter**2-4*($y-$mid)**2);
                        if (abs($width[$y]-$expected)>$tolerance) continue 2;
                    }
                    $fits=true;
                    break;
                }
                if (!$fits) return null;
            }
        }
        if ($shape==='dot') {
            if (abs(min(array_keys($width))-(array_sum($groups[0])-$diameter)/2)>2.5 ||
                abs(max(array_keys($width))-($last+$diameter/2))>2.5) return null;
        }
        $counts[$index]=count($groups);
    }
    return array_sum($counts)>0?$counts:null;
}

// Exact RGB under the ticks. A decoded digit is only a proposal for
// rerendering. The source must supply one intact label at every tick.
function stemStudioPlotLabelBand(GdImage $page,array $bounds,array $rows,array $axis): ?array {
    ['ticks'=>$ticks,'end'=>$end,'depth'=>$depth,'pitch'=>$pitch]=$axis;
    $pad=(int)min(42,.44*$pitch);
    $left=$ticks[0]-$pad;
    $right=end($ticks)+$pad;
    if ($left<0 || $right>=strlen($rows[0])) return null;
    $top=$bottom=null;
    $length=$right-$left+1;
    for ($y=$end+$depth+2;$y<count($rows) && $y<$end+$depth+40;++$y) {
        $row=substr($rows[$y],$left,$length);
        if (str_contains($row,'#')) {
            if ($top===null) $top=$y;
            $bottom=$y;
        } elseif ($top!==null) break;
    }
    if ($top===null || $bottom+3>=count($rows) || $top<$end+$depth+3 ||
        !in_array($bottom-$top+1,[15,16],true)) return null;
    $rgb='';
    $x0=$bounds['x']+$left;
    $strip=[];
    for ($y=$top-2;$y<=$bottom+2;++$y) {
        for ($j=0;$j<$length;++$j) $rgb.=pack('N',imagecolorat($page,$x0+$j,$bounds['y']+$y));
        if ($y>=$top && $y<=$bottom) $strip[]=substr($rows[$y],$left,$length);
    }
    $labels=[];
    foreach ($ticks as $x) {
        $start=$x-$left-$pad;
        $parts=[];
        $at=null;
        for ($i=$start;$i<=$start+2*$pad;++$i) {
            $column='';
            foreach ($strip as $row) $column.=$row[$i];
            if (str_contains($column,'#')) {
                if ($at===null) $at=$i;
            } elseif ($at!==null) {
                if ($at===$start || count($parts)>=5) return null;
                $parts[]=array_map(static fn($row)=>substr($row,$at,$i-$at),$strip);
                $at=null;
            }
        }
        if ($at!==null || !$parts) return null;
        $labels[]=$parts;
    }
    $offsets=array_map(static fn($x)=>$x-$ticks[0],$ticks);
    return ['labels'=>$labels,'height'=>count($strip),'offsets'=>$offsets,'rgb'=>$rgb];
}

// Only simple, locally generated verSHion integer axes are supported.
// Numeric arguments and fixed constants only. One generic digit strip and
// at most three additional attempts per process, with a short local timeout.
function stemStudioPlotScaleReference(int $min,int $max,int $step,bool $heading): ?array {
    static $cache=[];
    if ($min< -10000 || $max>10000 || $step<1 || $step>10000 || $min>=$max ||
        ($max-$min)%$step!==0 || ($max-$min)/$step>39 || !function_exists('stemStudioWorkspace') ||
        !function_exists('stemStudioEngine') || !function_exists('proc_open') ||
        !defined('STEM_STUDIO_ENGINE') || !is_executable(STEM_STUDIO_ENGINE)) return null;
    $id=implode('/',[$min,$max,$step,(int)$heading]);
    if (array_key_exists($id,$cache)) return $cache[$id];
    if (count($cache)>=4) return null;
    $cache[$id]=null;
    try {
        $params=['axis_auto'=>false,'axis_min'=>$min,'axis_max'=>$max,'axis_step'=>$step,'data'=>(string)$min,
            'show_answers'=>false,'title'=>$heading?'1':'','x_title'=>'1'];
        return $cache[$id]=stemStudioWorkspace(static function($dir) use ($params) {
            $file=$dir.'/axis.png';
            stemStudioEngine($dir,['VERSHION_RENDER_FIG'=>'dot-plot','VERSHION_FIG_PARAMS'=>json_encode($params),
                'VERSHION_OUT'=>$file],2);
            if (!is_file($file) || filesize($file)>2000000 || !($size=@getimagesize($file)) ||
                $size[0]*$size[1]>2000000 || !($image=@imagecreatefrompng($file))) return null;
            $line=imagecreatetruecolor($size[0],$size[1]);
            imagefill($line,0,0,0xffffff);
            if (!imagecopy($line,$image,0,0,0,0,$size[0],$size[1])) return null;
            $image=$line;
            $bounds=['x'=>0,'y'=>0,'width'=>$size[0],'height'=>$size[1]];
            $rows=stemStudioMarkRows($image,$bounds);
            if (!$rows || !($axis=stemStudioPlotAxis($rows))) return null;
            return stemStudioPlotLabelBand($image,$bounds,$rows,$axis);
        });
    } catch (Throwable $e) {
        return null;
    }
}

// Compare small digit candidates at matching widths, allowing subpixel
// offsets in the stencil. This is a search aid, never acceptable proof.
function stemStudioPlotGlyph(array $glyph,array $digits): ?string {
    $best=null;
    $cost=PHP_INT_MAX;
    $w=strlen($glyph[0]);
    foreach ($digits as $d=>$pattern) {
        if (abs(strlen($pattern[0])-$w)>2) continue;
        for ($dx=-1;$dx<=1;++$dx) for ($dy=-1;$dy<=1;++$dy) {
            $score=0;
            foreach ($glyph as $y=>$row) for ($x=-1;$x<=$w;++$x) {
                $a=$x<0?'.':($row[$x]??'.');
                $b=$x+$dx<0?'.':($pattern[$y+$dy][$x+$dx]??'.');
                $score+=$a===$b?0:($a==='+' || $b==='+'?1:4);
            }
            if ($score<$cost) {
                $cost=$score;
                $best=(string)$d;
            }
        }
    }
    return $best;
}

function stemStudioPlotScale(GdImage $page,array $bounds,array $rows,array $axis): ?array {
    $printed=stemStudioPlotLabelBand($page,$bounds,$rows,$axis);
    if (!$printed || !($reference=stemStudioPlotScaleReference(-1,9,1,false))) return null;
    $font=$reference['labels'];
    if (count($font)!==11 || count($font[0])!==2) return null;
    $digits=['-'=>$font[0][0]];
    for ($i=0;$i<=9;++$i) {
        if (count($font[$i+1])!==1) return null;
        $digits[$i]=$font[$i+1][0];
    }
    $values=[];
    foreach ($printed['labels'] as $label) {
        $text='';
        foreach ($label as $glyph) {
            $digit=stemStudioPlotGlyph($glyph,$digits);
            if ($digit===null) return null;
            $text.=$digit;
        }
        if (!preg_match('/^(?:0|-?[1-9]\d{0,3})$/D',$text)) return null;
        $values[]=(int)$text;
    }
    $step=$values[1]-$values[0];
    if ($step<=0) return null;
    foreach ($values as $i=>$value) if ($value!==$values[0]+$i*$step) return null;
    $proof=stemStudioPlotScaleReference($values[0],end($values),$step,$printed['height']===16);
    return $proof && $printed['offsets']===$proof['offsets'] && $printed['rgb']===$proof['rgb']?$values:null;
}

// Smaller, resampled labels cannot be compared byte for byte with the
// native 15/16 px strip. Require a centred number at EVERY tick in a
// single isolated band. Never use this path for a failed full-size proof.
function stemStudioSmallPlotScale(GdImage $page,array $bounds,array $rows,array $axis): ?array {
    ['ticks'=>$ticks,'end'=>$end,'depth'=>$depth,'pitch'=>$pitch]=$axis;
    $pad=(int)min(52,.43*$pitch);
    if ($ticks[0]<$pad || end($ticks)+$pad>=$bounds['width']) return null;
    $top=$bottom=null;
    for ($y=$end+$depth+2;$y<count($rows) && $y<$end+$depth+40;++$y) {
        if (str_contains($rows[$y],'#')) {
            $top??=$y;
            $bottom=$y;
        } elseif ($top!==null) break;
    }
    if ($top===null || $top<$end+$depth+5 || $bottom+4>=count($rows) ||
        $bottom-$top+1<12 || $bottom-$top+1>14) return null;
    $values=[];
    $left=0;
    foreach ($ticks as $x) {
        $a=$x+$pad;
        $b=$x-$pad;
        for ($j=$top-2;$j<=$bottom+2;++$j) {
            $gap=$x-$pad-$left;
            if ($gap<0 || strspn($rows[$j],'.',$left,$gap)!==$gap) return null;
            $ink=substr($rows[$j],$x-$pad,2*$pad+1);
            if (($first=strpos($ink,'#'))===false) continue;
            $a=min($a,$x-$pad+$first);
            $b=max($b,$x-$pad+strrpos($ink,'#'));
        }
        if ($a>$b || abs(($a+$b)/2-$x)>min(4,.1*$pitch)) return null;
        $label=stemStudioScaleNumber($page,['x'=>$bounds['x']+$x-$pad,'y'=>$bounds['y']+$top-4,
            'width'=>2*$pad+1,'height'=>$bottom-$top+9]);
        if ($label===null) return null;
        $values[]=$label;
        $left=$x+$pad+1;
    }
    for ($j=$top-2;$j<=$bottom+2;++$j) {
        if (strspn($rows[$j],'.',$left)!==$bounds['width']-$left) return null;
    }
    $step=$values[1]-$values[0];
    if ($step<1 || $step>10000) return null;
    foreach ($values as $i=>$value) if ($value!==$values[0]+$step*$i) return null;
    return $values;
}

// Called only on the verified original page, immediately after solving.
// Never restore an approval, infer a key or modify a teacher's choices.
// Null means out of scope or stale. False requests a manual check when
// marks are ambiguous. True means the check finished, including a mismatch
// for which a more specific warning has already been recorded.
function stemStudioReviewPlotCounts(array &$q,GdImage $page,array $bounds): ?bool {
    if (empty($q['worksheetImport']) || !empty($q['approved']) || isset($q['qid']) ||
        ($q['sourceCheck']['version']??null)!==1 || !stemStudioResponseCropId($q) ||
        array_diff(array_keys($q['diagram']),['id','alt']) || !($requests=stemStudioPlotRequests($q))) return null;
    $box=$q['responseLayout']['figureBox']??null;
    if (!is_array($box) || !($original=stemStudioTaskCropBounds($page,$box)) || $original!=$bounds) return null;
    $bounds=$original;
    [$shape,$readings]=$requests;
    // Do not compare a revised crop, even if its original page survived.
    if (!function_exists('stemStudioEncodePng') || !($raw=stemStudioTaskCrop($page,$box)) ||
        stemStudioResponseCropId($q)!=='studio-'.hash('sha256',stemStudioEncodePng($raw))) return null;
    $rows=stemStudioMarkRows($page,$bounds);
    $reference=stemStudioInventoryGraphicDemand($q);
    $tag=$reference && !$reference['shared'] && in_array($reference['kind'],['plot','graph','chart'],true)?
        $reference['tag']:null;
    if (!$rows || !($axis=stemStudioPlotAxis($rows)) ||
        !($counts=stemStudioPlotSymbols($rows,$axis,$shape,$page,$bounds,$tag))) return false;
    // Check totals before attempting to read a printed scale.
    foreach (['total','mode'] as $kind) {
        if (!in_array($kind,$readings,true)) continue;
        $value=array_sum($counts);
        if ($kind==='mode') {
            $peaks=array_keys($counts,max($counts),true);
            if (count($peaks)!==1) return false;
            $labels=stemStudioPlotScale($page,$bounds,$rows,$axis)??stemStudioSmallPlotScale($page,$bounds,$rows,$axis);
            if (!$labels) return false;
            $value=$labels[$peaks[0]];
        }
        foreach ($readings as $i=>$field) {
            $part=$q['parts'][$i]??$q;
            if ($field!==$kind || (int)$part['number']===$value) continue;
            $reason=$kind==='total'?
                _('The answer does not match the number of marks on the plot. Check the total and the value of each mark before approving.'):
                _('The answer does not match the printed value under the tallest stack. Check the scale and the key before approving.');
            stemStudioHoldResponseLayout($q,isset($q['parts'])?sprintf(_('Part %d: %s'),$i+1,$reason):$reason);
            return true;
        }
    }
    return true;
}
