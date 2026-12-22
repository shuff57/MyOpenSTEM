<?php
require_once __DIR__.'/figurepointsgraph.php';

// Only geometry belongs to the student. Segment numbers and weights are
// private, one-based and refer to successive vertices in printed order.
function figuresegmentslabels($labels): bool {
    return is_string($labels) && preg_match('/^[A-Z]{3,12}$/D',$labels) &&
        count(array_unique(str_split($labels)))===strlen($labels);
}

function figuresegmentsmodel($labels,$graph): ?array {
    if (!figuresegmentslabels($labels) || !is_array($graph) || count($graph)!==5 ||
        ($graph['mode']??null)!=='segments' || !in_array($graph['pick']??null,['one','many'],true)) return null;
    $vertices=$graph['vertices']??null;
    if (!is_array($vertices) || !array_is_list($vertices) || count($vertices)!==strlen($labels)) return null;
    // Use the plotter's axis limits and integer minor ticks. The placeholder
    // free coordinates needed by that validator never go to the student.
    $axes=figurepointsgraphmodel(['x'=>$graph['x']??null,'y'=>$graph['y']??null,'locks'=>[[null,null],[null,null]]]);
    if (!$axes) return null;
    $previous=null;
    foreach ($vertices as $pair) {
        if (!is_array($pair) || !array_is_list($pair) || count($pair)!==2) return null;
        $x=figurepointsgraphtick($pair[0],$axes['axes'][0]);
        if ($x===null || ($previous!==null && $x<=$previous) ||
            figurepointsgraphtick($pair[1],$axes['axes'][1])===null) return null;
        $previous=$x;
    }
    $public=['mode'=>'segments','pick'=>$graph['pick'],'x'=>$axes['public']['x'],
        'y'=>$axes['public']['y'],'vertices'=>$vertices];
    return ['public'=>$public,'axes'=>$axes['axes']];
}

function figuresegmentsdecode($labels,$encoded): ?array {
    if (!is_string($encoded) || strlen($encoded)>2048) return null;
    $json=base64_decode(strtr($encoded,'-_','+/'),true);
    return $json===false ? null : figuresegmentsmodel($labels,json_decode($json,true,8));
}

function figuresegmentsgoals($labels,$pick,$targets,$scoring): ?array {
    if (!figuresegmentslabels($labels) || !in_array($pick,['one','many'],true) ||
        !in_array($scoring,['all','segment'],true) || !is_array($targets) || !array_is_list($targets) ||
        !$targets || count($targets)>=strlen($labels) || ($pick==='one' && count($targets)!==1)) return null;
    $goals=[];
    $last=0;
    foreach ($targets as $pair) {
        if (!is_array($pair) || !array_is_list($pair) || count($pair)!==2) return null;
        [$index,$weight]=$pair;
        if (!is_int($index) || $index<=$last || $index>=strlen($labels) ||
            !is_int($weight) || $weight<1 || $weight>100 || ($scoring==='all' && $weight!==1)) return null;
        $goals[$index]=$weight;
        $last=$index;
    }
    return $goals;
}

function figuresegmentsparse($response,$labels,$pick): ?array {
    if (!is_string($response) || strlen($response)>200 || !figuresegmentslabels($labels) ||
        !in_array($pick,['one','many'],true)) return null;
    // Match the text player, including pasted spacing around separators.
    // Never join two letters across a space or accept a repeated reverse.
    $text=preg_replace('/[\p{Z}\x09-\x0D\x{200B}\x{FEFF}]/u',' ',$response);
    if ($text===null) return null;
    if (trim($text,' ')==='') return [];
    $parts=explode(',',$text);
    if (($pick==='one' && count($parts)!==1) || count($parts)>=strlen($labels)) return null;
    $selected=[];
    foreach ($parts as $part) {
        $pair=trim($part,' ');
        if (!preg_match('/^[a-zA-Z]{2}$/D',$pair)) return null;
        $pair=strtoupper($pair);
        $offset=strpos($labels,$pair);
        if ($offset===false) $offset=strpos($labels,strrev($pair));
        if ($offset===false || isset($selected[$offset+1])) return null;
        $selected[$offset+1]=true;
    }
    ksort($selected);
    return array_keys($selected);
}

function figuresegmentscredit($response,$labels,$encoded,$targets,$scoring) {
    $model=figuresegmentsdecode($labels,$encoded);
    if (!$model) return 0;
    $pick=$model['public']['pick'];
    $goals=figuresegmentsgoals($labels,$pick,$targets,$scoring);
    $selected=figuresegmentsparse($response,$labels,$pick);
    if (!$goals || !$selected) return 0;
    $earned=0;
    foreach ($selected as $index) {
        if (!isset($goals[$index])) return 0;
        $earned+=$goals[$index];
    }
    if (count($selected)===count($goals)) return 1;
    return $scoring==='segment' ? $earned/array_sum($goals) : 0;
}

function figuresegmentskey($labels,$targets) {
    $goals=figuresegmentsgoals($labels,'many',$targets,'segment');
    if (!$goals) return '';
    $pairs=[];
    foreach (array_keys($goals) as $index) $pairs[]=substr($labels,$index-1,2);
    return implode(',',$pairs);
}

function figuresegmentssetup($qn,$labels,$encoded) {
    $model=figuresegmentsdecode($labels,$encoded);
    if (!$model) return '';
    $graph=$model['public'];
    if (($GLOBALS['stemStudioPaperGraph']??null) instanceof StemStudioPaperGraph)
        return $GLOBALS['stemStudioPaperGraph']->segments($labels,$graph);

    // Preserve all plotted values for a text-only attempt, without hints
    // about the expected number, order or weights of the correct segments.
    $id=uniqid('figuresegments_');
    $bounds=$pairs=[];
    foreach (['x','y'] as $k=>$name) {
        $axis=$graph[$name];
        $label=strtr(htmlspecialchars($axis['label'],ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8'),[chr(96)=>'&#96;',chr(36)=>'&#36;']);
        $bounds[]=$name.' ('.$label.') from '.$axis['min'].' to '.$axis['max'].' in steps of '.($model['axes'][$k][2]/1000).'.';
    }
    foreach ($graph['vertices'] as $i=>$pair) $pairs[]=$labels[$i].' ('.$pair[0].', '.$pair[1].')';
    $directions=$graph['pick']==='one'
        ? 'Choose one segment or enter its two endpoint letters together.'
        : 'Choose all matching segments or enter the two endpoint letters of each. Separate pairs with commas.';
    $html='<div id="'.$id.'"><p style="overflow-wrap:anywhere">'.implode(' ',$bounds).'</p><p>The line connects '.
        implode(', ',$pairs).' in order.</p><p>'.$directions.' Either direction works. Use each segment only once.</p></div>';
    if (!is_readable(__DIR__.'/figurelocks.js') || !is_readable(__DIR__.'/figuresegments.js')) return $html;
    $args=json_encode([$id,(int)$qn-1,$labels,$graph],
        JSON_THROW_ON_ERROR|JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_QUOT|JSON_HEX_APOS);
    $args=strtr($args,[chr(96)=>'\u0060',chr(36)=>'\u0024']);
    $js=file_get_contents(__DIR__.'/figurelocks.js')."\n".file_get_contents(__DIR__.'/figuresegments.js');
    return $html.'<script type="text/javascript">initstack.push(function(){'.$js."\n".
        'window.figuresegmentsStart.apply(null,'.$args.');});</script>';
}
