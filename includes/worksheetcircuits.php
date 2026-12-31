<?php
// A single signed solution cannot certify the presence of all the
// worksheet's separately labelled circuit responses.
function stemStudioCircuitsNeedsReview(array $q): bool {
    if (($q['worksheetImport']??false)!==true || !in_array($q['type']??null,['essay','multipart'],true) ||
        !is_string($q['prompt']??null)) return false;
    if ($q['type']==='essay' && preg_match('/^Vₜ\h*=\h*_{2,}/mu',$q['prompt']) &&
        preg_match('/(?:^|\h)(?:I₁|Rₜ)\h*=\h*_{2,}/mu',$q['prompt'])) return true;
    $prompt=stemStudioPlainProblem($q['prompt']);
    return preg_match('~\bR\s*=\s*V\s*/\s*I\b~u',$prompt) &&
        (preg_match_all('/\b[a-c][.)] [IVR] = /u',$prompt)>=2 ||
            (str_contains($prompt,'resistance') && preg_match('/\bcurrent of [\d.]+ mA .+ [\d.]+ V circuit\?/u',$prompt)));
}

const STEM_STUDIO_CIRCUIT_NUMBER='(?:0|[1-9]\d{0,5})(?:\.\d{1,6})?';

// The solution must already state the operation, both substituted values
// with their units, and an exact result. Never generate a missing result.
function stemStudioCircuitSolution(string $work,string $unknown,array $given): bool {
    $n=STEM_STUDIO_CIRCUIT_NUMBER;
    $result='((?:[1-9]\d{0,2}(?:,\d{3}){1,2}|'.$n.')(?:/[1-9]\d{0,5})?)';
    [$operation,$first,$second,$unit]=match ($unknown) {
        'V'=>['V = IR = \(('.$n.') A\)\(('.$n.') Ω\)','I','R','V'],
        'I'=>['I = V/R = ('.$n.') V [/÷] ('.$n.') Ω','V','R','A'],
        'R'=>['R = V/I = ('.$n.') V [/÷] ('.$n.') A','V','I','Ω']
    };
    if (!preg_match('~^'.$operation.' = '.$result.' '.$unit.'\.?$~uD',$work,$m) ||
        $m[1]!=$given[$first] || $m[2]!=$given[$second]) return false;
    $fraction=explode('/',str_replace(',','',$m[3]));
    $actual=(float)$fraction[0]/($fraction[1]??1);
    $expected=$unknown==='V' ? $m[1]*$m[2] : $m[1]/$m[2];
    return abs($actual-$expected)<$expected*1e-12;
}

// A diagram label, three distinct electrical quantities and its worked
// line must all agree. Each explicit conversion is its own written answer.
function stemStudioCircuitRow(string $label,string $row,string $key,bool $convert): ?array {
    $prefix=$label.') ';
    if (!str_starts_with($row,$prefix) || !str_starts_with($key,$prefix)) return null;
    $units=['I'=>'A','V'=>'V','R'=>'Ω'];
    $n=STEM_STUDIO_CIRCUIT_NUMBER;
    $values=explode('; ',substr($row,strlen($prefix)));
    $calculations=explode('; ',substr($key,strlen($prefix)));
    if (count($values)!==3 || count($calculations)!==($convert?2:1)) return null;
    $fields=$given=[];
    $unknown=null;
    foreach ($values as $i=>$entry) {
        if (!preg_match('/^([IVR]) = (.+)$/uD',$entry,$m) || isset($given[$m[1]]) || $m[1]===$unknown) return null;
        [, $var,$text]=$m;
        $unit=$units[$var];
        if ($text==='?') {
            if ($unknown!==null) return null;
            $unknown=$var;
        } elseif (preg_match('/^('.$n.') '.$unit.'$/uD',$text,$g) && $g[1]>0) {
            $given[$var]=$g[1];
        } elseif ($convert && !$fields && preg_match('/^('.$n.') m'.$unit.' = _{2,} '.$unit.'$/uD',$text,$g) && $g[1]>0) {
            if (!preg_match('/^('.$n.') m'.$unit.' = ('.$n.') '.$unit.'$/uD',$calculations[0],$c) ||
                $c[1]!=$g[1] || abs($c[2]*1000-$g[1])>$g[1]*1e-12) return null;
            $given[$var]=$c[2];
            $original=$g[1].' m'.$unit;
            $fields[]=[$prefix.sprintf(_('Convert %s to %s.'),$original,$unit),$calculations[0]];
            $values[$i]=$var.' = '.$original;
        } else return null;
    }
    if ($unknown===null || ($convert && !$fields) || !stemStudioCircuitSolution(end($calculations),$unknown,$given)) return null;
    $fields[]=[$prefix.implode('; ',$values).' '._('Show your work and include units.'),end($calculations)];
    return $fields;
}

// An earlier split placed a final question on the voltage field and
// dropped its answer. Repair only that exact, unedited two-field layout.
function stemStudioCircuitResistance(array $q,array $key): ?array {
    $n=STEM_STUDIO_CIRCUIT_NUMBER;
    $lines=preg_split('/\R/u',$q['prompt']);
    if (isset($q['diagram']) ||
        !preg_match('/^How much resistance does a (?:light bulb|lamp|resistor|motor) (?:create|have) if it has a current of ('.
        $n.') mA (?:(?:around|through) it )?in a ('.$n.') V circuit\?$/uD',trim($lines[1]??''),$p) ||
        $p[1]<=0 || $p[2]<=0 || !preg_match('/^I = ('.$n.') mA = ('.$n.') A$/D',$key[0],$a) ||
        $a[1]!=$p[1] || abs($a[2]*1000-$p[1])>$p[1]*1e-12 || $key[1]!=='V = '.$p[2].' V' ||
        !stemStudioCircuitSolution($key[2],'R',['V'=>$p[2],'I'=>$a[2]])) return null;
    $current='I = '.$p[1].' mA = ___';
    $voltage="V = ___\nR = ?";
    if ($q['type']==='multipart') {
        $parts=$q['parts']??null;
        $warning=_('Each answer blank is now its own part, keyed from the matching line of the original answer. Check each part and its point value against the worksheet before approving.');
        if (count($lines)!==2 || !str_contains($q['sourceWarning']??'',$warning) ||
            !is_array($parts) || !array_is_list($parts) || count($parts)!==2) return null;
        foreach ([$current,$voltage] as $i=>$prompt) {
            $part=$parts[$i];
            if (!is_array($part) || count($part)!==4 || ($part['type']??null)!=='essay' || ($part['prompt']??null)!==$prompt ||
                ($part['referenceKey']??null)!==($i?$p[2].' V':$a[2].' A') ||
                (!is_int($part['points']??null) && !is_float($part['points']??null)) || $part['points']!=$q['points']/2) return null;
        }
    } elseif (($q['parts']??[])!==[] || implode("\n",array_slice($lines,2))!==$current."\n".$voltage) return null;
    return [implode("\n",array_slice($lines,0,2)),[
        [sprintf(_('Convert the current of %s mA to amperes.'),$p[1]),$key[0]],
        [_('State the potential difference in volts.'),$key[1]],
        [_('Find the resistance. Show your work and include units.'),$key[2]]
    ]];
}

// The voltage total and the second unknown share one series diagram.
// Split only when the labelled givens and both worked answers agree.
function stemStudioSeriesCircuitFields(array $q): ?array {
    if ($q['type']!=='essay' || !is_string($q['diagram']['id']??null) || trim($q['diagram']['id'])==='' ||
        array_diff(array_keys($q),['worksheetImport','type','title','prompt','points','referenceKey','diagram',
            'sourceLabel','sourcePage','sourceWarning','sourceCheck','answerSeal','answerCheck','approved',
            'verified','answerVerified','verification']) ||
        (isset($q['answerSeal']) && $q['answerSeal']!==stemStudioAnswerSeal($q))) return null;
    $n=STEM_STUDIO_CIRCUIT_NUMBER;
    $lines=preg_split('/\R/u',trim($q['prompt']));
    $intro=[];
    while ($lines && !str_starts_with($lines[0],'Vₜ')) $intro[]=array_shift($lines);
    $directions=implode("\n",$intro);
    if (!preg_match('/\bcircuits?\b/iu',$directions) ||
        preg_match('/_{2,}|\[blank\]|\d|\b(?:optional|either|only|choose|bonus|points?|parallel|draw|explain)\b/iu',$directions) ||
        preg_match('/[IVR][ₜ₁₂]/u',implode("\n",array_slice($intro,0,-1))) ||
        !preg_match('/^Vₜ\h*=\h*_{2,}\h+(V₁\h*=\h*('.$n.')\h*V\h+V₂\h*=\h*('.$n.')\h*V)$/uD',$lines[0]??'',$v) ||
        !preg_match('/^(Vₜ = V₁ \+ V₂ = ('.$n.') V \+ ('.$n.') V = ('.$n.') V\.) (.+)$/uD',
            trim($q['referenceKey']),$key) || $v[2]<=0 || $v[3]<=0 || $v[2]!=$key[2] || $v[3]!=$key[3]) return null;
    // Compare up to six decimal places as integers, including the product I × R.
    $micro=static fn($value)=>(int)round((float)$value*1000000);
    if ($micro($key[2])+$micro($key[3])!==$micro($key[4])) return null;
    $givens=[$directions,$v[1]];
    if (count($lines)===2) {
        if (!preg_match('/^What is the total voltage \(Vₜ\)(?: for the circuit)?\? What is the current at the resistor \(I₁\)\?$/iuD',end($intro)) ||
            !preg_match('/^(Iₜ\h*=\h*('.$n.')\h*A)\h+I₁\h*=\h*_{2,}\h+(I₂\h*=\h*('.$n.')\h*A)$/uD',$lines[1],$a) ||
            !preg_match('/^In a series circuit, current is the same throughout, so I₁ = Iₜ = ('.$n.') A\.$/uD',$key[5],$work) ||
            $a[2]<=0 || $a[2]!=$a[4] || $a[2]!=$work[1]) return null;
        $givens[]=$a[1].'    '.$a[3];
        $second=_('Find the current I₁. Include units.');
    } elseif (count($lines)===3) {
        if (!preg_match('~^(?:solve for|find) all (?:of )?the missing values\.(?: Use (?:your )?Ohm[’\x27]s Law'.
            '(?: equations \(R=V/I\))? to solve for resistance\.)?$~iuD',end($intro)) ||
            !preg_match('/^Iₜ\h*=\h*('.$n.')\h*A$/uD',$lines[1],$a) ||
            !preg_match('/^Rₜ\h*=\h*_{2,}$/uD',$lines[2]) ||
            !preg_match('~^Using Rₜ = Vₜ/Iₜ, Rₜ = ('.$n.') V ÷ ('.$n.') A = ('.$n.') Ω\.$~uD',$key[5],$work) ||
            $a[1]<=0 || $a[1]!=$work[2] || $work[1]!=$key[4] ||
            $micro($work[2])*$micro($work[3])!==$micro($work[1])*1000000) return null;
        $givens[]=$lines[1];
        $second=_('Find the total resistance Rₜ. Include units.');
    } else return null;
    return [implode("\n",$givens),[
        [_('Find the total voltage Vₜ. Include units.'),$key[1]],
        [$second,$key[5]]
    ]];
}

function stemStudioCircuitFields(array $q): ?array {
    $key=array_map('trim',preg_split('/\R/u',trim($q['referenceKey'])));
    if (count($key)===1) return stemStudioSeriesCircuitFields($q);
    if (count($key)!==3) return null;
    $lines=preg_split('/\R/u',$q['prompt']);
    $intro=array_shift($lines);
    $task=preg_replace('~^(?:Resistance = potential difference / current\. )?R = V / I\. '.
        '(?:Units: R is measured in ohms \(Ω\), V is measured in volts \(V\), and I is measured in amperes \(A\)\. )?~u',
        '',$intro,1,$matched);
    if (!$matched) return null;
    if (preg_match('/^(?:Be sure to )?check your units(?: before solving the following questions)?[.!]$/iD',$task))
        return stemStudioCircuitResistance($q,$key);
    if (!preg_match('/^(?:Find|Solve for) the unknown (?:measurement|quantity)( \(convert to the base unit first, then solve\))?\.$/iD',$task,$directions)) return null;
    $convert=isset($directions[1]);
    if ($q['type']!=='essay' || ($q['parts']??[])!==[] ||
        !is_string($q['diagram']['id']??null) || trim($q['diagram']['id'])==='') return null;
    // Only remove a repeated transcription when it is identical to all
    // three lines. A disagreement with the picture still needs a teacher.
    if (count($lines)===4 && $lines[0]===implode(' | ',array_slice($lines,1))) array_shift($lines);
    if (count($lines)!==3) return null;
    $fields=[];
    foreach (['a','b','c'] as $i=>$label) {
        $row=stemStudioCircuitRow($label,$lines[$i],$key[$i],$convert);
        if (!$row) return null;
        array_push($fields,...$row);
    }
    return [$intro,$fields];
}

function stemStudioRecoverCircuits(array &$q): bool {
    if (!stemStudioCircuitsNeedsReview($q) || !empty($q['approved']) ||
        !is_string($q['sourceWarning']??'') || !is_string($q['referenceKey']??null) ||
        !is_int($q['points']??null) || $q['points']<1 || $q['points']>9998 ||
        mb_strlen($q['prompt'])>2000 || mb_strlen($q['referenceKey'])>4000 ||
        array_intersect_key($q,array_flip(['variants','rubric','pin','table','tableCells','bestOf','qid','figure',
            'blankanswer','number','expression','equation','hintNotes','tolerance','units','sigfigs']))) return false;
    foreach (array_keys($q) as $field) if (preg_match('/^(?:correct|wrong)\d*$/D',$field)) return false;
    $split=stemStudioCircuitFields($q);
    if (!$split) return false;
    [$intro,$fields]=$split;
    $cents=$q['points']*100;
    $count=count($fields);
    $q['type']='multipart';
    $q['prompt']=$intro;
    $q['parts']=[];
    foreach ($fields as $i=>[$prompt,$key]) {
        $q['parts'][]=['type'=>'essay','prompt'=>$prompt,'referenceKey'=>$key,
            'points'=>(intdiv($cents,$count)+($i<$cents%$count?1:0))/100];
    }
    unset($q['answerCheck'],$q['answerSeal'],$q['sourceCheck']);
    $notice=_('Compare the given values with the worksheet. Check each calculation, unit conversion and point value before approving.');
    $q['sourceWarning']=trim(($q['sourceWarning']??'').' '.$notice);
    stemStudioUpdateVerification($q);
    return true;
}
