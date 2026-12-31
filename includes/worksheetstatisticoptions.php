<?php
require_once __DIR__.'/worksheetdatasets.php';
require_once __DIR__.'/worksheetdeviation.php';

// This read-only action supplies candidate keys to the teacher. It cannot
// approve an import or issue an independent answer or source check.
function stemStudioStatisticOptions(array $q): ?array {
    // Permit a teacher to replace a checked written guide with one
    // explicit rule. Only project the original layout on this local copy.
    if (($q['answerCheck']??null)==='statistics-rubric') {
        require_once __DIR__.'/worksheetstatisticrubric.php';
        if (!stemStudioCheckedStatistics($q)) return null;
        unset($q['answerSeal'],$q['answerCheck'],$q['answerVerified'],$q['verified'],$q['verification']);
        if (isset($q['parts'][3])) unset($q['parts'][3]['sketch']);
        if ($q['type']==='essay') $q['sourceWarning']=stemStudioUnconfirmedNotice();
    }
    if (PHP_INT_SIZE<8 || ($q['worksheetImport']??null)!==true || ($q['approved']??false)!==false ||
        ($q['verified']??false)!==false || ($q['answerVerified']??false)!==false || ($q['verification']??'')!=='' ||
        !is_int($q['sourcePage']??null) || $q['sourcePage']<1 || !stemStudioPageConfirmed($q) ||
        !is_int($q['points']??null) || $q['points']<1 || $q['points']>9998 ||
        !is_string($q['prompt']??null) || strlen($q['prompt'])>1600 || !is_array($q['responseLayout']??null) ||
        array_diff(array_keys($q['sourceCheck']),['version','pageHash']) ||
        array_diff(array_keys($q),['type','prompt','title','points','worksheetImport','approved','verified',
            'verification','answerVerified','sourcePage','sourceLabel','sourceCheck','responseLayout','sourceWarning',
            'librarySection','referenceKey','parts'])) return null;
    $layout=$q['responseLayout'];
    $fields=$layout['fields']??null;
    if (!is_array($fields) || !array_is_list($fields) || ($layout['owner']??null)!==0 ||
        ($layout['figureBox']??null)!==[] || array_diff(array_keys($layout),['owner','figureBox','fields'])) return null;
    foreach ($fields as $field) {
        if (!is_array($field) || ($field['box']??null)!==[] || array_diff(array_keys($field),['kind','box'])) return null;
    }
    if (($q['type']??null)==='essay') {
        if (array_key_exists('parts',$q) || count($fields)!==1 || ($fields[0]['kind']??null)!=='value' ||
            !is_string($q['referenceKey']??null) || trim($q['referenceKey'])==='' ||
            !in_array($q['sourceWarning']??'',[stemStudioUnconfirmedNotice(),stemStudioHoldNotices()['unchecked']],true))
            return null;
        $data=stemStudioSingleDeviationData($q['prompt']);
        return $data?stemStudioDeviationOptions($data,false):null;
    }
    if (array_key_exists('referenceKey',$q) || !is_array($q['parts']??null) || !array_is_list($q['parts']) ||
        count($q['parts'])!==count($fields) || !($plan=stemStudioDataSetPlan($q,$data)) || !$data ||
        ($q['sourceWarning']??null)!==stemStudioDataSetNotice($plan['plot'])) return null;

    // Keep every previously keyed field. A different value, grading rule or
    // response order needs direct review, even if the prompt still matches.
    foreach ($q['parts'] as $i=>$part) {
        if (!is_array($part) || !is_string($part['prompt']??null) ||
            (!is_int($part['points']??null) && !is_float($part['points']??null)) ||
            !is_finite($part['points']) || $part['points']<=0) return null;
        $value=$plan['numbers'][$i]??null;
        $kind=$value!==null?'value':($plan['plot'] && $i===3?'drawing':'written');
        if (($fields[$i]['kind']??null)!==$kind) return null;
        if ($value!==null) {
            if (($part['type']??null)!=='number' || ($part['tolerance']??null)!=='0' ||
                !is_string($part['number']??null) || !stemStudioLosslessNumber($part['number']) ||
                stemStudioExactDecimal($part['number'])!==$value ||
                array_diff(array_keys($part),['type','prompt','points','number','tolerance'])) return null;
        } elseif (($part['type']??null)!=='essay' || !is_string($part['referenceKey']??null) ||
            trim($part['referenceKey'])==='' || array_diff(array_keys($part),['type','prompt','points','referenceKey'])) return null;
    }
    if (abs(array_sum(array_column($q['parts'],'points'))-$q['points'])>1e-8) return null;
    if ($plan['plot']) return stemStudioQuartileOptions($data);
    return stemStudioDeviationOptions($data,!isset($plan['numbers'][0]));
}

// Only an unspecified convention may be chosen here. Parse the whole task,
// including observation count and units. Do not infer a subset or drop an
// instruction, a requested precision or a second statistic.
function stemStudioSingleDeviationData(string $text): ?array {
    if (strpbrk($text,'<>\\$')!==false || preg_match('/\bexclude\b/i',$text)) return null;
    $count=$measurement=null;
    if (preg_match('/^(?:On an? (?:class|field) trip, )?(?:[A-Z][a-z]{1,24}|[Aa] student) '.
        '(?:collects?|selects?) ('.STEM_STUDIO_OBSERVATION_COUNT.') [a-z]{2,24} and measures? their '.
        '(lengths|masses|heights|weights)[.:]\s+/uD',$text,$intro)) {
        $count=stemStudioObservationCount($intro[1]);
        $measurement=$intro[2];
        $text=substr($text,strlen($intro[0]));
    }
    $facts=stemStudioDeviationFacts($text,$data);
    if (!$facts || $facts['convention']!==null || $data['round']!==null ||
        ($count!==null && $count!==count($data['values'])) ||
        !in_array($data['unit'],['','mm','cm','m','km','mg','g','kg','ms','s','min','h'],true)) return null;
    // Matching symbols throughout a list do not prove that the list has
    // the stated dimension. Check both the story and the list heading.
    $dimensions=['lengths'=>'m','heights'=>'m','masses'=>'g','weights'=>'g','times'=>'s'];
    if (preg_match('/\b(lengths|heights|masses|times|temperatures)\b/i',$text,$m)) {
        $heading=strtolower($m[1]);
        if (!isset($dimensions[$heading]) || ($measurement!==null && $heading!==$measurement)) return null;
        $measurement=$heading;
    }
    if ($measurement!==null && (stemStudioObservationUnits($data['unit'])[0]!==$dimensions[$measurement] ||
        min($data['values'])<0)) return null;
    return $data;
}

function stemStudioDeviationOptions(array $data,bool $includeMean): ?array {
    $values=$data['values'];
    $places=$data['places'];
    $n=count($values);
    $top=stemStudioVarianceNumerator($values);
    $result=['kind'=>'deviation','unit'=>$data['unit'],'count'=>$n];
    $possible=false;
    for ($p=0;$p<=4;$p++) {
        $mean=$includeMean?stemStudioMeasureResult('mean',$values,$places,$p):null;
        if ($includeMean) $result['mean'][]=$mean!==null && stemStudioLosslessNumber($mean)?$mean:null;
        foreach (['sample'=>$n-1,'population'=>$n] as $method=>$denominator) {
            $answer=stemStudioDeviationValue($top,$n*$denominator,$places,$p);
            // No implicit rule for exact ties, no floating-point fallback.
            if ($answer!==null && !stemStudioLosslessNumber($answer)) $answer=null;
            $result[$method][]=$answer;
            if ($answer!==null) $possible=true;
        }
    }
    return $possible?$result:null;
}

function stemStudioQuartileOptions(array $data): ?array {
    $values=$data['values'];
    sort($values,SORT_NUMERIC);
    $places=$data['places'];
    $n=count($values);
    $median=static fn($a)=>stemStudioMeasureResult('median',$a,$places,null);
    $result=['kind'=>'quartiles','count'=>$n,'median'=>$median($values),
        'min'=>stemStudioExactDecimal($values[0].'e-'.$places),
        'max'=>stemStudioExactDecimal($values[$n-1].'e-'.$places)];
    foreach (['exclude'=>intdiv($n,2),'include'=>intdiv($n+1,2)] as $method=>$half) {
        $low=$median(array_slice($values,0,$half));
        $high=$median(array_slice($values,-$half));
        if ($low===null || $high===null || !stemStudioLosslessNumber($low) || !stemStudioLosslessNumber($high)) return null;
        $result[$method]=[$low,$high];
    }
    return $result;
}
