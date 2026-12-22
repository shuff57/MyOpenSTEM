<?php
require_once __DIR__.'/worksheetdecimal.php';
require_once __DIR__.'/worksheetintexpression.php';
require_once __DIR__.'/worksheetfunctionvalue.php';

// Inspect the same direction for local calculation and for the review gate.
// A colon can sit just inside or just outside a bold heading. Keep all
// punctuation and every character of the expression itself.
function stemStudioProofHeading(string $prompt): string {
    $text=trim(str_replace(["\r\n","\r"],"\n",$prompt));
    $text=preg_replace('/^section +[a-z][.:]? *\n+ */i','',$text);
    return preg_replace('/^\*\*([^*\n]+)\*\*(?=[.:]?\s)/','$1',$text);
}

// Exactly one math span, or plain notation. Never flatten a subscript, remove
// intervening prose, or join two separately printed numbers into one operand.
function stemStudioProofMath(string $text): string {
    $text=trim($text);
    if (preg_match('~^\\\\\(((?:[^\\\\]|\\\\[dt]?frac)++)\\\\\)$~D',$text,$m)) $text=trim($m[1]);
    return str_replace('−','-',$text);
}

// Evaluate one definition at one integer. Only rename the declared variable,
// and only after excluding other letters (including a pre-existing x).
function stemStudioProofFunction(string $body,?string &$label=null): ?int {
    if (!preg_match('/^([^,;:]+)[,;:] *(?i:find|evaluate|calculate) +(.+?)[.?]?$/D',$body,$pieces)) return null;
    $definition=stemStudioProofMath($pieces[1]);
    $call=stemStudioProofMath($pieces[2]);
    if (!preg_match('/^([a-z])\(([a-z])\) *= *(.+)$/D',$definition,$m) || $m[1]===$m[2] ||
        strpbrk($m[1].$m[2],'ei')!==false ||
        !preg_match('/^'.$m[1].'\(([+-]?\d{1,4})\)$/D',$call,$arg)) return null;
    $poly=preg_replace('/\^\{([1-6])\}/','^$1',strtr($m[3],['²'=>'^2','³'=>'^3']));
    if (!preg_match('/^[0-9 *^+'.$m[2].'-]+$/D',$poly)) return null;
    $coefficients=stemStudioPolynomial(str_replace($m[2],'x',$poly));
    if (!$coefficients) return null;
    $value=0;
    foreach (array_reverse($coefficients) as $coefficient) {
        // The previous bound and four-digit argument keep the product in
        // integer range on a 64-bit host. Larger exercises stay in review.
        $value=$value*(int)$arg[1]+$coefficient;
        if (abs($value)>999999999) return null;
    }
    $label=$m[1].'('.(int)$arg[1].')';
    return $value;
}

// Only accept a fraction as an entire grouped quotient. In particular a
// numeral immediately before a fraction might be a whole part or a factor.
function stemStudioProofQuotients(string $body): string {
    return preg_replace('~(?<![0-9a-z)])\\\\[dt]?frac\{([0-9a-z+ -]+)\}\{([0-9a-z+ -]+)\}~D',
        '($1)/($2)',$body);
}

// Cross-multiply one unknown in four integer slots. A printed zero
// denominator is invalid, as is a solved denominator equal to zero.
function stemStudioProofProportion(string $body,?string &$label): ?array {
    $body=stemStudioProofQuotients($body);
    if (preg_match('/\d\s+\d/',$body)) return null;
    $slot='(?:\(([+-]?\d{1,4}|[a-z])\)|([+-]?\d{1,4}|[a-z]))';
    if (!preg_match('~^'.$slot.'/'.$slot.'='.$slot.'/'.$slot.'$~D',str_replace(' ','',$body),$m)) return null;
    $values=[];
    $unknown=null;
    for ($i=0;$i<4;$i++) {
        $value=$m[2*$i+1]!==''?$m[2*$i+1]:$m[2*$i+2];
        if (!is_numeric($value)) {
            if ($unknown!==null || str_contains('ei',$value)) return null;
            $unknown=$i;
            $name=$value;
        } elseif (($i===1 || $i===3) && !(int)$value) return null;
        $values[]=(int)$value;
    }
    if ($unknown===null) return null;
    [$a,$b,$c,$d]=$values;
    $num=$unknown===0 || $unknown===3 ? $b*$c : $a*$d;
    $den=$values[3-$unknown];
    if (!$den || (!$num && ($unknown===1 || $unknown===3))) return null;
    $gcd=stemStudioGcd(abs($num),abs($den));
    $label=$name;
    return [intdiv($den<0?-$num:$num,$gcd),intdiv(abs($den),$gcd)];
}

// Isolate one grouped linear numerator over a positive integer. Keep the
// sign before the ratio separate from any sign inside its numerator.
// A second fraction, a bare denominator, or a variable denominator stays
// in review. Multiplication by d never involves floating point arithmetic.
function stemStudioProofLinearRatio(string $body): ?array {
    if (substr_count($body,'=')!==1 || substr_count($body,'/')!==1 || preg_match('/\d\s+\d/',$body)) return null;
    [$left,$right]=explode('=',str_replace(' ','',$body));
    if (str_contains($right,'/')) [$left,$right]=[$right,$left];
    if (!preg_match('/^[+-]?\d{1,4}$/D',$right) ||
        !preg_match('~^([+-]?\d{1,4})?([+-]?)\(([+-]?\d{0,4}([a-z])(?:[+-]\d{1,4})?)\)'.
            '/\(([1-9]\d{0,3})\)([+-]\d{1,4})?$~D',$left,$m)) return null;
    if (($m[1]!=='' && $m[2]==='') || str_contains('ei',$m[4])) return null;
    $terms=stemStudioLinearSide(str_replace($m[4],'x',$m[3]),false);
    if (!$terms || !$terms[0]) return null;
    [$a,$b]=$terms;
    $outside=(int)$m[1]+(int)($m[6]??0);
    $value=($m[2]==='-'?-1:1)*(int)$m[5]*((int)$right-$outside)-$b;
    $gcd=stemStudioGcd(abs($value),abs($a));
    return [intdiv($a<0?-$value:$value,$gcd),intdiv(abs($a),$gcd)];
}

// Keep independently printed integers intact. A math delimiter can never
// stand in for an operator or join a sign to the following expression.
function stemStudioFencedOperands(string $prompt): string {
    if (!str_contains($prompt,'\(')) return $prompt;
    $operand='\\\\\(\h*([+−-]?\d{1,9})\h*\\\\\)';
    if (!preg_match('~^(.+?[.:]?\s+)'.$operand.'\h*([+−×÷*·⋅-]|\\\\(?:times|div|cdot))\h*'.$operand.'$~isuD',
        $prompt,$parts)) return $prompt;
    $operator=strtr($parts[3],['\times'=>'×','\cdot'=>'×','\div'=>'÷']);
    $group=static fn(string $term): string => preg_match('/^[+−-]/u',$term)?'('.$term.')':$term;
    return $parts[1].$group($parts[2]).' '.$operator.' '.$group($parts[4]);
}

// Compute from the complete student prompt, before looking at any proposed
// answer. A label, if present in a submitted key, has to match too.
function stemStudioSolveNumericPrompt(string $prompt,?string &$label=null): ?array {
    $label=null;
    if (PHP_INT_SIZE<8 || strlen($prompt)>500 || preg_match('/[\x00-\x08\x0b\x0c\x0e-\x1f]/',$prompt)) return null;
    $prompt=stemStudioProofHeading($prompt);
    $integer=stemStudioIntegerExpression(stemStudioFencedOperands($prompt));
    if ($integer!==null) return ['kind'=>'Integer arithmetic','numerator'=>$integer,'denominator'=>1,'allowFraction'=>false];
    $fraction='(?: *\(answers as (?:fractions or decimals|decimals or fractions)\)|\. +some (?:of (?:these|the) )?'.
        '(?:equations|questions|problems) will have negative, fractions? or decimals? answers)';
    $solve='solve (?:each equation|the following equations|the equation|for (?<variable>[a-z]))';
    if (!preg_match('/^(?:(?<function>evaluate each function)|(?<proportion>solve (?:each|the) proportion)|'.
        $solve.'(?<both>'.$fraction.')?)[.:]?[ \n]+(?<body>[^\n]+)$/iD',$prompt,$m))
        return null;

    require_once __DIR__.'/stemstudioverify.php';
    if ($m['function']!=='') {
        $kind='Polynomial function evaluation';
        $numerator=stemStudioProofFunction($m['body'],$label);
        if ($numerator!==null) $denominator=1;
        else {
            $other=stemStudioAdditionalFunctionValue($m['body']);
            if (!$other) return null;
            $kind='Function evaluation';
            [$numerator,$denominator,$label]=$other;
        }
    } elseif ($m['proportion']!=='') {
        $kind='Proportion';
        $result=stemStudioProofProportion(stemStudioProofMath($m['body']),$label);
        if (!$result) return null;
        [$numerator,$denominator]=$result;
    } else {
        $kind='Linear equation';
        $body=stemStudioProofQuotients(stemStudioProofMath($m['body']));
        // Leave constants and possible scientific notation to the teacher.
        if (strpbrk($body,'ei')!==false || !preg_match('/[a-z]/',$body,$name) ||
            ($m['variable']!=='' && $m['variable']!==$name[0])) return null;
        if (str_contains($body,'/')) {
            $ratio=stemStudioProofLinearRatio($body);
            if (!$ratio) return null;
            [$numerator,$denominator]=$ratio;
        } else {
            $solution=stemStudioLinearKey('Solve each equation. '.$body);
            if (!$solution || !preg_match('~^[a-z] = (-?\d+)(?:/([1-9]\d*))?$~D',$solution,$parts)) return null;
            $numerator=(int)$parts[1];
            $denominator=(int)($parts[2]??1);
        }
        $label=$name[0];
    }
    return ['kind'=>$kind,'numerator'=>$numerator,'denominator'=>$denominator,'allowFraction'=>$m['both']!==''];
}

// The result must fit the actual grades students receive. Neither a
// tolerance nor a previous approval establishes an exact numeric key.
function stemStudioNumericProof(array $item): ?array {
    if (($item['type']??null)!=='number' || !is_string($item['number']??null) ||
        !stemStudioLosslessNumber($item['number']) || !is_string($item['prompt']??null) ||
        !empty($item['approved']) || !empty($item['sourcePointsReview']) || !empty($item['sourceWarning']) ||
        (array_key_exists('tolerance',$item) && $item['tolerance']!=='0')) return null;
    foreach (['qid','parts','bestOf','variants','figure','diagram','pin','worksheetTable',
        'referenceKey','units','exactUnit','sigfigs','answerformat','sourceRoundPlaces','domainmin','domainmax'] as $field) {
        if (isset($item[$field])) return null;
    }
    if (!stemStudioPlainValueSlot($item)) return null;
    $proof=stemStudioSolveNumericPrompt($item['prompt']);
    if (!$proof) return null;
    $answer=stemStudioExactDecimal($item['number']);
    if (stemStudioFieldMagnitude($answer,$proof['denominator'],0)!==stemStudioFieldMagnitude((string)$proof['numerator'],1,0))
        return null;
    return $proof;
}

// An inventory row is eligible only when it describes exactly the same
// standalone numeric box that would be used without a layout.
function stemStudioPlainValueSlot(array $item): bool {
    if (!array_key_exists('responseLayout',$item)) return true;
    $layout=$item['responseLayout'];
    return is_array($layout) && count($layout)===3 && ($layout['owner']??null)===0 &&
        ($layout['figureBox']??null)===[] && is_array($layout['fields']??null) &&
        count($layout['fields'])===1 && is_array($field=$layout['fields'][0]??null) &&
        count($field)===2 && ($field['kind']??null)==='value' && ($field['box']??null)===[];
}

// Only use an automatically graded decimal when long division terminates
// within the native input's precision. Never round a recurring fraction.
function stemStudioProofDecimal(array $proof): ?string {
    $n=abs($proof['numerator']);
    $d=$proof['denominator'];
    $value=($proof['numerator']<0?'-':'').intdiv($n,$d);
    $n%=$d;
    if ($n) $value.='.';
    for ($i=0;$i<8 && $n;$i++) {
        $n*=10;
        $value.=intdiv($n,$d);
        $n%=$d;
    }
    return !$n && stemStudioLosslessNumber($value)?$value:null;
}
