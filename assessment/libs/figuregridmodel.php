<?php
// Positions alternate horizontal rows and vertical columns, starting with a row.
// Check the whole boundary, including contacts between nonadjacent sides.
function figuregridmeasure($lines) {
    if (!is_array($lines) || !array_is_list($lines)) return null;
    $n=count($lines);
    if ($n<4 || $n>16 || $n%2) return null;
    foreach ($lines as $v) if (!is_int($v) || $v<0 || $v>16) return null;
    $seen=$directions=[];
    $area=0;
    foreach ($lines as $i=>$axis) {
        $a=$lines[($i+$n-1)%$n];
        $b=$lines[($i+1)%$n];
        if ($a===$b) return null;
        $step=$b<=>$a;
        $directions[]=$step;
        if ($i%2===0) $area+=($a-$b)*$axis;
        for ($j=$a;$j!==$b;$j+=$step) {
            $point=$i%2 ? $axis*17+$j : $j*17+$axis;
            if (isset($seen[$point])) return null;
            $seen[$point]=true;
        }
    }
    return ['area'=>abs($area),'perimeter'=>count($seen),'turns'=>$directions];
}
