<?php
require_once __DIR__.'/worksheetfieldkeys.php';

// "Find C, round your answer to the nearest hundredth" asks for one number
// with that rounding. A number field with zero tolerance enforces it, and
// the independent solve must still state exactly the same digits. Return
// the decimal places only when nothing else about the answer is required.
function stemStudioStatedRoundingPlaces(string $prompt,string $answer): ?int {
    if (str_contains($prompt,'|') || !stemStudioLosslessNumber($answer) ||
        preg_match_all('/round/iu',$prompt)!==1) return null;
    $clause='/\bround(?:\h+off)?(?:\h+(?:your|the|this)(?:\h+final)?\h+(?:answer|result|value))?'.
        '\h+to\h+(?:the\h+)?nearest\h+(integer|whole\h+number|tenth|hundredth|thousandth)'.
        '(?=\h*(?:[.!;:),]|\R|$))[.!;]?/iu';
    if (!preg_match($clause,$prompt,$m,PREG_OFFSET_CAPTURE)) return null;
    [$found,$at]=$m[0];
    $places=['integer'=>0,'whole number'=>0,'tenth'=>1,'hundredth'=>2,'thousandth'=>3]
        [strtolower(preg_replace('/\s+/u',' ',$m[1][0]))];
    if (strlen(explode('.',$answer,2)[1]??'')>$places) return null;
    // A condition or a negation in the same sentence changes the rule.
    $lead=preg_split('/[.!?;]\h|\R/u',substr($prompt,0,$at));
    if (preg_match('/\b(?:not|never|no|without|unless|if|before|until|while|only|each|intermediate)\b|n[\'’]t\b/iu',end($lead)))
        return null;
    // A printed number finer than the requested place may be the value to
    // round. Only the existing rules check that arithmetic and reject ties.
    if (preg_match('/\.\d{'.($places+1).',}/',$prompt)) return null;
    $rest=trim(substr_replace($prompt,' ',$at,strlen($found)));
    // A rounding rule with nothing else to read asks no question.
    if (!preg_match('/[\pL\d]/u',$rest)) return null;
    if (preg_match('/%|π|√|\b(?:percent\w*|exact\w*|radicals?|surds?|simpl\w*|fractions?|pi|both|two|three|each|all)\b|\b[a-z]\h+(?:and|&)\h+[a-z]\b/iu',$rest) ||
        !stemStudioBareNumberAllowed($rest)) return null;
    return $places;
}

// The independent reader shows unrounded work and ends with one "Final
// answer:" line. Only that line states the rounded result. Anything else
// after it, or a second declaration, leaves the whole report to fail.
function stemStudioRoundedReport(string $solution): string {
    $lines=preg_split('/\R/u',trim($solution));
    $last=trim(str_replace('**','',end($lines)));
    if (preg_match_all('/final\h+answer/iu',$solution)===1 &&
        preg_match('/^Final answer:\h*(?:[a-z]\h*[=≈]\h*)?(.+?)(?<=\d)\.?$/iuD',$last,$m))
        return stemStudioReportedField($m[1]);
    return stemStudioReportedField($solution);
}
