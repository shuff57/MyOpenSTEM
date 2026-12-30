<?php
// A single solution check cannot certify the alignment of a flattened grid.
function stemStudioDensityNeedsReview(array $q): bool {
    if (($q['worksheetImport']??false)!==true) return false;
    if (($q['type']??'')==='multipart') return ($q['densityRows']??false)===true;
    return ($q['type']??'')==='essay' &&
        is_string($q['prompt']??null) &&
        preg_match('/^\h*Formula\h*\|\h*Mass\h*\|\h*Volume\h*\|\h*Density\h*\|\h*(?:Sink|Float)\??\h*\|\h*(?:Sink|Float)\??\h*$/imu',
            str_replace(["\r\n","\r"],"\n",$q['prompt']))===1;
}

// Retain written work. Verify the teacher's entries against the two printed
// measurements, never fill absent key cells from the calculation.
function stemStudioDensityRows(string $prompt,string $key): ?array {
    $sections=preg_split('/^\h*Formula\h*\|\h*Mass\h*\|\h*Volume\h*\|\h*Density\h*\|\h*Sink\?\h*\|\h*Float\?\h*$/imu',
        str_replace(["\r\n","\r"],"\n",$prompt));
    if (count($sections)!==2) return null;
    $intro=trim($sections[0]);
    // Replace only the unambiguous paper marking instruction. Keep the
    // surrounding lesson and rounding directions for all the written rows.
    $intro=preg_replace('/\bplace\s+an?\s+X\s+in\s+the\s+column\s+if\s+the\s+substance\s+will\s+'.
        '(?:float\s+or\s+sink|sink\s+or\s+float)\s+in\s+water\.\s*/iu','',$intro);
    if (!preg_match('/\bdensity of water\s*=\s*1\h*g\/cm³(?![\pL\d])/iu',$intro) ||
        !preg_match('/\bround answers to the tenths place\.?$/iuD',$intro,$rounding)) return null;
    // Do not override selective work, a second rounding rule or a different
    // convention for marking the response columns.
    $directions=substr($intro,0,-strlen($rounding[0]));
    if (preg_match('/\||_{2,}|\[blank\]|\b(?:points?|pts?|choose|select|skip|optional|only|except|omit|'.
        'rows?|columns?|mark|check|place|circle|round(?:ed|ing)?|(?:answer|complete|do|solve)\s+'.
        '(?:the\s+)?(?:any|first|last|odd|even|one|two|three|four|five|\d+)|'.
        'explain|justify|draw|describe|identify|compare)\b/iu',$directions)) return null;
    $intro.="\n\n"._('For each row, write the formula, the missing measurement with units, and either Sink or Float. Use the density before rounding to decide whether the sample sinks or floats.');
    if (mb_strlen($intro)>2000) return null;
    $rows=explode("\n",trim($sections[1]));
    $count=count($rows);
    if ($count<2 || $count>12) return null;
    // Each pair of decision columns occupies two lines. Trimming the
    // entire key can remove the very last empty cell, but no interior one.
    $lines=array_map('trim',explode("\n",rtrim(str_replace(["\r\n","\r"],"\n",$key))));
    if (count($lines)===4*$count-1) $lines[]='';
    if (count($lines)!==4*$count) return null;
    $units=[1=>'g',2=>'cm³',3=>'g/cm³'];
    $labels=[1=>_('Mass'),2=>_('Volume'),3=>_('Density')];
    $formulas=[1=>'m=d×v',2=>'v=m/d',3=>'d=m/v'];
    $parts=[];
    foreach ($rows as $i=>$row) {
        $cells=array_map('trim',explode('|',$row));
        if (count($cells)!==6 || $cells[0]!=='___' || $cells[4]!=='___' || $cells[5]!=='___') return null;
        $values=$givens=[];
        foreach ($units as $j=>$unit) {
            if ($cells[$j]==='___') {
                $missing=$j;
                continue;
            }
            if (!preg_match('~^((?:0|[1-9]\d{0,5})(?:\.\d{1,5})?)\h+'.$unit.'$~uD',$cells[$j],$m) ||
                (float)$m[1]<=0) return null;
            $values[$j]=(float)$m[1];
            $givens[]=$labels[$j].' '.$cells[$j];
        }
        if (count($values)!==2) return null;
        [$formula,$measurement,$sink,$float]=array_slice($lines,4*$i,4);
        if (strtolower(preg_replace('/\h+/u','',$formula))!==$formulas[$missing] ||
            !preg_match('~^((?:0|[1-9]\d{0,11})\.\d)\h+'.$units[$missing].'$~uD',$measurement,$m)) return null;
        $expected=match($missing) {
            1=>$values[3]*$values[2], 2=>$values[1]/$values[3], 3=>$values[1]/$values[2]
        };
        $density=$values[3]??$expected;
        if (round($expected,1)!==(float)$m[1] || $density===1.0 ||
            [$sink,$float]!==($density>1?['X','']:['','X'])) return null;
        $parts[]=['type'=>'essay',
            'rubric'=>sprintf(_('Uses a valid formula for %s | 1'),mb_strtolower($labels[$missing]))."\n".
                _('Gives the correct measurement to the nearest tenth with units | 1')."\n".
                _('Correctly predicts whether the sample sinks or floats in water | 1'),
            'prompt'=>sprintf(_('Row %d. %s. Find the missing %s and decide whether the sample sinks or floats.'),
                $i+1,implode(', ',$givens),mb_strtolower($labels[$missing])),
            'referenceKey'=>$formula."\n".$measurement."\n".($sink==='X'?_('Sink'):_('Float'))];
    }
    return [$intro,$parts];
}

function stemStudioRecoverDensity(array &$q): bool {
    if (($q['type']??'')!=='essay' || !stemStudioDensityNeedsReview($q) || !empty($q['approved']) || !empty($q['parts']) ||
        array_intersect_key($q,array_flip(['variants','rubric','pin','table','tableCells','bestOf',
            'qid','figure','blankanswer','number','expression','equation','hintNotes','units','tolerance','sigfigs']))) return false;
    foreach (array_keys($q) as $field) if (preg_match('/^(?:correct|wrong)\d*$/D',$field)) return false;
    $rows=null;
    if (is_int($q['points']??null) && $q['points']>=1 && $q['points']<=9998 &&
        is_string($q['referenceKey']??null) && strlen($q['referenceKey'])<=4000)
        $rows=stemStudioDensityRows($q['prompt'],$q['referenceKey']);
    $notice=_('The density table is still one response. Check the formula, measurement, units and sink or float mark for each row against the original before assigning.');
    if ($rows!==null) {
        [$q['prompt'],$parts]=$rows;
        $count=count($parts);
        $cents=100*$q['points'];
        foreach ($parts as $i=>$part) $parts[$i]['points']=(intdiv($cents,$count)+($i<$cents%$count?1:0))/100;
        $q['type']='multipart';
        // Even a later model recheck must leave these grading choices to the teacher.
        $q['densityRows']=true;
        $q['parts']=$parts;
        $notice=_('Review each density row, including units, sink or float marks, rubric and point values. Adjust the grading for each row as needed.');
    }
    if (!str_contains($q['sourceWarning']??'',$notice))
        $q['sourceWarning']=trim(($q['sourceWarning']??'').' '.$notice);
    unset($q['answerCheck'],$q['answerSeal'],$q['sourceCheck']);
    stemStudioUpdateVerification($q);
    return $rows!==null;
}

// Keep both requested values separate. Require the diagram-free block
// problem to state its measurements and the key to show both exact results.
function stemStudioVolumeDensityPair(array $q): bool {
    return !empty($q['worksheetImport']) && ($q['type']??'')==='essay' && is_string($q['prompt']??null) &&
        preg_match('/\bwhat\s+is\s+its\s+volume\s+and\s+density\?\s*$/iuD',$q['prompt'])===1;
}

function stemStudioBlockMeasurements(string $prompt,string $key): ?array {
    $n='([0-9]{1,5}(?:\.[0-9]{1,5})?)';
    $text=preg_replace('/\s+/u',' ',str_replace(['\(','\)'],'',trim($prompt)));
    if (!preg_match('~\b(?:a|the) block of [\p{L} -]{1,35} has a mass of '.$n.' g\. It is '.$n.' cm long, '.
        $n.' cm wide, and '.$n.' cm thick\. What is its volume and density\?$~iuD',$text,$m) ||
        !preg_match('~^Given: m = '.$n.' g; dimensions = '.$n.' cm × '.$n.' cm × '.$n.' cm\.\R'.
            'V = length × width × thickness = \('.$n.'\)\('.$n.'\)\('.$n.'\) = '.$n.' cm³\.\R'.
            'D = m/V = '.$n.' g ÷ '.$n.' cm³ = '.$n.' g/cm³\.?$~uD',trim($key),$a)) return null;
    for ($i=1;$i<=4;$i++) if ($m[$i]<=0 || $m[$i]!=$a[$i]) return null;
    if ($a[1]!=$a[9] || $a[2]!=$a[5] || $a[3]!=$a[6] || $a[4]!=$a[7] || $a[8]!=$a[10] ||
        abs($a[2]*$a[3]*$a[4]-$a[8])>1e-10*$a[8] || abs($a[8]*$a[11]-$a[1])>1e-10*$a[1]) return null;
    return [['Measurement','Value'],['Volume (cm³)',['answer'=>$a[8]]],['Density (g/cm³)',['answer'=>$a[11]]]];
}

function stemStudioRecoverBlockMeasurements(array &$q): void {
    if (!stemStudioVolumeDensityPair($q) || !empty($q['approved']) || isset($q['qid'])) return;
    $warning=_('Check the volume and density separately before assigning.');
    if (is_string($q['referenceKey']??null) &&
        !array_diff(array_keys($q),['worksheetImport','title','type','prompt','referenceKey','points',
            'sourceLabel','sourcePage','sourceWarning','sourceCheck','answerSeal','answerCheck','approved',
            'verified','answerVerified','verification']) &&
        ($rows=stemStudioBlockMeasurements($q['prompt'],$q['referenceKey']))) {
        $q['type']='table';
        $q['table']=['rows'=>$rows,'exact'=>true];
        unset($q['referenceKey']);
        $warning=_('Review both measurements. The units are given in the table. Students enter the numeric values.');
    }
    if (!str_contains($q['sourceWarning']??'',$warning))
        $q['sourceWarning']=trim(($q['sourceWarning']??'').' '.$warning);
    unset($q['answerSeal'],$q['answerCheck'],$q['sourceCheck']);
    stemStudioUpdateVerification($q);
}
