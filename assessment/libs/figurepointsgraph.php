<?php
// A labelled graph uses real units, including negative minima and decimal
// intervals. Validate the teacher's model and every attempt on integer ticks.
function figurepointsgraphvalue($v): ?int {
    if ((!is_float($v) && !is_int($v)) || !is_finite($v) || abs($v)>99999.999 ||
        round($v,3)!==(float)$v) return null;
    return (int)round($v*1000);
}

function figurepointsgraphtick($v,array $axis): ?int {
    $n=figurepointsgraphvalue($v);
    if ($n===null || $n<$axis[0] || $n>$axis[1] || ($n-$axis[0])%$axis[2]) return null;
    return $n;
}

function figurepointsgraphmodel($graph): ?array {
    if (!is_array($graph)) return null;
    // Line graphs use the original three fields. A coordinate exercise
    // can explicitly omit connecting segments without adding model data.
    $style=array_key_exists('connect',$graph);
    $scatter=($graph['scatter']??null)===true;
    if (count($graph)!==($style?4:3)+(int)$scatter || ($style && !is_bool($graph['connect'])) ||
        ($scatter && ($graph['connect']??null)!==false)) return null;
    $axes=[];
    foreach (['x'=>20,'y'=>14] as $key=>$limit) {
        $axis=$graph[$key]??null;
        if (!is_array($axis) || count($axis)!==5) return null;
        $label=$axis['label']??null;
        if (!is_string($label) || strlen($label)>104 || preg_match('/[\p{C}\p{Zl}\p{Zp}<>]/u',$label)!==0) return null;
        $label=trim(preg_replace('/\s+/u',' ',$label));
        if ($label==='' || strlen(mb_convert_encoding($label,'UTF-16LE','UTF-8'))>52) return null;
        $graph[$key]['label']=$label;
        $min=figurepointsgraphvalue($axis['min']??null);
        $max=figurepointsgraphvalue($axis['max']??null);
        $step=figurepointsgraphvalue($axis['step']??null);
        $divisions=$axis['divisions']??null;
        if ($min===null || $max===null || $min>=$max || !$step || $step<0 ||
            ($max-$min)%$step || !is_int($divisions) || $divisions<1 || $divisions>10 ||
            $step%$divisions) return null;
        $count=intdiv($max-$min,$step);
        if ($count>$limit || $count*$divisions>($scatter?100:40)) return null;
        $axes[]=[$min,$max,intdiv($step,$divisions)];
    }
    $locks=$graph['locks']??null;
    if (!is_array($locks) || !array_is_list($locks) || count($locks)<2 || count($locks)>12) return null;
    $free=false;
    foreach ($locks as $i=>$pair) {
        if (!is_array($pair) || !array_is_list($pair) || count($pair)!==2) return null;
        if ($scatter && $pair!==[null,null]) return null;
        foreach ($pair as $k=>$value) {
            if ($value===null) { $free=true; continue; }
            $locks[$i][$k]=figurepointsgraphtick($value,$axes[$k]);
            if ($locks[$i][$k]===null) return null;
        }
    }
    if (!$free) return null;
    return ['public'=>$graph,'axes'=>$axes,'locks'=>$locks];
}

function figurepointsgraphgoals($targets,array $model): ?array {
    if (!is_array($targets) || !array_is_list($targets) || count($targets)!==count($model['locks'])) return null;
    foreach ($targets as $i=>$target) {
        if (!is_array($target) || !array_is_list($target) || count($target)!==3 ||
            !is_int($target[2]) || $target[2]<1 || $target[2]>100) return null;
        foreach ($model['axes'] as $k=>$axis) {
            $n=figurepointsgraphtick($target[$k],$axis);
            $fixed=$model['locks'][$i][$k];
            if ($n===null || ($fixed!==null && $n!==$fixed)) return null;
            $targets[$i][$k]=$n;
        }
    }
    return $targets;
}
