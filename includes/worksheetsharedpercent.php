<?php
// A statistics exercise can print its preliminary estimates above the
// lettered questions. Only the fresh trace tells us whether those children
// carried printed scores. Never redistribute a saved teacher's draft.
function stemStudioLinkSharedPercentages(array &$item,array $nodes): void {
    if (!stemStudioParentBlank($item) || !empty($item['sourceWarning']) ||
        isset($item['referenceKey']) || stemStudioTracePrintedShares($nodes)!==[] ||
        count($nodes)!==count($item['parts'])) return;
    foreach ($nodes as $i=>$node) {
        if (isset($node['kind']['Multipart']) || $item['parts'][$i]['type']!=='essay') return;
    }

    $prompt=$item['prompt'];
    $children=implode("\n",array_column($item['parts'],'prompt'));
    $text=$prompt."\n".$children;
    if (str_contains($prompt,'|') || preg_match('/\b(?:responses?\h+[A-Z]\b|parts?\h+\d|points?|pts?|marks?|'.
        'optional|bonus|credit|skip|omit|leave|ignore|example|scratch|workspace|teacher|ungraded|same|'.
        'do\h+not|not\h+(?:required|graded|counted))\b/iu',$text)) return;

    // Require a different named quantity at every position. A second
    // occurrence in a child may already have a field for that estimate.
    $error='(?:standard\h+error|SE)';
    $margin='margin\h+of\h+error';
    if (preg_match('/\b(?:'.$error.'|'.$margin.')\b(?![’\x27]s\b)|±\h*(?:_{2,}|\[blank\])\h*%/iu',$children)) return;
    $segments=preg_split(STEM_STUDIO_BLANK,$prompt);
    $count=count($segments)-1;
    if ($count>2 || count($nodes)+$count>studioMultipartPartLimit($item)) return;
    $seen=$names=$fields=[];
    $linked='';
    for ($i=0;$i<$count;++$i) {
        if (!preg_match('/^\h*%(?![\pL\d])/u',$segments[$i+1])) return;
        $before=$segments[$i];
        if (preg_match('/\b('.$error.'|'.$margin.')\h*(?::|=|is|was|was\h+estimated\h+to\h+be)?\h*(?:about\h+)?$/iuD',$before,$m))
            $kind=preg_match('/^margin/iu',$m[1])?'margin':'error';
        elseif (preg_match('/\d\h*%\h*±\h*$/uD',$before)) $kind='margin';
        else return;
        if (isset($seen[$kind])) return;
        $seen[$kind]=true;
        $name='Response '.chr(65+$i);
        $names[]=$name;
        $linked.=$before.'('.$name.')';
        $fields[]=['type'=>'essay','prompt'=>$name.'. '._('Write the missing percentage.')];
    }
    $linked.=$segments[$count];
    if (mb_strlen($linked)>2000) return;
    $item['prompt']=$linked;
    $item['sharedResponses']=$names;
    $item['parts']=array_merge($fields,$item['parts']);
    foreach ($item['parts'] as $i=>&$part)
        $part['points']=stemStudioEvenCredit($item['points'],count($item['parts']),$i);
    unset($part);
    stemStudioHoldResponseLayout($item,_('Check the percentage blanks in the shared directions. Their written responses come before the original parts.'));
    // A later page check cannot vouch for this proposed split of the total.
    stemStudioHoldPrintedCredit($item);
}
