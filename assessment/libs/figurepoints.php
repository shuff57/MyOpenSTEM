<?php
require_once __DIR__.'/figurepointsgraph.php';
// Positions follow the printed letter order. A dash in place of a pair
// represents one unanswered point. Only labels and bounds go to the player.
global $allowedmacros;
array_push($allowedmacros,'figurepointssetup','figurepointscredit','figurepointsscore','figurepointspartial','figurepointskey',
    'figurepointsgraphsetup','figurepointsgraphcredit');

function figurepointsnormalize($answer) {
    return is_string($answer)?str_replace(['−','–','—','‒','―'],'-',trim($answer)):'';
}

// Match the player. Spaces are allowed beside existing separators, never
// inside a coordinate. Removing a tab here could turn "1 0" into "10".
function figurepointspairs(string $response): array {
    $value=preg_replace('/[\p{Z}\x09-\x0D\x{200B}\x{FEFF}]/u',' ',figurepointsnormalize($response));
    return $value===null?[]:explode(';',$value);
}

function figurepointscredit($response,$min,$max,$targets,$mode) {
    if (!is_string($response) || strlen($response)>200 || str_contains($response,"\0") ||
        !in_array($mode,['all','point','axis'],true) ||
        !is_int($min) || !is_int($max) || $max<2 || $max>10 || ($min!==0 && $min!==-$max) ||
        !is_array($targets) || !array_is_list($targets) || !$targets || count($targets)>12) return 0;
    $pairs=figurepointspairs($response);
    if (count($pairs)!==count($targets)) return 0;
    $earned=$total=0;
    foreach ($targets as $i=>$target) {
        if (!is_array($target) || !array_is_list($target) || count($target)!==3) return 0;
        [$x,$y,$weight]=$target;
        if (!is_int($x) || !is_int($y) || !is_int($weight) || $weight<1 || $weight>100 ||
            $x<$min || $x>$max || $y<$min || $y>$max) return 0;
        $total+=2*$weight;
        $pair=trim($pairs[$i]);
        if ($pair==='-') continue;
        if (!preg_match('/^(-?(?:10|[0-9])) *, *(-?(?:10|[0-9]))$/D',$pair,$m)) return 0;
        $a=(int)$m[1]; $b=(int)$m[2];
        if ($a<$min || $b<$min || $a>$max || $b>$max) return 0;
        $hits=(int)($a===$x)+(int)($b===$y);
        if ($hits===2 || $mode==='axis') $earned+=$hits*$weight;
    }
    return $mode==='all' ? (int)($earned===$total) : $earned/$total;
}

// Return the literal, validated response for native String comparison.
// Keep a malformed entry distinct from its case-insensitive rejection key.
function figurepointsscore($response,$credit) {
    $text=is_string($response)?trim($response):'';
    if ($credit==1) return $text;
    return strcasecmp(trim($text," \t\n\r\v\f"),'wrong')===0?'incorrect':'wrong';
}

function figurepointspartial($response,$credit) {
    return $credit>0 && $credit<1 && is_string($response) ? [trim($response),$credit] : [];
}

function figurepointskey($labels,$targets) {
    $pairs=[];
    foreach ($targets as $i=>$p) $pairs[]=$labels[$i].' ('.$p[0].', '.$p[1].')';
    return implode(', ',$pairs);
}

function figurepointssetup($qn,$labels,$min,$max) {
    if (($GLOBALS['stemStudioPaperGraph'] ?? null) instanceof StemStudioPaperGraph)
        return $GLOBALS['stemStudioPaperGraph']->points($labels,$min,$max);
    $id=uniqid('figurepoints_');
    $args=json_encode([$id,(int)$qn-1,$labels,$min,$max],JSON_THROW_ON_ERROR|JSON_HEX_TAG);
    $js=file_get_contents(__DIR__.'/figurelocks.js')."\n".file_get_contents(__DIR__.'/figurepoints.js');
    return '<div id="'.$id.'"><p>Place points on the grid from '.$min.' to '.$max.' or enter x,y pairs in order for '.
        implode(', ',str_split($labels)).'. Separate pairs with a semicolon. Use a dash for a missing point.</p></div>'.
        '<script type="text/javascript">initstack.push(function(){'.$js."\n".'window.figurepointsStart.apply(null,'.$args.');});</script>';
}

function figurepointsgraphdecode($encoded): ?array {
    if (!is_string($encoded) || strlen($encoded)>2048) return null;
    $json=base64_decode(strtr($encoded,'-_','+/'),true);
    return $json===false ? null : figurepointsgraphmodel(json_decode($json,true,8));
}

function figurepointsgraphcredit($response,$encoded,$targets,$mode) {
    if (!is_string($response) || strlen($response)>512 || str_contains($response,"\0") ||
        !in_array($mode,['all','point','axis'],true)) return 0;
    $model=figurepointsgraphdecode($encoded);
    if (!$model || !($goals=figurepointsgraphgoals($targets,$model))) return 0;
    $scatter=!empty($model['public']['scatter']);
    if ($scatter && ($mode!=='point' || array_unique(array_column($goals,2))!==[1])) return 0;
    $pairs=figurepointspairs($response);
    if (count($pairs)!==count($goals)) return 0;
    $decimal='([+-]?(?:\d{1,5}(?:\.\d{1,3})?|\.\d{1,3}))';
    $earned=$total=0;
    $remaining=[];
    if ($scatter) foreach ($goals as [$x,$y]) {
        $key=$x.','.$y;
        $remaining[$key]=($remaining[$key]??0)+1;
    }
    foreach ($goals as $i=>$goal) {
        $locks=$model['locks'][$i];
        $free=(int)($locks[0]===null)+(int)($locks[1]===null);
        $weight=$goal[2];
        // Double the weights so that one free coordinate can earn a whole
        // point and two free coordinates can split it without early rounding.
        if ($free) $total+=2*$weight;
        $pair=trim($pairs[$i]);
        if ($pair==='-') continue;
        if (!preg_match('/^'.$decimal.' *, *'.$decimal.'$/D',$pair,$matches)) return 0;
        $hits=0;
        $coords=[];
        foreach ($model['axes'] as $k=>$axis) {
            $n=figurepointsgraphtick((float)$matches[$k+1],$axis);
            if ($n===null || ($locks[$k]!==null && $locks[$k]!==$n)) return 0;
            $coords[]=$n;
            if ($locks[$k]===null && $goal[$k]===$n) ++$hits;
        }
        if ($scatter) {
            // Letters are handles, not point identities. Consume one
            // observation so repeats count only as often as printed.
            $key=implode(',',$coords);
            if (($remaining[$key]??0)>0) {
                --$remaining[$key];
                $earned+=2;
            }
            continue;
        }
        if (!$free) continue;
        if ($hits===$free) $earned+=2*$weight;
        elseif ($mode==='axis' && $hits===1) $earned+=$weight;
    }
    return $mode==='all' ? (int)($earned===$total) : $earned/$total;
}

function figurepointsgraphsetup($qn,$labels,$encoded) {
    $model=figurepointsgraphdecode($encoded);
    if (!$model || !is_string($labels) || !preg_match('/^[A-Z]{2,12}$/D',$labels) ||
        count(array_unique(str_split($labels)))!==strlen($labels) || strlen($labels)!==count($model['locks'])) return '';
    if (($GLOBALS['stemStudioPaperGraph'] ?? null) instanceof StemStudioPaperGraph)
        return $GLOBALS['stemStudioPaperGraph']->points($labels,null,null,$model['public']);
    $id=uniqid('figurepoints_');
    $graph=$model['public'];
    $args=json_encode([$id,(int)$qn-1,$labels,null,null,$graph],
        JSON_THROW_ON_ERROR|JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_QUOT|JSON_HEX_APOS);
    $args=strtr($args,[chr(96)=>'\u0060',chr(36)=>'\u0024']);
    $js=file_get_contents(__DIR__.'/figurelocks.js')."\n".file_get_contents(__DIR__.'/figurepoints.js');
    // A keyboard or text-only attempt needs the same bounds and givens.
    $info=[];
    foreach (['x','y'] as $k=>$name) {
        $axis=$graph[$name];
        $label=strtr(htmlspecialchars($axis['label'],ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8'),[chr(96)=>'&#96;',chr(36)=>'&#36;']);
        $info[]=$name.' ('.$label.') from '.$axis['min'].' to '.$axis['max'].' in steps of '.($model['axes'][$k][2]/1000).'.';
    }
    $pairs=[];
    foreach ($graph['locks'] as $i=>$pair) $pairs[]=$labels[$i].' ('.($pair[0]??'x').', '.($pair[1]??'y').')';
    $scatter=!empty($graph['scatter']);
    $data=$scatter?' data-studio-scatter="'.htmlspecialchars($encoded,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8').'"':'';
    $usage=$scatter?'Plot one point per row in any order, including repeated coordinates. Or type the x,y pairs.':
        'Place the points in order or enter x,y pairs for '.implode(', ',$pairs).'. Keep the given numbers.';
    return '<div id="'.$id.'"'.$data.'><p>'.implode(' ',$info).'</p><p>'.$usage.
        ' Separate pairs with a semicolon. Use a dash for a missing point.</p></div>'.
        '<script type="text/javascript">initstack.push(function(){'.$js."\n".'window.figurepointsStart.apply(null,'.$args.');});</script>';
}
