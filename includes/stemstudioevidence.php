<?php
// Compute independent facts before reading an essay key. Only a separate
// semantic comparison can establish that the whole explanation matches.
function stemStudioComputedFacts(array $item): ?array {
    $s=stemStudioPlainProblem($item['prompt']);
    if (preg_match('/Calculate the standard deviation\.$/iD',$s) &&
        preg_match('/((?:\d+(?:\.\d+)? [a-z]+ *, *){2,49}\d+(?:\.\d+)? [a-z]+)\. Calculate/i',$s,$set)) {
        preg_match_all('/(\d+(?:\.\d+)?) ([a-z]+)/i',$set[1],$data);
        if (count(array_unique($data[2]))!==1) return null;
        $n=count($data[1]);
        $total=array_sum($data[1]);
        $mean=$total/$n;
        $squares=array_map(static fn($x)=>($x-$mean)**2,$data[1]);
        $ss=array_sum($squares);
        return ['sum'=>$total,'mean'=>$mean,'squared deviations'=>$squares,'sum of squares'=>$ss,
            'population SD'=>sqrt($ss/$n),'sample SD'=>sqrt($ss/($n-1)),'unit'=>$data[2][0]];
    }
    $params=$item['diagram']['params']??[];
    $kind=$item['diagram']['source']??'';
    if ($kind==='geometry-diagram' && preg_match('/^Find the volume of each figure\. +Round your answers to the nearest tenth, if necessary\.$/D',$s)) {
        return stemStudioPrismFacts(json_decode($params['diagram']??'',true)?:[]);
    }
    if ($kind==='scatterplot' && str_contains($s,'correlation') && isset($params['pts'])) {
        $x=$y=[];
        foreach (explode("\n",trim($params['pts'])) as $pair) {
            if (!preg_match('/^(-?\d{1,10}(?:\.\d+)?) *, *(-?\d{1,10}(?:\.\d+)?)$/D',trim($pair),$m)) return null;
            $x[]=(float)$m[1];
            $y[]=(float)$m[2];
        }
        $n=count($x);
        if ($n<5 || $n>500) return null;
        $mx=array_sum($x)/$n;
        $my=array_sum($y)/$n;
        $xx=$yy=$xy=0;
        foreach ($x as $i=>$v) {
            $xx+=($v-$mx)**2;
            $yy+=($y[$i]-$my)**2;
            $xy+=($v-$mx)*($y[$i]-$my);
        }
        if (!$xx || !$yy) return null;
        $slope=$xy/$xx;
        $residuals=array_map(static fn($a,$b)=>$b-$my-$slope*($a-$mx),$x,$y);
        return ['Pearson r'=>$xy/sqrt($xx*$yy),'linear R squared'=>$xy**2/($xx*$yy),
            'slope'=>$slope,'intercept'=>$my-$slope*$mx,'x'=>$x,'residuals'=>$residuals];
    }
    if ($kind==='polar-grid' && preg_match('~r = ([1-9]\d?)\\\\(sin|cos)\(([1-9])\\\\theta\), 0 \\\\le \\\\theta < \\\\pi$~D',$s,$m) && $m[3]%2) {
        $k=(int)$m[3];
        $sin=$m[2]==='sin';
        // Units of pi/(2k). A negative radius adds pi to the tip direction.
        $zeros=$peaks=$tips=[];
        for ($i=0;$i<$k;$i++) {
            $zeros[]=2*$i+($sin?0:1);
            $angle=2*$i+($sin?1:0);
            $peaks[]=$angle;
            $tips[]=($angle+($i%2?2*$k:0))%(4*$k);
        }
        return ['angle unit'=>'pi/'.(2*$k),'zeros'=>$zeros,'absolute maxima'=>$peaks,'max radius'=>(int)$m[1],
            'petal directions'=>$tips,'count'=>$k,'origin symmetry'=>false,'polar axis symmetry'=>!$sin,'vertical symmetry'=>$sin];
    }
    if ($kind==='geometry-diagram' && str_contains($s,'triangles') && str_contains($s,'similar')) {
        $g=json_decode($params['diagram']??'',true);
        $marks=[];
        foreach ($g['angles']??[] as $a) {
            if (!isset($a['arcs'],$a['vertex']) || $a['arcs']<1) return null;
            $v=$a['vertex'];
            $marks[$v]=($marks[$v]??0)+$a['arcs'];
        }
        // Distinct marked angles alone cannot prove a second equal pair.
        if (count($marks)<2 || count(array_unique($marks))!==count($marks)) return null;
        $degree=array_count_values(array_merge(array_column($g['segments'],'from'),array_column($g['segments'],'to')));
        $joint=array_keys($degree,4);
        if (count($degree)!==5 || count($joint)!==1 || isset($marks[$joint[0]])) return null;
        return ['arc counts by vertex'=>$marks,'shared vertex'=>$joint[0],
            'matching marked pairs'=>0,'required equal pairs for AA'=>2];
    }
    return null;
}

// Reconstruct prism dimensions from graph incidence. Coordinates only
// associate a printed measure with an edge, never determine a length.
function stemStudioPrismFacts(array $g): ?array {
    $edges=$g['segments']??[];
    $nodes=$g['nodes']??[];
    $angle=$g['angles'][0]??[];
    if (empty($angle['right']) || count($g['angles'])!==1 || count($edges)>24 || count($nodes)>24) return null;
    $adj=$midpoints=$labels=$parallel=$ticks=[];
    foreach ($edges as $id=>$edge) {
        $a=$edge['from']??'';
        $b=$edge['to']??'';
        if (!isset($nodes[$a],$nodes[$b]) || $a===$b || isset($adj[$a][$b])) return null;
        $adj[$a][$b]=$adj[$b][$a]=$id;
        $midpoints[$id]=[($nodes[$a][0]+$nodes[$b][0])/2,($nodes[$a][1]+$nodes[$b][1])/2];
        if (!empty($edge['parallel_marks'])) $parallel[]=$id;
        if (!empty($edge['ticks'])) $ticks[]=$id;
    }
    $unit=null;
    foreach ($g['labels']??[] as $label) {
        if (!preg_match('/^([1-9]\d{0,4}(?:\.\d{1,3})?) *(cm|mm|m|km|ft|yd|mi|in)$/D',$label['text']??'',$match)) return null;
        $unit??=$match[2];
        if ($unit!==$match[2]) return null;
        [$x,$y]=$label['at'];
        foreach ($g['paths']??[] as $path) {
            if (($path['arrows']??'')!=='end' || count($path['nodes'])!==2) continue;
            [$start,$end]=$path['nodes'];
            if (isset($nodes[$start],$nodes[$end]) && hypot($nodes[$start][0]-$x,$nodes[$start][1]-$y)<2*($label['size']??0))
                [$x,$y]=$nodes[$end];
        }
        $dist=array_map(static fn($p)=>hypot($x-$p[0],$y-$p[1]),$midpoints);
        asort($dist);
        $nearest=array_key_first($dist);
        if (count($dist)<2 || isset($labels[$nearest]) || reset($dist)>=0.9*array_values($dist)[1]) return null;
        $labels[$nearest]=(float)$match[1];
    }
    $v=$angle['vertex'];
    $a=$angle['from'];
    $b=$angle['to'];
    if (isset($adj[$v][$a],$adj[$v][$b],$adj[$a][$b])) {
        // The right angle is between the two legs of a triangular end.
        $base=[$v,$a,$b];
        $width=$labels[$adj[$v][$a]]??null;
        $height=$labels[$adj[$v][$b]]??null;
        $other=0;
    } else {
        // The right angle is at the foot of a separate altitude.
        if (!isset($adj[$v]) || count($adj[$v])!==1) return null;
        $tip=array_key_first($adj[$v]);
        $height=$labels[$adj[$v][$tip]]??null;
        $corner=$tip===$a?$b:$a;
        if (count($parallel)===4 && count($ticks)===4) {
            $widths=array_values(array_intersect_key($labels,array_flip($parallel)));
            $lengths=array_unique(array_intersect_key($labels,array_flip(array_diff(array_keys($edges),$parallel,$ticks,[$adj[$v][$tip]]))));
            if (count($widths)!==2 || count($lengths)!==1) return null;
            [$width,$other]=$widths;
            $length=reset($lengths);
        } elseif (isset($adj[$corner][$tip])) {
            $third=array_intersect_key($adj[$corner],$adj[$tip]);
            if (count($third)!==1) return null;
            $end=array_key_first($third);
            $base=[$tip,$corner,$end];
            $width=$labels[$adj[$corner][$end]]??null;
            $other=0;
        } else return null;
    }
    if (isset($base)) {
        $lengths=$opposite=[];
        foreach ($base as $node) {
            $links=array_diff_key($adj[$node],array_flip([...$base,$v]));
            if (count($links)!==1) return null;
            $opposite[]=array_key_first($links);
            if (isset($labels[reset($links)])) $lengths[]=$labels[reset($links)];
        }
        [$i,$j,$k]=$opposite;
        if (!isset($adj[$i][$j],$adj[$j][$k],$adj[$k][$i]) || count(array_unique($lengths))!==1) return null;
        $length=$lengths[0];
    }
    if (!$width || !$height || !$length) return null;
    return ['base widths'=>[$width,$other],'perpendicular altitude'=>$height,'prism length'=>$length,
        'unit'=>$unit,'volume'=>($width+$other)*$height*$length/2];
}

// For two disjoint triangles explicitly stated to be similar, use the
// diagram only to propose corresponding edges. All proportional arithmetic
// uses printed measures. A source comparison must confirm the correspondence.
function stemStudioSimilarityFacts(array $item): ?array {
    if (($item['diagram']['source']??'')!=='geometry-diagram'
        || !preg_match('/^Find the missing length\. +The triangles in each pair are similar\.$|^Solve for x\. +The triangles in each pair are similar\.$/D',stemStudioPlainProblem($item['prompt']))) return null;
    $g=json_decode($item['diagram']['params']['diagram']??'',true);
    $nodes=$g['nodes']??[];
    $edges=$g['segments']??[];
    if (count($nodes)!==6 || count($edges)!==6) return null;
    $adj=$sizes=$mid=$pieces=[];
    foreach ($edges as $id=>$edge) {
        $a=$edge['from'];
        $b=$edge['to'];
        if (!isset($nodes[$a],$nodes[$b]) || isset($adj[$a][$b])) return null;
        $adj[$a][$b]=$adj[$b][$a]=$id;
        [$x,$y]=$nodes[$a];
        [$u,$v]=$nodes[$b];
        $sizes[$id]=hypot($x-$u,$y-$v);
        $mid[$id]=[($x+$u)/2,($y+$v)/2];
    }
    if (min($sizes)<1 || count($adj)!==6) return null;
    foreach ($adj as $neighbors) {
        if (count($neighbors)!==2) return null;
        [$a,$b]=array_keys($neighbors);
        if (!isset($adj[$a][$b])) return null;
    }
    foreach ($g['labels']??[] as $label) {
        $text=strtr(trim($label['text']),['−'=>'-','–'=>'-',' '=>'']);
        if (preg_match('/^[A-Z]$|°$/uD',$text)) continue;
        if (!preg_match('/^[0-9x?+\-]+$/D',$text)) return null;
        [$x,$y]=$label['at'];
        $dist=array_map(static fn($p)=>hypot($x-$p[0],$y-$p[1]),$mid);
        asort($dist);
        $id=array_key_first($dist);
        if (reset($dist)>0.5*$sizes[$id] || reset($dist)>0.9*array_values($dist)[1]) return null;
        if (isset($pieces[$id][$x])) return null;
        $pieces[$id][$x]=$text;
    }
    if (count($pieces)!==4) return null;
    $labels=[];
    foreach ($pieces as $id=>$parts) {
        ksort($parts);
        $labels[$id]=implode('',$parts);
    }
    $first=array_key_first($adj);
    $vertices=[$first,...array_keys($adj[$first])];
    $sides=[[],[]];
    foreach ($edges as $i=>$edge) $sides[(int)!in_array($edge['from'],$vertices,true)][$i]=$sizes[$i];
    foreach ($sides as &$side) {
        asort($side);
        [$a,$b,$c]=array_values($side);
        if ($a*1.035>$b || $b*1.035>$c) return null;
    }
    unset($side);
    $shape=$pairs=[];
    foreach (array_map(null,array_keys($sides[0]),array_keys($sides[1])) as [$left,$right]) {
        $shape[]=$sizes[$left]/$sizes[$right];
        if (!isset($labels[$left],$labels[$right])) continue;
        $pairs[]=[$labels[$left],$labels[$right]];
    }
    if (max($shape)>1.06*min($shape) || count($pairs)!==2) return null;
    foreach ($pairs as $i=>[$a,$b]) {
        if (!preg_match('/^[1-9]\d{0,4}$/D',$a) || !preg_match('/^[1-9]\d{0,4}$/D',$b)) continue;
        [$unknown,$known]=$pairs[1-$i];
        if (is_numeric($unknown)) {[$unknown,$known]=[$known,$unknown]; [$a,$b]=[$b,$a];}
        if (!preg_match('/^[1-9]\d{0,4}$/D',$known)) return null;
        $length=$known*$a/$b;
        if ($unknown==='?') $result=$length;
        elseif (preg_match('/^([1-9]\d{0,4})?x([+-]\d{1,5})?$/D',$unknown,$m))
            $result=($length-($m[2]??0))/(($m[1]??'')?:1);
        else return null;
        return ['corresponding printed sides'=>$pairs,'unknown side length'=>$length,'result'=>$result];
    }
    return null;
}

// Derive a rectangular equation and oriented landmarks from a full ellipse
// parameterization. A restricted interval would change the graph.
function stemStudioEllipseFacts(array $item): ?array {
    $s=stemStudioPlainProblem($item['prompt']);
    $term='(-?[1-9]\\d{0,3}|-?)\\\\(sin|cos) t(?: ([+-]) (\\d{1,4}))?';
    if (!preg_match('~^([^.]+)\\. x = '.$term.', y = '.$term.'$~D',$s,$m,PREG_UNMATCHED_AS_NULL) ||
        $m[3]===$m[7] || !str_contains(strtolower($m[1]),'parametric')) return null;
    $coefficient=static fn($v)=>match($v) {''=>1,'-'=>-1,default=>(int)$v};
    $a=$coefficient($m[2]);
    $b=$coefficient($m[6]);
    $h=($m[4]==='-'?-1:1)*(int)$m[5];
    $k=($m[8]==='-'?-1:1)*(int)$m[9];
    $points=[];
    foreach ([[0,1],[1,0],[0,-1],[-1,0]] as [$sin,$cos]) {
        $points[]=[$h+$a*($m[3]==='sin'?$sin:$cos),$k+$b*($m[7]==='sin'?$sin:$cos)];
    }
    return ['curve'=>'ellipse','center'=>[$h,$k],'squared semiaxes'=>[$a*$a,$b*$b],
        'points at 0, pi/2, pi, 3pi/2'=>$points,
        'clockwise'=>($m[3]==='sin')===($a*$b>0),'period'=>'2 pi'];
}

// Work in multiples of pi, using quarter turns to avoid sampling close
// to a pole. Only accept a single affine transformation of one function.
function stemStudioTrigFacts(array $item): ?array {
    $s=stemStudioPlainProblem($item['prompt']);
    if (!preg_match('~(?:^|[.?] )y = (.+)$~D',$s,$match)) return null;
    $expr=str_replace(['\left','\right','\theta','\pi',' '],['','','T','P',''],$match[1]);
    $expr=preg_replace('~\(([1-9]\d{0,2}|[1-9]?\d{0,2}[TP])\)/\(([1-9]\d{0,2})\)~','$1/$2',$expr);
    if (!preg_match('~^([+-]?(?:[1-9]\d{0,2}(?:/[1-9]\d{0,2})?)?)×?\\\\(sin|cos|tan|cot|sec|csc)\((-?[1-9]?\d{0,2}|-)T(?:/([1-9]\d{0,2}))?(?:([+-])([1-9]\d{0,2})?P(?:/([1-9]\d{0,2}))?)?\)([+-]\d{1,3})?$~uD',$expr,$m)) return null;
    $a=stemStudioRational(match($m[1]) {''=>'1','-'=>'-1',default=>$m[1]});
    if (!$a) return null;
    $scale=$a[0]/$a[1];
    $b=match($m[3]) {''=>1,'-'=>-1,default=>(int)$m[3]}/(($m[4]??"")?:1);
    if (!$b) return null;
    $c=isset($m[5]) && $m[5]!=='' ? ($m[5]==='-'?-1:1)*(int)($m[6]?:1)/(int)(($m[7]??"")?:1) : 0;
    $d=(int)($m[8]??0);
    $period=(in_array($m[2],['tan','cot'],true)?1:2)/abs($b);
    $poles=$points=[];
    for ($i=-4;$i<=8;$i++) {
        $x=($i/2-$c)/$b;
        $sin=[0,1,0,-1][($i+4)%4];
        $cos=[1,0,-1,0][($i+4)%4];
        $y=match ($m[2]) {
            'sin'=>$sin,'cos'=>$cos,'tan'=>$cos?0:null,'cot'=>$sin?0:null,
            'sec'=>$cos?:null,'csc'=>$sin?:null
        };
        if ($y===null) $poles[]=$x;
        else $points[]=[$x,$scale*$y+$d];
    }
    return ['function'=>$m[2],'all horizontal coordinates in multiples of pi'=>true,
        'period'=>$period,'phase shift'=>-$c/$b,'vertical shift'=>$d,'vertical scale'=>$scale,
        'vertical asymptotes (partial list)'=>$poles,'points'=>$points];
}

// For two closed lobes, reversing a cubic reverses its control polygon.
// Negated controls prove half-turn symmetry. The convex hull property rules
// out both axial reflections when the lobes stay in opposite quadrants.
function stemStudioPolarLobes(array $item): ?array {
    $params=$item['diagram']['params']??[];
    if (($item['diagram']['source']??'')!=='polar-grid' || !empty($params['curve_points']) ||
        !empty($params['curves']) || !is_string($params['curve_beziers']??null)) return null;
    $paths=json_decode($params['curve_beziers'],true,12)['paths']??null;
    if (!is_array($paths) || count($paths)!==1 || ($paths[0]['start']??null)!==[0,0]) return null;
    $segments=$paths[0]['segments']??null;
    if (!is_array($segments) || count($segments)<4 || count($segments)>100 || count($segments)%2) return null;
    $half=intdiv(count($segments),2);
    $controls=[[0,0]];
    $tip=0;
    $sx=$sy=0;
    foreach ($segments as $i=>$segment) {
        if (!is_array($segment) || !array_is_list($segment) || count($segment)!==3) return null;
        foreach ($segment as $point) {
            if (!is_array($point) || !array_is_list($point) || count($point)!==2) return null;
            foreach ($point as $v) if ((!is_int($v) && !is_float($v)) || !is_finite($v)) return null;
            $controls[]=$point;
        }
        if ($i>=$half) continue;
        [$x,$y]=$segment[2];
        if ($i===$half-1) {
            if ($x!=0 || $y!=0) return null;
        } else {
            if (!$x || !$y) return null;
            $sx=$x<=>0;
            $sy=$y<=>0;
        }
        // Sample only for an approximate size, never to decide symmetry.
        [$a,$b,$c,$d]=array_slice($controls,-4);
        for ($j=1;$j<=32;$j++) {
            $t=$j/32;
            $u=1-$t;
            $coordinate=static fn($k)=>$u**3*$a[$k]+3*$u**2*$t*$b[$k]+3*$u*$t**2*$c[$k]+$t**3*$d[$k];
            $tip=max($tip,hypot($coordinate(0),$coordinate(1)));
        }
    }
    $last=count($controls)-1;
    for ($j=0;$j<=3*$half;$j++) {
        [$x,$y]=$controls[$j];
        if ($sx*$x<0 || $sy*$y<0 || $x!=-$controls[$last-$j][0] || $y!=-$controls[$last-$j][1]) return null;
    }
    if (!$tip || $tip>($params['rmax']??0)) return null;
    return ['opposite closed lobes through origin'=>true,'quadrants'=>$sx===$sy?'I and III':'II and IV',
        'sampled maximum radius'=>round($tip,2),'origin symmetry'=>true,'polar axis symmetry'=>false,
        'vertical symmetry'=>false,'proof'=>'Reversed control points are negatives, all controls in opposite quadrants. The drawing alone does not specify an exact equation.'];
}
