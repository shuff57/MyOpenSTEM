<?php
// Whole-essay evidence cannot approve the square and the percentage fields.
function stemStudioPunnettNeedsReview(array $q): bool {
    if (($q['worksheetImport']??null)!==true) return false;
    if (($q['type']??null)==='multipart') return ($q['punnettParts']??null)===true;
    return ($q['type']??null)==='essay' && is_string($q['prompt']??null) &&
        preg_match('/\b(?:complete|fill in|draw) (?:a|the) Punnett\s+square\b/iu',$q['prompt']) &&
        preg_match_all('/%|\bpercent/iu',$q['prompt'])>=2;
}

// Read the two column and two row headings by position, independent of
// storage order. Only accept an otherwise empty, complete two-by-two grid.
function stemStudioPunnettHeadings(array $image): ?array {
    $raw=$image['params']['diagram']??null;
    if (($image['source']??null)!=='geometry-diagram' || !is_string($raw) || strlen($raw)>50000 ||
        !is_string($image['id']??null) || trim($image['id'])==='') return null;
    $d=json_decode($raw,true,16);
    if (!is_array($d) || array_diff(array_keys($d),['labels','segments','nodes']) ||
        !is_array($d['nodes']??null) || !is_array($d['segments']??null) || count($d['segments'])!==6 ||
        !is_array($d['labels']??null) || count($d['labels'])!==4) return null;
    $point=static fn($p)=>is_array($p) && array_is_list($p) && count($p)===2 &&
        is_int($p[0]) && is_int($p[1]) && min($p)>=0 && max($p)<=10000;
    $lines=[[],[]];
    foreach ($d['segments'] as $s) {
        if (!is_string($s['from']??null) || !is_string($s['to']??null) ||
            ($s['arrows']??'none')!=='none' || ($s['style']??'solid')!=='solid' ||
            (isset($s['width']) && (!is_numeric($s['width']) || $s['width']<=0)) ||
            array_diff(array_keys($s),['from','to','width','arrows','style'])) return null;
        $p=$d['nodes'][$s['from']]??null;
        $r=$d['nodes'][$s['to']]??null;
        if (!$point($p) || !$point($r) || $p===$r) return null;
        $axis=$p[0]===$r[0]?0:1;
        if ($p[$axis]!==$r[$axis]) return null;
        $span=[$p[1-$axis],$r[1-$axis]];
        sort($span);
        $lines[$axis][$p[$axis]]=$span;
    }
    $ticks=[];
    foreach ($lines as $axis=>$spans) {
        $ticks[$axis]=array_keys($spans);
        sort($ticks[$axis]);
        if (count($ticks[$axis])!==3) return null;
        [$lo,,$hi]=$ticks[$axis];
        foreach ($lines[1-$axis] as $span) if ($span!==[$lo,$hi]) return null;
    }
    $headings=[];
    foreach ($d['labels'] as $label) {
        if (!$point($label['at']??null) || !is_string($label['text']??null) ||
            !preg_match('/^[A-Za-z]$/D',$label['text']) || array_diff(array_keys($label),['at','text','size'])) return null;
        $p=$label['at'];
        $axis=$p[1]<$ticks[1][0]?0:1;
        [$lo,$mid,$hi]=$ticks[$axis];
        if ($p[1-$axis]>=$ticks[1-$axis][0] || $p[$axis]<=$lo || $p[$axis]>=$hi || $p[$axis]===$mid) return null;
        $slot=2*$axis+(int)($p[$axis]>$mid);
        if (isset($headings[$slot])) return null;
        $headings[$slot]=$label['text'];
    }
    ksort($headings);
    return array_values($headings);
}

function stemStudioPunnettFields(array $q): ?array {
    if (!is_int($q['points']??null) || $q['points']<1 || $q['points']>9998 ||
        mb_strlen($q['prompt'])>2000 || !is_string($q['referenceKey']??null) || mb_strlen($q['referenceKey'])>2000 ||
        !is_array($q['diagram']??null) || !($alleles=stemStudioPunnettHeadings($q['diagram']))) return null;
    $prompt=preg_split('/\R+/u',trim($q['prompt']));
    $key=preg_split('/\R+/u',trim($q['referenceKey']));
    if (count($prompt)!==5 || count($key)!==7 || !preg_match('/^Punnett square:$/iD',trim($key[0]))) return null;
    $upper=strtoupper($alleles[0]);
    $lower=strtolower($upper);
    $genotypes=[$upper.$upper,$upper.$lower,$lower.$lower];
    // The source must define the three named genotypes. A phenotype alone
    // cannot distinguish a hybrid from a homozygous dominant offspring.
    $name='[a-zA-Z -]{1,48}';
    if (preg_match('/_{2,}|\[blank\]/i',$prompt[0]) ||
        !preg_match('/\b([Dd]ominant '.$name.') \(([A-Za-z]{2})\), ([Hh]ybrid '.$name.') \(([A-Za-z]{2})\), (?:and )?'.
            '([Rr]ecessive '.$name.') \(([A-Za-z]{2})\)\.?$/D',trim($prompt[0]),$legend) ||
        [$legend[2],$legend[4],$legend[6]]!==$genotypes) return null;
    $names=array_map('strtolower',[$legend[1],$legend[3],$legend[5]]);
    $lookup=array_combine($names,$genotypes);
    $cross=strtolower(trim($prompt[1]));
    $parent='(?:a|the) ('.$name.') allele';
    if (preg_match('/^complete the punnett square for two parents with '.$parent.'\.?$/D',$cross,$m)) {
        $parents=[$m[1],$m[1]];
    } elseif (preg_match('/^complete the punnett square for a parent with '.$parent.' and another parent with '.$parent.'\.?$/D',$cross,$m)) {
        $parents=[$m[1],$m[2]];
    } else return null;
    if (!isset($lookup[$parents[0]],$lookup[$parents[1]])) return null;
    $expected=[$lookup[$parents[0]],$lookup[$parents[1]]];
    $pair=static fn($a,$b)=>$a<=$b?$a.$b:$b.$a;
    [$a,$b,$c,$d]=$alleles;
    $shown=[$pair($a,$b),$pair($c,$d)];
    sort($expected);
    sort($shown);
    if ($expected!==$shown || preg_split('/\h+/u',trim($key[1]))!==[$a,$b]) return null;
    $counts=array_fill_keys($genotypes,0);
    foreach ([$c,$d] as $i=>$row) {
        $cells=[$pair($a,$row),$pair($b,$row)];
        if (preg_split('/\h+/u',trim($key[$i+2]))!==[$row,...$cells]) return null;
        foreach ($cells as $cell) ++$counts[$cell];
    }
    // A key may abbreviate every descriptor by the same final noun.
    $noun=strrchr($names[0],' ');
    if (!str_ends_with($names[1],$noun) || !str_ends_with($names[2],$noun)) $noun='';
    $answers=[];
    foreach (array_slice($key,4) as $line) {
        if (!preg_match('/^('.$name.') \(([a-zA-Z]{2})\): (0|25|50|75|100)%$/D',trim($line),$m)) return null;
        $label=strtolower($m[1]);
        if (!isset($lookup[$label])) $label.=$noun;
        if (($lookup[$label]??null)!==$m[2] || isset($answers[$label]) || $counts[$m[2]]*25!==(int)$m[3]) return null;
        $answers[$label]=$m[3];
    }
    $parts=[['type'=>'essay','prompt'=>_('Write both rows of the square in order, with two genotypes per row.'),
        'rubric'=>_('Combines each row and column allele correctly in all four cells, preserving letter case | 1'),
        'referenceKey'=>implode("\n",array_slice($key,0,4))]];
    foreach (array_slice($prompt,2) as $line) {
        if (!preg_match('/^(?:_{2,}|\[blank\])\h*% chance of a ('.$name.') offspring\.?$/iD',trim($line),$m)) return null;
        $label=strtolower($m[1]);
        if (!isset($answers[$label])) return null;
        $parts[]=['type'=>'number','prompt'=>sprintf(_('Chance of a %s offspring (percent, enter a number from 0 to 100)'),$m[1]),
            'number'=>$answers[$label],'tolerance'=>'0'];
        unset($answers[$label]);
    }
    foreach ($parts as &$part) $part['points']=$q['points']/4;
    unset($part);
    return [implode("\n",array_slice($prompt,0,2)),$parts];
}

function stemStudioRecoverPunnett(array &$q): bool {
    if (($q['type']??null)!=='essay' || !stemStudioPunnettNeedsReview($q) || !empty($q['approved']) ||
        ($q['parts']??[])!==[] || array_intersect_key($q,array_flip(['variants','rubric','pin','table','tableCells',
            'bestOf','qid','figure','blankanswer','blankalt1','blankalt2','number','expression','equation','hintNotes',
            'units','tolerance','sigfigs']))) return false;
    foreach (array_keys($q) as $field) if (preg_match('/^(?:correct|wrong)\d*$/D',$field)) return false;
    $fields=stemStudioPunnettFields($q);
    if ($fields!==null) {
        [$q['prompt'],$q['parts']]=$fields;
        $q['type']='multipart';
        $q['punnettParts']=true;
        $notice=_('Check the parent alleles and all three percentages. Review the written square manually and adjust the four point values before assigning.');
    } else {
        $notice=_('Check the Punnett square, parents and percentage answers against the worksheet before assigning.');
    }
    if (!str_contains($q['sourceWarning']??'',$notice))
        $q['sourceWarning']=trim(($q['sourceWarning']??'').' '.$notice);
    unset($q['answerCheck'],$q['answerSeal'],$q['sourceCheck']);
    stemStudioUpdateVerification($q);
    return $fields!==null;
}
