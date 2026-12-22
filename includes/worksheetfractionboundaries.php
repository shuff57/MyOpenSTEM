<?php
// Old local results and signed imports can both predate the distinction
// between a whole part and a numerator. Recheck only fraction arithmetic,
// leaving algebra, unit conversions and surrounding prose to their own rules.
function stemStudioFractionBoundaryConflict(array $item): bool {
    if (empty($item['worksheetImport'])) return false;
    $parts=($item['type']??null)==='multipart'?($item['parts']??[]):[$item];
    if (!is_array($parts)) return false;
    foreach ($parts as $part) {
        $prompt=$part['prompt']??null;
        if (!is_string($prompt) || (!str_contains($prompt,'/') && !str_contains($prompt,'frac'))) continue;
        $plain=stemStudioPlainProblem($prompt);
        $body=preg_replace('/^(?:Evaluate(?: each expression)?|Calculate|Simplify|Find each (?:sum|difference))[.:]?\s+/i','',$plain);
        if (!preg_match('~^(?:[0-9 +*×÷·⋅(){}/.,-]|\\\\(?:[dt]?frac|left|right|,))+$~uD',$body)) continue;
        // Removing adjacent math delimiters may otherwise manufacture a
        // different numeral, with no boundary left in the plain text.
        if (preg_match('~\d(?:\\\\[()])+(?=\d|\\\\[dt]?frac)|[₀-₉]~u',$prompt)) return true;
        $expected=stemStudioFractionProblem($plain)??stemStudioRational($body);
        if (!$expected) {
            if (preg_match('~\\\\[dt]?frac|\(\d+\)/\(\d+\)|\d +\d+/|[·⋅]~u',$body)) return true;
            continue;
        }
        $key=match ($part['type']??null) {
            'number'=>$part['number']??null,'numfunc'=>$part['expression']??null,
            'essay'=>$part['referenceKey']??null,'choices'=>$part['correct']??null,
            default=>null,
        };
        if ($key===null || $key==='') continue;
        if (!is_string($key) && !is_int($key)) return true;
        $proof=['numerator'=>$expected[0],'denominator'=>$expected[1]];
        if (!stemStudioProofMatches((string)$key,$proof,null) ||
            ($part['type']==='choices' && stemStudioProofChoiceConflict($part,$proof,null))) return true;
    }
    return false;
}
