<?php
// Match complete prompts only. Never trust a model-provided formula, label or verification flag.
function stemStudioPlainProblem(string $prompt): string {
    return trim(preg_replace('/\s+/u',' ',strtr($prompt,[
        '\\('=>'', '\\)'=>'', '−'=>'-', '\\times'=>'×', '\\div'=>'÷', '\\cdot'=>'×',
        '\\rightarrow'=>'->','→'=>'->','₀'=>'0','₁'=>'1','₂'=>'2','₃'=>'3','₄'=>'4','₅'=>'5','₆'=>'6','₇'=>'7','₈'=>'8','₉'=>'9'
    ])));
}

function stemStudioGcd(int $x, int $y): int {
    while ($y) [$x,$y]=[$y,$x%$y];
    return abs($x);
}

// Fractions stay rational until they can be represented exactly at the requested precision.
function stemStudioRational(string $text): ?array {
    $text=trim($text);
    if (preg_match('/^\(([-+]?\d{1,5})\)$/D',$text,$m)) $text=$m[1];
    if (preg_match('/^-?\d{1,5}$/D',$text)) return [(int)$text,1];
    $text=preg_replace('~\\\\frac\{(\d+)\}\{(\d+)\}~','$1/$2',$text);
    $text=preg_replace('~\((\d+)\)/\((\d+)\)~','$1/$2',$text);
    if (!preg_match('~^(-?)(?:(\d{1,3}) +)?(\d{1,5})/([1-9]\d{0,4})$~D',$text,$m)) return null;
    if ($m[2]!=='' && (int)$m[3]>=(int)$m[4]) return null;
    return [($m[1]? -1:1)*((int)$m[2]*(int)$m[4]+(int)$m[3]),(int)$m[4]];
}

function stemStudioFractionProblem(string $s): ?array {
    if (preg_match('/^Write each as a fraction\. (\d{1,4})%$/D',$s,$m)) {
        $g=stemStudioGcd((int)$m[1],100);
        return [intdiv((int)$m[1],$g),intdiv(100,$g)];
    }
    $s=preg_replace('/^(?:Evaluate(?: each expression)?|Calculate|Simplify)[.:]?\s+/i','',$s);
    $s=preg_replace('~\\\\left\(([^\\\\]+)\\\\right\)~','$1',$s);
    $s=preg_replace('~\((-?\(\d+\)/\(\d+\))\)~','$1',$s);
    if (!str_contains($s,'/') && !str_contains($s,'\\frac')) return null;
    $s=preg_replace('~^\(([-+]?\d{1,5})\)(?= [+-] )~','$1',$s);
    if (!preg_match('~^(.+?)\s*([+×*÷-])\s*(.+)$~uD',$s,$m)) return null;
    $left=stemStudioRational($m[1]);
    $right=stemStudioRational($m[3]);
    if (!$left || !$right) return null;
    [$a,$b]=$left;
    [$c,$d]=$right;
    [$n,$den]=match($m[2]) {
        '+'=>[$a*$d+$c*$b,$b*$d], '-'=>[$a*$d-$c*$b,$b*$d],
        '÷'=>[$a*$d,$b*$c], default=>[$a*$c,$b*$d]
    };
    if (!$den || !is_int($n)) return null;
    $g=stemStudioGcd($n,$den);
    return [intdiv($n,$g)*($den<0?-1:1),intdiv(abs($den),$g)];
}

function stemStudioIndependentNumber(string $s): ?array {
    // Verify the original two signed operands, independently of the PDF parser.
    if (preg_match('/^(Find each (?:sum|difference|product|quotient)|Calculate|Evaluate(?: each expression)?)\. (.+)$/D',$s,$pair)) {
        $op = ['Find each sum'=>'+','Find each difference'=>'-','Find each product'=>'×','Find each quotient'=>'÷'][$pair[1]]??null;
        $expr = preg_replace('/\((-?\d{1,5})\)/','$1',$pair[2]);
        if (!preg_match('/[0-9)]\s*\(|\)\s*[0-9]/',$pair[2]) && preg_match('/^-?\d{1,5}\s*([-+×÷*])\s*-?\d{1,5}$/Du',$expr,$parts) &&
            ($op===null || $op===str_replace('*','×',$parts[1])) && ($answer=stemStudioArithmeticValue($expr))!==null) {
            return [$answer,'Signed integer arithmetic'];
        }
    }
    if (($value=stemStudioArithmeticValue($s))!==null) return [$value,'Integer arithmetic or linear equation'];
    if (preg_match('/^Write each as a percent\. Round to the nearest tenth of a percent\. (\d{1,4}(?:\.\d{1,5})?)$/D',$s,$m))
        return [round($m[1]*100,1),'Percent conversion'];
    if (preg_match('/^Write each as a decimal\. Round to the thousandths place\. (\d{1,4}(?:\.\d{1,4})?)%$/iD',$s,$m))
        return [round($m[1]/100,3),'Percent conversion'];
    if (preg_match('/^(?:Find|Calculate) (?:the )?(mean|median|range|mode) of (-?\d{1,5}(?:,\s*(?:and )?-?\d{1,5}){1,49})[.?]?$/iD',$s,$m)) {
        $v=array_map('intval',preg_split('/,\s*(?:and )?/i',$m[2]));
        sort($v);
        $n=count($v);
        $counts=array_count_values($v);
        $modes=array_keys($counts,max($counts));
        $answer=match(strtolower($m[1])) {
            'mean'=>array_sum($v)/$n,
            'median'=>($v[intdiv($n-1,2)]+$v[intdiv($n,2)])/2,
            'range'=>max($v)-min($v), 'mode'=>count($modes)===1?$modes[0]:null
        };
        return $answer===null?null:[$answer,'Data set · '.strtolower($m[1])];
    }
    if (preg_match('/^Convert (\d{1,6}(?:\.\d{1,5})?) (mm|cm|m|km|mg|g|kg|mL|L|s|min|h) to (mm|cm|m|km|mg|g|kg|mL|L|s|min|h)\.?$/D',$s,$m)) {
        foreach ([['mm'=>1,'cm'=>10,'m'=>1000,'km'=>1000000],['mg'=>1,'g'=>1000,'kg'=>1000000],['mL'=>1,'L'=>1000],['s'=>1,'min'=>60,'h'=>3600]] as $scale) {
            if (isset($scale[$m[2]],$scale[$m[3]])) return [$m[1]*$scale[$m[2]]/$scale[$m[3]],'Unit conversion',$m[3]];
        }
    }
    if (substr_count($s,'(')===substr_count($s,')') && preg_match('/^(?:Evaluate |Find )?(sin|cos|tan)\s*\(?([0-9]{1,3})(?:°| degrees)\)?[.?]?$/iDu',$s,$m)) {
        $key=strtolower($m[1]).(int)$m[2];
        $v=['sin0'=>0,'sin30'=>0.5,'sin90'=>1,'sin180'=>0,'sin270'=>-1,'cos0'=>1,'cos60'=>0.5,'cos90'=>0,'cos180'=>-1,'tan0'=>0,'tan45'=>1][$key]??null;
        if ($v!==null) return [$v,'Special angles'];
    }
    $n='(\d{1,5}(?:\.\d{1,4})?)';
    $rules=[
        ["Find the area of a rectangle with length $n and width $n",fn($a,$b)=>$a*$b,'Rectangle area'],
        ["Find the area of a triangle with base $n and height $n",fn($a,$b)=>$a*$b/2,'Triangle area'],
        ["Find the perimeter of a rectangle with length $n and width $n",fn($a,$b)=>2*($a+$b),'Perimeter'],
        ["Find the hypotenuse of a right triangle with legs $n and $n",fn($a,$b)=>hypot($a,$b),'Pythagorean theorem'],
        ["Find the slope of the line through \\((-?\\d{1,5}), *(-?\\d{1,5})\\) and \\((-?\\d{1,5}), *(-?\\d{1,5})\\)",fn($a,$b,$c,$d)=>$c!=$a?($d-$b)/($c-$a):null,'Slope'],
        ["A net force of $n N acts on a $n kg mass\\. Find its acceleration in m/s²",fn($a,$b)=>$b>0?$a/$b:null,'Newton’s second law','m/s^2'],
        ["A $n V battery is connected to a $n Ω resistor\\. Find the current in amperes",fn($a,$b)=>$b>0?$a/$b:null,'Ohm’s law','A'],
        ["A sample has mass $n g and volume $n mL\\. Find the density in g/mL",fn($a,$b)=>$b>0?$a/$b:null,'Density','g/mL'],
        ["Find the molarity of a solution with $n mol solute in $n L",fn($a,$b)=>$b>0?$a/$b:null,'Molar concentration','mol/L'],
        ["For 2 H2 \\+ O2 -> 2 H2O, how many moles of oxygen react with $n mol of hydrogen",fn($a)=>$a/2,'Mole ratio','mol'],
        ["A fair die is rolled\\. Enter the probability of rolling an even number as a decimal",fn()=>0.5,'Equally likely outcomes'],
        ["A bag contains (\\d{1,5}) red and (\\d{1,5}) blue balls only\\. Find the probability of drawing a red ball at random",fn($a,$b)=>$a+$b>0?$a/($a+$b):null,'Probability']
    ];
    foreach ($rules as $rule) {
        if (!preg_match('~^'.$rule[0].'[.?]?$~Du',$s,$m)) continue;
        $value=$rule[1](...array_slice($m,1));
        return $value===null?null:[$value,$rule[2],$rule[3]??''];
    }
    return null;
}

// Collect integer coefficients by exponent. No expression execution or sampled equality.
function stemStudioPolynomial(string $s): ?array {
    $s=str_replace('²','^2',trim($s));
    if (strlen($s)>120 || preg_match('/\d\s+\d/',$s)) return null;
    $s=str_replace(' ','',$s);
    if (!preg_match('/^[+-]?(?:\d{1,6}\*?)?x(?:\^[1-6])?(?:[+-](?:(?:\d{1,6}\*?)?x(?:\^[1-6])?|\d{1,6}))*$|^[+-]?\d{1,6}(?:[+-](?:(?:\d{1,6}\*?)?x(?:\^[1-6])?|\d{1,6}))*$/D',$s)) return null;
    $result=array_fill(0,7,0);
    foreach (preg_split('/(?=[+-])/',$s,-1,PREG_SPLIT_NO_EMPTY) as $term) {
        if (!str_contains($term,'x')) { $result[0]+=(int)$term; continue; }
        [$coeff,$power]=explode('x',str_replace('*','',$term));
        $result[$power===''?1:(int)substr($power,1)]+=match($coeff){'','+'=>1,'-'=>-1,default=>(int)$coeff};
    }
    return $result;
}

function stemStudioVerifiedReaction(string $s,string $key): bool {
    if (!preg_match('/^Balance(?: the equation)?[: ]+(.+?)\.?$/D',$s,$m)) return false;
    $key=stemStudioPlainProblem($key);
    $elements=[]; $g=0;
    foreach ([$m[1],$key] as $index=>$text) {
        $sides=explode('->',$text);
        if (count($sides)!==2) return false;
        foreach ($sides as $i=>$side) foreach (explode('+',$side) as $j=>$term) {
            if (!preg_match('/^([1-9]\d{0,2})?\s*((?:[A-Z][a-z]?(?:[1-9]\d?)?)+)$/D',trim($term),$parts)) return false;
            $formula[$index][$i][$j]=$parts[2];
            if (!$index) continue;
            $coef=(int)($parts[1]?:1);
            $g=stemStudioGcd($g,$coef);
            preg_match_all('/([A-Z][a-z]?)(\d*)/',$parts[2],$atoms,PREG_SET_ORDER);
            foreach ($atoms as [, $atom,$count]) {
                if (!in_array($atom,['H','He','Li','Be','B','C','N','O','F','Ne','Na','Mg','Al','Si','P','S','Cl','Ar','K','Ca','Fe','Zn','Cu','Ag','Br','I','Ba','Pb','Mn','Ni','Cr'],true)) return false;
                $elements[$atom]=($elements[$atom]??0)+($i?-1:1)*$coef*(int)($count?:1);
            }
        }
    }
    return $g===1 && $formula[0]===$formula[1] && !array_filter($elements);
}

// Verify interest by accumulating the balance in cents one period at a
// time, independently of the closed-form key generator. Reject ambiguous
// rounding near a half cent instead of using a tolerance on the final key.
function stemStudioBalanceCheck(string $text, string $proposed): bool {
    if (!preg_match('~^\$([1-9]\d{0,2}(?:,\d{3})*|0)\.(\d\d)$~D',$proposed,$out)) return false;
    $currency='\$([1-9]\d{0,2}(?:,\d{3}){1,2}|[1-9]\d{0,8})(?:\.(\d\d))? at (\d{1,3})(?:\.(\d{1,4}))?%';
    $simple=preg_match('~^Use simple interest to find the ending balance\. '.$currency.' for (.+) years?\.?$~D',$text,$m);
    if (!$simple && !preg_match('~^Find the total value of the investment after the time given\. '.$currency.' compounded (annually|semiannually|quarterly|monthly) for ([1-9]\d?) years?\.?$~D',$text,$m)) return false;
    $cents=(int)str_replace(',','',$m[1])*100+(int)$m[2];
    $rate=(int)$m[3]*10000+(int)str_pad($m[4],4,'0');
    $target=(int)str_replace(',','',$out[1])*100+(int)$out[2];
    if ($simple) {
        $years=stemStudioRational($m[5]);
        if (!$years || $years[0]<=0 || $years[0]>100*$years[1]) return false;
        $numerator=$cents*$rate*$years[0];
        $denominator=1000000*$years[1];
        $rounded=$numerator+intdiv($denominator,2);
        return is_int($rounded) && $cents+intdiv($rounded,$denominator)===$target;
    }
    $perYear=match($m[5]) {'annually'=>1,'semiannually'=>2,'quarterly'=>4,'monthly'=>12};
    for ($i=0;$i<$perYear*$m[6];$i++) {
        $cents+=$cents*$rate/(1000000*$perYear);
        if ($cents>1e12) return false;
    }
    return abs($cents-$target)<0.5-max(1e-7,abs($cents)*1e-12);
}

// Only the server can issue an independent model check. Bind it to the
// entire item, including diagrams, parts and source warnings. Browser JSON
// round trips may reorder properties or serialize integral floats as ints.
function stemStudioAnswerSeal(array $item): ?string {
    $secret=$GLOBALS['CFG']['GEN']['filesigsecret']??null;
    if (is_array($secret)) $secret=$secret[0]??null;
    if (!is_string($secret) || strlen($secret)<16) return null;
    unset($item['answerSeal'],$item['verified'],$item['answerVerified'],$item['verification'],$item['approved']);
    $sort=static function (&$value) use (&$sort) {
        if (!is_array($value)) return;
        if (!array_is_list($value)) ksort($value,SORT_STRING);
        foreach ($value as &$child) $sort($child);
    };
    $sort($item);
    $json=json_encode($item,0,64);
    if ($json===false) return null;
    return hash_hmac('sha256',"studio-answer-v1\0".$json,$secret);
}

function stemStudioVerification(array $item): ?string {
    if (is_string($item['answerSeal']??null) && ($seal=stemStudioAnswerSeal($item))!==null &&
        hash_equals($seal,$item['answerSeal'])) return match ($item['answerCheck']??'') {
            'blind'=>'Independent AI solution and comparison',
            'calculation'=>'Independent calculation and AI comparison',
            'reconciled'=>'Independent AI solution with additional checks',
            default=>null
        };
    foreach (['diagram','figure','variants','sigfigs','sourceWarning','tolerance','domainmin','domainmax'] as $field)
        if (isset($item[$field]) && $item[$field]!=='' && $item[$field]!==false) return null;
    $s=stemStudioPlainProblem($item['prompt']??'');
    $type=$item['type']??'';
    if ($type==='essay' && is_string($item['referenceKey']??null) && stemStudioBalanceCheck($s,$item['referenceKey'])) return 'Interest calculation in cents';
    if ($type==='chemeqn') return stemStudioVerifiedReaction($s,$item['equation']??'')?'Atom counts and species':null;
    if ($type==='numfunc' && ($item['variables']??'')==='x') {
        $given=stemStudioPolynomial($item['expression']??'');
        if (!$given && !stemStudioFractionProblem($s)) return null;
        if (preg_match('/^Expand \(x\s*([+-])\s*(\d{1,3})\)(?:\^2|²)\.?$/iDu',$s,$m)) {
            $b=(int)($m[1].$m[2]);
            if ($given===[$b*$b,2*$b,1,0,0,0,0]) return 'Polynomial coefficients';
        }
        if (preg_match('/^Differentiate (.+?)\.?$/D',$s,$m) && ($p=stemStudioPolynomial($m[1]))) {
            $derivative=array_fill(0,7,0);
            for ($i=1;$i<=6;$i++) $derivative[$i-1]=$p[$i]*$i;
            if ($given===$derivative) return 'Power rule';
        }
    }
    $fraction=stemStudioFractionProblem($s);
    if ($fraction && empty($item['units']) && $type==='numfunc' && ($item['variables']??'')==='x' &&
        preg_match('~^(-?\d{1,10})/([1-9]\d{0,9})$~D',$item['expression']??'',$m) &&
        (int)$m[1]===$fraction[0] && (int)$m[2]===$fraction[1]) return 'Exact fraction';
    if ($type!=='number' || !is_numeric($item['number']??null)) return null;
    $rule=stemStudioIndependentNumber($s);
    if (!$rule && $fraction && !str_starts_with($s,'Write each as a fraction')) $rule=[$fraction[0]/$fraction[1],'Exact fraction'];
    if (!$rule || !is_finite((float)$item['number']) || (!empty($item['units']) && $item['units']!==($rule[2]??''))) return null;
    // Decline nonterminating or over-precise numeric answers, even if floating point rounds them identically.
    $expected=(float)$rule[0];
    if (abs($expected)>1e12 || $expected!==round($expected,8) || $expected!==(float)$item['number']) return null;
    return $rule[1];
}

// For warned questions stemStudioVerification requires a valid signature
// covering the warning, source check, image ID, prompt and answer together.
function stemStudioSourceReady(array $item): bool {
    return empty($item['sourceWarning']) || (($item['sourceCheck']['version']??null)===1 &&
        is_string($item['sourceCheck']['pageHash']??null) &&
        preg_match('/^[a-f0-9]{64}$/D',$item['sourceCheck']['pageHash']));
}

function stemStudioUpdateVerification(array &$item): void {
    $method=stemStudioVerification($item);
    $item['answerVerified']=$method!==null;
    $item['verified']=$method!==null && stemStudioSourceReady($item);
    $item['verification']=$method===null?'':($item['verified']?'Verified · ':'Answer checked · Source review required · ').$method;
}
