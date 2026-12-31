<?php
// Review a wider set of requested forms than we can certify automatically.
function stemStudioReducedFractionDirection(string $text): bool {
    return (bool)preg_match('/\b(?:reduced|simplified)\s+fractions?\b|\b(?:lowest|simplest)\s+terms\b/iu',$text);
}

// Two unambiguous signed operands, at least one fraction and a complete
// direction. Exclude integer results, where students might reasonably write
// either a whole number or a ratio with denominator 1.
function stemStudioReducedFractionProblem(string $text): ?array {
    $form='(?:enter|give|write|express)(?: (?:the|your) (?:answer|result))?(?: as)? '.
        '(?:a (?:reduced|simplified) fraction|(?:a fraction )?in (?:lowest|simplest) terms)';
    if (!preg_match('~^(.+?)\.\s+'.$form.'\.?$~iuD',$text,$parts) &&
        !preg_match('~^'.$form.'[.:]\s+(.+?)\.?$~iuD',$text,$parts)) return null;
    $number='[+-]?(?:0|[1-9][0-9]{0,3})(?:/[1-9][0-9]{0,2})?';
    $operand='('.$number.'|\('.$number.'\))';
    if (!str_contains($parts[1],'/') || !preg_match(
        '~^(?:(?:simplify|evaluate|calculate)[.:]?\s+)?'.$operand.'\s*([+*×÷-])\s*'.$operand.'$~iuD',$parts[1],$m)) return null;
    // The reconstructed arithmetic contains no directions, so the normal
    // rational parser evaluates it without entering this branch again.
    $left=ltrim(trim($m[1],'()'),'+');
    $right=ltrim(trim($m[3],'()'),'+');
    $answer=stemStudioFractionProblem($left.' '.$m[2].' '.$right);
    return $answer && $answer[1]>=2 && $answer[1]<=999 && abs($answer[0])<=999999999 ? $answer : null;
}

function stemStudioGradeReducedFraction(array $part,string $shared=''): bool {
    if (trim($shared)!=='' || ($part['worksheetImport']??null)!==true || ($part['type']??null)!=='numfunc' ||
        ($part['variables']??null)!=='x' || !is_string($part['prompt']??null) ||
        preg_match('/[₀-₉]/u',$part['prompt'])) return false;
    if (isset($part['diagram'])) {
        require_once __DIR__.'/worksheetexactratios.php';
        $factor=stemStudioScaleFactor($part);
        return $factor && ($part['expression']??null)===implode('/',$factor);
    }
    foreach (['parts','bestOf','pin','diagram','figure','domainmin','domainmax','units','tolerance','sigfigs','variants'] as $field) {
        if (isset($part[$field]) && $part[$field]!=='') return false;
    }
    $answer=stemStudioReducedFractionProblem(stemStudioPlainProblem($part['prompt']));
    return $answer && ($part['expression']??null)===implode('/',$answer);
}

// The existing public format restricts each answer to two signed, bounded
// integers. sameform then requires the normalized pair in the reduced key.
// No student hint or syntax rule contains either answer component.
function stemStudioReducedFractionRules(array $question): array {
    $question['control'].="\n".'$abstolerance = 0'."\n".'$answerformat = "sameform"'.
        "\n".'$requiretimes = "'.stemStudioPercentFractionFormat().'"';
    $box="\n\n".'$answerbox';
    $hint=_('Use one fraction a/b with integer terms of up to nine digits each. Avoid extra parentheses, mixed numbers and calculations inside the fraction.');
    $question['text']=str_replace($box,' '.encodeQuickQuestionText($hint).$box,$question['text']);
    return $question;
}
