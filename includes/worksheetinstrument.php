<?php
require_once __DIR__.'/worksheetreferences.php';
require_once __DIR__.'/worksheetresponseplan.php';
require_once __DIR__.'/worksheetscalenumber.php';

// Only a direct reading or the size of a small division. A calculation about
// a cylinder, a hypothetical change in temperature, or a learner's own
// experiment is not a request to transcribe ink from this page.
function stemStudioInstrumentRequests(array $q): array {
    $layout=$q['responseLayout']??[];
    $parts=($q['type']??null)==='multipart'?($q['parts']??[]):[$q];
    $fields=$layout['fields']??[];
    if (!empty($q['approved']) || isset($q['qid']) || !empty($q['variants']) ||
        !empty($q['figure']) || !empty($q['diagram']['source']) || !empty($q['diagram']['drawing']) ||
        ($layout['owner']??0)!==0 || !is_array($parts) || !$parts || count($parts)>12 ||
        !is_array($fields) || count($fields)!==count($parts)) return [];
    $stem=stemStudioEvidenceText($q['prompt']??null);
    $all=$stem;
    if (count($parts)>1) foreach ($parts as $part) $all.=' '.stemStudioEvidenceText($part['prompt']??null);
    if (strlen($all)>12000 || preg_match('~\b(?:if|would|could|compare|both|before|after|convert|calculate|difference|change|'.
        'increase[ds]?|decrease[ds]?|estimate|approximately|draw|your own|you measured|experiment|radius|diameter)\b~iu',$stem)) return [];
    $kinds=[];
    if (preg_match('~\bthermometer\b~iu',$all)) $kinds[]='thermometer';
    if (preg_match('~\b(?:meniscus|(?:graduated|measuring) cylinder)\b~iu',$all) ||
        (preg_match('~\bcylinder\b~iu',$all) && preg_match('~\b(?:liquid|water|mL|graduations?)\b~iu',$all))) $kinds[]='cylinder';
    if (preg_match('~\b(?:gauge|dial|speedometer|tachometer|barometer)\b~iu',$all)) $kinds[]='gauge';
    if (!$kinds || !preg_match('~\b(?:read|reading|measure|inspect|use|study|shown?|shows|indicates?|displayed|'.
        'what|value|division|scale|markings?|tick|look at|from)\b~iu',$all)) return [];
    $requests=[];
    foreach ($parts as $i=>$part) {
        if (($fields[$i]['kind']??null)!=='value' || ($part['type']??null)!=='number') continue;
        $text=stemStudioEvidenceText($part['prompt']??null);
        if (preg_match('~\b(?:if|would|could|after|before|convert|compare|calculate|difference|average|estimate|additional|'.
            'total|error|precision|uncertainty|how many|number of|maximum|minimum|range|major|largest|biggest)\b~iu',$text)) continue;
        if (preg_match('~\b(?:(?:(?:one|each|a) )?(?:small(?:est)? |minor |single )?(?:division|graduation|interval|tick)(?: mark)?|'.
            '(?:gap|distance|step|interval|value) between (?:two )?(?:(?:small|adjacent|minor|consecutive) )?(?:lines|marks|ticks|divisions))\b~iu',$text))
            $requests[$i]='step';
        elseif (preg_match('~\b(?:reading|temperature|volume|pressure|speed|level|indicates?|show[ns]|displayed|reads?)\b~iu',$text))
            $requests[$i]='reading';
    }
    if (!$requests) return [];
    if (count($kinds)!==1 || preg_match('~\b(?:digital|upper meniscus|top of the meniscus|upper edge|mercury meniscus|logarithmic)\b~iu',$all))
        return ['unsupported',$requests];
    return [$kinds[0],$requests];
}

// Page and crop identity are checked by stemStudioReviewSourceReadings.
// No positive result changes a key, a seal, a score or an approval.
function stemStudioReviewInstrument(array &$q,GdImage $image,array $bounds,array $requests): void {
    if (!$requests || empty($q['worksheetImport']) || ($q['sourceCheck']['version']??null)!==1 ||
        $requests!==stemStudioInstrumentRequests($q)) return;
    [$kind,$fields]=$requests;
    $evidence=StemStudioInstrument::read($image,$bounds,$kind);
    $parts=($q['type']??null)==='multipart'?$q['parts']:[$q];
    foreach ($fields as $i=>$field) {
        $value=$evidence[$field]??null;
        $number=$parts[$i]['number']??null;
        $key=is_string($number) || is_int($number) || is_float($number)?str_replace('−','-',trim((string)$number)):'';
        if ($value!==null && preg_match('/^[+-]?(?:\d{1,7}(?:\.\d{1,6})?|\.\d{1,6})$/D',$key) &&
            abs((float)$key-$value)<1e-9) continue;
        $notice=match ($kind) {
            'thermometer'=>_('Check the thermometer on the original page. Compare the top of the coloured column and the size of one small division with the answers.'),
            'cylinder'=>_('Check the graduated cylinder on the original page. Compare the bottom of the curved liquid surface and the size of one small division with the answers.'),
            'gauge'=>_('Check the gauge on the original page. Follow the numbered scale in order and check the needle and the size of one small division.'),
            default=>_('Check the reading and the scale on the original instrument before approving.'),
        };
        stemStudioHoldResponseLayout($q,count($parts)>1?sprintf(_('Part %d. %s'),$i+1,$notice):$notice);
        return;
    }
}

// Evidence is deliberately limited to a single, upright, uniformly divided
// instrument. All positions are in original pixels. The answer is never an
// input to segmentation, label recognition, tick placement or orientation.
final class StemStudioInstrument {
    private array $rows=[];
    private array $columns=[];
    private int $w;
    private int $h;
    private int $left;
    private int $right;
    private int $top;

    public static function read(GdImage $image,array $bounds,string $kind): ?array {
        foreach (['x','y','width','height'] as $key) if (!is_int($bounds[$key]??null)) return null;
        ['x'=>$x,'y'=>$y,'width'=>$w,'height'=>$h]=$bounds;
        if (!in_array($kind,['thermometer','cylinder','gauge'],true) ||
            min($w,$h)<120 || max($w,$h)>4200 || $w*$h>2500000 || min($x,$y)<0 ||
            $x+$w>imagesx($image) || $y+$h>imagesy($image) || !imageistruecolor($image)) return null;
        $scan=new self($image,$x,$y,$w,$h);
        if (count($scan->rows)!==$h || $scan->left<2 || $scan->right>$w-3 || $scan->top<2) return null;
        return $kind==='gauge'?$scan->dial():$scan->tube($kind);
    }

    private function __construct(private GdImage $image,private int $x,private int $y,int $w,int $h) {
        $this->w=$this->left=$w;
        $this->h=$this->top=$h;
        $this->right=0;
        $this->columns=array_fill(0,$w,0);
        for ($j=0;$j<$h;++$j) {
            $row='';
            for ($i=0;$i<$w;++$i) {
                $rgb=imagecolorat($image,$x+$i,$y+$j);
                if ($rgb>>24) return;
                if ($rgb===0xffffff) { $row.='.'; continue; }
                $r=$rgb>>16; $g=($rgb>>8)&255; $b=$rgb&255;
                if ($r>130 && $r-$g>55 && $r-$b>45) $paint='R';
                elseif ($b-$r>48 && $g-$r>24 && $g>=130 && $b>155) $paint='W';
                elseif ($b-$r>65 && $b-$g>25 && $r<115) $paint='B';
                elseif (3*$r+6*$g+$b<1450) {
                    $paint='#';
                    ++$this->columns[$i];
                    $this->left=min($i,$this->left);
                    $this->right=max($i,$this->right);
                    $this->top=min($j,$this->top);
                } else $paint=(3*$r+6*$g+$b<2250?'+':'.');
                $row.=$paint;
            }
            $this->rows[]=$row;
        }
    }

    // Require a complete, equally spaced run of both major and minor marks
    // and at least three independently read, equally spaced numeric labels.
    private static function scale(array $ticks,array $labels,float $position,int $direction): ?array {
        $n=count($ticks);
        $anchors=array_keys($labels);
        if ($n<5 || $n>100 || count($anchors)<3 || in_array(null,$labels,true)) return null;
        $first=$anchors[0];
        $stride=$anchors[1]-$first;
        if ($stride<2 || $stride>12 || $first>=$stride || $n-end($anchors)>$stride) return null;
        $delta=$labels[$anchors[1]]-$labels[$first];
        if ($delta*$direction<=0) return null;
        foreach ($anchors as $j=>$index) if ($index!==$first+$stride*$j ||
            $labels[$index]!==$labels[$first]+$j*$delta) return null;
        $pitch=($ticks[$n-1]-$ticks[0])/($n-1);
        if ($pitch<7) return null;
        foreach ($ticks as $i=>$tick) if (abs($tick-$ticks[0]-$pitch*$i)>max(1.5,.045*$pitch)) return null;
        $index=(int)round(($position-$ticks[0])/$pitch);
        if ($index<0 || $index>=$n || abs($position-$ticks[$index])>min(.20*$pitch,2.25,max(1.8,.12*$pitch))) return null;
        return ['step'=>abs($delta)/$stride,'reading'=>$labels[$first]+($index-$first)*$delta/$stride];
    }

    private function tube(string $kind): ?array {
        $mask='';
        foreach ($this->columns as $n) $mask.=$n>.4*$this->h?'#':'.';
        if (preg_match_all('/#+/',$mask,$m,PREG_OFFSET_CAPTURE)!==2) return null;
        [[$a,$left],[$b,$right]]=$m[0];
        $wall=max(strlen($a),strlen($b));
        $lo=$left+strlen($a); $hi=$right-1;
        $span=$hi-$lo+1;
        if ($wall>.04*$this->h || abs(strlen($a)-strlen($b))>2 || $span<max(14,4*$wall) ||
            ($kind==='thermometer'?($span>.34*$this->h):($span<.22*$this->h))) return null;
        $pair='';
        foreach ($this->rows as $row) $pair.=($row[$lo-1-intdiv(strlen($a),2)]==='#' && $row[$right+intdiv(strlen($b),2)]==='#')?'#':'.';
        if (preg_match_all('/#{'.(int)ceil(.4*$this->h).',}/',$pair,$m,PREG_OFFSET_CAPTURE)!==1) return null;
        [[$stroke,$top]]=$m[0];
        $end=$top+strlen($stroke);
        $edge=[$left-1,$right+strlen($b)];
        $groups=[[],[]];
        for ($y=$top;$y<$end;++$y) {
            $row=$this->rows[$y];
            if (strspn($row,'#',$lo,$span)===$span) continue; // Full-width foot or cap
            $l=0;
            while ($l<=$edge[0] && $row[$edge[0]-$l]==='#') ++$l;
            foreach ([$l,strspn($row,'#',$edge[1])] as $side=>$length) {
                $minimum=max(5,1.5*$wall);
                if ($length<$minimum) {
                    // A pale graduation can otherwise make two intervals
                    // appear to be one. Ignore only the antialiased edge
                    // immediately above or below a confirmed dark stroke.
                    $dir=$side?1:-1;
                    $step=(int)ceil($minimum);
                    $tip=$edge[$side]+$dir*($step-1);
                    if ($tip>=0 && $tip<$this->w && strspn($row,'#+',min($edge[$side],$tip),$step)===$step &&
                        ($this->rows[$y-1][$tip]??null)!=='#' && ($this->rows[$y+1][$tip]??null)!=='#') return null;
                    continue;
                }
                $index=count($groups[$side])-1;
                if ($index>=0 && $groups[$side][$index][1]===$y-1) {
                    $groups[$side][$index][1]=$y;
                    $groups[$side][$index][2]=max($length,$groups[$side][$index][2]);
                } else $groups[$side][]=[$y,$y,$length];
            }
        }
        if ((!$groups[0])===(!$groups[1])) return null;
        $side=$groups[0]?0:1;
        $lines=$groups[$side];
        if (count($lines)<5 || count($lines)>100) return null;
        $short=min(array_column($lines,2)); $long=max(array_column($lines,2));
        if ($long<1.3*$short) return null;
        $ticks=$major=[];
        foreach ($lines as $i=>[$start,$stop,$length]) {
            $ticks[]=($start+$stop+1)/2;
            $isMajor=$length>($long+$short)/2;
            if (abs($length-($isMajor?$long:$short))>max(2,.08*$short)) return null;
            if ($isMajor) $major[]=$i;
        }
        if (count($major)<3 || count($major)>24) return null;
        $pitch=($ticks[count($ticks)-1]-$ticks[0])/(count($ticks)-1);
        foreach ($lines as [$start,$stop]) if ($stop-$start+1>.4*$pitch) return null;
        $radius=(int)min(64,floor(.37*($ticks[$major[1]]-$ticks[$major[0]])));
        $reach=min(276,6*$radius);
        $x=$side?$edge[1]+$long+2:max(0,$edge[0]-$long-$reach);
        $endX=$side?min($this->w,$x+$reach):$edge[0]-$long-1;
        $labels=[];
        foreach ($major as $i) {
            $y=(int)round($ticks[$i]);
            if ($y<$radius || $y+$radius>$this->h || $endX<=$x) return null;
            $labels[$i]=stemStudioScaleNumber($this->image,['x'=>$this->x+$x,'y'=>$this->y+$y-$radius,
                'width'=>$endX-$x,'height'=>2*$radius]);
        }
        $position=$kind==='thermometer'?$this->column($lo,$hi,$top,$end):$this->surface($lo,$hi,$top,$end);
        return $position===null?null:self::scale($ticks,$labels,$position,-1);
    }

    private function column(int $lo,int $hi,int $top,int $end): ?float {
        $span=$hi-$lo+1;
        $center=intdiv($lo+$hi,2);
        $first=$stemWidth=$seam=null;
        $joined=false;
        for ($y=$top;$y<$end;++$y) {
            $row=substr($this->rows[$y],$lo,$span);
            $red=substr_count($row,'R');
            if (!$red && $first===null) continue;
            if ($first===null) $first=$y;
            // An outlined bulb can meet a slender stem just above the
            // foot of the parallel walls. Only a single short, dark rim
            // can interrupt the red centre, followed by a widening fill.
            if ($this->rows[$y][$center]==='#' && $y>=$end-.50*$span) {
                $seam??=$y;
                if ($joined || $y-$seam+1>max(2,.12*$span) ||
                    strspn($row,'#',intdiv($span,2)-2,5)!==5) return null;
                continue;
            }
            if ($this->rows[$y][$center]!=='R') return null;
            $start=strpos($row,'R');
            if (strspn($row,'R',$start)!==$red || abs($start+.5*$red-.5*$span)>.08*$span) return null;
            if ($seam!==null) {
                if ($joined && $red<$previous-1 || $red<.16*$span) return null;
                $joined=true;
                $previous=$red;
                continue;
            }
            if ($red<.40*$span) return null;
            $stemWidth??=$red;
            if (min($stemWidth,$red)<.50*$span && abs($red-$stemWidth)>2 &&
                ($y<$end-.35*$span || $red<$stemWidth)) return null;
        }
        if ($first===null || $end-$first<.55*$span ||
            $seam!==null && (!$joined || $previous<.70*$span || $seam-$first<.30*$span)) return null;
        // Require a wider, centred bulb immediately below the column.
        $wide=0;
        for ($y=$end;$y<min($this->h,$end+2*$span);++$y) {
            $row=$this->rows[$y];
            if ($row[$center]!=='R') {
                if ($wide) break;
                return null;
            }
            $l=$center;
            while ($l>0 && $row[$l-1]==='R') --$l;
            $width=strspn($row,'R',$l);
            if ($width>=1.25*$span && $width<=3*$span && abs($l+.5*$width-$center)<.15*$span) ++$wide;
        }
        return $wide>.35*$span?(float)$first:null;
    }

    private function surface(int $lo,int $hi,int $top,int $end): ?float {
        $span=$hi-$lo+1;
        // Every interior strip must show a single blue edge directly
        // over one continuous body of water, all ending on the same base.
        $line=[];
        $inset=(int)ceil(.05*$span);
        $base=null;
        for ($x=$lo+$inset;$x<=$hi-$inset;++$x) {
            $strip='';
            for ($y=$top;$y<$end;++$y) $strip.=$this->rows[$y][$x];
            if (!preg_match('/^[.#+]*(B+)(W+)[.#+]*$/D',$strip,$m,PREG_OFFSET_CAPTURE)) return null;
            [,[$edge],[$body,$first]]=$m;
            $last=$first+strlen($body);
            $air=$first-strlen($edge);
            // Allow a dark lip of the vessel above a single liquid surface.
            if (strrpos(substr($strip,0,$air),'#')>.13*$span) return null;
            $base??=$last;
            if (strlen($body)<.10*$span || strlen($edge)>.06*$span ||
                $last<strlen($strip)-.1*$span || abs($last-$base)>1) return null;
            $line[]=$top+$first-.5;
        }
        $end=count($line)-1;
        $middle=intdiv($end,2);
        $bottom=max($line);
        $rise=$bottom-$line[0];
        if ($rise<max(4,.025*$span) || $rise>.25*$span || $bottom-$line[$middle]>1) return null;
        for ($i=0;$i<$middle;++$i) {
            $other=$end-$i;
            if ($line[$i]>$line[$i+1]+1 || $line[$other]>$line[$other-1]+1 ||
                abs($line[$i]-$line[$other])>max(2,.10*$rise) ||
                abs($line[$i+1]-$line[$i])>2 || abs($line[$other]-$line[$other-1])>2) return null;
        }
        $quarter=$bottom-$line[intdiv($end,4)];
        return $quarter>=.12*$rise && $quarter<=.64*$rise?$bottom:null;
    }

    // On a semicircle, sample concentric rows at several depths. Tick
    // spacing must agree in two disjoint bands, first for the short ticks
    // and then just the longer ones. Neither the pointer nor a key can
    // supply a missing tick.
    private function dial(): ?array {
        $cx=intdiv($this->right+$this->left,2);
        $r=$cx-$this->left;
        $cy=$this->top+$r;
        if ($r<105 || $r>.95*$this->h || $cy+.1*$r>=$this->h || $this->rows[$cy][$cx]!=='R') return null;
        $n=(int)ceil(1.5*M_PI*$r);
        $rings=array_fill(0,15,'');
        $outer=0;
        for ($i=0;$i<=$n;++$i) {
            $angle=$i*M_PI/$n;
            $u=cos($angle)*$r; $v=sin($angle)*$r;
            for ($d=0;$d<=14;++$d) {
                $f=.82+.0125*$d;
                $rings[$d].=$this->rows[$cy-(int)round($v*$f)][$cx-(int)round($u*$f)];
            }
            for ($j=0;$j<=max(2,.02*$r);++$j) {
                $f=1-$j/$r;
                if ($this->rows[$cy-(int)round($v*$f)][$cx-(int)round($u*$f)]==='#') {
                    ++$outer;
                    break;
                }
            }
        }
        if ($outer<.99*$n) return null;
        $bands=[];
        foreach ($rings as $depth=>$ring) {
            $count=preg_match_all('/#+/',$ring,$matches,PREG_OFFSET_CAPTURE);
            if ($count<3 || $count>100) continue;
            $pitch=$n/($count-1);
            foreach ($matches[0] as $i=>[$mark,$start]) {
                $stop=$start+strlen($mark)-1;
                if (strlen($mark)>.3*$pitch || abs(($start+$stop)/2-$i*$pitch)>max(3,.05*$pitch)) continue 2;
            }
            $bands[$count][]=$depth;
        }
        $bands=array_filter($bands,static function(array $indices): bool {
            for ($i=1;$i<count($indices);++$i) if ($indices[$i]===$indices[$i-1]+1) return true;
            return false;
        });
        if (count($bands)!==2) return null;
        $count=max(array_keys($bands));
        $large=min(array_keys($bands));
        if ($large>20 || max($bands[$large])>=min($bands[$count]) || ($count-1)%($large-1)) return null;
        $stride=intdiv($count-1,$large-1);
        $ticks=$labels=[];
        for ($i=0;$i<$count;++$i) {
            $ticks[]=$i*M_PI*$r/($count-1);
            if ($i%$stride===0) $labels[$i]=$this->dialNumber($cx,$cy,$r,$i*M_PI/($count-1));
        }
        // The needle must form a single ray from the hub, without any
        // detached arrow, opposing pointer or hidden second series.
        $sx=$sy=$tip=0;
        for ($y=0;$y<$this->h;++$y) {
            $x=0;
            while (($x=strpos($this->rows[$y],'R',$x))!==false) {
                $d=hypot($cx-$x,$cy-$y);
                if ($d>.10*$r) {
                    $sx+=$cx-$x; $sy+=$cy-$y;
                    $tip=max($d,$tip);
                }
                ++$x;
            }
        }
        if ($tip<.65*$r || $tip>.99*$r || $sy<0) return null;
        $angle=atan2($sy,$sx);
        $u=cos($angle); $v=sin($angle);
        for ($y=0;$y<$this->h;++$y) {
            $x=0;
            while (($x=strpos($this->rows[$y],'R',$x))!==false) {
                $dx=$cx-$x; $dy=$cy-$y;
                $distance=hypot($dx,$dy);
                // A single arrowhead may be wider only close to the tip.
                $width=$distance>$tip-.12*$r?min(.045*$r,.6*($tip-$distance)+.018*$r):.025*$r;
                if ($distance>.10*$r && ($dx*$u+$dy*$v<=0 || abs($dx*$v-$dy*$u)>max(3,$width))) return null;
                ++$x;
            }
        }
        for ($j=0;$j<$tip-2;++$j) {
            if ($this->rows[$cy-(int)round($j*$v)][$cx-(int)round($j*$u)]!=='R') return null;
        }
        return self::scale($ticks,$labels,$r*$angle,1);
    }

    private function dialNumber(int $cx,int $cy,int $r,float $angle): ?int {
        $u=cos($angle); $v=sin($angle);
        $mx=$cx-(int)round(.75*$r*$u); $my=$cy-(int)round(.75*$r*$v);
        $end=abs($v)<.001;
        $reach=(int)min(145,.20*$r);
        $rise=(int)min(61,.10*$r);
        $l=$t=PHP_INT_MAX; $b=$a=-1;
        $strike=[];
        for ($y=$my-$rise;$y<=$my+$rise;++$y) {
            if ($end && $this->rows[$y][$cx-(int)round(.9*$r*$u)]==='#') $strike[]=$y;
            for ($x=$mx-$reach;$x<=$mx+$reach;++$x) {
                if ($this->rows[$y][$x]!=='#') continue;
                $d=hypot($cx-$x,$cy-$y);
                if ($d<.56*$r || $d>($end?.88:.82)*$r) continue;
                if ($end && $strike && $y===end($strike) && $d>.8*$r) continue;
                $l=min($x,$l); $t=min($t,$y); $a=max($x,$a); $b=max($y,$b);
            }
        }
        if ($a<0 || abs(.5*($l+$a)-$mx)>.07*$r || abs(.5*($t+$b)-$my)>.05*$r ||
            $a-$l+9>320 || $b-$t+9>140 || $l<4 || $t<4 || $a+4>=$this->w || $b+4>=$this->h) return null;
        $box=['x'=>$this->x+$l-4,'y'=>$this->y+$t-4,'width'=>$a-$l+9,'height'=>$b-$t+9];
        if (!$end || $u>0 || !$strike || $this->rows[$cy][$a+1]!=='#') return stemStudioScaleNumber($this->image,$box);
        // A horizontal tick may just meet a final zero. Its full height
        // must be known from the unobstructed outer stroke. Require a
        // straight shared edge with ink above and below, cut only the
        // continuation of that tick, and recognise every original digit.
        $first=$strike[0]; $last=end($strike);
        if ($last-$first+1!==count($strike) || $last-$first+1>.3*($b-$t+1) || $first<=$t+2 || $last>=$b-2) return null;
        for ($y=$t-4;$y<=$b+4;++$y) {
            $row=$this->rows[$y];
            if ($y>=$first && $y<=$last) {
                if (strspn($row,'#',$a-1)<$cx+.9*$r-$a) return null;
            } elseif (!in_array(substr($row,$a+1,4),['....','+...'],true) ||
                (in_array($y,[$first-1,$last+1],true) && $row[$a]!=='#')) return null;
        }
        $im=imagecreatetruecolor($box['width'],$box['height']);
        imagecopy($im,$this->image,0,0,$box['x'],$box['y'],$box['width'],$box['height']);
        imagefilledrectangle($im,$box['width']-4,$first-$t+4,$box['width']-1,$last-$t+4,0xffffff);
        $box['x']=$box['y']=0;
        $number=stemStudioScaleNumber($im,$box);
        return $number!==null && $number%10===0?$number:null;
    }
}
