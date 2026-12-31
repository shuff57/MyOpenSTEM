<?php
require_once __DIR__.'/worksheetexpansion.php';
require_once __DIR__.'/worksheetreducedfraction.php';
require_once __DIR__.'/worksheetnumbergrading.php';
require_once __DIR__.'/worksheetcomplex.php';

// A value match is insufficient when the worksheet also asks for a fraction.
// Recognize more instructions than we can grade so the rest stay written.
function stemStudioFractionDirection(string $text): bool {
    return (bool)preg_match('/\b(?:as|to|into|write|enter|provide|give|use)\h+(?:(?:a|an|the)\h+)?'.
        '(?:(?:simple(?:st)?|improper|proper|common|equivalent|reduced|simplified)\h+)?fractions?\b'.
        '|\b(?:in|use)\h+fraction(?:al)?\h+(?:form|notation)\b/iu',$text);
}

// Require an entire, unambiguous conversion. Extra instructions such as
// "in lowest terms" cannot be certified by an equivalence check.
function stemStudioPercentFraction(string $text): ?array {
    $value='([+-]?[0-9]{1,4})\h*%';
    if (!preg_match('/^(?:write|express|convert) each(?: percent(?:age)?)? (?:as|to) a fraction[.:] (?:[a-z][.)] )?'.$value.'[.]?$/iD',$text,$match) &&
        !preg_match('/^(?:write|express|convert) '.$value.' (?:as|to) a fraction[.?!]?$/iD',$text,$match)) return null;
    $n=(int)$match[1];
    $g=stemStudioGcd($n,100);
    return [intdiv($n,$g),intdiv(100,$g)];
}

function stemStudioGradePercentFraction(array $part,string $shared=''): bool {
    if (($part['type']??'')!=='numfunc' || ($part['variables']??'')!=='x' ||
        !in_array($part['tolerance']??'',['','0'],true)) return false;
    foreach (['domainmin','domainmax','sigfigs','units','variants'] as $field) if (($part[$field]??'')!=='') return false;
    if (trim($shared)===_('Complete each part.')) $shared='';
    $text=$shared."\n".($part['prompt']??'');
    if (preg_match('/[₀-₉]/u',$text)) return false;
    $fraction=stemStudioPercentFraction(stemStudioPlainProblem($text));
    // Older short-answer keys can retain 35/100 rather than 7/20. Check
    // equivalence exactly without changing the spelling the teacher supplied.
    $key=$part['expression']??null;
    return $fraction && is_string($key) && preg_match('~^(-?[0-9]{1,9})/([1-9][0-9]{0,8})$~D',$key,$m) &&
        (int)$m[1]*$fraction[1]===(int)$m[2]*$fraction[0];
}

// numfunc checks equivalence. Its native requiretimes rule additionally
// checks that both terms are integers, including MathQuill parentheses.
// With the source denominator <= 100 and fewer than ten digits per term,
// distinct ratios are separated by more than the scorer's 1e-12 floor.
function stemStudioPercentFractionFormat(): string {
    $integer='(?:[-+]?[0-9]+|[-+]?[(][0-9]+[)]|[(][-+][0-9]+[)])';
    $fraction=$integer.'/'.$integer;
    return 'regex:^(?!.*[0-9]{10})(?:'.$fraction.'|[-+]?[(]'.$fraction.'[)])$,=1';
}

// null leaves ordinary names case-insensitive. An empty string requests
// exact case, otherwise the value is the second valid order of a genotype.
function stemStudioLabelCase(array $part,string $shared,array $siblings): ?string {
    $answer=$part['blankanswer']??'';
    if (($part['type']??'')!=='string' || !is_string($answer) || $answer==='') return null;
    $text=$shared."\n".($part['prompt']??'');
    // A printed matching bank fixes what each letter means. A word such as
    // "allele" in one of its descriptions does not make the label a gene.
    $bank=preg_match('/^[A-Z]$/D',$answer) &&
        str_contains($shared,_('Write the matching letter for each item.')) &&
        preg_match('/^'.$answer.'\. \S/m',$shared) && !preg_match('/^'.strtolower($answer).'\. \S/m',$shared) &&
        preg_match('/^(?:___\h+)?[a-z]\. \S/',$part['prompt']??'');
    if (!$bank && preg_match('/\b(?:alleles?|genotypes?|heterozyg(?:ous|otes?)|homozyg(?:ous|otes?)|punnett)\b/iu',$text) &&
        preg_match('/^(?:[a-z]|(?:([a-z])\1){1,4})$/iD',$answer)) {
        if (strlen($answer)===2 && $answer[0]!==$answer[1] &&
            !preg_match('/\b(?:first|last|before|after|start|begin|end|order(?:ed)?|precedes?|follows?|maternal|paternal|'.
                'mother|father|left|right|exact(?:ly)?|as\h+shown)\b/iu',$text)) return strrev($answer);
        return '';
    }
    // Naming a symbol in the introduction does not prescribe the case of
    // every other response (e.g. a plant's colour after a genotype).
    $directions=preg_replace_callback('/\b(?:(?:upper|lower)[\h-]?case|capital)\h+(?:letter\h+)?([a-z])\b/iu',
        static fn($m)=>strcasecmp($answer,$m[1])===0?$m[0]:'',$text);
    $relaxed=preg_match('/\b(?:not\h+case[\h-]sensitive|case[\h-]insensitive|ignore\h+(?:letter\h+)?case|'.
        '(?:upper|lower)[\h-]?(?:case\h+)?(?:or|and)\h+(?:upper|lower)[\h-]?case)\b/iu',$directions);
    if (!$relaxed && preg_match('/\b(?:case[\h-]sensitive|(?:preserv(?:e|ing)|respect|match|keep)\h+(?:the\h+)?(?:letter\h+)?(?:case|capitali[sz]ation)|'.
        '(?:case|capitali[sz]ation)\h+(?:matters|counts|is\h+(?:important|required))|'.
        '(?:upper|lower)[\h-]?case|capital\h+letters?)\b/iu',$directions)) return '';
    if (!preg_match('/^[a-z]{1,3}$/iD',$answer) || preg_match('/^(?:yes|no)$/iD',$answer)) return null;
    // The case of a symbol can distinguish two independently graded fields
    // even when neither prompt explicitly mentions capitalization.
    foreach ($siblings as $other) {
        $key=$other['blankanswer']??null;
        if (is_string($key) && $key!==$answer && strcasecmp($key,$answer)===0) return '';
    }
    // In a matching bank, "c. variable" names a term while "C."
    // names a choice. Their labels are not variables of different case.
    if ($bank) return null;
    // A single prompt may define both symbols even when only one is asked
    // for. Avoid treating the indefinite article as a variable.
    if (strcasecmp($answer,'a')!==0 && preg_match('/\b(?:symbols?|variables?|denotes?|represents?)\b/iu',$text) &&
        preg_match_all('/\b'.$answer.'\b/iu',$text,$tokens) && count(array_unique($tokens[0]))>1) return '';
    return null;
}

// Only run on newly transcribed fields. Never reinterpret a teacher's saved
// case setting or replace existing spellings when filling a missing key.
function stemStudioSetLabelCase(array &$part,string $shared,array $siblings): void {
    if (isset($part['casesensitive'])) return;
    $other=stemStudioLabelCase($part,$shared,$siblings);
    if ($other===null) return;
    $part['casesensitive']='1';
    if ($other!=='' && ($part['blankalt1']??'')==='' && ($part['blankalt2']??'')==='') $part['blankalt1']=$other;
}

function stemStudioConflictingLabelCase(array $part,?string $allowed): bool {
    if ($allowed===null) return false;
    foreach (['blankalt1','blankalt2'] as $name) {
        $alt=$part[$name]??'';
        if (is_string($alt) && $alt!=='' && $alt!==$allowed && $alt!==$part['blankanswer'] &&
            strcasecmp($alt,$part['blankanswer'])===0) return true;
    }
    return false;
}

// The expression scorer compares values at sample points. It cannot tell a
// student's original expression from a simplification, or a sufficiently
// close decimal from a symbolic answer. Keep a usable private key, but
// never certify that a particular printed form is enforced by equivalence.
function stemStudioExpressionFormatNotice(array $part,string $shared): string {
    if (!in_array($part['type']??null,['numfunc','number','string'],true)) return '';
    if (trim($shared)==='' && stemStudioCombinedTerms($part)) return '';
    $text=trim(preg_replace('/\s+/u',' ',$shared.' '.$part['prompt']));
    if (stemStudioCombinedDirection($text))
        return _('Check the combined terms, variables and directions. Choose Free response for a custom format.');
    if (preg_match('/\b(?:in terms of|as (?:a )?(?:multiple|fraction) of|leave (?:your |the )?answer in)\s+(?:\\\\?pi\b|π)|'.
        '\b(?:exact|simplest|simplified|in|using|as a) (?:a )?(?:radical|surd) (?:form|notation)\b|'.
        '\b(?:in|using) (?:simplest |exact )?(?:radicals|surds)\b|\brationali[sz]e (?:the )?denominator\b/iu',$text))
        return _('The grader can accept a close decimal. Choose Free response to require the exact symbolic form and check it by hand.');
    if (preg_match('/\b(?:simplify|in (?:its )?simplest form|fully simplified|reduce (?:the |each )?fraction)\b/iu',$text)) {
        if (str_contains($text,'/') || str_contains($text,'\frac'))
            return _('Equivalent fractions and the original calculation can earn credit. Specify “Enter a reduced fraction.” for supported arithmetic or use Free response.');
        // A number box takes numerals only, so a whole-number key can be
        // typed in just its simplified form: "√100" or "8+2" earns nothing.
        if (($part['type']??'')==='number' && ($part['tolerance']??'0')==='0' && empty($part['variants']) &&
            is_string($part['number']??null) && preg_match('/^[−-]?(?:0|[1-9]\d{0,8})$/uD',trim($part['number'])) &&
            !preg_match('/\b(?:round\w*|nearest|approximat\w*|estimate\w*|fractions?|decimals?|mixed numbers?)\b/iu',$text))
            return '';
        if (trim($shared)==='' && stemStudioComplexKey($part)) return '';
        return _('An equivalent expression can earn credit without simplification. Choose Free response to check the required form.');
    }
    if (($part['type']??'')!=='numfunc') return '';
    if (preg_match('/\b(?:exact (?:answer|value|expression|form|result|solution|distance|angle|length|area|volume)|'.
        '(?:give|find|enter|write|express|report|evaluate|calculate) [^!.?]{0,80}\bexactly|'.
        '(?:do not|don’t|don\x27t) (?:round|approximate|use decimals?)|no (?:decimals?|approximations?))\b/iu',$text))
        return _('Expression grading allows small numerical errors. Use Free response to check the exact result.');
    if (preg_match('/\b(?:factored form|factor completely|combine like terms|positive exponents? only|'.
        'only positive exponents?|complete the square|(?:slope[- ]intercept|point[- ]slope|vertex|standard) form)\b|'.
        '(?:^|[.:!?]\s+)(?:please )?factor(?:i[sz]e)?\b/iu',$text) &&
        !stemStudioSquareExpansion($part))
        return _('An equivalent expression can use another form. Choose Free response to check the requested notation.');
    return '';
}

// This endpoint offers a change in directions, never an answer or approval.
// Test the proposed prompt against the very same key and restrictions used
// by the native compiler before offering to change the teacher's question.
function stemStudioExpressionOptions(array $item): array {
    if (($item['worksheetImport']??null)!==true || ($item['type']??null)!=='numfunc' ||
        !is_string($item['prompt']??null) || mb_strlen($item['prompt'])>2000 || !trim($item['prompt']) ||
        !is_string($item['expression']??null) || mb_strlen($item['expression'])>250 || trim($item['expression'])==='' ||
        !is_string($item['variables']??'') || isset($item['parts']))
        throw new InvalidArgumentException(_('Choose an imported expression with a prompt and key.'));
    $reason=stemStudioResponseFormatWarning($item);
    $result=['notice'=>$reason,'suggestion'=>null];
    if (stemStudioSquareExpansion($item)===true) {
        $result['description']=_('Students must expand the square and combine like terms. They can write the terms in any order.');
    } elseif (stemStudioCombinedTerms($item)) {
        $result['description']=_('Students must combine like terms. They can write the terms in any order and omit zero terms unless the answer is 0.');
    } elseif (stemStudioGradeReducedFraction($item)) {
        $result['description']=_('Students must enter one reduced fraction. Equal decimals and unreduced fractions do not earn credit.');
    } elseif (stemStudioGradePercentFraction($item)) {
        $result['description']=_('Students must enter a fraction. An equivalent unreduced fraction earns credit.');
    } else {
        $result['description']=$reason?:_('The grader compares values at sample points. Equivalent expressions can earn credit even if they look different.');
        $next=preg_replace('/[.]$/D','',trim($item['prompt']));
        foreach ([
            'fraction'=>['Enter a reduced fraction.',_('Require a reduced fraction')],
            'expand'=>['Combine like terms and use powers.',_('Require combined terms')],
            'combine'=>[STEM_STUDIO_COMBINE_DIRECTION,_('Require combined terms')],
        ] as $mode=>[$add,$action]) {
            $candidate=$item;
            $candidate['prompt']=$next.'. '.$add;
            if (mb_strlen($candidate['prompt'])>2000) continue;
            $supported=match($mode) {
                'fraction'=>stemStudioGradeReducedFraction($candidate),
                'expand'=>stemStudioSquareExpansion($candidate),
                'combine'=>stemStudioCombinedTerms($candidate)
            };
            if (!$supported || stemStudioResponseFormatWarning($candidate)!=='') continue;
            $result['suggestion']=['prompt'=>$candidate['prompt'],'action'=>$action];
            break;
        }
    }
    return $result;
}

// A written probability may explicitly allow either of two forms. A
// teacher can evaluate both, including the shown work. Only remove this
// one instruction from the test for a mandatory fraction. Keep it in the
// student prompt, independent solution, review, and teacher reference.
function stemStudioOptionalProbabilityForm(string $text): string {
    return preg_replace('/^\h*(?:give|write|express) each probability as a fraction or (?:a )?decimal '.
        'rounded to (?:one|two|three|four|[1-4]) (?:decimal )?places?\.\h*$/imu','',$text);
}

// A teacher grades these fields with the printed directions in view. A
// key already in lowest terms shows the required form. A general note
// about fractions does not constrain an answer without any quantity.
function stemStudioWrittenFractionForm(array $part,string $text): bool {
    if (($part['type']??null)!=='essay' || !is_string($key=$part['referenceKey']??null)) return false;
    $key=trim(str_replace('−','-',$key));
    if (preg_match('~^-?([1-9]\d{0,5})/([1-9]\d{0,5})$~D',$key,$m))
        return (int)$m[2]>1 && stemStudioGcd((int)$m[1],(int)$m[2])===1;
    return preg_match('/^[\pL][\pL\h\x27’.,-]{0,80}$/uD',$key) && preg_match('/\b(?:give|write|leave|use|enter|express) (?:all )?fractions in\b/iu',$text) &&
        !preg_match('/\b(?:half|halves|thirds?|quarters?|fourths?|fifths?|sixths?|sevenths?|eighths?|ninths?|tenths?|zero|one|two|three|four|five|six|seven|eight|nine|ten)\b/iu',$key);
}

function stemStudioResponseFormatWarning(array $item,string $shared=''): string {
    $parts=$item['parts']??[$item];
    if (!is_array($parts)) return '';
    require_once __DIR__.'/worksheetroundingrules.php';
    if (in_array($item['type']??'',['number','string','multipart'],true) &&
        ($notice=stemStudioUnsignedKeyNotice($item))!=='') return $notice;
    if (isset($item['parts'])) $shared=trim($shared."\n".($item['prompt']??''));
    foreach ($parts as $part) {
        if (!is_array($part) || !is_string($part['prompt']??null)) continue;
        if (($notice=stemStudioExpansionNotice($part,$shared,!isset($item['parts'])))!=='') return $notice;
        if (($part['type']??'')==='essay' && (!is_string($part['referenceKey']??null) || trim($part['referenceKey'])==='')) continue;
        if (!isset($item['parts']) && stemStudioGradeReducedFraction($part,$shared)) continue;
        $writtenForm=!empty($item['worksheetImport']) && stemStudioWrittenFractionForm($part,$shared."\n".$part['prompt']);
        if (!$writtenForm && in_array($part['type']??'',['number','numfunc','essay','string'],true) &&
            stemStudioReducedFractionDirection($shared."\n".$part['prompt'])) {
            return _('Check the required reduced fraction. Use Free response if the requested form cannot be graded automatically.');
        }
        if (($part['type']??'')==='number' && stemStudioAllowsFractionAndDecimal($shared."\n".$part['prompt'])) {
            if (!isset($item['parts']) && trim($shared)==='' && !empty(stemStudioNumberGradingProof($part)['allowFraction'])) continue;
            return _('Check the allowed forms. Use Free response to accept either fractions or decimals for this problem.');
        }
        $formatText=$shared."\n".$part['prompt'];
        if (($part['type']??'')==='essay' && !empty($item['worksheetImport']) && stemStudioPageConfirmed($item))
            $formatText=stemStudioOptionalProbabilityForm($formatText);
        if (!$writtenForm && in_array($part['type']??'',['number','numfunc','essay','string'],true) &&
            stemStudioFractionDirection($formatText) &&
            !stemStudioGradePercentFraction($part,$shared))
            return _('Check the required fraction form. Grade it manually if students must use a particular notation or simplify.');
        if (($notice=stemStudioExpressionFormatNotice($part,$shared))!=='') return $notice;
        $other=stemStudioLabelCase($part,$shared,$parts);
        if ($other===null) continue;
        if (!in_array($part['casesensitive']??null,['1',1,true],true))
            return _('Case distinguishes worksheet answers. Check the spelling and enable case-sensitive grading before approving.');
        if ($other!=='') return _('Check which allele orders the worksheet allows and review the accepted spellings before approving.');
        if (stemStudioConflictingLabelCase($part,$other))
            return _('Check the capitalization and accepted alternatives against the worksheet before approving.');
    }
    return '';
}
