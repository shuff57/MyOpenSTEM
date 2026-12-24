<?php
// A diagram with a word bank may have an answer for a pair of positions
// without identifying either one. Recover response locations, never pins or
// automatically scored answers. The complete original key stays on the item.
function stemStudioRecoverSeedFields(array $item): array {
    if (($item['worksheetImport']??null)!==true || ($item['type']??null)!=='essay' ||
        !empty($item['approved']) || ($item['parts']??[])!==[] ||
        !is_int($item['points']??null) || $item['points']<1 || $item['points']>9998 ||
        !is_string($item['prompt']??null) || mb_strlen($item['prompt'])>2000 ||
        !is_string($item['referenceKey']??null) || mb_strlen($item['referenceKey'])>4000 ||
        !is_string($item['sourceWarning']??'') ||
        !mb_check_encoding([$item['prompt'],$item['referenceKey']],'UTF-8') ||
        ($item['diagram']['source']??null)!=='geometry-diagram' ||
        !is_string($item['diagram']['id']??null) || trim($item['diagram']['id'])==='' ||
        !is_string($item['diagram']['params']['diagram']??null) ||
        empty(json_decode($item['diagram']['params']['diagram'],true)['nodes']) ||
        array_diff(array_keys($item),['type','title','prompt','points','diagram','worksheetImport','sourceLabel',
            'sourcePage','index','parts','referenceKey','sourceWarning','sourceCheck','answerCheck','answerSeal',
            'answerVerified','approved','verified','verification'])) return $item;

    $rows=preg_split('/\R/u',trim($item['prompt']));
    $title=array_shift($rows);
    if (!preg_match('/^Label (?:the )?parts of (?:a |an |the )?[\p{L} -]{1,60}[.:]?$/iuD',$title) ||
        !str_contains(implode('',$rows),'|')) return $item;
    $bank=[];
    foreach (explode('|',implode('|',$rows)) as $word) {
        $word=mb_strtolower(trim($word));
        if (!preg_match('/^\p{L}[\p{L}\p{M} \x27’-]{0,79}$/uD',$word) ||
            preg_match('/\b(?:and|or)\b/u',$word) || isset($bank[$word])) return $item;
        $bank[$word]=true;
    }
    $count=count($bank);
    if ($count<3 || $count>9) return $item;

    // Only the position names below may cross from a private reference
    // into a student prompt. A qualifier after a comma may reveal the answer.
    $order=['top left','top','top right','middle left','middle','middle right','bottom left','bottom','bottom right'];
    $parts=[];
    foreach (preg_split('/\R/u',trim($item['referenceKey'])) as $line) {
        if (!preg_match('/^-\h+([^:]+):\h+(.+)$/uD',trim($line),$m)) return $item;
        $where=explode(',',strtolower($m[1]),2);
        if (isset($where[1]) && preg_match('/\b(?:and|or|left|right|top|bottom|upper|middle|lower)\b/i',$where[1])) return $item;
        $positions=explode(' and ',trim($where[0]));
        $answers=explode(' and ',mb_strtolower(trim(explode('.',$m[2],2)[0])));
        if (count($positions)>2 || count($positions)!==count($answers)) return $item;
        foreach ($answers as $answer) {
            if (!isset($bank[$answer])) return $item;
            unset($bank[$answer]);
        }
        // Keep a grouped reference intact on both fields. Never match by order.
        $note=count($positions)===2 ? _('Shared reference. Check both positions together. The order does not assign the labels.') :
            _('Suggested label. Check the position against the drawing.');
        foreach ($positions as $position) {
            $slot=array_search(strtr($position,['upper '=>'top ','lower '=>'bottom ']),$order,true);
            if ($slot===false || isset($parts[$slot])) return $item;
            $parts[$slot]=['type'=>'essay','prompt'=>ucfirst($position),
                'referenceKey'=>$note."\n".$line];
        }
    }
    if ($bank || count($parts)!==$count) return $item;
    ksort($parts);
    $item['type']='multipart';
    $item['parts']=array_values($parts);
    $cents=$item['points']*100;
    foreach ($item['parts'] as $i=>$_)
        $item['parts'][$i]['points']=(intdiv($cents,$count)+($i<$cents%$count?1:0))/100;
    $notice=_('Grade these labels manually. Check every position against the drawing, resolve ambiguous labels and confirm the points before assigning.');
    $item['sourceWarning']=mb_substr(trim($notice.' '.($item['sourceWarning']??'')),0,500);
    unset($item['answerCheck'],$item['answerSeal'],$item['sourceCheck']);
    stemStudioUpdateVerification($item);
    return $item;
}
