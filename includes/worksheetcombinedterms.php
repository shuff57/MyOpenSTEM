<?php
// Match the compiler's comma-separated declarations, including their
// permitted whitespace and order. Reject duplicates and unknown symbols.
function stemStudioTermVariables(string $variables): ?string {
    $list=array_map('trim',explode(',',$variables));
    sort($list);
    $canonical=implode(',',$list);
    return in_array($canonical,['x','y','x,y'],true)?$canonical:null;
}

// The native scorer compares normalized syntax as well as value. It
// normally removes identity factors, so also require a literal coefficient
// and at most one power per term. A product with a whole sum (or another
// calculation for its exponent) is unfinished work. This is the same
// student-entry rule for every key and contains no answer information.
function stemStudioMonomialRule(string $variables): string {
    $variables=stemStudioTermVariables($variables);
    if ($variables===null) throw new InvalidArgumentException(_('Check the polynomial variables.'));
    $v='['.str_replace(',','',$variables).']';
    // Parentheses inside a factor must balance. Keep parentheses around
    // an entire sum for the expression parser to validate.
    $group=static fn($bare,$signed=null)=>'(?:'.$bare.'|[(]'.($signed??$bare).'[)]|[(][(]'.($signed??$bare).'[)][)])';
    $n='[0-9]++(?:[.]0++)?+';
    $number=$group($n,'[+-]?'.$n);
    $exponent=$group('[+]?0*+[2-6](?:[.]0++)?+');
    $power=$group($v).'(?:\\^'.$exponent.')?+';
    $letter='(?:'.$power.'|[(]'.$power.'[)])';
    $numberFirst=$number.'(?:[*]?'.$letter.')?';
    $letterFirst=$letter.'(?:[*][+-]?'.$number.')?';
    $term='[(]*[+-]?(?:'.$numberFirst.'|'.$letterFirst.')[)]*+';
    return 'regex:^(?:(?:^|[+-])'.$term.'(?=[+-]|$))++$,=1';
}

// Parse only sums of signed integers and powers of one variable per term.
// A key must have a single coefficient for each power and no zero terms.
function stemStudioIntegerTerms(string $text,bool $key=false): ?array {
    if ($text==='' || strlen($text)>160 || preg_match('/\d\s+\d/',$text)) return null;
    $text=str_replace(' ','',$text);
    // Normalize only a whole monomial with a trailing integer factor.
    // Do not turn products of coefficients into a finished key.
    if ($key) {
        $text=preg_replace('/\^\(([2-6])\)/','^$1',$text);
        $text=preg_replace('/(^|[+-])([xy](?:\^[2-6])?)\*([1-9]\d{0,3})(?=[+-]|$)/D','$1$3$2',$text);
    }
    $terms=[];
    foreach (preg_split('/(?=[+-])/',$text,-1,PREG_SPLIT_NO_EMPTY) as $term) {
        if (!preg_match('/^([+-]?)(?:(?:([1-9]\d{0,3})\*?)?([xy])(?:\^([2-6]))?|(0|[1-9]\d{0,3}))$/D',$term,$m))
            return null;
        $var=$m[3]??'';
        $degree=$var===''?0:(int)($m[4]??1);
        $coefficient=$var===''?(int)$m[5]:($m[2]===''?1:(int)$m[2]);
        $id=$var.$degree;
        if ($key && (isset($terms[$id]) || (!$coefficient && $text!=='0'))) return null;
        $terms[$id]=($terms[$id]??0)+($m[1]==='-'?-$coefficient:$coefficient);
    }
    return $terms?:null;
}

// Distribute at most two factors, with at most one level of grouping.
// Reject cross-products, divisions, nested groups and undeclared symbols.
// Integer arithmetic proves the key without sampling or evaluating code.
function stemStudioCombinePolynomial(string $source): ?array {
    if (strlen($source)>180 || preg_match('/\d\s+\d/',$source)) return null;
    $source=str_replace(' ','',$source);
    $literal='(?:(?:[1-9]\d{0,3}\*?)?[xy](?:\^[2-6])?|0|[1-9]\d{0,3})';
    $group='\([0-9xy*^+-]+\)';
    $result=[];
    $pos=0;
    while ($pos<strlen($source)) {
        if (!preg_match('/\G([+-]?)('.$literal.'|'.$group.')(?:\*?('.$group.')|\*('.$literal.'))?(?=[+-]|$)/D',
            $source,$m,0,$pos) || ($pos>0 && $m[1]==='') || (isset($m[4]) && $m[2][0]!=='(')) return null;
        $pos+=strlen($m[0]);
        $left=stemStudioIntegerTerms(trim($m[2],'()'));
        $right=isset($m[3])?stemStudioIntegerTerms(trim($m[4]??$m[3],'()')):[0=>1];
        if (!$left || !$right) return null;
        foreach ($left as $a=>$n) foreach ($right as $b=>$k) {
            $x=$a?((string)$a)[0]:'';
            $y=$b?((string)$b)[0]:'';
            if ($x!=='' && $y!=='' && $x!==$y) return null;
            $degree=(int)substr((string)$a,-1)+(int)substr((string)$b,-1);
            if ($degree>6) return null;
            $id=($x?:$y).$degree;
            $result[$id]=($result[$id]??0)+($m[1]==='-'?-$n:$n)*$k;
        }
    }
    $result=array_filter($result);
    ksort($result);
    return $result;
}

const STEM_STUDIO_COMBINE_DIRECTION='Use integer coefficients and powers.';

function stemStudioCombinedDirection(string $prompt): bool {
    // A trailing teacher note must never silently turn form grading off.
    return (bool)preg_match('/\buse\s+integer\s+coefficients\s+and\s+powers\b/iu',$prompt);
}

// Only the complete, visible instruction opts a worksheet into the rule.
// Keep authored questions and manually approved legacy prompts unchanged.
function stemStudioCombinedTerms(array $item): bool {
    if (($item['worksheetImport']??null)!==true || ($item['type']??null)!=='numfunc' ||
        !is_string($item['variables']??null) || !is_string($item['expression']??null) ||
        !is_string($item['prompt']??null) || !stemStudioCombinedDirection($item['prompt'])) return false;
    foreach (['parts','bestOf','diagram','pin','figure','variants','units','tolerance','sigfigs','domainmin','domainmax'] as $key) {
        if (isset($item[$key]) && $item[$key]!=='') return false;
    }
    $text=trim(preg_replace('/\s+/u',' ',$item['prompt']));
    if (!preg_match('/^(?i:(?:distributive property[.:]? )?simplify(?: each (?:expression|sum))?|'.
        'combine like terms|multiply and simplify(?:,? if necessary)?)(?:[.:] ?| )(.+?)\. '.
        '(?i:use integer coefficients and powers)\.?$/uD',$text,$m)) return false;
    $source=$m[1];
    if (preg_match('~^(?:\x60([^\x60]+)\x60|\\\\\((.+)\\\\\))$~uD',$source,$wrapped)) $source=end($wrapped);
    // A command like \timesx has no visible multiplication operator.
    $source=preg_replace('~\\\\(?:cdot|times)(?![A-Za-z])~','*',$source);
    $symbols=['−'=>'-','×'=>'*','·'=>'*','⋅'=>'*','²'=>'^2','³'=>'^3','⁴'=>'^4','⁵'=>'^5','⁶'=>'^6'];
    $source=strtr($source,$symbols);
    $source=preg_replace('/\^\{([2-6])\}/','^$1',$source);
    if (!preg_match_all('/[xy]/',$source,$letters)) return false;
    $variables=array_unique($letters[0]);
    sort($variables);
    if (implode(',',$variables)!==stemStudioTermVariables($item['variables'])) return false;
    $sum=stemStudioCombinePolynomial($source);
    $key=stemStudioIntegerTerms(strtr(trim($item['expression']),$symbols),true);
    if ($sum===null || !$key) return false;
    $key=array_filter($key);
    ksort($key);
    return $sum===$key;
}

function stemStudioCombinedRules(array $item,array $question): array {
    if (!stemStudioCombinedDirection($item['prompt'])) return $question;
    if (!stemStudioCombinedTerms($item))
        throw new InvalidArgumentException(_('Check the combined terms and variables. Use one integer coefficient per power or choose Free response.'));
    $question['control'].="\n".'$answerformat = "sameform"'."\n".
        '$requiretimes = "'.stemStudioMonomialRule($item['variables']).'"'."\n".
        '$abstolerance = 0.00001';
    $hint=_('Combine like terms in any order. Use ^ for powers above 1. Omit zero terms unless the answer is 0.');
    $box="\n\n".'$answerbox';
    $question['text']=str_replace($box,' '.encodeQuickQuestionText($hint).$box,$question['text']);
    return $question;
}
