<?php
// A text answer describing a drawing does not establish that the student
// has a plotting surface. A labelled list is also not a single response.
function stemStudioCoordinateTask(array $q): ?string {
    if (empty($q['worksheetImport']) || ($q['type']??'')!=='essay' || !is_string($q['prompt']??null)) return null;
    $text=$q['prompt'];
    if (preg_match('/\bplot\s+(?:(?:the|these|all|each|following|labelled|labeled|given|ordered|of|coordinate)\s+){0,5}(?:points?|pairs?|coordinates?)\b/iu',$text))
        return 'draw';
    if (preg_match('/\bcoordinates\s+of\s+(?:the\s+)?points\s+[A-Z]\s*,\s*[A-Z]\b/iu',$text)) return 'read';
    return null;
}

function stemStudioCoordinateRows(string $prompt,string $key): ?array {
    if (!preg_match('/^(?:Workout\s+)?(?:Write down|Give|Find)\s+the coordinates of the points\s+'.
        '([A-Z](?:,\s*[A-Z]){1,11},?\s+and\s+[A-Z])\.?$/uD',trim($prompt),$m)) return null;
    $labels=preg_split('/,\s*(?:and\s+)?|\s+and\s+/u',$m[1]);
    if (count(array_unique($labels))!==count($labels)) return null;
    $answers=[];
    foreach (preg_split('/\h*;\h*|\R/u',rtrim(trim($key),'.')) as $entry) {
        if (!preg_match('/^([A-Z])\h*\(\h*([-−]?\d{1,4})\h*,\h*([-−]?\d{1,4})\h*\)$/uD',$entry,$match) ||
            isset($answers[$match[1]]) || !in_array($match[1],$labels,true)) return null;
        $answers[$match[1]]=[str_replace('−','-',$match[2]),str_replace('−','-',$match[3])];
    }
    if (count($answers)!==count($labels)) return null;
    $rows=[['Point','x','y']];
    foreach ($labels as $label) {
        [$x,$y]=$answers[$label];
        $rows[]=[$label,['answer'=>$x],['answer'=>$y]];
    }
    return $rows;
}

function stemStudioRecoverCoordinates(array &$q): void {
    $kind=stemStudioCoordinateTask($q);
    if (!$kind || !empty($q['approved']) || isset($q['qid'])) return;
    $warning=$kind==='draw' ? _('Students must plot points. Provide a graphing response or review the drawing manually before assigning.') :
        _('Check the point labels and supply a separate response for each coordinate.');
    if ($kind==='read' && !empty($q['diagram']['id']) && is_string($q['referenceKey']??null) &&
        !array_diff(array_keys($q),['worksheetImport','title','type','prompt','referenceKey','points','diagram',
            'sourceLabel','sourcePage','sourceWarning','sourceCheck','answerSeal','answerCheck','approved',
            'verified','answerVerified','verification']) &&
        ($rows=stemStudioCoordinateRows($q['prompt'],$q['referenceKey']))) {
        $q['type']='table';
        $q['table']=['rows'=>$rows,'exact'=>true];
        unset($q['referenceKey']);
        $warning=_('Each x and y coordinate has its own field. Check the labelled points, axis scales and grading shares against the drawing.');
    }
    if (!str_contains($q['sourceWarning']??'',$warning))
        $q['sourceWarning']=trim(($q['sourceWarning']??'').' '.$warning);
    unset($q['answerSeal'],$q['answerCheck'],$q['sourceCheck']);
    stemStudioUpdateVerification($q);
}
