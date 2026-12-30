<?php
// Whether an imported numeric key is exact, is itself a rounded value, or
// cannot be told apart from the worksheet. Only an exact key loses the
// rounding margin. A key that cannot be told keeps the usual scoring and is
// held for the teacher. Never call this for hand-authored questions.

// Printed numbers, as exact [numerator, power of ten] pairs.
function stemStudioPrintedNumbers(string $text): array {
    preg_match_all('/(?<![\p{L}\d.^_])(?:[-−](?=[\d.]))?(?:(?:\d{1,3}(?:,\d{3})+|\d+)(?:\.\d+)?|\.\d+)/u',$text,$m);
    return array_values(array_filter(array_map('stemStudioExactPair',array_slice($m[0],0,40))));
}

// Six digits at most, so every product below stays an exact integer.
function stemStudioExactPair(string $text): ?array {
    if (!preg_match('/^(-?)(\d*)(?:\.(\d{1,6}))?$/D',str_replace([',','−'],['','-'],trim($text)),$m)) return null;
    $places=$m[3]??'';
    $digits=ltrim($m[2].$places,'0');
    if ($m[2].$places==='' || strlen($digits)>6) return null;
    return [($m[1]==='-'?-1:1)*(int)$digits,10**strlen($places)];
}

function stemStudioTerminates(int $n,int $d): bool {
    for ([$x,$y]=[abs($n),abs($d)];$y;) [$x,$y]=[$y,$x%$y];
    $d=intdiv(abs($d),max(1,$x));
    foreach ([2,5] as $factor) while ($d%$factor===0) $d=intdiv($d,$factor);
    return $d===1;
}

// Whether one operation on two printed values gives the key. With $rounded,
// only a quotient that never ends and rounds to the key counts.
function stemStudioKeyRelation(array $key,array $left,?array $right,bool $rounded=false): bool {
    [$kn,$kd]=$key;
    $same=$right===null;
    foreach ($left as $i=>[$an,$ad]) foreach ($same?$left:$right as $j=>[$bn,$bd]) {
        if ($same && $i===$j) {
            // A side squared is a calculation; x-x, x/x and x+x are not.
            if (!$rounded && $an!==$ad && $an*$an*$kd===$kn*$ad*$ad) return true;
            continue;
        }
        $one=$an===$ad || $bn===$bd;
        if ($rounded) {
            if (!$an || !$bn || $bn===$bd) continue;
            $n=$an*$bd;
            $d=$ad*$bn;
            if (!stemStudioTerminates($n,$d) && 2*abs($n*$kd-$kn*$d)<abs($d)) return true;
            continue;
        }
        $results=[];
        if (!$one) $results[]=[$an*$bn,$ad*$bd];
        if ($an && $bn && $bn!==$bd) $results[]=[$an*$bd,$ad*$bn];
        // Sums only among a row's own values. Too many match by chance.
        if ($same && $an && $bn) array_push($results,[$an*$bd+$bn*$ad,$ad*$bd],[$an*$bd-$bn*$ad,$ad*$bd]);
        foreach ($results as [$n,$d]) if ($n*$kd===$kn*$d) return true;
    }
    return false;
}

// π, a root, trigonometry or a printed stand-in such as 3.14.
function stemStudioApproximates(string $text): bool {
    return (bool)preg_match('/π|√|(?<!\pL)pi(?!\pL)|\b(?:square\h+roots?|sine|cosine|tangent|trigonometr\w*|irrational)\b|'.
        '\b(?:sin|cos|tan)\h*[(\d°θ]|\b(?:use|using|take|let)\b[^.?!\n]{0,20}(?:\b3\.14\d*|\b22\h*\/\h*7\b)|≈/iu',$text);
}

// The worksheet asks for a value taken off a scale or counted. $subject is
// the column heading or question. Only a quantity that is read directly
// counts; anything else may have been calculated from a reading.
function stemStudioReadsScale(string $directions,string $subject): bool {
    return !stemStudioDerivedQuantity($subject) &&
        preg_match('/\b(?:lengths?|widths?|heights?|distances?|wavelengths?|amplitudes?|positions?|temperatures?|readings?|squares?)\b/iu',$subject)===1 &&
        preg_match('/\bcount(?:ing)?\b[^.?!\n]{0,40}\b(?:squares?|boxes|divisions|spaces|units|tick\h+marks?)\b|'.
            '\bgrid\h+squares?\b|\bruler\b|\bmeasure\h+(?:the|each|its)\b|\b(?:from|on)\h+the\h+(?:graph|grid)\b|'.
            '\bread\b[^.?!\n]{0,40}\b(?:graph|grid|scale|diagram|thermometer|meter|cylinder|gauge|dial)\b/iu',
            $directions."\n".$subject)===1;
}

function stemStudioDerivedQuantity(string $text): bool {
    return (bool)preg_match('/[=÷×]|\b(?:slope|density|speed|velocity|rates?|average|mean|median|ratio|percent\w*|frequency|'.
        'area|volume|perimeter|acceleration|force|energy|power|work|resistance|period|per|total|sum|difference|product|'.
        'quotient|calculat\w*|comput\w*|convert\w*)\b/iu',$text);
}

// 1/x as well: a period is the reciprocal of a printed frequency.
function stemStudioPrecisionQuotient(array $key,array $givens): bool {
    return $givens && (stemStudioKeyRelation($key,$givens,null,true) || stemStudioKeyRelation($key,[[1,1]],$givens,true));
}

// $givens are the printed values in the key's own row or question,
// $answers the row's other keys and $printed the shared directions' values.
// Returns exact, rounded or unknown.
function stemStudioKeyPrecision(string $value,array $givens,array $answers,array $printed,
    string $directions,string $subject): string {
    $scale=stemStudioReadsScale($directions,$subject);
    $approximate=stemStudioApproximates($directions."\n".$subject);
    // A column that uses π or a root holds rounded values.
    if ($approximate && preg_match('/π|√|\b(?:area|circumference|volume|surface|arc|sector|hypotenuse|diagonal|sin|cos|tan|roots?|sine|cosine|tangent|trigonometr\w*)\b/iu',
        $subject)) return $scale?'unknown':'rounded';
    $key=stemStudioExactPair($value);
    if ($key===null) return 'unknown';
    $row=array_merge($givens,$answers);
    $exact=static fn(array $values): bool => $values && (stemStudioKeyRelation($key,$values,null) ||
        ($printed && stemStudioKeyRelation($key,$values,$printed)));
    // Printed values alone first. Another key in the row can match a
    // rounded key by chance (1 − 0.67 is 0.33).
    if ($exact($givens)) return 'exact';
    if (stemStudioPrecisionQuotient($key,$givens))
        return $scale || $exact($row) ? 'unknown' : 'rounded';
    // A sum with another row key that was itself rounded proves nothing.
    foreach ($answers as $other) if ($givens && !$exact($givens) && stemStudioPrecisionQuotient($other,$givens) &&
        $exact($row)) return 'unknown';
    if ($exact($row)) return 'exact';
    if ($row && stemStudioKeyRelation($key,$row,null,true)) return $scale?'unknown':'rounded';
    return $scale?'exact':'unknown';
}

// Notices that keep a card from approving itself.
function stemStudioPrecisionNotice(string $kind): string {
    return match ($kind) {
        'number'=>_('Studio cannot tell whether a numeric key is exact or rounded, so it accepts only the exact value. Check the key. Enter a tolerance of 0 to keep it exact, or a larger one to accept close answers.'),
        default=>_('Studio cannot tell whether a measured key is exact or rounded, so it accepts only the exact value. Check the value before approving.')
    };
}

// Drafts saved before imported keys became exact carry these.
function stemStudioEarlierPrecisionNotice(string $kind): string {
    return match ($kind) {
        'number'=>_('Studio cannot tell whether a numeric key is exact or rounded, so it still uses the default closeness (0.15%). Enter a tolerance of 0 for an exact value.'),
        default=>_('Studio cannot tell whether a measured key is exact or rounded, so it accepts answers within 0.15% of it. Check the value before approving.')
    };
}

// Show the current wording on a card that carries no signature over the old.
function stemStudioRenewPrecisionNotice(array &$row): void {
    if (isset($row['answerSeal']) || !is_string($row['sourceWarning']??null)) return;
    foreach (['number','quantity'] as $kind)
        $row['sourceWarning']=str_replace(stemStudioEarlierPrecisionNotice($kind),stemStudioPrecisionNotice($kind),
            $row['sourceWarning']);
    if (isset($row['parts']) && is_array($row['parts'])) foreach ($row['parts'] as &$part)
        if (is_array($part)) stemStudioRenewPrecisionNotice($part);
}

// The absolute tolerance of an imported number. A blank field states nothing,
// so only the teacher's value or one the worksheet prints allows a margin.
function stemStudioImportTolerance(array $item,array $part,bool $multi): mixed {
    $set=$part['tolerance']??'';
    if (is_array($set) || trim((string)$set)!=='') return $set;
    require_once __DIR__.'/worksheetresponseplan.php';
    $shared=$multi?(string)($item['prompt']??''):'';
    // A sentence about one part does not set the others.
    // "Enter numbers only" is about what to type, not about which part.
    if (preg_match('/\b(?:part|question)\s+\(?(?:[a-z]|\d+)\b|(?<!\bnumber )(?<!\bnumbers )\bonly\b(?!\s+(?:the\s+|a\s+)?numbers?\b)/iu',$shared)) $shared='';
    return stemStudioPrintedRequirements($shared."\n".(string)($part['prompt']??''))['absoluteTolerance']??'0';
}

function stemStudioPrecisionHeld(array $item): bool {
    require_once __DIR__.'/worksheetroundingrules.php';
    if (stemStudioRoundingHold($item)!=='') return true;
    foreach (array_merge([$item],is_array($item['parts']??null)?$item['parts']:[]) as $row) {
        $warning=$row['sourceWarning']??null;
        if (!is_string($warning)) continue;
        foreach ([stemStudioPrecisionNotice(...),stemStudioEarlierPrecisionNotice(...)] as $notice) {
            // A tolerance of 0 answers the number notice: the key is exact.
            if (str_contains($warning,$notice('quantity')) ||
                (($row['tolerance']??null)!=='0' && str_contains($warning,$notice('number')))) return true;
        }
    }
    return false;
}

// An imported table cell with decimals and no printed precision rule.
function stemStudioTablePrecisionRule(array $cell,array $kind,array $row,bool $exactTable): array {
    if ($exactTable || $kind['kind']!=='number' || !$kind['decimals']) return [];
    // Reference masses differ between periodic tables.
    if ($kind['unit']==='g/mol' ||
        preg_match('/\b(?:atomic|molar|formula)\s+(?:mass(?:es)?|weights?)\b/iu',$cell['header'])) return [];
    $givens=$answers=[];
    foreach ($row as $c=>$other) {
        if ($c===$cell['col']) continue;
        if (is_string($other)) array_push($givens,...stemStudioPrintedNumbers($other));
        elseif (is_string($other['answer']??null)) array_push($answers,...stemStudioPrintedNumbers($other['answer']));
    }
    $printed=stemStudioPrintedNumbers($cell['directions']);
    // A unit conversion or a percent only moves the decimal point.
    if (preg_match('/\bconvert\w*|\bpercent\w*|%|\b(?:mm|cm|km|mg|kg|mL|µg|μg|µL|μL|ms)\b/u',
        $cell['directions']."\n".implode(' ',$cell['headers']))) array_push($printed,[10,1],[100,1],[1000,1]);
    return match (stemStudioKeyPrecision($kind['value'],$givens,$answers,$printed,$cell['directions'],$cell['header'])) {
        'exact'=>['exact'=>true],
        'rounded'=>[],
        default=>['review'=>_('Studio cannot tell whether this key is exact or rounded, so it accepts only the exact value. Check the key. To accept close answers, choose Number, keep only the number in the key and enter a tolerance.')]
    };
}

// Every imported number without a stated tolerance compiles as exact (see
// stemStudioImportTolerance). This records what the import can tell about the
// key: a tolerance of 0, or a notice that holds the card for the teacher.
function stemStudioImportedNumber(array $part,string $prompt): array {
    $value=$part['number']??null;
    if (($part['type']??null)!=='number' || array_key_exists('tolerance',$part) || !is_scalar($value) ||
        !empty($part['units']) || !empty($part['sigfigs'])) return $part;
    $value=trim((string)$value);
    if (preg_match('/\b(?:round\w*|nearest|significant|decimal\h+places?|estimate\w*|approximat\w*)\b/iu',$prompt)) return $part;
    // Independently verified arithmetic already compiles as an exact value.
    if (stemStudioVerifiedArithmetic($part+['worksheetImport'=>true])) return $part;
    $precision=stemStudioKeyPrecision($value,stemStudioPrintedNumbers($prompt),[],[],$prompt,$prompt);
    // A whole number of things counted is exact, unless it stands for a quotient.
    if ($precision==='unknown' && preg_match('/^\d+$/D',$value) &&
        preg_match('/\b(?:how\h+many|count|number\h+of)\b(?!\h+(?:of\h+)?(?:mol\w*|atoms?|particles?|formula units?|'.
            '(?:kilo|centi|milli|micro|nano)?(?:grams?|met(?:er|re)s?|lit(?:er|re)s?)|joules?|newtons?|watts?|volts?|seconds?|minutes?|hours?|days?|years?)\b)/iu',
            $prompt)) $precision='exact';
    // A small whole number is a terminating value. A large or round one, or
    // an amount of substance, may be a rounding.
    if ($precision==='unknown' && preg_match('/^-?\d+$/D',$value) && abs((float)$value)<667 && !str_ends_with($value,'00') &&
        !stemStudioApproximates($prompt) && !preg_match('/\b(?:mass(?:es)?|moles?|molar|(?:kilo|centi|milli|micro|nano)?grams?|molecules?|atoms?)\b/iu',$prompt)) $precision='exact';
    if ($precision==='exact') return $part+['tolerance'=>'0'];
    if ($precision==='unknown') {
        $notice=stemStudioPrecisionNotice('number');
        if (!str_contains($part['sourceWarning']??'',$notice))
            $part['sourceWarning']=trim(($part['sourceWarning']??'').' '.$notice);
    }
    return $part;
}

// Whether a reader's working actually shows the unrounded value of a key:
// a longer number or an endless quotient that rounds to it.
function stemStudioShowsUnrounded(string $work,string $key): bool {
    if (stemStudioApproximates(str_replace('≈','',$work))) return true;
    if (!preg_match('/\d+(?:\.(\d+))?/',str_replace(',','',$key),$m)) return false;
    $places=strlen($m[1]??'');
    $value=(float)$m[0];
    preg_match_all('/(\d+\.\d+)/',str_replace(',','',$work),$longer);
    foreach ($longer[1] as $number)
        if (strlen(explode('.',$number)[1])>$places && abs((float)$number-$value)<=0.5*10**-$places &&
            abs((float)$number-$value)>1e-12) return true;
    preg_match_all('~(\d+(?:\.\d+)?)\h*[/÷]\h*(\d+(?:\.\d+)?)~u',str_replace(',','',$work),$parts,PREG_SET_ORDER);
    $pair=stemStudioExactPair($m[0]);
    foreach ($parts as $q) {
        $a=stemStudioExactPair($q[1]);
        $b=stemStudioExactPair($q[2]);
        if ($pair && $a && $b && stemStudioKeyRelation($pair,[$a],[$b],true)) return true;
    }
    return false;
}
