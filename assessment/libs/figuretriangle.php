<?php
// A=(0,0), C=(base,0), B=(offset,height). Responses are coordinate pairs.
global $allowedmacros;
array_push($allowedmacros,'figuretrianglesetup','figuretrianglecredit','figuretrianglescore',
    'figuretrianglepartial','figuretrianglekey');

function figuretrianglepoint($text,$base) {
    if (!is_string($text)) return null;
    // Accept the coordinate notation printed by the question and released key.
    $text=figuretrianglecanonical($text);
    if (preg_match('/^\s*\(([^()]*)\)\s*$/uD',$text,$wrapped)) $text=$wrapped[1];
    $n='(?:[0-9]{1,3}(?:\.[0-9]{1,2})?|\.[0-9]{1,2})';
    if (!preg_match('/^\s*([+-]?'.$n.')\s*,\s*(\+?'.$n.')\s*$/uD',$text,$m)) return null;
    $x=(float)$m[1];
    $y=(float)$m[2];
    return $x>=-$base && $x<=2*$base && $y<=2*$base ? [$x,$y] : null;
}

// The assessment's string scorer converts typographic minus signs to ASCII
// before comparing both full-credit and partial-credit answers.
function figuretrianglecanonical($text) {
    return str_replace(['‒','–','—','―','−'],'-',$text);
}

function figuretrianglemeasurements($base,$point) {
    [$x,$y]=$point;
    return ['offset'=>$x,'height'=>$y,'area'=>$base*$y/2,
        'perimeter'=>$base+hypot($x,$y)+hypot($base-$x,$y)];
}

function figuretrianglecredit($answer,$base,$goal,$rules,$partial) {
    $valid=static fn($v,$lo,$hi)=>(is_int($v) || is_float($v)) && is_finite($v) &&
        $v>=$lo && $v<=$hi && round($v,2)==$v;
    if (!$valid($base,1,100) || (int)$base!=$base || !is_array($goal) || !array_is_list($goal) ||
        count($goal)!==2 || !$valid($goal[0],-$base,2*$base) || !$valid($goal[1],0,2*$base) ||
        !is_array($rules) || !array_is_list($rules) || !$rules || count($rules)>4 ||
        !in_array($partial,[0,1],true) || !($point=figuretrianglepoint($answer,$base))) return 0;
    $actual=figuretrianglemeasurements($base,$point);
    $wanted=figuretrianglemeasurements($base,$goal);
    // Round each measurement before comparing. A tolerance boundary counts.
    $cents=static fn($v)=>(int)floor($v*100+0.50000001);
    $total=$earned=0;
    foreach ($rules as $rule) {
        if (!is_array($rule) || !array_is_list($rule) || count($rule)!==3) return 0;
        [$key,$tolerance,$weight]=$rule;
        if (!is_string($key) || !isset($wanted[$key]) || !$valid($tolerance,0,10000) ||
            !$valid($weight,1,100) || (int)$weight!=$weight) return 0;
        if (abs($cents($actual[$key])-$cents($wanted[$key]))<=$cents($tolerance)) $earned+=$weight;
        unset($wanted[$key]);
        $total+=$weight;
    }
    return $partial ? $earned/$total : (int)($earned==$total);
}

function figuretrianglescore($answer,$credit) {
    $text=is_string($answer)?trim($answer):'';
    if ($credit==1) return figuretrianglecanonical($text);
    return strcasecmp($text,'wrong')===0?'incorrect':'wrong';
}

function figuretrianglepartial($answer,$credit) {
    return $credit>0 && $credit<1 && is_string($answer) ? [figuretrianglecanonical(trim($answer)),$credit] : [];
}

function figuretrianglekey($goal) {
    return 'One example for B is ('.$goal[0].', '.$goal[1].').';
}

function figuretrianglesetup($answer,$qn,$base,$offset,$height,$showMeasurements=1) {
    if (($GLOBALS['stemStudioPaperGraph'] ?? null) instanceof StemStudioPaperGraph)
        return $GLOBALS['stemStudioPaperGraph']->triangle($base,$offset,$height,$showMeasurements);
    $id=uniqid('figuretriangle_');
    $saved=figuretrianglepoint($answer,$base) ? trim($answer) : '';
    $start=['base'=>(int)$base,'offset'=>(float)$offset,'height'=>(float)$height,
        'showMeasurements'=>(bool)$showMeasurements];
    $args=json_encode([$id,(int)$qn-1,$saved,$start],JSON_THROW_ON_ERROR);
    $js=file_get_contents(__DIR__.'/figurelocks.js')."\n".file_get_contents(__DIR__.'/figuretriangle.js');
    $max=2*$start['base'];
    return '<div id="'.$id.'" style="max-width:760px"><p>Base AC runs from (0, 0) to ('.$start['base'].
        ', 0). B starts at ('.$start['offset'].', '.$start['height'].'). Move B or enter its new coordinates. '.
        'Use an offset from −'.$start['base'].' to '.$max.' and a height from 0 to '.$max.
        ', separated by a comma. Use up to two decimal places.</p></div>'.
        '<script type="text/javascript">initstack.push(function(){'.$js."\n".'window.figuretriangleStart.apply(null,'.$args.');});</script>';
}
