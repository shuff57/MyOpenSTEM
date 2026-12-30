<?php
// In a nested pair of triangles the scale factor from P to Q is the
// corresponding length in Q divided by that in P. Accept only a full
// statement of incidence, parallelism and dimensions, with a second
// independent check using the hypotenuse and the right angle.
function stemStudioScaleFactor(array $item): ?array {
    if (($item['worksheetImport']??null)!==true || !stemStudioPageConfirmed($item) ||
        !is_string($item['prompt']??null) || strlen($item['prompt'])>700 ||
        ($item['diagram']['source']??null)!=='geometry-diagram' || empty($item['diagram']['originalCrop']['id']) ||
        !is_array($layout=$item['responseLayout']??null) || ($layout['owner']??null)!==0 ||
        !stemStudioSourceRect($layout['figureBox']??null) || count($layout)!==3 ||
        !is_array($layout['fields']??null) || count($layout['fields'])!==1 ||
        ($layout['fields'][0]['kind']??null)!=='value' || ($layout['fields'][0]['box']??null)!==[] ||
        count($layout['fields'][0])!==2 || array_intersect(array_keys($item),['parts','pin','bestOf','units',
            'domainmin','domainmax','sigfigs','variants','figure','tableCells','rubric','sketch','missingImage','tolerance']))
        return null;
    $text=trim($item['prompt']);
    if (!preg_match('/(?:^|\R)([A-Z]) lies on ([A-Z])([A-Z]) and ([A-Z]) lies on \2([A-Z])\. '.
            'Segment \1\4 is parallel to \3\5\. Angle \2\3\5 is a right angle\.\R/u',$text,$m)) return null;
    [, $d,$a,$b,$e,$c]=$m;
    if (count(array_unique([$a,$b,$c,$d,$e]))!==5) return null;
    $big=$a.$b.$c;
    $small=$a.$d.$e;
    $length='([1-9]\d{0,2})';
    $prefix='(?:(?:[\pL -]{1,48}\R)?Use the two parallel (?:beams|segments|lines) in triangle '.$big.'\. '.
        'All lengths on this page are in (?:feet|meters|centimeters|inches)\.\R)?(?:Given\R)?';
    if (!preg_match('/^'.$prefix.preg_quote(ltrim($m[0],"\r\n"),'/').'(?:Dimensions\R)?'.
        $a.$d.' = '.$length.', '.$d.$b.' = '.$length.', '.$a.$e.' = '.$length.' and '.$b.$c.' = '.$length.'\.\R'.
        'Find the scale factor from triangle ('.$small.'|'.$big.') to triangle ('.$big.'|'.$small.')\. '.
        'Give your answer as a fraction in simplest (?:form|terms)\.\RScale factor _{2,}$/uD',$text,$v) ||
        $v[5]===$v[6]) return null;
    $part=(int)$v[1];
    $whole=$part+(int)$v[2];
    $hyp=(int)$v[3];
    $base=(int)$v[4];
    if ($whole>999 || ($hyp*$whole)**2!==($whole**2+$base**2)*$part**2) return null;
    $factor=stemStudioGcd($part,$whole);
    $ratio=[intdiv($whole,$factor),intdiv($part,$factor)];
    if ($v[5]===$big) $ratio=array_reverse($ratio);
    return $ratio[1]>1 ? $ratio : null;
}

// A ratio is calculated from the printed numbers. The pixel lengths of
// the sides are deliberately unavailable to this calculation.
function stemStudioTriangleRatio(array $item,string $function,string $target): ?array {
    $drawing=$item['diagram']??null;
    if (($drawing['source']??null)!=='geometry-diagram' || empty($drawing['originalCrop']['id']) ||
        !is_string($raw=$drawing['params']['diagram']??null) || strlen($raw)>16000 ||
        !in_array($function,['sin','cos','tan'],true)) return null;
    $g=json_decode($raw,true,20);
    if (!is_array($g) || array_diff(array_keys($g),['nodes','segments','angles','labels']) ||
        !is_array($g['nodes']??null) || count($g['nodes'])!==3 ||
        !is_array($g['segments']??null) || count($g['segments'])!==3 ||
        !is_array($g['labels']??null) || count($g['labels'])!==3 ||
        !is_array($g['angles']??null) || count($g['angles'])!==1 ||
        ($g['angles'][0]['right']??null)!==true) return null;
    $vertices=array_keys($g['nodes']);
    $right=$g['angles'][0]['vertex']??null;
    $angle=$g['angles'][0];
    $legs=[$angle['from']??null,$angle['to']??null];
    if (!in_array($right,$vertices,true) || !in_array($target,$vertices,true) || $target===$right ||
        !is_string($legs[0]) || !is_string($legs[1]) || array_diff($vertices,[$right,...$legs])) return null;
    foreach ($g['labels'] as $label) {
        if (!is_string($label['node']??null) || !preg_match('/^[A-Z]$/D',$label['node']) ||
            ($label['text']??null)!==$label['node']) return null;
    }
    if (array_diff($vertices,array_column($g['labels'],'node'))) return null;
    $lengths=[];
    foreach ($g['segments'] as $segment) {
        $a=$segment['from']??null;
        $b=$segment['to']??null;
        if (!in_array($a,$vertices,true) || !in_array($b,$vertices,true) || $a===$b ||
            !is_string($value=$segment['label']??null) || !preg_match('/^[1-9]\d{0,2}$/D',$value)) return null;
        $opposite=array_values(array_diff($vertices,[$a,$b]))[0];
        $lengths[$opposite]=(int)$value;
    }
    if (count($lengths)!==3) return null;
    $hyp=$lengths[$right];
    $opp=$lengths[$target];
    $adj=$lengths[array_values(array_diff($vertices,[$right,$target]))[0]];
    if ($hyp*$hyp!==$opp*$opp+$adj*$adj) return null;
    [$n,$d]=match ($function) {'sin'=>[$opp,$hyp],'cos'=>[$adj,$hyp],'tan'=>[$opp,$adj]};
    $divisor=stemStudioGcd($n,$d);
    return [intdiv($n,$divisor),intdiv($d,$divisor)];
}

// Read an arithmetic drill with a neutral course heading. Do not discard
// a rounding direction, required answer form, unit, or instruction to show
// work. The old fraction solver still has to consume the entire expression.
function stemStudioRatioTask(array $item): bool {
    if (($item['worksheetImport']??null)!==true || !is_string($item['prompt']??null) ||
        mb_strlen($item['prompt'])>500 || !in_array($item['tolerance']??'',['','0'],true) ||
        !stemStudioPlainValueSlot($item)) return false;
    foreach (['parts','pin','bestOf','units','domainmin','domainmax','sigfigs','variants','figure','tableCells',
        'rubric','sketch','hintNotes','sourcePointsReview','missingImage'] as $field)
        if (isset($item[$field]) && $item[$field]!=='') return false;
    return true;
}

function stemStudioPrintedRatio(array $item): ?array {
    if (isset($item['diagram']) && ($ratio=stemStudioScaleFactor($item))) return $ratio;
    if (!stemStudioRatioTask($item)) return null;
    if (isset($item['diagram'])) {
        if (!preg_match('~^Find the value of each trigonometric ratio[.:]\s+\\\\?(sin|cos|tan)\h+([A-Z])$~D',
                stemStudioPlainProblem($item['prompt']),$task)) return null;
        return stemStudioTriangleRatio($item,$task[1],$task[2]);
    }
    if (!preg_match('~^(?:[a-z][a-z -]{0,36} software - (?:[a-z]+ )?(?:pre-?algebra|arithmetic|algebra|basic math)\R+)?'.
        '(?:(?:add(?:ing)?(?:/| and )subtract(?:ing)?|multiplying|dividing) )?fractions(?: and mixed numbers)?\R+'.
        '(?:\*\*Evaluate each expression\.\*\*|Evaluate each expression\.)\s+([^\r\n]+)$~iD',
        trim($item['prompt']),$m) || stemStudioUnsafeMathBoundaries($m[1])) return null;
    return stemStudioFractionProblem(stemStudioProofMath($m[1]));
}

// The printed rounding direction changes the required value. Never
// offer a fraction entry box for a request for a rounded decimal.
function stemStudioRoundedTrig(array $item): ?string {
    if (!stemStudioRatioTask($item)) return null;
    $s=stemStudioPlainProblem($item['prompt']);
    if (!preg_match('~^(?:Trigonometric Ratios )?Find the value of each trigonometric ratio to the nearest '.
            '(tenth|hundredth|thousandth|ten[- ]thousandth)[.:] \\\\?(sin|cos|tan) '.
            '(?:([A-Z])|([1-9]\d?)(?:°|\^\{\\\\circ\}|\^\\\\circ))$~uD',$s,$task)) return null;
    $places=match ($task[1]) {'tenth'=>1,'hundredth'=>2,'thousandth'=>3,default=>4};
    $scale=10**$places;
    if ($task[3]!=='') {
        if (!($pair=stemStudioTriangleRatio($item,$task[2],$task[3]))) return null;
        // Compare the rational with the rounding boundary exactly.
        [$n,$d]=$pair;
        $digits=intdiv(2*$scale*$n+$d,2*$d);
    } else {
        if (isset($item['diagram']) || (int)$task[4]>=90) return null;
        $angle=deg2rad((int)$task[4]);
        $value=$scale*match ($task[2]) {'sin'=>sin($angle),'cos'=>cos($angle),'tan'=>tan($angle)};
        // Leave a result indistinguishable from a half step for review.
        if (abs($value-floor($value)-.5)<1e-7) return null;
        $digits=(int)round($value);
    }
    return intdiv($digits,$scale).'.'.str_pad((string)($digits%$scale),$places,'0',STR_PAD_LEFT);
}

function stemStudioExactRatioKey(array $q): ?array {
    if (($q['type']??null)!=='numfunc' || ($q['variables']??null)!=='x') return null;
    $pair=stemStudioPrintedRatio($q);
    // Continuation pages can have just the arithmetic. The original
    // local solver has already produced the reduced key in that case.
    // Recompute it here for both private trials and the saved exercise.
    if (!$pair && !isset($q['diagram']) && stemStudioRatioTask($q) &&
        !stemStudioUnsafeMathBoundaries($q['prompt'])) {
        $body=stemStudioPlainProblem($q['prompt']);
        if (preg_match('~^[0-9()+*/.×÷ -]+$~uD',$body)) $pair=stemStudioFractionProblem($body);
    }
    return $pair && ($q['expression']??null)===implode('/',$pair)?$pair:null;
}

// Local work supplies a candidate only. Require both an independent
// solution and comparison with the original page before it can be ready.
function stemStudioFillRatio(array &$item): bool {
    if (($item['type']??null)!=='essay' || !empty($item['approved']) || !empty($item['sourceWarning']) ||
        !empty($item['verified']) || !empty($item['answerVerified']) ||
        array_intersect(array_keys($item),['qid','answerCheck','answerSeal','referenceKey','number','expression']) ||
        (isset($item['sourceCheck']) && !stemStudioProofSourceChecked($item))) return false;
    if ($pair=stemStudioPrintedRatio($item)) {
        $item['type']='numfunc';
        $item['expression']=implode('/',$pair);
        $item['variables']='x';
    } elseif (($number=stemStudioRoundedTrig($item))!==null) {
        $item['type']='number';
        $item['number']=$number;
        $item['tolerance']='0';
    } else return false;
    if (!stemStudioProofSourceChecked($item))
        $item['sourceWarning']=_('Check the section directions against the original page.');
    stemStudioUpdateVerification($item);
    return true;
}
