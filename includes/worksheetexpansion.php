<?php
require_once __DIR__.'/worksheetcombinedterms.php';
// The opt-in is a direction students see, not a hidden grading switch.
function stemStudioSquareRequest(string $prompt): ?array {
    if (preg_match('/[₀-₉]/u',$prompt) || !preg_match(
        '/^(?i:expand) (?<quote>\x60?)\(\s*x\s*([+-])\s*([1-9][0-9]{0,2})\s*\)(?:\^2|²)\k<quote>\.?'.
        '(?: ((?i:combine like terms and use powers))\.?)?$/uD',stemStudioPlainProblem($prompt),$match)) return null;
    return ['b'=>(int)($match[2].$match[3]),'combined'=>isset($match[4])];
}

// True = supported and requested, false = eligible but not requested,
// null = the prompt, key or teacher settings do not fit this grading rule.
function stemStudioSquareExpansion(array $item): ?bool {
    if (($item['worksheetImport']??null)!==true || ($item['type']??null)!=='numfunc' ||
        ($item['variables']??null)!=='x' || !is_string($item['prompt']??null) ||
        !is_string($item['expression']??null) || !($square=stemStudioSquareRequest($item['prompt']))) return null;
    foreach (['parts','bestOf','diagram','pin','figure','variants','units','tolerance','sigfigs','domainmin','domainmax'] as $key) {
        if (isset($item[$key]) && $item[$key]!=='') return null;
    }
    $b=$square['b'];
    $key=$item['expression'];
    // Coefficients alone would also certify an uncombined x²+3x+3x+9.
    // sameform compares against the actual key. Require three nonzero terms
    // and the conventional linear term in x rather than a separate x^1.
    if (stemStudioPolynomial($key)!==[$b*$b,2*$b,1,0,0,0,0] ||
        preg_match('/\^\s*1/',$key) ||
        count(preg_split('/(?=[+-])/',str_replace(' ','',trim($key)),-1,PREG_SPLIT_NO_EMPTY))!==3) return null;
    return $square['combined'];
}

function stemStudioExpansionNotice(array $part,string $shared,bool $single): string {
    $type=$part['type']??'';
    if (!in_array($type,['numfunc','number','string'],true)) return '';
    $text=$shared."\n".$part['prompt'];
    if (!preg_match(
        '/(?:^|[.!?:])\s*(?:please\s+)?expand\b|\bexpand\s*(?:[(\x60\\\\]|\b(?:and|each|the|this)\b)|\bexpanded\s+form\b/imu',
        $text)) return '';
    if ($type!=='numfunc') return stemStudioSquareRequest($text) ?
        _('Check the answer type. Use an algebraic expression or Free response to grade this expansion.') : '';
    $opted=$single && trim($shared)==='' ? stemStudioSquareExpansion($part) : null;
    if ($opted===true) return '';
    if ($opted===false) return _('An equivalent expression can earn credit without expansion. Add “Combine like terms and use powers.” to the question to require that form, or use Free response.');
    return _('Check the expanded form. Use Free response to grade the form manually. Expression grading can accept the original product.');
}

function stemStudioExpansionRules(array $item,array $question): array {
    if (!preg_match('/\bcombine\s+like\s+terms\s+and\s+use\s+powers\b/iu',$item['prompt'])) return $question;
    // Never fall back to ordinary equivalence after a key or domain edit.
    if (stemStudioSquareExpansion($item)!==true) {
        throw new InvalidArgumentException(_('Check the expansion key. Use three combined integer terms in x, without custom bounds or tolerance, or choose Free response.'));
    }
    // Require matching normalized syntax and integer literals (including
    // trailing .00). Numeric evaluation alone accepts the factored prompt.
    // Reordered terms at b=999 incur floating point error above 1e-12.
    $question['control'].="\n".'$answerformat = "sameform"'."\n".
        '$requiretimes = "'.stemStudioMonomialRule('x').'"'."\n".
        '$abstolerance = 0.0000001';
    $hint=_('Use integer coefficients with their signs. Use ^ for powers above 1 and omit zero terms.');
    $box="\n\n".'$answerbox';
    $question['text']=str_replace($box,' '.encodeQuickQuestionText($hint).$box,$question['text']);
    return $question;
}
