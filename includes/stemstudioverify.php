<?php
require_once __DIR__.'/stemstudioanswerseal.php';
require_once __DIR__.'/worksheetstatisticrubric.php';
require_once __DIR__.'/worksheetresponseguide.php';
require_once __DIR__.'/worksheetlineaudit.php';
require_once __DIR__.'/worksheetregions.php';
require_once __DIR__.'/worksheetscatter.php';
require_once __DIR__.'/worksheetfunction.php';
require_once __DIR__.'/worksheetdecimal.php';
require_once __DIR__.'/worksheetresponseplan.php';
require_once __DIR__.'/worksheetreading.php';
require_once __DIR__.'/worksheetdemands.php';
require_once __DIR__.'/worksheetanswerformats.php';
require_once __DIR__.'/worksheettable.php';
require_once __DIR__.'/worksheetparts.php';
require_once __DIR__.'/stemstudiobalancefields.php';
require_once __DIR__.'/worksheetcomplex.php';
require_once __DIR__.'/worksheetbankparts.php';
require_once __DIR__.'/worksheetlabels.php';
require_once __DIR__.'/worksheetlabelpositions.php';
require_once __DIR__.'/worksheetcomposition.php';
require_once __DIR__.'/worksheetionic.php';
require_once __DIR__.'/worksheetparticlecounts.php';
require_once __DIR__.'/worksheetprism.php';
require_once __DIR__.'/worksheetdensity.php';
require_once __DIR__.'/worksheetcoordinates.php';
require_once __DIR__.'/worksheetequationlabels.php';
require_once __DIR__.'/worksheetpunnett.php';
require_once __DIR__.'/worksheetruler.php';
require_once __DIR__.'/worksheetforces.php';
require_once __DIR__.'/worksheetforceblanks.php';
require_once __DIR__.'/worksheetcircuits.php';
require_once __DIR__.'/worksheetwaves.php';
require_once __DIR__.'/worksheetlists.php';
require_once __DIR__.'/worksheetdecay.php';
require_once __DIR__.'/stemstudioformulamass.php';
require_once __DIR__.'/stemstudioangleredraw.php';
require_once __DIR__.'/worksheetanglesource.php';
require_once __DIR__.'/worksheetstatistics.php';
require_once __DIR__.'/worksheetfractionboundaries.php';
require_once __DIR__.'/worksheetproofchecks.php';

function stemStudioRequiresLetter(string $prompt): bool {
    return preg_match('/\b(?:write|give|enter|select|choose) (?:the )?letter of the (?:correct )?answer\b/i',$prompt)===1;
}

require_once __DIR__.'/stemstudioreactions.php';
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
    // Read the entire operand. In 2\frac{1}{2} the 2 is the whole part,
    // never the first digit of a numerator. Slash notation requires a
    // space before the fraction, since 2(1)/(2) can be multiplication.
    if (preg_match('~^(-?)(?:(\d{1,3})(?: *\\\\,)? *)?\\\\[dt]?frac\{(\d{1,5})\}\{([1-9]\d{0,4})\}$~D',$text,$m)) {
        if ($m[2]!=='' && (!(int)$m[2] || !(int)$m[3])) return null;
    } else {
        $text=preg_replace('~^(-?(?:\d{1,3} +)?)\((\d+)\)/\((\d+)\)$~D','$1$2/$3',$text);
        if (!preg_match('~^(-?)(?:(\d{1,3}) +)?(\d{1,5})/([1-9]\d{0,4})$~D',$text,$m)) return null;
    }
    if ($m[2]!=='' && (int)$m[3]>=(int)$m[4]) return null;
    return [($m[1]? -1:1)*((int)$m[2]*(int)$m[4]+(int)$m[3]),(int)$m[4]];
}

function stemStudioFractionProblem(string $s): ?array {
    if (stemStudioReducedFractionDirection($s)) return stemStudioReducedFractionProblem($s);
    if (($conversion=stemStudioPercentFraction($s))!==null) return $conversion;
    $s=preg_replace('/^(?:Evaluate(?: each expression)?|Calculate|Simplify)[.:]?\s+/i','',$s);
    // Preserve grouping. Removing delimiters could turn a-(b-c) into a-b-c.
    $s=strtr($s,['\\left('=>'(', '\\right)'=>')','\\cdot'=>'×','·'=>'×','⋅'=>'×']);
    $s=preg_replace('/(?<=[\d)}])\.$/D','',$s);
    $required=null;
    if (preg_match('/^Find each (sum|difference)\. (.+)$/D',$s,$direction)) {
        $required=$direction[1]==='sum'?'+':'-';
        $s=$direction[2];
    }
    if (!str_contains($s,'/') && !preg_match('~\\\\[dt]?frac~',$s)) return null;
    $operand=static function(string $term): ?array {
        $term=trim($term);
        $part=stemStudioRational($term);
        if (!$part && str_starts_with($term,'(') && str_ends_with($term,')'))
            $part=stemStudioRational(substr($term,1,-1));
        return $part;
    };
    // Two or three signed terms. Only strip parentheses around one
    // complete number, never a grouped expression. Keep the reduced result
    // inside the same ten-digit range supported by the answer verifier.
    $terms=preg_split('/ ([+-]) /',$s,-1,PREG_SPLIT_DELIM_CAPTURE);
    if ($required!==null && count($terms)>1 && (count($terms)!==3 || $terms[1]!==$required)) return null;
    if (count($terms)===3 || count($terms)===5) {
        $n=0;
        $den=1;
        for ($i=0; $i<count($terms); $i+=2) {
            $part=$operand($terms[$i]);
            if (!$part) return null;
            [$a,$b]=$part;
            $n=$n*$b+($i && $terms[$i-1]==='-'?-1:1)*$a*$den;
            $den*=$b;
            if (!is_int($n)) return null;
            $g=stemStudioGcd($n,$den);
            $n=intdiv($n,$g);
            $den=intdiv($den,$g);
            if (abs($n)>9999999999 || $den>9999999999) return null;
        }
        return [$n,$den];
    }
    if (!preg_match('~^(.+?)\s*(?<!\()([+×*÷-])\s*(.+)$~uD',$s,$m) ||
        ($required!==null && $m[2]!==$required)) return null;
    $left=$operand($m[1]);
    $right=$operand($m[3]);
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

// Read the rounding digit directly from the printed decimal. Scaling a
// float first can put an exact half just below the boundary (0.0045 × 100).
// Tenths of a percent are thousandths of the input, and vice versa.
function stemStudioPercentRoundingDigitValue(string $literal,bool $toPercent): float {
    [$whole,$fraction]=array_pad(explode('.',$literal,2),2,'');
    $keep=$toPercent?3:1;
    $fraction=str_pad($fraction,$keep+1,'0');
    $units=(int)($whole.substr($fraction,0,$keep));
    if ($fraction[$keep]>='5') ++$units;
    return $units/($toPercent?10:1000);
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
        return [stemStudioPercentRoundingDigitValue($m[1],true),'Percent conversion'];
    if (preg_match('/^Write each as a decimal\. Round to the thousandths place\. (\d{1,4}(?:\.\d{1,4})?)%$/iD',$s,$m))
        return [stemStudioPercentRoundingDigitValue($m[1],false),'Percent conversion'];
    if (preg_match('/^(?:Find|Calculate) (?:the )?(mean|median|range|mode) of (-?\d{1,5}(?:,\s*(?:and )?-?\d{1,5}){1,49})[.?]?$/iD',$s,$m)) {
        // A comma can be part of a quantity. Never turn 1,250 into two
        // observations or treat decimal commas as additional data points.
        if (stemStudioAmbiguousDataCommas($m[2])) return null;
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
    $text=stemStudioInterestBody($text);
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

function stemStudioStandaloneMentalMath(string $text): ?string {
    if (!preg_match('/^Use the [a-z -]+ property to find each (?:product|sum)\.?\h*\R\h*\R(.+)$/isuD',$text,$section)) return null;
    $body=trim($section[1]);
    if (!preg_match('/\bmental math\b/i',$body) ||
        preg_match('/\bproperty\b/i',preg_replace('/\b(?:which|what) property\b/i','',$body))) return null;
    return $body;
}

function stemStudioQuestionTree(string $key): bool {
    $rows=json_decode($key,true,64);
    return is_array($rows) && isset($rows[0]['kind'],$rows[0]['stem']);
}

// A grading rubric can describe a drawing without supplying one. Require
// diagram evidence in the reference before allowing the separate model audit.
// This is a veto only. A layout still needs a correct independent solution.
function stemStudioMissingSketch(array $item): bool {
    if (empty($item['worksheetImport']) || ($item['type']??'')!=='essay') return false;
    $prompt=$item['prompt']??'';
    // Page-wide placement instructions are often copied into every prompt.
    // Keep the actual task and remove only the generic location sentence.
    $prompt=preg_replace('/\bdraw pictures on the back of (?:this|the) page(?:, in order)?\.(?=\s*\R)/iu','',$prompt);
    if (!preg_match('/\b(?:draw|sketch)\s+(?:and\s+label\s+)?(?:(?:an?|the|two|both|your|labeled|labelled)\s+){0,3}(?:picture|(?:(?:free[\h\p{Pd}]+body|force)\s+)?diagram|cell|illustration|sketch)s?\b/iu',$prompt)) return false;
    $key=trim($item['referenceKey']??'');
    // An unboxed spindle can use two poles, a centered chromosome and
    // fibers or opposite motion arrows. This only admits it for review.
    if (preg_match('/\R/u',$key) && preg_match('/\b(?:metaphase|anaphase)\b/i',$prompt) &&
        preg_match('/\*\h*(?:[-─━]{2,}←?|←[-─━]*)\h*[XxIi](?:_[A-Za-z0-9]+)?(?:\h*\|?\h*[XxIi](?:_[A-Za-z0-9]+)?)?\h*(?:→?[-─━]{2,}|[-─━]*→)\h*\*/u',$key)) return false;
    // Opposing labeled horizontal forces on a boxed body. Still requires
    // independent verification of magnitudes, directions and the calculation.
    if (preg_match('/\bforces?\b/i',$prompt) && preg_match('/\R/u',$key) &&
        preg_match('/\d(?:\.\d+)?\h*N\b[^\r\n]{0,30}←\h*\[[^\[\]\r\n]{1,30}\]\h*→[^\r\n]{0,30}\d\h*N\b/u',$key)) return false;
    // A line of prose, Markdown bullets or a list of parts is insufficient.
    return !preg_match('/\R/u',$key) ||
        !preg_match('~(?:_{3,}|\[\s*\([A-Za-z]+\)\s*\]|\([^()\n]{0,60}[X*|<>\[\]═─→←]{1}[^()\n]{0,60}\)|[┌┐└┘╭╮╰╯]|[|│][^\n]{1,80}[|│])~u',$key);
}

// Equal weights on every part cannot implement "complete any two for credit".
// A correct parent key alone must not approve a different scoring rule.
function stemStudioOptionalParts(array $item): bool {
    if (empty($item['worksheetImport']) || ($item['type']??'')!=='multipart' || empty($item['parts'])) return false;
    $prompt=$item['prompt']??'';
    return (bool)preg_match('/\b(?:choose|complete|answer|solve|do)\s+(?:a\s+minimum\s+of\s+|any\s+|at\s+least\s+|only\s+)?(?:[1-9]|one|two|three|four|five)\s+(?:out\s+)?of\s+(?:the\s+)?(?:[2-9]|two|three|four|five|six|following)\b/iu',$prompt);
}

// A learning objective can be mistaken for a separate written question.
// Keep it in the draft so a teacher can distinguish it from real instructions.
function stemStudioObjectiveOnly(array $item): bool {
    return !empty($item['worksheetImport']) && ($item['type']??'')==='essay'
        && empty($item['diagram']) && empty($item['parts']) && is_string($item['prompt']??null)
        && preg_match('/^\h*(?:learning\h+)?objectives?\h*:\h*[^?\r\n_]+$/iuD',trim($item['prompt']))
        && !preg_match('/\[blank\]/iu',$item['prompt']);
}

// A signed solution for a whole problem does not establish which answer
// belongs to each response. Check the actual fields used by the compiler.
function stemStudioUnkeyedMultipart(array $item): bool {
    if (empty($item['worksheetImport']) || ($item['type']??null)!=='multipart') return false;
    if (empty($item['parts']) || !is_array($item['parts'])) return true;
    foreach ($item['parts'] as $part) {
        $field=match ($part['type']??null) {
            'essay'=>'referenceKey','number'=>'number','string'=>'blankanswer','numfunc'=>'expression',
            'chemeqn'=>'equation','choices','multans'=>'correct','matching'=>'match1','trig'=>'wave',
            default=>null
        };
        if ($field===null) return true;
        $key=$part[$field]??null;
        if ($field!=='referenceKey' && (is_int($key) || is_float($key))) continue; // Native fields accept zero.
        if (!is_string($key) || !preg_match('/\S/u',$key)) return true;
        if ($field!=='referenceKey') continue;
        $key=trim($key);
        if (stemStudioQuestionTree($key) || in_array($key,['[]','{}','[[]]','null','[blank]'],true)) return true;
        if (preg_match('/\R/u',$key) && is_string($item['referenceKey']??null) &&
            $key===trim($item['referenceKey'])) return true;
    }
    return false;
}

// A two-significant-figure reference can legitimately fall outside the
// import audit's 1% window. Highlight that decision for written chemistry
// work without broadening numeric grading or changing a teacher's key.
function stemStudioMolePrecision(array $item): bool {
    if (empty($item['worksheetImport']) || ($item['type']??null)!=='essay' ||
        !is_string($item['prompt']??null) || !is_string($item['referenceKey']??null) ||
        !preg_match('/\b(?:mol|moles?|molecules?|formula units?|atoms?)\b/i',$item['prompt']) ||
        preg_match('/\b(?:significant (?:figures?|digits?)|sig\.? figs?|decimal places?)\b/i',$item['prompt']) ||
        !empty($item['sigfigs']) || isset($item['tolerance']) || !empty($item['rubric'])) return false;
    $key=trim($item['referenceKey']);
    // Compare the largest half-step with 1% of the smallest possible
    // unrounded value. The exponent scales both by the same amount.
    if (!preg_match('/^(\d{1,12})(?:\.(\d{1,12}))?(?:\h*[×x]\h*10(?:\^[+−-]?\d{1,2}|[⁻⁺]?[⁰¹²³⁴⁵⁶⁷⁸⁹]{1,2}))?'.
        '\h+(?:(?:g|mol|moles?|atoms?|molecules?|formula units?)\b[^\r\n=;]*|[\p{L}₀-₉0-9]+\h+atoms?)\.?$/iuD',$key,$m)) return false;
    $digits=ltrim($m[1].($m[2]??''),'0');
    return $digits!=='' && (float)$digits<=50;
}

// A source crop alone cannot verify a missing geometry answer. Keep the
// drawing and let a teacher supply the angle or specify manual grading.
function stemStudioMissingAngleKey(array $item): bool {
    return !empty($item['worksheetImport']) && ($item['type']??'')==='essay' &&
        isset($item['diagram']) && empty($item['rubric']) && is_string($item['prompt']??null) &&
        preg_match('/\bname\h+an?\h+angle\h+(?:complementary|supplementary)\h+to\b/iu',$item['prompt']) &&
        trim((string)($item['referenceKey']??''))==='';
}

// A generic angle request may inherit a right angle, parallel lines or other
// givens solely from the page heading. A cropped picture that merely looks
// perpendicular cannot establish that condition for the student.
function stemStudioBareAngleCrop(array $q): bool {
    if (empty($q['worksheetImport']) || empty($q['diagram']['id']) || !empty($q['diagram']['source']) ||
        !is_string($q['prompt']??null)) return false;
    if (($q['sourceCheck']['angleBasis']??null)==='triangle' && stemStudioPdfAngleTriangle($q)!==null) return false;
    $key=is_string($q['referenceKey']??null)?$q['referenceKey']:'';
    if (in_array($q['type']??null,['essay','number'],true)) return stemStudioAngleNeedsContext($q['prompt'],$key);
    if (($q['type']??null)!=='multipart' || !is_array($q['parts']??null)) return false;
    foreach ($q['parts'] as $part) {
        if (!is_string($part['prompt']??null)) continue;
        // A VSEPR prediction depends on electron domains, not a printed
        // geometric angle mark. Retain the guard on every other part.
        if (preg_match('/\bVSEPR\b/iu',$q['prompt']) && preg_match('/\b(?:molecular shape|electron domains?)\b/iu',$q['prompt']) &&
            preg_match('/^bond angle\h*:?\h*_{2,}\h*$/iuD',trim($part['prompt']))) continue;
        $ref=is_string($part['referenceKey']??null)?$part['referenceKey']:$key;
        if (stemStudioAngleNeedsContext($q['prompt']."\n".$part['prompt'],$ref)) return true;
    }
    return false;
}

function stemStudioSealedValue(string $answer,string $prompt): ?string {
    $value=stemStudioExactDecimal($answer);
    if ($value!==null) return $value;
    // In a measured slot the worksheet can print the suffix after the
    // input while the private reference includes it. Never convert units.
    $unit=stemStudioPrintedRequirements($prompt)['printedUnit']??'';
    if ($unit==='' || !str_ends_with($answer,$unit)) return null;
    return stemStudioExactDecimal(substr($answer,0,-strlen($unit)));
}

// Before per-field verification, the examiner could see a correct combined
// reference even when a part held a placeholder or another part's answer.
// Check the keys the teacher and grader will actually use. Never rewrite
// them or infer a correspondence from position alone.
function stemStudioLegacyPartConflict(array $item): bool {
    if (empty($item['worksheetImport']) || ($item['type']??null)!=='multipart' ||
        !in_array($item['answerCheck']??null,['blind','calculation','reconciled'],true)) return false;
    require_once __DIR__.'/stemstudiofigures.php';
    require_once __DIR__.'/worksheetlegacyfields.php';
    require_once __DIR__.'/worksheetlocalfields.php';
    $parts=$item['parts']??null;
    if (!is_array($parts) || !array_is_list($parts)) return true;
    foreach ($parts as $part) if (!is_string($part['prompt']??null)) return true;
    $lines=array_column($parts,'prompt');
    $prompts=array_change_key_case(stemStudioLegacyLabels($lines,true)??[]);
    $reference=$item['referenceKey']??null;
    $expectedLines=is_string($reference)?stemStudioLetteredKeyLines($reference):[];
    $shared=$prompts ? array_change_key_case(stemStudioLegacyLabels($expectedLines,false)??[]) : [];
    if ($expectedLines && (!$prompts || array_keys($prompts)!==array_keys($shared))) {
        $fields=array_filter(array_map('stemStudioSealedLabel',$lines));
        $byField=$prompts?:array_column($fields,1,0);
        // A combined reference can fit several answers on one line,
        // e.g. "a. Gold b. 79". Only split at labels printed in the task.
        if (count($byField)>1 && count($expectedLines)<count($byField)) {
            $tags=implode('|',array_keys($byField));
            $expectedLines=preg_split('/\R|[,;]?\h+(?=(?:\((?:'.$tags.')\)|(?:'.$tags.')[.):])\h+\S)/iu',
                implode("\n",$expectedLines));
        }
        $answers=array_filter(array_map('stemStudioSealedLabel',$expectedLines));
        $byAnswer=array_column($answers,1,0);
        // A single initial such as E. coli is not a labelled answer set.
        // Partial, duplicate or mismatched sets cannot support a blind pass.
        if ((count($prompts?:$fields)>=2 && count($answers)>=2) ||
            (count($parts)>=2 && array_intersect_key($byField,$byAnswer))) {
            if (count($byField)!==count($parts) || count($byAnswer)!==count($expectedLines) ||
                count($byField)!==count($byAnswer) || array_diff_key($byField,$byAnswer)) return true;
            $prompts=$byField;
            $shared=$byAnswer;
        }
    }
    $labels=array_keys($prompts);
    if (array_diff_key($prompts,$shared) || array_diff_key($shared,$prompts)) $shared=[];
    // Case differences can reveal a swapped label, never certify an answer.
    $folded=array_map('mb_strtolower',$shared);
    foreach ($parts as $i=>$part) {
        $key=match ($part['type']) {
            'essay'=>'referenceKey','number'=>'number','string'=>'blankanswer','numfunc'=>'expression',default=>null
        };
        if (!$key) continue;
        $answer=trim((string)($part[$key]??''));
        $label=$labels[$i]??null;
        if ($label!==null && ($row=stemStudioSealedLabel($answer))!==null) {
            [$printed,$content]=$row;
            if ($printed===(string)$label) $answer=$content;
            elseif (($folded[$printed]??null)===mb_strtolower($content)) return true;
        }
        if (!stemStudioFieldAnswer($answer) ||
            preg_match('~^(?:n/a|tbd|answers?\h+(?:may\h+)?vary)[.?!]*$~iuD',$answer) ||
            stemStudioLocalFieldConflict($label===null ? $part['prompt'] : $prompts[$label],$answer)) return true;
        if ($label===null || !isset($shared[$label])) continue;
        if (!stemStudioFieldAnswer($shared[$label])) return true;
        if ($answer===$shared[$label]) continue;
        if (in_array($answer,$shared,true)) return true;
        $word=mb_strtolower($answer);
        if ($word!==$folded[$label] && in_array($word,$folded,true)) return true;
        $expected=stemStudioSealedValue($shared[$label],$prompts[$label]);
        $actual=stemStudioSealedValue($answer,$prompts[$label]);
        if ($expected!==null && $actual!==null && $actual!==$expected) return true;
    }
    return false;
}

// Keep new solutions, saved signatures and re-opened drafts on one rule.
function stemStudioCalculationConflict(array $item): bool {
    return (stemStudioStatisticsConflict($item) && !stemStudioCheckedStatistics($item)) ||
        stemStudioFractionBoundaryConflict($item) ||
        stemStudioNumericConflict($item) || stemStudioAtomicTableConflict($item);
}

function stemStudioVerification(array $item): ?string {
    // A balanced ratio alone cannot verify which source blanks earn credit.
    if (stemStudioHasCoefficientFields($item)) return null;
    if (empty($item['approved']) && stemStudioPrecisionHeld($item)) return null;
    if (($item['answerCheck']??null)==='statistics-rubric')
        return stemStudioCheckedStatistics($item) && !stemStudioCalculationConflict($item)
            ?_('Recalculated statistics and teacher-graded references'):null;
    $guide=stemStudioGuideReceipt($item);
    if ((stemStudioTeacherGradedTable($item,true) && !$guide) || stemStudioCalculationConflict($item)) return null;
    // Agreement between readers cannot overrule the printed atom counts.
    if (stemStudioMarkedCoefficients($item)===false || stemStudioSkeletonConflict($item)) return null;
    if (!empty($item['worksheetImport']) && stemStudioResponseFormatWarning($item)!=='') return null;
    if (stemStudioBareAngleCrop($item) || stemStudioAngleDirectionConflict($item)) return null;
    if (stemStudioTriangleReferenceConflict($item)) return null;
    // A signed draft can reach assignment without being reopened in the
    // importer. Apply the same review gate there, without changing the key.
    if (!empty($item['worksheetImport']) && empty($item['approved']) && isset($item['answerCheck']) &&
        !isset($item['qid']) && !isset($item['bestOf']) && empty($item['variants']) &&
        in_array($item['type']??null,['number','string','multipart','essay'],true)) {
        require_once __DIR__.'/worksheetfieldkeys.php';
        if ((!$guide || !stemStudioWrittenGuide($item)) &&
            ($item['type']==='essay'?stemStudioFieldWorkWarning($item):stemStudioNumberDirectionsWarning($item))!=='') return null;
    }
    // Subscripts in chemistry need transliteration, but in arithmetic they
    // can mean bases or indices. Never verify a flattened operand.
    if (!empty($item['worksheetImport']) && in_array($item['type']??null,['number','numfunc'],true) &&
        preg_match('/[₀-₉]/u',$item['prompt']??'')) {
        $plain=stemStudioPlainProblem($item['prompt']);
        if (stemStudioIndependentNumber($plain) || stemStudioFractionProblem($plain)) return null;
    }
    if (!empty($item['worksheetImport']) && !empty($item['responseLayout'])) {
        if (isset($item['pin']) || (!$guide && stemStudioResponseSpaces($item)!==[])) return null;
        foreach ($item['parts']??[] as $part) if (isset($part['pin'])) return null;
        $fields=$item['responseLayout']['fields']??null;
        $parts=$item['parts']??[$item];
        if (!is_array($fields) || !is_array($parts) || count($fields)!==count($parts)) return null;
        foreach ($parts as $i=>$part) {
            $kind=$fields[$i]['kind']??null;
            $type=$part['type']??null;
            if ($guide && $kind==='drawing' && $type==='essay') continue;
            // Only independently read and signed native graph tasks have
            // an automatic scorer. Recheck the exact task below.
            if ($kind==='drawing' && in_array($item['answerCheck']??null,['line-points','linear-regions','scatter-points'],true) &&
                is_string($item['answerSeal']??null) && $item['answerSeal']===stemStudioAnswerSeal($item)) continue;
            if (!in_array($kind,['value','label','written'],true) ||
                ($type==='string' && $kind!=='label' && !isset($part['quantityAnswer']) &&
                    !($kind==='value' && !isset($item['parts']) && stemStudioComplexKey($item))) ||
                (in_array($type,['number','numfunc','chemeqn'],true) && $kind!=='value') ||
                ($type==='number' && (($part['tolerance']??null)!=='0' || !is_string($part['number']??null) ||
                    !stemStudioLosslessNumber($part['number']))) ||
                ($type==='essay' && $kind!=='value' && stemStudioExactDecimal((string)($part['referenceKey']??''))!==null))
                return null;
        }
    }
    if (stemStudioMissingAngleKey($item) || stemStudioMolePrecision($item)) return null;
    if (stemStudioLabelPositionsNeedsReview($item) || stemStudioEquationLabelsNeedsReview($item)) return null;
    if (stemStudioBankPartsNeedsReview($item)) return null;
    if (stemStudioPrintedBank($item)!==null || stemStudioSharedKeyNeedsReview($item)) return null;
    if (stemStudioCompositionNeedsReview($item)) return null;
    if (stemStudioPrismNeedsReview($item)) return null;
    if (stemStudioCoordinateTask($item) || stemStudioVolumeDensityPair($item)) return null;
    if (stemStudioRulerNeedsReview($item)) return null;
    if (stemStudioPunnettNeedsReview($item)) return null;
    if (stemStudioDensityNeedsReview($item)) return null;
    if (stemStudioCircuitsNeedsReview($item)) return null;
    if (stemStudioWavesNeedsReview($item)) return null;
    if (stemStudioListNeedsReview($item)) return null;
    if (stemStudioForceBlanksNeedsReview($item)) return null;
    if (stemStudioForcesNeedsReview($item)) return null;
    if (stemStudioDecayNeedsReview($item)) return null;
    if (stemStudioUnkeyedMultipart($item) || stemStudioLegacyPartConflict($item)) return null;
    if (stemStudioMergedResponseBlanks($item) || stemStudioMultipleDemands($item)) return null;
    if (stemStudioMergedWorksheetNeedsReview($item)) return null;
    if (!empty($item['worksheetImport']) && stemStudioIsotopeNeedsReview($item)) return null;
    return stemStudioSolutionEvidence($item);
}

// Evidence for the original solution can permit local recovery of a cached
// worksheet. Only stemStudioVerification also checks each response field.
function stemStudioSolutionEvidence(array $item): ?string {
    if (stemStudioObjectiveOnly($item)) return null;
    if (stemStudioOptionalParts($item)) return null;
    if (stemStudioMissingSketch($item)) return null;
    if (!empty($item['worksheetImport'])) {
        if (stemStudioChartReadingConflict($item) || in_array(null,stemStudioLabelReadings($item),true)) return null;
        $prompt=$item['prompt']??'';
        $key=$item['referenceKey']??'';
        // Group discussion instructions need a teacher's grading decision.
        if (preg_match('/^\s*(?:\*\*)?Class Discussion\s*:/i',$prompt)) return null;
        // A native table question renders its own cells, so its directions
        // may say "complete the table" without a separate table figure.
        if (($item['type']??'')!=='table' && empty($item['diagram']) && empty($item['figure']) &&
            stemStudioMissingTable($prompt) && !stemStudioTableKeyed($item) && !stemStudioTableLabelSlots($item)) return null;
        foreach ($item['parts']??[] as $part) {
            if (empty($part['diagram']) && empty($part['figure']) && stemStudioMissingTable($part['prompt']??'') &&
                !stemStudioTableLabelSlots($item)) return null;
        }
        if (($item['diagram']['source']??'')==='geometry-diagram' && stemStudioMissingTable($prompt) &&
            preg_match('/^_{3,}(?:\h+\|\h+_{3,})+\h*$/m',$prompt)) {
            // A list alongside the table is not the grid. A two-column
            // response grid needs at least three horizontal and three vertical rules.
            $raw=$item['diagram']['params']['diagram']??null;
            if (!is_string($raw)) return null;
            $drawing=json_decode($raw,true);
            if (!is_array($drawing['segments']??null) || !is_array($drawing['nodes']??null)) return null;
            $vertical=$horizontal=[];
            foreach ($drawing['segments'] as $line) {
                if (!is_string($line['from']??null) || !is_string($line['to']??null)) continue;
                $a=$drawing['nodes'][$line['from']]??null;
                $b=$drawing['nodes'][$line['to']]??null;
                if (!isset($a[0],$a[1],$b[0],$b[1]) || $a===$b) continue;
                if ($a[0]===$b[0] && is_numeric($a[0])) $vertical[(string)$a[0]]=true;
                if ($a[1]===$b[1] && is_numeric($a[1])) $horizontal[(string)$a[1]]=true;
            }
            if (count($vertical)<3 || count($horizontal)<3) return null;
        }
        if (($item['type']??'')==='number' && ($v=stemStudioExponentialValue(stemStudioPlainProblem($prompt)))!==null &&
            (!is_numeric($item['number']??null) || (float)$item['number']!==(float)$v)) return null;
        if (stemStudioRequiresLetter($prompt) && (!is_string($key) ||
            !preg_match('/^(?:answer\s*[:=]\s*)?[(]?([a-z])(?:[.)\s,:;]|$)/i',trim($key),$letter) ||
            !preg_match('/^\h*'.strtoupper($letter[1]).'[.)]\h+/mi',$prompt))) return null;
        if (is_string($key) && stemStudioMassRowAnswer($prompt,$key)!==$key) return null;
    }
    if (!empty($item["slopeConflict"])) return null;
    if (($item['type']??null)==='chemeqn' && !empty($item['worksheetImport']) && is_string($item['equation']??null) &&
        stemStudioPageConfirmed($item) &&
        stemStudioSkeletonAnswer($item,$item['equation'])!==null) return 'Atom counts and species';
    if (is_string($item['referenceKey']??null) && stemStudioQuestionTree($item['referenceKey'])) return null;
    // Older imported drafts can carry a seal issued before the section check.
    if (!empty($item['worksheetImport']) && stemStudioStandaloneMentalMath($item['prompt']??'')!==null) return null;
    $plain=stemStudioPlainProblem($item['prompt']??'');
    $simple=($item['type']??'')==='essay' && !array_intersect(['diagram','figure','chart','parts','variants','sourceWarning','sigfigs','domainmin','domainmax','tolerance'],array_keys($item));
    if ($simple && ($power=stemStudioPowerKey($plain))!==null) {
        return $power===($item["referenceKey"]??null)?"Positive exponent simplification":null;
    }
    if ($simple && ($linear=stemStudioLinearKey($plain))!==null) {
        return $linear===($item["referenceKey"]??null)?"Linear equation":null;
    }
    if ($simple && ($sum=stemStudioPolynomialSum($plain))!==null) {
        return $sum===($item['referenceKey']??null)?'Polynomial addition and subtraction':null;
    }
    if ($simple && ($factors=stemStudioProductFactors($plain))) {
        return stemStudioExpandedProduct($factors)===($item['referenceKey']??null)?'Polynomial multiplication':null;
    }
    $reaction=stemStudioReactionMatrix($plain);
    if ($reaction && ($item['type']??'')==='essay') {
        $key=stemStudioReactionKey($reaction);
        if (!$key || $key!==($item['referenceKey']??null)) return null;
        if ($simple) return 'Atom counts, species and integer coefficients';
    }
    if (is_string($item['answerSeal']??null) && ($seal=stemStudioAnswerSeal($item))!==null &&
        hash_equals($seal,$item['answerSeal'])) return match ($item['answerCheck']??'') {
            'response-guide'=>stemStudioGuideReceipt($item)?_('Checked against the worksheet and an independent solution'):null,
            'line-points'=>stemStudioCheckedLinePoints($item)?'Checked grid, equation and two exact points':null,
            'linear-regions'=>stemStudioCheckedRegions($item)?'Checked grid, boundaries and shaded sides':null,
            'scatter-points'=>stemStudioScatterGradePlan($item)?'Checked observations, grid and requested fit':null,
            'ionic-grid'=>stemStudioCheckedIonicTable($item)?'Printed table, independent answers and neutral ion ratios':null,
            'slope-intercept'=>stemStudioSlopeInterceptMatches($item)?'Exact slope and y-intercept':null,
            'particle-count'=>stemStudioParticleCountMatches($item)?'Particle count from the printed nuclide':null,
            'blind'=>'Independent AI solution and comparison',
            'fields'=>'Independent solution and comparison for every response',
            'arithmetic-fields'=>'Exact integer arithmetic and inverse checks for every response',
            'calculation'=>'Independent calculation and AI comparison',
            'reconciled'=>'Independent AI solution with additional checks',
            'option-set'=>'Independent checks of every printed option',
            'diagram-reading'=>'Independent readings checked against the diagram',
            default=>null
        };
    foreach (['diagram','figure','chart','variants','sigfigs','sourceWarning','tolerance','domainmin','domainmax'] as $field) {
        if ($field==='tolerance' && ($item['tolerance']??null)==='0' && !empty($item['worksheetImport']) &&
            ($item['type']??null)==='number' && ($item['responseLayout']['fields'][0]['kind']??'value')==='value') continue;
        if (isset($item[$field]) && $item[$field]!=='' && $item[$field]!==false) return null;
    }
    $s=$plain;
    $type=$item['type']??'';
    if ($type==='number' && ($item['worksheetImport']??null)===true && ($proof=stemStudioNumericProof($item))) {
        // A local exponential draft without a checked page still needs
        // independent review, even if its arithmetic can be reproduced.
        if (in_array($proof['kind'],['Function evaluation','Interest calculation in cents'],true) &&
            !stemStudioProofSourceChecked($item)) return null;
        return $proof['kind'];
    }
    if ($type==='essay' && is_string($item['referenceKey']??null) && stemStudioBalanceCheck($s,$item['referenceKey'])) return 'Interest calculation in cents';
    if ($type==='chemeqn') return stemStudioVerifiedReaction($s,$item['equation']??'')?'Atom counts and species':null;
    if ($type==='numfunc' && stemStudioProvenSubstitution($item)) return 'Polynomial substitution';
    if ($type==='numfunc' && stemStudioCombinedTerms($item)) return 'Combined polynomial terms';
    if ($type==='numfunc' && ($item['variables']??'')==='x') {
        if (stemStudioSquareExpansion($item)===true) return 'Expanded polynomial with combined terms';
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
// Matching a page cannot establish that a referenced problem will still
// be present or correctly numbered after a teacher reorders the assignment.
function stemStudioDependsOnProblem(array $item): bool {
    if (empty($item['worksheetImport'])) return false;
    if (stemStudioReadingIssue($item)!==null) return true;
    $number=preg_match('/^\h*(\d{1,3})[a-z]?\h*$/D',explode(' · ',(string)($item['title']??''))[1]??'',$m)?(int)$m[1]:null;
    // Keep this in sync with questionReference in stemstudio-review.js.
    // A printed question number or a cross-reference between parts of
    // this same question can stay. Another question may be shuffled away.
    $patterns=[
        '~\bsame\s+[\p{L}-]+(?:\s+[\p{L}-]+){0,4}\s+(?:problem|question|exercise)s?\s*#?\s*\d+[a-z]?\b~iu',
        '~\b(?:use|using|from|refer\s+to|as\s+in|see|in|based\s+on|revisit|repeat|like|as\s+for)\s+(?:(?:the|your)\s+)?(?:(?:answer|result|solution|response|work|calculation|data|graph|diagram|table|value)s?\s+(?:to|from|in|for|of)\s+)?(?:problem|question|exercise)s?\s*#?\s*\d+[a-z]?\b~iu',
        '~\b(?:answer|result|solution|response|work|calculation|data|graph|diagram|table|value)s?\s+(?:to|from|in|for|of)\s+(?:(?:the\s+)?(?:problem|question|exercise)s?\s*#?|#)\s*\d+[a-z]?\b~iu',
        '~\b(?:the|your|this|a|an)\s+(?:previous|preceding|prior|last|earlier|next)\s+(?:problem|question|exercise)s?\b~iu',
        '~\b(?:use|using|from|based\s+on|check|compare|take)\s+(?:(?:the|your)\s+)?(?:previous|preceding|prior)\s+(?:answer|result|solution|response)s?\b~iu',
        '~\b(?:answer|solution|result|response|calculation|work)s?\s+(?:you\s+(?:got|found|calculated|obtained)\s+)?(?:to|from|in|for|of)\s+(?:the\s+)?(?:q\.?\s*#?|#|(?:question|exercise|problem)\s+no\.)\s*\d+[a-z]?\b~iu',
        '~\b(?:see|refer\s+(?:back\s+)?to|revisit|repeat|as\s+in|as\s+for)\s+q\.?\s*#?\s*\d+[a-z]?\b~iu',
        '~\b(?:use|using|from|based\s+on|see|refer\s+to)\s+(?:(?:the|your)\s+)?(?:problem|question|exercise)s?\s+(?:above|below|before\s+this\s+one)\b~iu',
        '~\b(?:use|using|from|based\s+on|see|refer\s+to)\s+(?:(?:the|your)\s+)?(?:problem|question|exercise)s?\s+(?:no\.?|number)\s*#?\s*\d+[a-z]?\b~iu',
    ];
    $parts=($item['type']??null)==='multipart' && is_array($item['parts']??null)?$item['parts']:[];
    foreach ([$item,...array_values($parts)] as $part) {
        if (!is_string($part['prompt']??null)) continue;
        // stemStudioLinkExercises may have copied the givens into a new
        // local context. Its attribution alone is not a dependency.
        $text=preg_replace('/^Context from exercise \d+[a-z]? \(for reference only\)\R/iu','',$part['prompt']);
        $text=stemStudioOwnBlockHeading($text,$number);
        foreach ($patterns as $pattern) if (preg_match($pattern,$text)) return true;
    }
    return false;
}

// "In Exercises 1-8, identify ..." heads the block that holds the card which
// carries it, so it names no other question. Blank only that phrase, and only
// when the card's own number is inside the range. Any other numbered question
// or earlier answer in the same text keeps the whole text under the check.
// Keep in step with ownBlockHeading in stemstudio-review.js.
function stemStudioOwnBlockHeading(string $text,?int $number): string {
    if ($number===null) return $text;
    // "Use this diagram for questions 1-4" names the shared picture each card
    // carries, not an answer from another question.
    $text=preg_replace_callback('/(?<=^|[.!?:] )Use (?:this|these|the(?: following)?) '.
        '(?:diagram|figure|graph|table|picture|map|chart|information)s? (?:for|to answer) '.
        '(?:exercises|problems|questions) (\d{1,3}) ?(?:-|–|—|‒|‑|to|through|thru) ?(\d{1,3})\b/imu',
        static fn($m)=>(int)$m[1]<(int)$m[2] && $number>=(int)$m[1] && $number<=(int)$m[2]
            ? str_repeat(' ',strlen($m[0])) : $m[0],$text) ?? $text;
    $original=$text;
    $rest=preg_replace_callback('/(?<=^|[.!?:] )(?:In|For) (?:exercises|problems|questions) (\d{1,3}) ?'.
        '(?:-|–|—|‒|‑|to|through|thru) ?(\d{1,3})[,:]? (?=(?:please )?(?:answer|balance|calculate|choose|circle|'.
        'classify|complete|compute|convert|decide|describe|determine|evaluate|explain|expand|factor|fill|find|give|'.
        'graph|identify|indicate|label|list|match|measure|name|round|select|simplify|sketch|solve|state|tell|use|'.
        'write)\b)/imu',
        static fn($m)=>(int)$m[1]<(int)$m[2] && $number>=(int)$m[1] && $number<=(int)$m[2]
            ? str_repeat(' ',strlen($m[0])) : $m[0],$text);
    if ($rest===null || $rest===$original || preg_match('/\b(?:problems?|questions?|exercises?)\s*#?\s*\d|'.
        '\b(?:your|previous|preceding|prior|earlier)\b[^.?!\n]{0,40}\b(?:answer|result|solution|response|work)s?\b|'.
        '\byou (?:found|got|calculated|obtained|wrote|drew|made)\b/iu',$rest)) return $original;
    return $rest;
}

// A second reader compared this card with the original page. Answer readers
// only see the transcription, so they cannot catch a misread digit or unit.
// Answers that newly grade themselves require this check.
function stemStudioPageConfirmed(array $item): bool {
    $check=$item['sourceCheck']??null;
    return is_array($check) && ($check['version']??null)===1 && empty($check['panelReview']) &&
        is_string($check['pageHash']??null) && preg_match('/^[a-f0-9]{64}$/D',$check['pageHash'])===1;
}

// The stored reason on a held card which has no more specific one. It reports
// the check, so it is not a doubt about the source and blocks no later check.
function stemStudioHoldNotices(): array {
    return [
        'unkeyed'=>_('No answer key was found for this question. Add one, or decide how you will grade it, before you approve.'),
        'source'=>_('The answer passed its automatic check, but the question was not checked against the worksheet. Compare them before you approve.'),
        'unchecked'=>_('No automatic check has confirmed this answer. Compare the question and the answer with the worksheet.'),
    ];
}

function stemStudioHoldClear(array &$item): void {
    if (!is_string($item['sourceWarning']??null)) return;
    $rest=trim(str_replace(array_values(stemStudioHoldNotices()),'',$item['sourceWarning']));
    if ($rest===$item['sourceWarning']) return;
    if ($rest==='') unset($item['sourceWarning']);
    else $item['sourceWarning']=$rest;
}

// Runs last, after every check and the compile guard.
function stemStudioExplainHolds(array &$draft): void {
    if (!is_array($draft['questions']??null)) return;
    $notices=stemStudioHoldNotices();
    foreach ($draft['questions'] as &$item) {
        if (empty($item['worksheetImport']) || !empty($item['approved']) || !empty($item['verified']) ||
            !empty($item['sourceWarning'])) continue;
        $item['sourceWarning']=$notices[!empty($item['answerVerified']) ? 'source' :
            (stemStudioNeedsReference($item) ? 'unkeyed' : 'unchecked')];
    }
    unset($item);
}

function stemStudioSourceReady(array $item): bool {
    if (!empty($item['sourceCheck']['conceptReview'])) return false;
    if (!empty($item['sourceCheck']['panelReview']) || !empty($item['sourcePointsReview']) ||
        stemStudioAngleSourceMissing($item) || stemStudioDependsOnProblem($item) || stemStudioMissingReadingFigure($item) ||
        stemStudioConflictingPin($item) || stemStudioExternalPageReference($item) || stemStudioMultipleDemands($item)) return false;
    stemStudioHoldClear($item);
    return empty($item['sourceWarning']) || (($item['sourceCheck']['version']??null)===1 &&
        is_string($item['sourceCheck']['pageHash']??null) &&
        preg_match('/^[a-f0-9]{64}$/D',$item['sourceCheck']['pageHash']));
}

// A later local calculation can also disprove a genuine, current receipt.
// Reopen that exact import for correction without paying for a reread.
function stemStudioHeldReceipt(array $item): bool {
    if (stemStudioRetiredResult($item)) return true;
    if (!is_string($item['answerSeal']??null) ||
        !in_array($item['answerCheck']??null,['blind','fields','reconciled','calculation','option-set','diagram-reading'],true) ||
        !stemStudioCalculationConflict($item)) return false;
    $current=stemStudioAnswerSeal($item);
    return $current!==null && hash_equals($current,$item['answerSeal']);
}

// Draft load, last import and a cache hit can precede the next autosave.
// Update the displayed status, keeping explicit teacher decisions and
// the original receipt for possible reuse after a missing-key retry.
function stemStudioRefreshRetiredResults(array &$draft): void {
    if (!is_array($draft['questions']??null)) return;
    foreach ($draft['questions'] as &$item) {
        if (!is_array($item) || (empty($item['verified']) && empty($item['answerVerified'])) ||
            (!stemStudioRetiredResult($item) && !stemStudioAngleSourceMissing($item) &&
             !stemStudioAngleDirectionConflict($item) && !stemStudioCalculationConflict($item))) continue;
        $current=$item;
        stemStudioUpdateVerification($current);
        foreach (['verified','answerVerified','verification'] as $flag) $item[$flag]=$current[$flag];
    }
    unset($item);
}

function stemStudioUpdateVerification(array &$item): void {
    stemStudioReviewDemands($item);
    // Keep the original solution evidence for field recovery. It cannot
    // supply a second typed input or authorize grading both blanks as one.
    if (stemStudioMergedTypedPrompt($item)) $item['approved']=false;
    if (array_key_exists('approved',$item) &&
        (stemStudioUnresolvedTableKeys($item) || stemStudioAtomicAnswerIssue($item)!=='')) $item['approved']=false;
    if (stemStudioUnassignedPrompt($item) || stemStudioAngleDirectionConflict($item) || stemStudioConflictingPin($item) ||
        stemStudioCoefficientIssue($item)!=='') {
        $item['approved']=false;
        unset($item['answerSeal'],$item['answerCheck']);
    }
    if (empty($item['approved']) && stemStudioBareAngleCrop($item)) {
        $notice=_('Check the angle marks and the original heading. State any missing conditions, such as a right angle, in the student prompt.');
        if (!str_contains($item['sourceWarning']??'',$notice))
            $item['sourceWarning']=trim(($item['sourceWarning']??'').' '.$notice);
    }
    if (!empty($item['worksheetImport'])) {
        require_once __DIR__.'/worksheetroundingrules.php';
        stemStudioRoundingNotice($item);
    }
    $precision=_('This rounded reference can differ by more than 1% from a more precise answer. Check the units and significant figures. Set the rounding rule in the rubric before approving.');
    if (stemStudioMolePrecision($item)) {
        if (!str_contains($item['sourceWarning']??'',$precision))
            $item['sourceWarning']=trim(($item['sourceWarning']??'').' '.$precision);
    } elseif (is_string($item['sourceWarning']??null) && str_contains($item['sourceWarning'],$precision)) {
        $item['sourceWarning']=trim(str_replace($precision,'',$item['sourceWarning']));
    }
    $notice=_('An atomic number and element symbol disagree in the decay answer. Check the reference before assigning.');
    if (stemStudioDecayElementConflict($item)) {
        if (!str_contains($item['sourceWarning']??'', $notice))
            $item['sourceWarning']=trim(($item['sourceWarning']??'').' '.$notice);
        $item['approved']=false;
        unset($item['answerSeal'],$item['answerCheck']);
    } elseif (is_string($item['sourceWarning']??null) && str_contains($item['sourceWarning'],$notice)) {
        $item['sourceWarning']=trim(str_replace($notice,'',$item['sourceWarning']));
    }
    if (stemStudioObjectiveOnly($item)) {
        $notice=_('This looks like a lesson objective. Remove the question if students do not need to answer it.');
        if (!str_contains($item['sourceWarning']??'', $notice))
            $item['sourceWarning']=trim(($item['sourceWarning']??'').' '.$notice);
    }
    if (stemStudioOptionalParts($item)) {
        $notice=_('The worksheet allows a choice of parts. Decide which responses count for credit before assigning. The current point weights count every part.');
        if (!str_contains($item['sourceWarning']??'', $notice))
            $item['sourceWarning']=trim(($item['sourceWarning']??'').' '.$notice);
    }
    // A checked key cannot supply a missing graph. Keep teacher review
    // available, and retire only the notice resolved by a change.
    $citation=stemStudioPageReferenceKind($item);
    foreach ([
        'external'=>_('Check the reference to another page. Include the required figure or information here before approving.'),
        'local'=>_('Check the referenced figure or data. Attach the figure to the question or part that uses it, or include the information students need in the prompt.'),
    ] as $kind=>$pageNotice) {
        if ($citation===$kind) {
            if (!str_contains($item['sourceWarning']??'',$pageNotice))
                $item['sourceWarning']=trim(($item['sourceWarning']??'').' '.$pageNotice);
        } elseif (is_string($item['sourceWarning']??null) && str_contains($item['sourceWarning'],$pageNotice)) {
            $item['sourceWarning']=trim(str_replace([' '.$pageNotice,$pageNotice],'',$item['sourceWarning']));
            if ($item['sourceWarning']==='') unset($item['sourceWarning']);
        }
    }
    $dependency=stemStudioDependsOnProblem($item);
    $notices=stemStudioReadingNotices()+['question'=>_('Check the reference to another problem and include its required information here.')];
    $reference=$dependency?$notices[stemStudioReadingIssue($item)??'question']:null;
    foreach ($notices as $stale) {
        if ($stale===$reference || !is_string($item['sourceWarning']??null) || !str_contains($item['sourceWarning'],$stale)) continue;
        $item['sourceWarning']=trim(str_replace($stale,'',$item['sourceWarning']));
        if ($item['sourceWarning']==='') unset($item['sourceWarning']);
    }
    if ($dependency) {
        if (!str_contains($item['sourceWarning']??'',$reference))
            $item['sourceWarning']=trim(($item['sourceWarning']??'').' '.$reference);
        $item['approved']=false;
        unset($item['answerSeal'],$item['answerCheck'],$item['sourceCheck']);
    }
    $method=$dependency?null:stemStudioVerification($item);
    $item['answerVerified']=$method!==null;
    $item['verified']=$method!==null && stemStudioSourceReady($item);
    $item['verification']=$method===null?'':($item['verified']?'Verified · ':'Answer checked · Source review required · ').$method;
    if ($item['verified']) stemStudioHoldClear($item);
}

// A single variable, two factors, no implied changes of variable and no
// other directions. Bound both arithmetic and the degree before expanding.
function stemStudioProductFactors(string $text): ?array {
    $text=str_replace(['**','²','³'],['','^2','^3'],$text);
    if (!preg_match('/^(?:Multiplying Polynomials: )?(?:Find each product|Multiply and simplify each product|Multiply|Expand)[.:]? (\([^()]+\)|-?\d{0,3}[a-z](?:\^[1-6])?)\s*\(([^()]+)\)$/D',$text,$m)) return null;
    preg_match_all('/[a-z]/',$m[1].$m[2],$vars);
    if (count(array_unique($vars[0]))!==1) return null;
    $v=$vars[0][0];
    $factors=[];
    foreach ([trim($m[1],'()'),$m[2]] as $part) {
        if (preg_match('/\d{4}|\d\s+\d|\*[^a-z]/',$part)) return null;
        $p=stemStudioPolynomial(str_replace($v,'x',$part));
        if (!$p || !array_filter($p)) return null;
        $factors[]=$p;
    }
    return [$v,...$factors];
}

function stemStudioExpandedProduct(array $factors): ?string {
    [$v,$left,$right]=$factors;
    $coefs=array_fill(0,13,0);
    foreach ($left as $i=>$a) foreach ($right as $j=>$b) $coefs[$i+$j]+=$a*$b;
    return stemStudioFormatCoefficients($v,$coefs);
}

// Match only two explicitly grouped, single-variable polynomials. Preserve
// the subtraction sign across the entire second group, including constants.
function stemStudioPolynomialSum(string $text): ?string {
    $text=strtr($text,['²'=>'^2','³'=>'^3','⁴'=>'^4','⁵'=>'^5','⁶'=>'^6']);
    if (!preg_match('/^Simplify(?: each expression)?[.:]? \(([^()]+)\) *([+-]) *\(([^()]+)\)$/D',$text,$m)) return null;
    preg_match_all('/[a-z]/',$m[1].$m[3],$vars);
    if (count(array_unique($vars[0]))!==1) return null;
    $v=$vars[0][0];
    $a=stemStudioPolynomial(str_replace($v,'x',$m[1]));
    $b=stemStudioPolynomial(str_replace($v,'x',$m[3]));
    if (!$a || !$b) return null;
    foreach ($b as $i=>$c) $a[$i]+=$m[2]==='-'?-$c:$c;
    return stemStudioFormatCoefficients($v,$a);
}

function stemStudioFormatCoefficients(string $v,array $coefs): string {
    $out='';
    for ($i=count($coefs)-1;$i>=0;$i--) {
        $c=$coefs[$i];
        if (!$c) continue;
        $out.=$c<0?'-':($out!==''?'+':'');
        if (!$i || abs($c)!==1) $out.=abs($c);
        if ($i) $out.=$v.($i===1?'':'^'.$i);
    }
    return $out===''?'0':$out;
}

// Strictly linear integer expressions, with at most one layer of distribution.
// Return the coefficient and constant separately. Never evaluate prompt code.
function stemStudioLinearSide(string $side,bool $groups=true): ?array {
    $a=$b=$pos=0;
    while ($pos<strlen($side)) {
        if (!preg_match('/\G([+-]?)(?:(\d{0,4})\(([^()]+)\)|(\d{0,4})x|(\d{1,4}))(?=[+-]|$)/D',$side,$m,0,$pos)
            || ($pos && $m[1]==='')) return null;
        $sign=$m[1]==='-'?-1:1;
        if (($m[3]??'')!=='') {
            if (!$groups || !($inner=stemStudioLinearSide($m[3],false))) return null;
            $factor=$sign*($m[2]===''?1:(int)$m[2]);
            $a+=$factor*$inner[0];
            $b+=$factor*$inner[1];
        } elseif (isset($m[5])) {
            $b+=$sign*(int)$m[5];
        } else {
            $a+=$sign*($m[4]===''?1:(int)$m[4]);
        }
        $pos+=strlen($m[0]);
    }
    return $pos?[$a,$b]:null;
}

function stemStudioLinearKey(string $text): ?string {
    if (strlen($text)>160 || !preg_match('/^(?:Solve each equation[.]|\*\*Solve each equation[.]\*\*) ([a-z0-9()+ =-]+)$/D',$text,$m)
        || preg_match('/\d +\d/',$m[1]) || substr_count($m[1],'=')!==1) return null;
    preg_match_all('/[a-z]/',$m[1],$letters);
    if (count(array_unique($letters[0]))!==1) return null;
    $v=$letters[0][0];
    [$left,$right]=explode('=',str_replace([' ',$v],['','x'],$m[1]));
    $l=stemStudioLinearSide($left);
    $r=stemStudioLinearSide($right);
    if (!$l || !$r) return null;
    $a=$l[0]-$r[0];
    $b=$r[1]-$l[1];
    if (!$a) return $b?'No solution.':'All real numbers.';
    $g=stemStudioGcd(abs($a),abs($b));
    $num=intdiv($a<0?-$b:$b,$g);
    $den=intdiv(abs($a),$g);
    return "$v = ".$num.($den===1?'':"/$den");
}

// Products of integer powers with one grouping level. Do not treat a
// trailing number as a factor without an explicit multiplication sign.
function stemStudioPowerTerms(string $text): ?array {
    $powers=[];
    foreach (explode('×',$text) as $product) {
        $product=trim($product);
        if (!preg_match('/^(?:[1-9][0-9]?(?:\^-?[1-9])?)?(?:[a-z](?:\^-?[1-9])?)*$/D',$product) || $product==='') return null;
        preg_match_all('/([1-9][0-9]?|[a-z])(?:\^(-?[1-9]))?/',$product,$matches,PREG_SET_ORDER);
        foreach ($matches as $term) {
            $base=$term[1];
            $powers[$base]=($powers[$base]??0)+(int)($term[2]??1);
        }
    }
    return $powers;
}

function stemStudioPowerKey(string $text): ?string {
    if (strlen($text)>220 || !preg_match('/^(?:\*\*)?Simplify[.] Your answer should contain only positive exponents[.](?:\*\*)? (.+)$/D',$text,$m)) return null;
    $formula=preg_replace('/\^\{(-?[1-9])\}/','^$1',$m[1]);
    if (preg_match('/^\(([^()]+)\)\^(-?[1-9])(?: *× *(.+))?$/D',$formula,$parts)) {
        $powers=stemStudioPowerTerms($parts[1]);
        $rest=isset($parts[3])?stemStudioPowerTerms($parts[3]):[];
        if (!$powers || $rest===null) return null;
        foreach ($powers as $base=>$n) $powers[$base]=$n*(int)$parts[2];
        foreach ($rest as $base=>$n) $powers[$base]=($powers[$base]??0)+$n;
    } else {
        $powers=stemStudioPowerTerms($formula);
    }
    if (!$powers) return null;
    $values=[1,1];
    $symbols=['',''];
    ksort($powers);
    foreach ($powers as $base=>$exponent) {
        if (!$exponent) continue;
        $side=(int)($exponent<0);
        $n=abs($exponent);
        if (is_int($base)) {
            $values[$side]*=$base**$n;
            if (!is_int($values[$side]) || $values[$side]>1000000000) return null;
        } else {
            $symbols[$side].=$base.($n===1?'':'^'.$n);
        }
    }
    $g=stemStudioGcd(...$values);
    foreach ($values as $i=>$v) {
        $number=intdiv($v,$g);
        $symbols[$i]=($number===1 && $symbols[$i]!==''?'':$number).$symbols[$i];
    }
    return $symbols[0].($symbols[1]==='1'?'':'/('.$symbols[1].')');
}

// Derive both quantities from the prompt independently of the proposed key.
// Accept only a complete, single equation and an exact point on the y-axis.
function stemStudioSlopeInterceptMatches(array $q): bool {
    if (($q['type']??null)!=='essay' || empty($q['worksheetImport']) || !empty($q['slopeConflict']) ||
        array_intersect(['figure','diagram','chart','parts','variants','units','tolerance','sigfigs','domainmin','domainmax'],array_keys($q))) return false;
    $prompt=stemStudioPlainProblem($q['prompt']??'');
    $key=stemStudioPlainProblem($q['referenceKey']??'');
    if (!preg_match('~^Find the slope and (?:the )?y-intercept of (?:each|the) line\. y\s*=\s*(-?)([1-9]\d{0,4})?(?:/([1-9]\d{0,4}))?\s*x(?:\s*([+-])\s*(\d{1,5}))?$~iD',$prompt,$m) ||
        (!empty($m[3]) && empty($m[2])) ||
        !preg_match('~^Slope:\s*(-?[1-9]\d{0,4})(?:/([1-9]\d{0,4}))?;\s*y-intercept:\s*\(0,\s*(-?\d{1,5})\)\.?$~iD',$key,$k)) return false;
    $numerator=($m[1]==='-'?-1:1)*(int)(($m[2]??'')?:1);
    $denominator=(int)(($m[3]??'')?:1);
    $b=(($m[4]??'')==='-'?-1:1)*(int)($m[5]??0);
    return $numerator*(int)($k[2]?:1)===(int)$k[1]*$denominator && $b===(int)$k[3];
}
