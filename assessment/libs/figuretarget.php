<?php
// A region is [x, y, rx, ry, credit]. Append 1 for an axis-aligned rectangle
// with half-width rx and half-height ry instead of an ellipse.
// The correct regions exist only on the server. Coordinates use percent from top left.
global $allowedmacros;
array_push($allowedmacros,'figuretargetsetup','figuretargetscore','figuretargetpartial','figuretargetkey');

function figuretargetpoints($text,$zones) {
    if (!is_scalar($text) || !is_array($zones)) return 0;
    // Match the player's spacing around the comma without ever joining
    // digits or accepting non-ASCII numerals.
    $space='[\p{Z}\x09-\x0D\x{FEFF}]*';
    $number='([0-9]{1,3}(?:\.[0-9])?)';
    if (!preg_match('/^'.$space.$number.$space.','.$space.$number.$space.'$/uD',(string)$text,$p) ||
        $p[1]>100 || $p[2]>100) return 0;
    $credit=0;
    foreach ($zones as $zone) {
        if (!is_array($zone) || !array_is_list($zone) ||
            !(count($zone)===5 || (count($zone)===6 && $zone[5]===1)) ||
            count(array_filter($zone,'is_numeric'))!==count($zone)) return 0;
        [$x,$y,$rx,$ry,$value]=$zone;
        if ($rx<=0 || $ry<=0 || $value<1 || $value>100) return 0;
        $dx=abs($p[1]-$x);
        $dy=abs($p[2]-$y);
        $inside=isset($zone[5]) ? $dx<=$rx && $dy<=$ry : ($dx/$rx)**2+($dy/$ry)**2 <= 1+1e-10;
        if ($inside) $credit=max($credit,(int)$value);
    }
    return $credit;
}

function figuretargetscore($answer,$zones) {
    $text=is_scalar($answer)?trim((string)$answer):'';
    if (figuretargetpoints($text,$zones)===100) return $text;
    return strcasecmp($text,'wrong')===0?'incorrect':'wrong';
}

function figuretargetpartial($answer,$zones) {
    $value=figuretargetpoints($answer,$zones);
    return ($value>0 && $value<100)?[trim((string)$answer),$value/100]:[];
}

function figuretargetkey($zones) {
    $centers=[];
    foreach ($zones as $zone) if ($zone[4]==100) {
        $band=($zone[5]??null)===1 && $zone[0]==50 && $zone[2]==50;
        $centers[]=$band ? $zone[1].'% down, any horizontal position' :
            $zone[0].'% across, '.$zone[1].'% down';
    }
    return implode(' or ',$centers);
}

function figuretargetsetup($answer,$qn,$encodedPath,$encodedAlt) {
    $decode=static fn($s)=>base64_decode(strtr($s,'-_','+/'),true);
    $path=$decode($encodedPath);
    if (!preg_match('~^/(?:img/(?:studio|quickscience)|assessment/qimages)/[a-z0-9-]+\.png$~D',$path)) return '';
    $alt=strtr(htmlspecialchars($decode($encodedAlt),ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8'),[chr(96)=>'&#96;',chr(36)=>'&#36;']);
    $url=htmlspecialchars($GLOBALS['imasroot'].$path,ENT_QUOTES,'UTF-8');
    $id=uniqid('figuretarget_');
    $saved=is_scalar($answer) && preg_match('/^[0-9., ]{1,16}$/D',(string)$answer)?(string)$answer:'';
    $args=json_encode([$id,(int)$qn-1,$saved],JSON_THROW_ON_ERROR);
    $js=file_get_contents(__DIR__.'/figurelocks.js')."\n".file_get_contents(__DIR__.'/figuretarget.js');
    return '<div id="'.$id.'" style="max-width:760px"><p class="studio-location">Mark one location or enter a pair of percentages across and down from the top left, from 0 to 100.</p>'.
        '<img src="'.$url.'" alt="'.$alt.'" style="display:block;width:100%;background:white;height:auto"></div>'.
        '<script type="text/javascript">initstack.push(function(){'.$js.'figuretargetStart.apply(null,'.$args.');});</script>';
}
