<?php
// Remove just one whole math span. An adjacent span, unmatched delimiter or
// prose inside a formula will still fail the polynomial grammar below.
function stemStudioSubstitutionSpan(string $text): string {
    $text=trim($text,' ');
    if (preg_match('~^(?:\\\\\((.+)\\\\\)|\\\\\[(.+)\\\\\]|\$([^$]+)\$)$~D',$text,$m))
        return trim(end($m),' ');
    return $text;
}

// Check the original symbol before using the common parser's x. Require a
// genuine dependence on the symbol, including after collecting like terms.
function stemStudioSubstitutionTerms(string $text): ?array {
    if (PHP_INT_SIZE<8 || strlen($text)>180 || preg_match('/[\x00-\x1f\x7f]/',$text)) return null;
    $text=preg_replace('~\\\\(?:cdot|times)(?![a-zA-Z])~','*',$text);
    $text=strtr($text,['−'=>'-','×'=>'*','·'=>'*','⋅'=>'*','²'=>'^2','³'=>'^3','⁴'=>'^4','⁵'=>'^5','⁶'=>'^6']);
    $text=preg_replace('/\^\{([1-6])\}/','^$1',$text);
    if (!preg_match('/^[a-z0-9 *^+-]+$/D',$text) || preg_match('/\d +\d/',$text) ||
        !preg_match_all('/[a-z]/',$text,$letters) || count(array_unique($letters[0]))!==1) return null;
    $symbol=$letters[0][0];
    if (str_contains('ei',$symbol)) return null;
    require_once __DIR__.'/stemstudioverify.php';
    $coefficients=stemStudioPolynomial(str_replace($symbol,'x',$text));
    if (!$coefficients || !array_filter(array_slice($coefficients,1)) || max(array_map('abs',$coefficients))>999999)
        return null;
    return [$symbol,$coefficients];
}

// Compose exactly one integer polynomial with another by Horner's rule.
// Numeric calls, rational expressions and additional tasks have other rules.
function stemStudioSubstitutionProof(string $prompt): ?array {
    if (strlen($prompt)>500 || preg_match('/[\x00-\x09\x0b\x0c\x0e-\x1f\x7f]/',$prompt)) return null;
    $prompt=trim(str_replace(["\r\n","\r"],"\n",$prompt));
    $prompt=preg_replace('/^\*\*(evaluate each function[.:]?)\*\*(?=[.:]?[ \n])/i','$1',$prompt);
    if (!preg_match('/^(?i:evaluate each function)[.:]?[ \n]+([^,;\n]+)[,;] *'.
        '(?i:find|evaluate|calculate) +([^,;\n]+?)[.?]?$/D',$prompt,$m)) return null;
    $definition=stemStudioSubstitutionSpan($m[1]);
    $call=stemStudioSubstitutionSpan($m[2]);
    if (!preg_match('/^([a-z]) *\( *([a-z]) *\) *= *(.+)$/D',$definition,$fn) ||
        $fn[1]===$fn[2] || str_contains('ei',$fn[1]) ||
        !preg_match('/^'.$fn[1].' *\((.+)\)$/D',$call,$arg)) return null;
    $outer=stemStudioSubstitutionTerms($fn[3]);
    $inner=stemStudioSubstitutionTerms($arg[1]);
    if (!$outer || $outer[0]!==$fn[2] || !$inner || $inner[0]===$fn[1]) return null;
    [$variable,$input]=$inner;
    $coefficients=array_fill(0,7,0);
    for ($degree=6;$degree>=0;--$degree) {
        $next=array_fill(0,7,0);
        $next[0]=$outer[1][$degree];
        foreach ($coefficients as $i=>$left) {
            if (!$left) continue;
            foreach ($input as $j=>$right) {
                if (!$right) continue;
                // Both operands have at most six digits. Refuse high powers
                // and oversized partial products before any further step.
                $product=$left*$right;
                if ($i+$j>6 || abs($product)>999999) return null;
                $next[$i+$j]+=$product;
                if (abs($next[$i+$j])>999999) return null;
            }
        }
        $coefficients=$next;
    }
    $expression=stemStudioFormatCoefficients($variable,$coefficients);
    return compact('variable','coefficients','expression');
}

function stemStudioSubstitutionMatches(string $answer,array $proof): bool {
    if (strlen($answer)>200) return false;
    $terms=stemStudioSubstitutionTerms(stemStudioSubstitutionSpan($answer));
    return $terms && $terms[0]===($proof['variable']??null) && $terms[1]===($proof['coefficients']??null) &&
        stemStudioFormatCoefficients(...$terms)===($proof['expression']??null);
}
