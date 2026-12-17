<?php
// Never accept a model-supplied expression. Reconstruct the printed line
// from two distinct visible lattice intersections, including vertical lines.
function stemStudioMixedGrid(array $row): ?array {
    $type=$row['drawing']??'';
    if (!in_array($type,['blank','line'],true)) return null;
    $numbered=$row['numbered']??true;
    if (!$numbered && $type!=='blank') return null;
    $spec=stemStudioBlankGridSpec(['allBlankUnitGrids'=>true,'numbered'=>$numbered]+$row);
    if (!$spec) return null;
    $points=$row['intersections']??null;
    if ($type==='blank') return $points===[] && (str_contains($row['prompt'],'=') ||
        (preg_match('/\bslope\b/i',$row['prompt']) && preg_match('/y[- ]intercept/i',$row['prompt']) &&
        preg_match('/\bgraph\b/i',$row['prompt']))) ? $spec : null;
    if (!is_array($points) || !array_is_list($points) || count($points)!==4) return null;
    foreach ($points as $i=>$v) if (!is_int($v) || abs($v)>$row[$i%2?'yHalf':'xHalf']) return null;
    [$x,$y,$u,$v]=$points;
    if ($x===$u && $y===$v) return null;
    if ($x===$u) $line='x = '.$x;
    else {
        $dx=$u-$x;
        $dy=$v-$y;
        $c=$y*$dx-$x*$dy;
        if ($dx<0) { $dx=-$dx; $dy=-$dy; $c=-$c; }
        $line='y = ('.$dy.'x'.sprintf('%+d',$c).')/'.$dx;
    }
    $spec['params']['equations']=$line;
    $spec['params']['eq1_arrows']='Both ends';
    $spec['params']['eq1_color']='#1f5fbf';
    return $spec;
}
