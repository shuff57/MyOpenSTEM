<?php
// A single audited numeric slot may be printed beside an equation or on
// its own line. Preserve the original directions and answer line. The
// existing solver and a separate substitution must agree exactly.
function stemStudioOneStepProof(string $prompt): ?array {
    $text=stemStudioProofHeading($prompt);
    if (strlen($text)>500 || preg_match('/[\x00-\x08\x0b\x0c\x0e-\x1f]/',$text)) return null;
    $text=preg_replace('/^directions:\s+/iD','',$text);
    $heading='solve(?: (?:each|the|these|the following))?(?: one[- ]step)? equations?(?: for ([a-z]))?'.
        '|solve for (?:the variable|the letter|([a-z]))|solve|find (?:the |each )?(?:unknown )?(?:variables?|unknowns?)';
    if (!preg_match('/^(?i:'.$heading.')[.:]?[ \n]+(.+)$/sD',$text,$m)) return null;
    $requested=$m[1].$m[2];
    // A method in the directions constrains the operation. Do not discard
    // other prose, especially an instruction to explain or show work.
    $body=preg_replace('/^watch (?:the |your )?signs[.!]\s+/iD','',$m[3]);
    // A reminder to self-check does not add a written response. Match the
    // complete sentence only, and keep it in the displayed prompt.
    $object='(?:your|each|the) (?:answer|solution)s?';
    $check='by (?:substitution|substituting '.$object.' back (?:in|into the equation)|'.
        'putting '.$object.' back in)';
    $body=preg_replace('/^check (?:'.$object.'(?: '.$check.')?|'.$check.')[.!]\s+/iD','',$body);
    $method=null;
    if (preg_match('/^(multiply or divide|divide or multiply|add or subtract|subtract or add) '.
        'both sides[.!]\s+(.+)$/isD',$body,$pair)) {
        $method=in_array(strtolower($pair[1]),['multiply or divide','divide or multiply'],true)
            ? ['multiplication','division'] : ['addition','subtraction'];
        $body=$pair[2];
    }
    if (preg_match('/^by undoing (addition|subtraction|multiplication|division)[.:]\s+(.+)$/isD',$body,$how)) {
        if ($method!==null) return null;
        $method=[strtolower($how[1])];
        $body=$how[2];
    }
    $body=preg_replace('/^solve\s+/iD','',$body);
    $blank='(?:_{2,}|\[blank\])';
    $slot='';
    // Require a newline or explicit punctuation separating a label from
    // the equation. A space alone can join a variable to a coefficient.
    if (preg_match('/^(.+?)(?: *\n+ *|[,;] *)([^\n,;]+?) *'.$blank.'$/sD',$body,$line)
        && preg_match('/^([a-z]) *=$/D',stemStudioProofMath($line[2]),$label)) {
        $slot=$label[1];
        $body=$line[1];
    } else {
        $body=preg_replace('/[ \n]+'.$blank.'$/D','',$body);
    }
    $body=preg_replace('/\.$/D','',trim($body));
    if (str_starts_with($body,'\(') && str_ends_with($body,'\)')) {
        $body=preg_replace_callback('/\\\\(div|times|cdot)(?![a-zA-Z])/D',
            static fn($m)=>$m[1]==='div'?'/':'*',$body);
    }
    $body=strtr(stemStudioProofMath($body),['÷'=>'/','×'=>'*','·'=>'*','⋅'=>'*']);
    // Only a complete quotient side can use a stacked fraction. Never
    // flatten an adjacent coefficient or a second numerator term.
    $body=preg_replace('~(^|=) *\\\\[dt]?frac\{([a-z])\}\{(-?[1-9]\d{0,3})\} *(?==|$)~D','$1$2/$3',$body);
    if (substr_count($body,'=')!==1 || preg_match('/\d\s+\d/',$body) ||
        !preg_match('/^[0-9a-z()*+ =\/-]+$/D',$body)) return null;
    [$expr,$rhs]=explode('=',str_replace(' ','',$body));
    if (preg_match('/[a-z]/',$rhs)) [$expr,$rhs]=[$rhs,$expr];
    if (!preg_match('/^-?\d{1,4}$/D',$rhs) || !preg_match('/[a-z]/',$expr,$variable)) return null;
    $v=$variable[0];
    if (str_contains('ei',$v) || ($requested!=='' && $requested!==$v) || ($slot!=='' && $slot!==$v)) return null;
    // Canonicalize only a complete product or a single grouped divisor.
    // Verify the result below with the original operands.
    $factor='(?:-?[1-9]\d{0,3}|\([+-]?[1-9]\d{0,3}\))';
    $canonical=$expr;
    if (preg_match('~^(?:[a-z]|\([a-z]\))/('.$factor.')$~D',$expr,$terms)) {
        $divisor=(int)trim($terms[1],'()');
        $canonical=$v.'/'.$divisor;
    } elseif (preg_match('~^('.$factor.')\*?[a-z]$|^[a-z]\*('.$factor.')$~D',$expr,$terms)) {
        $coefficient=(int)trim($terms[1]!==''?$terms[1]:$terms[2],'()');
        $canonical=$coefficient.$v;
    }
    $proof=stemStudioSolveNumericPrompt('Solve for '.$v.'. '.$canonical.'='.$rhs);
    if (!$proof || $proof['denominator']!==1 || abs($proof['numerator'])>99999999) return null;
    $n=$proof['numerator'];
    $target=(int)$rhs;
    if (isset($coefficient)) {
        $operation='multiplication';
        $valid=$coefficient*$n===$target;
    } elseif (isset($divisor)) {
        $operation='division';
        $valid=$n%$divisor===0 && intdiv($n,$divisor)===$target;
    } elseif (preg_match('/^([a-z]|-?\d{1,4}|\(-?\d{1,4}\))([+-])([a-z]|\d{1,4}|\(-?\d{1,4}\))$/D',$expr,$terms)) {
        if (($terms[1]===$v)===($terms[3]===$v)) return null;
        $operation=$terms[2]==='+'?'addition':'subtraction';
        $value=static fn($t)=>$t===$v?$n:(int)trim($t,'()');
        $valid=$value($terms[1])+($terms[2]==='+'?1:-1)*$value($terms[3])===$target;
    } else return null;
    return $valid && ($method===null || in_array($operation,$method,true)) ? $proof : null;
}

// Drop only a complete answer-key locator between the directions and an
// independently solvable equation. Keep references to data, requirements
// to check an answer, and all uncertain or unsupported source text intact.
function stemStudioStandaloneEquationPrompt(string $prompt): string {
    if (strlen($prompt)>500 || stripos($prompt,'answer key')===false) return $prompt;
    $clean=preg_replace('/(?<=[.!])\s+answer key on page [1-9]\d{0,2}\.(?=\s)/iD','',$prompt,-1,$count);
    return $count===1 && stemStudioOneStepProof($clean) ? $clean : $prompt;
}
