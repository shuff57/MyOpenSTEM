<?php
// A shared reference is not a set of student answer fields. Convert only
// untouched imports with a separate printed task and private key for each part.
function stemStudioRecoverUnitChoices(array &$q): void {
    if (($q['worksheetImport']??null)!==true || ($q['type']??null)!=='multipart' ||
        !empty($q['approved']) || !is_int($q['points']??null) || $q['points']<1 || $q['points']>9998 ||
        !is_string($q['prompt']??null) || !is_string($q['referenceKey']??null) ||
        !is_string($q['sourceWarning']??'') || !is_array($q['parts']??null) || !array_is_list($q['parts']) ||
        array_diff(array_keys($q),['worksheetImport','type','title','prompt','points','referenceKey','parts',
            'sourceLabel','sourcePage','sourceWarning','sourceCheck','answerSeal','answerCheck','approved',
            'verified','answerVerified','verification'])) return;
    $directions=preg_replace('/\s+/u',' ',trim($q['prompt']));
    $count=count($q['parts']);
    if ($count<2 || $count>8) return;
    // A checked item may already contain a teacher's hand edits. Never
    // replace fields when the earlier check no longer matches the draft.
    if (isset($q['answerSeal']) && (!is_string($q['answerSeal']) ||
        ($seal=stemStudioAnswerSeal($q))===null || !hash_equals($seal,$q['answerSeal']))) return;
    if (preg_match('/\b(?:float|sink)\b/iu',$directions) && preg_match('/\bwater\b/iu',$directions) &&
        preg_match('/\bdensit(?:y|ies)\b/iu',$directions) &&
        !preg_match('~\b(?:assume|assuming)\b|\d\h*g\h*/\h*(?:mL|cm³)~iu',$directions) &&
        preg_match('/\b(?:if|unless|depends|assuming|otherwise)\b/iu',$q['referenceKey']) &&
        array_column($q['parts'],'type')===array_fill(0,$count,'essay')) {
        // Tap water does not have a universally exact density. Leave the
        // written explanation intact instead of inventing a single choice.
        stemStudioUnitReview($q,_('State the density to assume for water and check the equal-density case before grading.'));
        return;
    }
    $conversion=preg_match('/^(?:volume: )?convert the following measurements:$/iD',$directions);
    $units=match (strtolower($directions??'')) {
        'length: circle the best unit for measuring each distance:',
        'circle the best unit for measuring each distance:' => ['mm','cm','m','km'],
        'mass: circle the best unit for measuring each mass:',
        'circle the best unit for measuring each mass:' => ['mg','g','kg'],
        'volume: circle the best unit for measuring each volume:',
        'circle the best unit for measuring each volume:' => ['mL','L','kL'],
        default => null
    };
    if (!$units && !$conversion) return;
    $keys=preg_split('/\R/u',trim($q['referenceKey']));
    if (!$keys || count($keys)!==$count) return;
    // Match the importer’s original cent split, including the first-part
    // remainder. A teacher-weighted question needs a separate review.
    $cents=$q['points']*100;
    $share=intdiv($cents,$count);
    foreach ($q['parts'] as $i=>$part) {
        if (($part['type']??null)!=='essay' || !is_string($part['prompt']??null) ||
            array_diff(array_keys($part),['type','points','prompt','referenceKey']) ||
            (array_key_exists('referenceKey',$part) && $part['referenceKey']!=='') ||
            (!is_int($part['points']??null) && !is_float($part['points']??null)) ||
            (float)$part['points']!==($share+($i===0 ? $cents%$count : 0))/100.0) return;
    }
    if ($conversion) {
        require_once __DIR__.'/worksheetmetric.php';
        $metric=stemStudioVolumeConversions($q['parts'],$keys);
        if (!$metric) return;
        $q['parts']=$metric['parts'];
        $warning=_('Check the printed units, converted values and point values before assigning.');
        if ($metric['repeated']) $warning.=' '._('The last two parts repeat a printed label. Check their order and labels against the worksheet.');
        stemStudioUnitReview($q,$warning);
        return;
    }
    $parts=[];
    $seen=[];
    foreach ($q['parts'] as $i=>$part) {
        $rows=preg_split('/\R/u',trim($part['prompt']));
        if (!$rows) return;
        $rows=array_map('trim',$rows);
        $prompt=array_shift($rows);
        $letter=chr(97+$i);
        // Accept a typeset count in the item name but preserve the exact prompt.
        $plain=preg_replace('/\\\\\((\d{1,5})\\\\\)/u','$1',$prompt);
        if (!preg_match('/^'.$letter.'([.)])\h+([\p{L}\d][\p{L}\p{M}\d\h\x{2019}\x27-]{0,158}):$/uD',$plain,$label) ||
            preg_match('/\b(?:or|either|optional|except|only|explain|justify|points?|pts?|marks?|bonus)\b/iu',$label[2]) ||
            !preg_match('/^'.$letter.'([.)])\h+([a-zA-Z]+)$/D',trim($keys[$i]),$key)) return;
        if ($i===0) $punctuation=$label[1];
        $task=strtolower(preg_replace('/\h+/u',' ',trim($label[2])));
        if ($label[1]!==$punctuation || $key[1]!==$punctuation || isset($seen[$task]) ||
            count($rows)<2 || count(array_unique($rows))!==count($rows) ||
            array_diff($rows,$units) || !in_array($key[2],$rows,true)) return;
        $seen[$task]=true;
        $choice=['type'=>'choices','prompt'=>$prompt,'points'=>$part['points'],'correct'=>$key[2]];
        $wrong=1;
        foreach ($rows as $unit) if ($unit!==$key[2]) $choice['wrong'.$wrong++]=$unit;
        $parts[]=$choice;
    }
    $q['parts']=$parts;
    stemStudioUnitReview($q,_('Check each unit choice, correct answer and point value against the worksheet before assigning.'));
}

function stemStudioUnitReview(array &$q,string $notice): void {
    unset($q['answerSeal'],$q['answerCheck'],$q['sourceCheck']);
    if (!str_contains($q['sourceWarning']??'',$notice))
        $q['sourceWarning']=trim(($q['sourceWarning']??'').' '.$notice);
    stemStudioUpdateVerification($q);
}
