<?php
// Reuse the native point-pair answer format and its safe String comparison.
require_once __DIR__.'/figurepoints.php';
global $allowedmacros;
array_push($allowedmacros,'figurelinesetup','figurelinecredit');

function figurelinebounds($xmax,$ymax): bool {
    return is_int($xmax) && $xmax>=2 && $xmax<=15 && is_int($ymax) && $ymax>=2 && $ymax<=15;
}

function figurelinecredit($response,$xmax,$ymax,$m,$d,$b,$requireIntercept,$subdivisions=1): int {
    if (!figurelinebounds($xmax,$ymax) || !is_string($response) || strlen($response)>200 ||
        str_contains($response,"\0") || !is_int($m) || !is_int($d) || $d<=0 || !is_int($b) ||
        !in_array($requireIntercept,[true,false,0,1],true) || !in_array($subdivisions,[1,2],true)) return 0;
    $pairs=figurepointspairs($response);
    if (count($pairs)!==2) return 0;
    $coordinate=$subdivisions===2?'[+-]?(?:[0-9]{1,2}|[0-9]{0,2}\.[05]0*)':'[+-]?[0-9]{1,2}';
    $scaledIntercept=$b*$subdivisions;
    if (!is_int($scaledIntercept)) return 0;
    $xs=[];
    foreach ($pairs as $pair) {
        if (!preg_match('/^('.$coordinate.') *, *('.$coordinate.')$/D',trim($pair),$match)) return 0;
        $scaled=[];
        foreach ([$match[1],$match[2]] as $value) {
            $whole=explode('.',$value,2)[0];
            $half=str_contains($value,'.5')?(str_starts_with($value,'-')?-1:1):0;
            $scaled[]=(int)$whole*$subdivisions+$half;
        }
        [$x,$y]=$scaled;
        if (abs($x)>$xmax*$subdivisions || abs($y)>$ymax*$subdivisions || isset($xs[$x])) return 0;
        // Scaling x, y and the intercept preserves the equation without rounding.
        $offset=$y-$scaledIntercept;
        if (!is_int($offset)) return 0;
        $lhs=$offset*$d;
        $rhs=$m*$x;
        if (!is_int($lhs) || !is_int($rhs) || $lhs!==$rhs) return 0;
        $xs[$x]=true;
    }
    return (int)(!$requireIntercept || isset($xs[0]));
}

function figurelinesetup($qn,$xmax,$ymax,$labelStride=null,$subdivisions=1,$openFrame=0): string {
    if (!figurelinebounds($xmax,$ymax) || !in_array($labelStride,[null,0,1,2,5,10],true) ||
        !in_array($subdivisions,[1,2],true) || !in_array($openFrame,[0,1],true)) return '';
    $midpoints=$subdivisions===2?' You can place points at whole- or half-unit coordinates.':'';
    if (($GLOBALS['stemStudioPaperGraph']??null) instanceof StemStudioPaperGraph) {
        $spec=['mode'=>'grid','xmin'=>-$xmax,'xmax'=>$xmax,'ymin'=>-$ymax,'ymax'=>$ymax];
        if ($labelStride!==null) $spec['labelStride']=$labelStride;
        if ($openFrame===1) $spec['openFrame']=true;
        return '<p>Mark two different grid points A and B.'.$midpoints.' Draw the line through them to both edges of the grid.</p>'.
            $GLOBALS['stemStudioPaperGraph']->sketch($spec);
    }
    $id=uniqid('figureline_');
    $setup=[$id,(int)$qn-1,$xmax,$ymax];
    if ($labelStride!==null || $subdivisions===2 || $openFrame===1) $setup[]=$labelStride;
    if ($subdivisions===2 || $openFrame===1) $setup[]=$subdivisions;
    if ($openFrame===1) $setup[]=$openFrame;
    $args=json_encode($setup,JSON_THROW_ON_ERROR);
    $js=file_get_contents(__DIR__.'/figurelocks.js')."\n".file_get_contents(__DIR__.'/figurepoints.js');
    return '<div id="'.$id.'"><p>Place two different points A and B to draw a line. Each square is one unit.'.$midpoints.
        ' The x-axis runs from -'.$xmax.' to '.$xmax.' and the y-axis from -'.$ymax.' to '.$ymax.
        '. You can also enter two x,y pairs separated by a semicolon.</p></div>'.
        '<script type="text/javascript">initstack.push(function(){'.$js."\n".'window.figurelineStart.apply(null,'.$args.');});</script>';
}
