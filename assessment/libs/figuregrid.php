<?php
require_once __DIR__.'/figuregridmodel.php';
global $allowedmacros;
array_push($allowedmacros,'figuregridsetup','figuregridcredit','figuregridscore','figuregridpartial','figuregridkey');

function figuregridcredit($response,$start,$goal,$rules,$partial) {
    if (!is_string($response) || strlen($response)>128 ||
        !preg_match('/^ *(?:[0-9]|1[0-6])(?: *, *(?:[0-9]|1[0-6])){3,15} *$/D',$response) ||
        !is_array($rules) || !array_is_list($rules) || !$rules || !in_array($partial,[0,1],true)) return 0;
    $actual=figuregridmeasure(array_map('intval',explode(',',$response)));
    $wanted=figuregridmeasure($goal);
    $base=figuregridmeasure($start);
    if (!$actual || !$wanted || !$base || $actual['turns']!==$base['turns'] || $wanted['turns']!==$base['turns']) return 0;
    $total=$earned=0;
    foreach ($rules as $rule) {
        if (!is_array($rule) || !array_is_list($rule) || count($rule)!==3) return 0;
        [$name,$tolerance,$weight]=$rule;
        if (!in_array($name,['area','perimeter'],true) || !isset($wanted[$name]) ||
            !is_int($tolerance) || $tolerance<0 || $tolerance>20 ||
            !is_int($weight) || $weight<1 || $weight>100) return 0;
        if (abs($actual[$name]-$wanted[$name])<=$tolerance) $earned+=$weight;
        unset($wanted[$name]);
        $total+=$weight;
    }
    return $partial ? $earned/$total : (int)($earned===$total);
}

function figuregridscore($answer,$credit) {
    $text=is_string($answer)?trim($answer):'';
    if ($credit==1) return $text;
    return strcasecmp($text,'wrong')===0?'incorrect':'wrong';
}
function figuregridpartial($answer,$credit) {
    return $credit>0 && $credit<1 ? [trim($answer),$credit] : [];
}
function figuregridkey($goal) {
    return 'One example in side order is '.implode(', ',$goal).'.';
}
function figuregridsetup($qn,$start,$show) {
    if (($GLOBALS['stemStudioPaperGraph'] ?? null) instanceof StemStudioPaperGraph)
        return $GLOBALS['stemStudioPaperGraph']->outline($start,$show);
    $id=uniqid('figuregrid_');
    $args=json_encode([$id,(int)$qn-1,$start,(bool)$show],JSON_THROW_ON_ERROR);
    $js=file_get_contents(__DIR__.'/figurelocks.js')."\n".file_get_contents(__DIR__.'/figuregrid.js');
    return '<div id="'.$id.'"><p>Move the sides or enter their positions in order. Alternate row and column '.
        'from 0 to 16, counting down and right from the top left. Start with '.implode(', ',$start).
        '. Keep every side facing the same direction. Sides cannot cross or overlap.</p></div>'.
        '<script type="text/javascript">initstack.push(function(){'.$js."\n".'window.figuregridStart.apply(null,'.$args.');});</script>';
}
