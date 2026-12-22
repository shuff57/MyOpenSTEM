<?php
require_once __DIR__.'/worksheetlocalfields.php';

// Keep the original explanation intact for the independent reviewer. These
// helpers can reject it locally, but can neither supply nor certify a key.
function stemStudioQuantitativeKey(array $key): bool {
    if (($key['type']??null)==='number') return true;
    if (!in_array($key['type']??null,['essay','cell'],true)) return false;
    $number=stemStudioFieldScalar($key['answer']);
    return $number && stemStudioFieldUnit($number[2]);
}

// The printed header can turn the same numeric blank into a dropdown.
// A second option worth the same amount makes a single choice ambiguous.
// Conversely, every accepted spelling must represent the keyed amount.
function stemStudioDistinctQuantity(array $key,?string $target): bool {
    $number=['type'=>'number','answer'=>$key['answer']];
    foreach ($key['options']??[] as $option) {
        if ($option===$key['answer']) continue;
        $other=stemStudioFieldScalar($option);
        if ($other && stemStudioFieldUnit($other[2]) && !stemStudioFieldContradicts($number,$option,$target)) return false;
    }
    foreach ($key['accept']??[] as $alternate) {
        $other=stemStudioFieldScalar($alternate);
        if (!$other || !stemStudioFieldUnit($other[2]) || stemStudioFieldContradicts($number,$alternate,$target)) return false;
    }
    return true;
}

// A repeated final answer, uncertain alternative or a correction is a
// request for human judgment. Never take the first numeric substring.
function stemStudioUncertainQuantity(string $text): bool {
    return (bool)preg_match('/[?±≠<>≤≥]|\b(?:either|or|unless|otherwise|depending on|assuming|'.
        'if|instead|correction|revised answer|possibly|maybe|probably|could be|might be)\b/iu',$text);
}

// Extract an explicit conclusion, retaining the work for conflict checks.
// A decimal point is never a boundary between two declarations.
function stemStudioDeclaredResult(string $report): ?array {
    $declaration='(?:^|[\r\n;:]\h*|[.!]\h+)(?:(?:the|my|our)\h+)?'.
        '(?:(?:correct\h+)?(?:answer|result|solution|total|count)|final\h+[\pL-]+(?:\h+[\pL-]+){0,2}?)'.
        '(?:\h*[:=]|\h+is\b)\h*';
    $parts=preg_split('~'.$declaration.'~iu',$report,3);
    return count($parts)>2 ? null : $parts;
}

// If a response explicitly names a different printed part, an integral
// field ID cannot override that contradiction. Unrelated variables in an
// equation are not labels. Use actual markers, not the array order.
function stemStudioDifferentResultPart(array $prompts,int $index,string $text): bool {
    if (count($prompts)<2) return false;
    $markers=[];
    foreach ($prompts as $i=>$prompt) {
        if (preg_match('/^\h*(?:part\h+)?(?:\(([a-z]|\d{1,3})\)|([a-z]|\d{1,3})[.):])\h+/iu',$prompt,$m))
            $markers[$i]=strtolower(end($m));
    }
    if (!isset($markers[$index]) || !preg_match_all(
        '/(?:^|[\r\n;]\h*|\.\h+)(?:part\h+)?\(?([a-z]|\d{1,3})\)?(?:\h*[:=]|\.\h+|\)\h+)/iu',$text,$matches)) return false;
    foreach ($matches[1] as $id) {
        $id=strtolower($id);
        if (in_array($id,$markers,true) && $id!==$markers[$index]) return true;
    }
    return false;
}

// Read a single declared quantity or a complete literal, optionally
// repeating the quantity name or a count noun from the student prompt.
function stemStudioScalarReport(string $solution,string $answer,string $prompt,?string $target): ?string {
    $text=trim(str_replace(['**','\\ '],['',' '],$solution));
    $pieces=stemStudioDeclaredResult($text);
    if (!$pieces) return null;
    $text=stemStudioReportedField(end($pieces));
    // Without a declared result, do not read a leading operand as the
    // conclusion. Neither a correction nor two different quantities can
    // count as one solution. A short non-numeric reason is harmless.
    if (preg_match('/\R/u',$text)) return null;
    $text=preg_replace('/\h+because\h+[\pL\pM\h\x27-]+\.?$/iuD','',$text);
    if (preg_match('/\b(?:find|determine|solve for|what is|calculate)\h+(\pL_?\d{0,2})\h*[.?!]?\h*$/iuD',$prompt,$name) &&
        preg_match('/^(\pL_?\d{0,2})\h*[:=]/u',$text,$id) && $name[1]!==$id[1]) return null;
    $key=['type'=>'number','answer'=>$answer];
    if (stemStudioPrintedClaimConflict([$prompt],0,$key,$text,$target)) return null;
    $value=stemStudioFieldClaim($text,true,$answer);
    if (stemStudioFieldScalar($value)===null &&
        preg_match('/^(?:the\h+)?\pL[\pL\pM\pN °_’\x27-]{0,100}?'.
            '(?:\h*[:=]\h*|\h+is\h+)([^:=\r\n]+)$/iuD',$text,$m) &&
        !preg_match('/\b(?:given|if|initially|intermediate|suppose|example|subtotal)\b/iu',$text))
        $value=stemStudioFieldClaim(stemStudioReportedField($m[1]),true,$answer);
    // A repeated count noun is not a measurement. Never strip a unit or
    // silently accept a different noun, e.g. a count of boxes for marbles.
    if (preg_match('/^([+-]?\d+)\h+(\pL{3,})\.?$/uD',$value,$count) && !stemStudioFieldUnit($count[2]) &&
        preg_match('/\bhow\h+many\h+'.preg_quote($count[2],'/').'\b/iu',$prompt)) return $count[1];
    return $value;
}

// Supply only a complete number, fraction or quantity to the exact unit
// comparator. A named tick or a short explanation can follow the answer.
// Never use such a prefix as a substitute for a later conclusion.
function stemStudioWorkedResult(string $text,string $answer,string $prompt,?string $target): ?string {
    $text=trim(preg_replace('/:\h*\R\h*/u',': ',$text));
    $value=stemStudioScalarReport($text,$answer,$prompt,$target);
    if ($value===null) return null;
    if (stemStudioFieldScalar($value)!==null) return $value;
    // A linear relation states the equation rather than the answer. Solve
    // only the isolated integer relation using the existing local verifier.
    if (preg_match('/^[+-]?[1-9]\d{0,3}\h*[a-z]\h*=\h*[+-]?\d{1,7}$/D',$text)) {
        $linear=stemStudioLinearKey('Solve each equation. '.$text);
        return $linear===null ? null : stemStudioFieldClaim($linear,true,$answer);
    }
    // Accept a worked equality only at its end. Require arithmetic on
    // the left, rather than treating an arbitrary equation as a result.
    if (preg_match('/(?:^|[:=;,]\h*|\.\h+)([^:=;\r\n]*\d[^:=;\r\n]*)=\h*([^:=;\r\n]+)$/uD',$text,$eq) &&
        preg_match('/\d[^=]*[+*×÷\/−-]\h*[(+\-−]?\h*\d/u',$eq[1])) return stemStudioReportedField($eq[2]);
    // Remove a caption before interpreting a short, literal answer. The
    // separate caption check rejects another part's label, even for a tie.
    $claim=preg_replace('/^(?:\(?[a-z]\)?[.)]\h+)?[\pL][\pL\pM\pN °_’\x27.,-]{0,119}?'.
        '(?:\h*[:=]\s*|\h+is\h+)/iu','',$text,1);
    $claim=stemStudioReportedField($claim);
    if (stemStudioFieldScalar($claim)!==null) return $claim;
    if (preg_match('/^(?:the\h+)?(?:graph|line|curve)\h+(?:rises|falls|goes)\h+to\h+the\h+(.{1,60})\h+mark\.?$/iuD',$claim,$m))
        return $m[1];
    if (preg_match('/^(?:[^;!?]*?[.;]\h+)?(?:[^:=;!?]*,\h+)?(?:so\h+)?(?:it\h+)?'.
        '(?:finishes at|ends at|leaves|gives|yields|(?:the\h+)?[\pL -]{1,48}\h+is)\h+([^:=;\r\n]+)$/iuD',$text,$m))
        return stemStudioReportedField($m[1]);
    $lead=stemStudioReportedQuantity($claim,$answer);
    if ($lead===null || !str_starts_with($claim,$lead)) return null;
    $reason=trim(substr($claim,strlen($lead)));
    if (preg_match('/\b(?:answer|total|result|equals|becomes|is|gives|yields)\b|[:=]/iu',$reason) &&
        !preg_match('/^\((?:the\h+)?(?:next|previous)\b[^:=]*\)$/iuD',$reason)) return null;
    if (preg_match('/\d/u',$reason) && !preg_match('/^(?:because\h+[\d.,]+\h+divides\b[^0-9]*|\((?:the\h+)?(?:next|previous)\b[^:=]*\))$/iuD',$reason)) return null;
    return $lead;
}

function stemStudioNumericReportMatches(array $key,string $report,string $prompt,?string $target): bool {
    if (!stemStudioDistinctQuantity($key,$target)) return false;
    $text=trim(str_replace(['**','\\ '],['',' '],$report));
    if (stemStudioUncertainQuantity($text)) return false;
    $parts=stemStudioDeclaredResult($text);
    if (!$parts) return false;
    if (count($parts)===2 && ($before=trim($parts[0]))!=='') {
        if (stemStudioFieldScalar($before)!==null && stemStudioFieldContradicts($key,$before,$target)) return false;
        // A calculation labelled as the requested result is itself a claim.
        // Do not confuse an unlabelled intermediate (e.g. squared length)
        // with a second result, or let the last line undo a contradiction.
        if (preg_match('/^(?!given\b|work\b|subtotal\b|intermediate\b)[^:;=\r\n]{1,120}[:=]\h*'.
            '[^=\r\n]+=\h*([^=\r\n]+)$/iuD',$before,$equation) && stemStudioFieldScalar($equation[1]) &&
            stemStudioFieldContradicts($key,$equation[1],$target)) return false;
    }
    $claim=stemStudioWorkedResult(end($parts),$key['answer'],$prompt,$target);
    return $claim!==null && stemStudioFieldScalar($claim) && !stemStudioFieldContradicts($key,$claim,$target);
}

// Explanations in the comparison stage need not repeat the answer. If
// the reviewer does give a final number, 'agree' cannot overrule it.
function stemStudioReviewerResultConflict(array $key,string $report,?string $target): bool {
    if (!stemStudioQuantitativeKey($key)) return false;
    $report=trim(str_replace(['**','\\ '],['',' '],$report));
    if (!preg_match('/\d/u',$report)) return false;
    if (preg_match('/\b(?:not (?:the )?(?:proposed|suggested|keyed)|'.
        '(?:key|proposed|suggested|proposal|alternative)\b[^;!?\r\n]{0,70}\b(?:incorrect|wrong|backwards|reversed|'.
        'belongs (?:under|in|to)|not correct|should (?:instead )?be))\b/iu',$report)) return true;
    $parts=stemStudioDeclaredResult($report);
    if (!$parts) return true;
    $claim=end($parts);
    if (count($parts)===1 && !stemStudioFieldScalar($claim)) {
        // Narrative checks can describe several inputs. Only compare a
        // stated outcome, never a term on the left of an equation.
        if (!preg_match('/(?:\b(?:should be|must be|comes to|works out to|equals|leaves|gives|yields|is|are)\h+|[:=]\h*)'.
            '([+\-−$€£.\d][^=;:!?\r\n]*)$/iuD',$report,$match)) return false;
        $claim=$match[1];
        if (!stemStudioFieldScalar($claim) && !preg_match('/\b(?:final|should be|must be|answer|result)\b/iu',$report)) return false;
    }
    if (!preg_match('/\d/u',$claim)) return false;
    $value=stemStudioReportedQuantity($claim,$key['answer']);
    return $value===null || stemStudioUncertainQuantity($claim) || stemStudioFieldContradicts($key,$value,$target);
}
