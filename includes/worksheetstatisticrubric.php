<?php
require_once __DIR__.'/worksheetstatisticoptions.php';

// The question is checked against its page before key generation. A local
// solution can support *both* conventions without choosing one for grading.
// Only these exact, blank layouts can be completed without a writer.
function stemStudioStatisticRubric(array $q): ?array {
    if (PHP_INT_SIZE<8 || !stemStudioPageConfirmed($q) ||
        array_diff(array_keys($q['sourceCheck']),['version','pageHash']) ||
        ($q['worksheetImport']??false)!==true || !is_int($q['sourcePage']??null) || $q['sourcePage']<1 ||
        !is_string($q['prompt']??null) || strlen($q['prompt'])>1600 ||
        !is_int($q['points']??null) || $q['points']<1 || $q['points']>9998 ||
        !is_array($q['responseLayout']??null) || array_diff(array_keys($q),
            ['worksheetImport','title','type','prompt','sourcePage','sourceLabel','sourceCheck','points',
                'verified','answerVerified','approved','verification','responseLayout','parts','diagram'])) return null;
    $layout=$q['responseLayout'];
    $fields=$layout['fields']??null;
    if (!is_array($fields) || !array_is_list($fields) || ($layout['owner']??null)!==0 ||
        !is_array($layout['figureBox']??null) || array_diff(array_keys($layout),['fields','owner','figureBox'])) return null;
    foreach ($fields as $f) {
        if (!is_array($f) || ($f['box']??null)!==[] || array_diff(array_keys($f),['kind','box'])) return null;
    }
    if (($q['type']??null)==='essay' && !isset($q['diagram']) && $layout['figureBox']===[] &&
        !isset($q['parts']) && count($fields)===1 && ($fields[0]['kind']??null)==='value') {
        $data=stemStudioSingleDeviationData($q['prompt']);
        if (!$data || !($key=stemStudioDeviationGuide($data))) return null;
        $q['referenceKey']=$key;
        $q['sourceWarning']=stemStudioDataSetNotice(false);
        return $q;
    }
    if (($q['type']??null)!=='multipart' || !is_array($q['parts']??null) ||
        !array_is_list($q['parts']) || count($fields)!==count($q['parts']) ||
        !in_array(count($fields),[4,5],true)) return null;
    foreach ($q['parts'] as $p) {
        if (!is_array($p) || ($p['type']??null)!=='essay' || !is_string($p['prompt']??null) ||
            array_diff(array_keys($p),['prompt','type','points']) ||
            (!is_int($p['points']??null) && !is_float($p['points']??null)) ||
            $p['points']<=0 || !is_finite($p['points'])) return null;
    }
    if (abs(array_sum(array_column($q['parts'],'points'))-$q['points'])>1e-8) return null;
    if (isset($q['diagram'])) return stemStudioScoreComparison($q);
    if ($layout['figureBox']!==[] || !($plan=stemStudioDataSetPlan($q,$data)) || !$data) return null;
    $plot=$plan['plot'];
    if ($plot) {
        $sets=stemStudioQuartileOptions($data);
        if (!$sets) return null;
        $guides=[];
        foreach (['exclude'=>'Exclude the median','include'=>'Include the median'] as $method=>$rule) {
            if ($method==='include' && $sets[$method]===$sets['exclude']) break;
            [$lo,$hi]=$sets[$method];
            $label=$sets['exclude']===$sets['include']?'':$rule.' for an odd count. ';
            $guides[0][]=$label.'Q1 = '.$lo.'.';
            $guides[2][]=$label.'Q3 = '.$hi.'.';
            $guides[3][]=$label.'Whiskers at '.$sets['min'].' and '.$sets['max'].
                ', box from '.$lo.' to '.$hi.', median at '.$sets['median'].'.';
        }
        $references=array_map(static fn($a)=>implode("\n",$a),$guides);
        $references[3].="\nCheck the scale and use one consistent quartile method.";
    } else {
        if (!($guide=stemStudioDeviationGuide($data))) return null;
        $references=[4=>$guide];
        if (!isset($plan['numbers'][0])) {
            $mean=stemStudioMeasureResult('mean',$data['values'],$data['places'],null);
            if (!$mean) return null;
            $references[0]='Mean = '.$mean.'. Accept an equivalent fraction or a suitably rounded decimal.';
        }
        if (!isset($plan['numbers'][2])) {
            $counts=array_count_values($data['values']);
            $modes=array_keys($counts,max($counts),true);
            if (count($modes)<2) return null;
            $values=array_map(static fn($v)=>stemStudioExactDecimal($v.'e-'.$data['places']),$modes);
            $references[2]=max($counts)===1?'No unique mode. Every value occurs once.':
                'All of these values tie for the highest frequency. Accept any order. '.implode(', ',$values).'.';
        }
    }
    foreach ($q['parts'] as $i=>&$part) {
        $value=$plan['numbers'][$i]??null;
        $kind=$value!==null?'value':($plot && $i===3?'drawing':'written');
        if (($fields[$i]['kind']??null)!==$kind) return null;
        if ($value!==null) {
            $part['type']='number';
            $part['number']=$value;
            $part['tolerance']='0';
        } elseif (isset($references[$i])) {
            $part['referenceKey']=$references[$i];
            if ($kind==='drawing') $part['sketch']=['mode'=>'freehand'];
        } else return null;
    }
    unset($part);
    $q['sourceWarning']=stemStudioDataSetNotice($plot);
    return $q;
}

// Use the exact variance numerator. Only print a rounded illustration if
// the integer checks confirm its precision. The radical remains authoritative.
function stemStudioDeviationGuide(array $data): ?string {
    $n=count($data['values']);
    if ($n<2 || $n>64) return null;
    $sum=stemStudioVarianceNumerator($data['values']);
    $scale=10**$data['places'];
    $unit=$data['unit']!==''?' '.$data['unit']:'';
    $lines=[];
    foreach (['Population'=>$n,'Sample'=>$n-1] as $name=>$den) {
        $d=$n*$den*$scale*$scale;
        if (!is_int($d)) return null;
        $factor=stemStudioGcd($sum,$d);
        $rounded=stemStudioDeviationValue($sum,$n*$den,$data['places'],4);
        $lines[]=$name.' (divide the sum of squared deviations by '.$den.') = √('.
            intdiv($sum,$factor).'/'.intdiv($d,$factor).')'.$unit.
            ($rounded===null?'':' ≈ '.$rounded.$unit).'.';
    }
    return implode("\n",$lines)."\nAccept either convention when used consistently and allow equivalent precision.";
}

// Two score lists with the same mean. Verify the complete text including
// names, declared sample size and table order. A different comparison,
// point rule, or requested statistic belongs on the normal writer route.
function stemStudioScoreComparison(array $q): ?array {
    if (count($q['parts'])!==4 || array_column($q['responseLayout']['fields'],'kind')!==array_fill(0,4,'written') ||
        !stemStudioSourceRect($q['responseLayout']['figureBox']) ||
        !is_string($q['diagram']['id']??null) || !preg_match('/^studio-[a-f0-9]{64}$/D',$q['diagram']['id']) ||
        array_diff(array_keys($q['diagram']),['id','alt']) ||
        !preg_match('/^Two (men|women|players|students) were playing (?:a [‘\x27]?friendly[’\x27]? game of )?([a-z]+)\.\R'.
            'The scores,? for each of their first ('.STEM_STUDIO_OBSERVATION_COUNT.') \2,? are shown below\.\R'.
            '([A-Z][a-z]{1,24}) \| ([\d |]+)\R([A-Z][a-z]{1,24}) \| ([\d |]+)$/uD',$q['prompt'],$m) ||
        $m[4]===$m[6]) return null;
    $n=stemStudioObservationCount($m[3]);
    if (!$n || $n<3 || $n>24) return null;
    [$intro,$one,$two,$comment]=array_column($q['parts'],'prompt');
    $group=$m[1];
    if (!preg_match('/^a\) Show that both '.$group.' scored the same mean\.$/iD',$intro) ||
        !preg_match('/^c\) Comment on what the two different standard deviations tell you about the '.
            $group.'[’\x27]s scores\.$/iuD',$comment)) return null;
    $totals=$spread=$tables=[];
    foreach ([1=>4,2=>6] as $i=>$offset) {
        $name=$m[$offset];
        if (!preg_match('/^b\) By drawing up (?:2|two) separate tables, calculate the standard deviation of both '.
            $group.'[’\x27]s scores: '.$name.'[’\x27]s table and standard deviation\.$/iuD',$q['parts'][$i]['prompt'])) return null;
        $cells=explode(' | ',$m[$offset+1]);
        if (count($cells)!==$n) return null;
        foreach ($cells as $v) if (!preg_match('/^(?:0|[1-9]\d{0,3})$/D',$v)) return null;
        $scores=array_map('intval',$cells);
        $sum=$totals[$i]=array_sum($scores);
        if ($sum%$n!==0) return null;
        $mean=intdiv($sum,$n);
        $diff=array_map(static fn($v)=>$v-$mean,$scores);
        $squares=array_map(static fn($v)=>$v*$v,$diff);
        $spread[$i]=array_sum($squares);
        $guide=stemStudioDeviationGuide(['values'=>$scores,'unit'=>'','places'=>0]);
        if (!$guide) return null;
        $tables[$i]=$name."\nScores | ".implode(' | ',$scores)."\nDifferences | ".implode(' | ',$diff).
            "\nSquared differences | ".implode(' | ',$squares)."\nSum = ".$spread[$i].".\n".$guide;
    }
    if ($totals[1]!==$totals[2] || $spread[1]===$spread[2]) return null;
    [$closer,$wider]=$spread[1]<$spread[2]?[$m[4],$m[6]]:[$m[6],$m[4]];
    $q['parts'][0]['referenceKey']='Both totals equal '.$sum.'. Each mean is '.$sum.' ÷ '.$n.' = '.$mean.'.';
    foreach ($tables as $i=>$table) $q['parts'][$i]['referenceKey']=$table;
    $q['parts'][3]['referenceKey']=$closer.' has the smaller standard deviation and more consistent scores. '.
        $wider.' has more spread about the same mean. Accept an equivalent interpretation.';
    $q['sourceWarning']=_('Grade the tables and comparison by hand. Use the same deviation convention for both rows.');
    return $q;
}

function stemStudioFillStatistics(array &$q): bool {
    if (!empty($q['approved']) || !empty($q['verified']) || !empty($q['answerVerified']) ||
        !($solved=stemStudioStatisticRubric($q)) || stemStudioAnswerSeal([])===null) return false;
    stemStudioRecordCheck($solved,'statistics-rubric');
    if (empty($solved['verified'])) return false;
    $q=$solved;
    return true;
}

// On reload recompute rather than trusting flags or treating a model's
// chosen convention as an automatic grade. Reordering JSON keys is harmless.
function stemStudioCheckedStatistics(array $q): bool {
    if (($q['answerCheck']??null)!=='statistics-rubric' || !is_string($q['answerSeal']??null) ||
        ($seal=stemStudioAnswerSeal($q))===null || !hash_equals($seal,$q['answerSeal'])) return false;
    $blank=$q;
    unset($blank['answerCheck'],$blank['answerSeal'],$blank['sourceWarning'],$blank['referenceKey']);
    if (isset($blank['parts'])) {
        if (!is_array($blank['parts'])) return false;
        foreach ($blank['parts'] as &$part) {
            if (!is_array($part)) return false;
            $part['type']='essay';
            unset($part['referenceKey'],$part['number'],$part['tolerance'],$part['sketch']);
        }
        unset($part);
    }
    $proof=stemStudioStatisticRubric($blank);
    if (!$proof) return false;
    $proof['answerCheck']='statistics-rubric';
    return stemStudioAnswerSeal($proof)===$seal;
}
