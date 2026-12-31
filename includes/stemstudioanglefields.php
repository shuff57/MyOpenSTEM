<?php
// Match the angle numbers on the page, never the order of the private key.
// A two-column list and its solution may have completely different orders.
function stemStudioRecoverAngleFields(array $item): array {
    if (($item['worksheetImport']??null)!==true || ($item['type']??null)!=='essay' ||
        !empty($item['approved']) || !is_int($item['points']??null) ||
        $item['points']<1 || $item['points']>9998 ||
        !is_string($item['prompt']??null) || mb_strlen($item['prompt'])>2000 ||
        !is_string($item['referenceKey']??null) || mb_strlen($item['referenceKey'])>2000 ||
        !is_string($item['sourceWarning']??'') ||
        array_diff(array_keys($item),['worksheetImport','type','points','prompt','title','index','diagram',
            'referenceKey','sourceLabel','sourcePage','sourceWarning','sourceCheck','approved',
            'answerCheck','answerSeal','answerVerified','verified','verification'])) return $item;
    $diagram=$item['diagram']??null;
    if (!is_array($diagram) || array_diff(array_keys($diagram),['id','kind','alt','pdfObjects']) ||
        ($diagram['kind']??'static-image')!=='static-image' ||
        !is_string($diagram['id']??null) || !preg_match('/^[a-z0-9-]{1,90}$/D',$diagram['id']) ||
        !is_string($diagram['alt']??null) || trim($diagram['alt'])==='' || mb_strlen($diagram['alt'])>500)
        return $item;

    // Consume the entire block of blanks. Keep givens and directions above it.
    $lines=preg_split('/\R/u',trim($item['prompt']));
    if (!$lines) return $item;
    $rows=[];
    while ($lines && str_contains(end($lines),'___')) $rows[]=array_pop($lines);
    $intro=trim(implode("\n",$lines));
    // The exact-text scorer below accepts both forms. Preserve any explicit
    // requirement to include or omit the sign for teacher review.
    if (stemStudioUnitInstruction($intro)!=='' || !stemStudioBareNumberAllowed($intro) ||
        preg_match('/\bdegree\h+(?:sign|symbol|mark)s?\b|\b(?:include|write|use|omit|enter|supply|without|with)\h+(?:(?:the|a)\h+)?°/iu',$intro))
        return $item;
    if (!$rows || str_contains($intro,'_') ||
        !preg_match('/\b(?:find|calculate|determine)\b.*\bangles?\b/isu',$intro) ||
        preg_match('/\b(?:work|steps?|explain|why|reason\w*|show|prove|proof|justify|choose|any|only|either|optional|radians?|decimal\w*|round\w*|draw|sketch)\b|\[blank\]/iu',$intro))
        return $item;

    $labels=[];
    foreach (array_reverse($rows) as $row) {
        $row=preg_replace('/\x5c\(\h*m\h*\x5cangle\h*([1-9][0-9]{0,2})\h*\x5c\)/u','m∠$1',trim($row));
        foreach (preg_split('/\h+(?=m\h*∠)/u',$row) as $field) {
            if (!preg_match('/^m\h*∠\h*([1-9][0-9]{0,2})\h*=\h*_{3,}\h*°?$/uD',$field,$m) ||
                isset($labels[$m[1]])) return $item;
            $labels[$m[1]]=true;
        }
    }
    $count=count($labels);
    if ($count<2 || $count>26) return $item;
    preg_match_all('/(?:∠|\x5cangle)\h*([0-9]+)\h*=/u',$intro,$givens);
    if (array_intersect($givens[1],array_keys($labels))) return $item;

    $entries=preg_split('/\s*[,;]\s*/u',preg_replace('/\.$/D','',trim($item['referenceKey'])));
    if (!$entries || count($entries)!==$count) return $item;
    $answers=[];
    foreach ($entries as $entry) {
        if (!preg_match('/^(?:m\h*)?∠\h*([1-9][0-9]{0,2})\h*=\h*([1-9][0-9]{0,2})\h*°$/uD',$entry,$m) ||
            !isset($labels[$m[1]]) || isset($answers[$m[1]]) || (int)$m[2]>180) return $item;
        $answers[$m[1]]=$m[2];
    }

    // Diagram label fields support more than eight answers on one figure.
    // State the exact input conventions of the string scorer to students.
    $prompt=$intro."\n"._('Enter each angle in whole degrees. Use digits without leading zeros or decimals. The ° sign is optional.');
    $warning=trim(($item['sourceWarning']??'').' '._('Check each angle against the diagram, then review the accepted spellings and points before approving.'));
    if (mb_strlen($prompt)>2000 || mb_strlen($warning)>500) return $item;
    $cents=$item['points']*100;
    $parts=[];
    foreach ($labels as $label=>$_) {
        $key=$answers[$label];
        $parts[]=['type'=>'string','prompt'=>sprintf(_('Angle %d (degrees) ___'),$label),
            'blankanswer'=>$key,'blankalt1'=>$key.'°','blankalt2'=>$key.' °',
            'points'=>(intdiv($cents,$count)+(count($parts)<$cents%$count?1:0))/100];
    }
    $item['type']='multipart';
    $item['prompt']=$prompt;
    $item['parts']=$parts;
    $item['sourceWarning']=$warning;
    unset($item['sourceCheck'],$item['answerCheck'],$item['answerSeal']);
    stemStudioUpdateVerification($item);
    return $item;
}
