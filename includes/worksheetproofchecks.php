<?php
require_once __DIR__.'/worksheetchoiceslots.php';
require_once __DIR__.'/worksheetnumericproof.php';
require_once __DIR__.'/worksheetpolysubstitution.php';

// A successful comparison must cover the complete proposed answer. A null
// result on a choice means we cannot rule out a second, equivalent answer.
function stemStudioProofMatches(string $answer,array $proof,?string $label): ?bool {
    if (strlen($answer)>512) return null;
    $text=stemStudioReportedField(str_replace('−','-',$answer));
    if ($label!==null && preg_match('/^([a-zA-Z](?:\(\h*[+-]?\d{1,4}\h*\))?)\h*[:=]\h*(.+)$/Du',$text,$m)) {
        if (preg_replace('/\h/u','',$m[1])!==$label) return null;
        $text=stemStudioReportedField($m[2]);
    }
    // Multiplying digit strings avoids both a binary rounding comparison
    // and an integer overflow for large fractions in a choice list.
    $den=1;
    $value=stemStudioExactDecimal($text);
    if ($value===null) {
        $text=preg_replace('~^\\\\[dt]?frac\{([+-]?\d+)\}\{([+-]?\d+)\}$~D','$1/$2',$text);
        $text=preg_replace('~^\(([+-]?\d+)\)\h*/\h*\(([+-]?\d+)\)$~Du','$1/$2',$text);
        if (preg_match('~^([+-]?\d{1,12})\h*[/⁄∕]\h*([+-]?\d{1,10})$~uD',$text,$m)) {
            $den=(int)$m[2];
            if (!$den) return null;
            $value=(string)($den<0?-(int)$m[1]:(int)$m[1]);
            $den=abs($den);
        } elseif ($pair=stemStudioRational($text)) {
            $value=(string)$pair[0];
            $den=$pair[1];
        } else return null;
    }
    return stemStudioFieldMagnitude($value,$proof['denominator'],0)===
        stemStudioFieldMagnitude((string)$proof['numerator'],$den,0);
}

function stemStudioProofChoiceConflict(array $item,array $proof,?string $label): bool {
    foreach (stemStudioDistractors($item) as $option) {
        if (!isset($item[$option]) || $item[$option]==='') continue;
        if (!is_string($item[$option]) || stemStudioProofMatches($item[$option],$proof,$label)!==false) return true;
    }
    return false;
}

// Adjacent spans such as \(4\)\(5\) are not the number 45. Reject a
// malformed expression before a legacy text-only calculation can join it.
// Separate, balanced operands around a printed operator are still safe.
function stemStudioUnsafeMathBoundaries(string $prompt): bool {
    $prompt=stemStudioProofHeading($prompt);
    $arithmetic='evaluate(?: each (?:function|expression))?|calculate|find(?: each (?:product|sum|difference|quotient))?|what is|simplify';
    $solve='solve (?:each (?:equation|proportion)|the (?:equation|proportion|following equations)|for [a-z])';
    if (!preg_match('~^(?:\*\*)?(?:(?:'.$arithmetic.')[.:*]*\s+(?=[\d(\\\\+−-])|'.$solve.'\b)|^[\d(\\\\+−-]~iu',$prompt)) return false;
    if (str_contains($prompt,'\(') || str_contains($prompt,'\)')) {
        $outside=preg_replace('~\\\\\((?:(?!\\\\[()]).)++\\\\\)~s','#',$prompt);
        if (str_contains($outside,'\(') || str_contains($outside,'\)') ||
            preg_match('/(?:[0-9)#]\h*#|#\h*(?:[0-9(]|\.\d))/u',$outside)) return true;
    }
    // In typeset math the letter x may be an unknown, not a times sign.
    if (preg_match('/^(?:\*\*)?(?:evaluate|calculate|find (?:each |the )?product|what is)\b/i',trim($prompt)) &&
        preg_match('/[0-9)]\h*[xX]\h*[+\-−]?\h*[\d(]/u',$prompt) && !str_contains($prompt,'=')) return true;
    return false;
}

// Do not let agreement between two readers promote a malformed or
// underdetermined equation, a second function call, or a flattened numeral.
// Restrict this decision to a closed mathematical exercise. A science
// question starting with Calculate has a different verification path.
function stemStudioUnresolvedCalculation(array $part,string $prompt): bool {
    $text=stemStudioProofHeading($prompt);
    // A wrapper, question number, or short qualifier should never turn an
    // unsupported equation into an unguarded free-form answer.
    $text=preg_replace('/^(?:for each (?:item|problem),\h*|(?:\([a-z]\)|[a-z][.)]|\d+[.)])\h+|\*\*)+/iu','',$text);
    if (preg_match('/^evaluate each function[.:]?\s/i',$text) && str_contains($text,'=')) return true;
    if (preg_match('/^solve (?:each (?:equation|proportion)|the (?:equation|proportion|following equations)|for [a-z])\b/i',$text,$heading) &&
        str_contains($text,'=')) {
        $linear=stemStudioLinearKey(stemStudioPlainProblem($text));
        if (in_array($linear,['All real numbers.','No solution.'],true))
            return ($part['type']??null)!=='essay' || ($part['referenceKey']??null)!==$linear;
        // The general solver also handles word problems with diagrams.
        // Reserve pure equations and specific numeric format requests.
        $body=ltrim(substr($text,strlen($heading[0])),". :\t\n*");
        return preg_match('/^(?:(?:\([a-z]\)|[a-z][.)])\s+)?(?:[\d(\\\\$`−+-]|[a-z](?![a-z]))/iu',$body)
            || !preg_match('/[a-z]{2,}/i',preg_replace('~\\\\[a-z]+~','',$body))
            || preg_match('/\b(?:round|fractions? only|as fractions?|decimals? only|show (?:your |all )?work)\b/i',$text);
    }
    if (preg_match('/^(?:evaluate(?: each expression)?|calculate)[.:]?\s+(.+)$/isD',$text,$m)) {
        // A reduced fraction has its own exact parser and native format.
        // Only the complete, matching prompt and canonical key qualify.
        if ($prompt===($part['prompt']??null) && stemStudioGradeReducedFraction($part)) return false;
        if (preg_match('/[₀-₉]/u',$m[1]) && !preg_match('/\pL/u',$m[1])) return true;
        // An exact calculation already ran on the original text. A second
        // attempt with delimiters removed could silently reinterpret 2^12
        // inside TeX as 2^{12}, or combine numbers from distinct spans.
        $math=strtr($m[1],['\times'=>'×','\cdot'=>'×','\div'=>'÷']);
        $math=preg_replace('/\[blank\]/i','___',$math);
        if (preg_match('/^[\d\s()+×÷*·⋅−.^{}⁰¹²³⁴⁵⁶⁷⁸⁹\\\\$\[\]`_=?-]+$/uD',$math)) return true;
        if (preg_match('/^[\d(\\\\$`−+-]/u',$math) &&
            preg_match('/\b(?:show|round|enter|give|write|report|check|explain)\b/i',$math)) return true;
    }
    return false;
}

// The exact polynomial scorer applies to a single, unrestricted field.
// Recheck the key when the item is copied, edited, approved or assigned.
function stemStudioSubstitutionField(array $part,array $proof): bool {
    if (($part['type']??null)!=='numfunc' || ($part['variables']??'x')!==$proof['variable'] ||
        !is_string($part['expression']??null) || !stemStudioPlainValueSlot($part)) return false;
    foreach (['parts','variants','domainmin','domainmax','tolerance','sigfigs','units','answerformat',
        'figure','pin','diagram','rubric','referenceKey'] as $field)
        if (isset($part[$field]) && $part[$field]!=='') return false;
    return stemStudioSubstitutionMatches($part['expression'],$proof);
}

function stemStudioProvenSubstitution(array $part): ?array {
    if (($part['worksheetImport']??null)!==true || ($part['type']??null)!=='numfunc' ||
        !is_string($part['prompt']??null)) return null;
    $proof=stemStudioSubstitutionProof($part['prompt']);
    return $proof && stemStudioSubstitutionField($part,$proof)?$proof:null;
}

function stemStudioProofFieldConflict(array $part,string $prompt): bool {
    if (stemStudioUnsafeMathBoundaries($prompt)) return true;
    $proof=stemStudioSolveNumericPrompt($prompt,$label);
    if (!$proof && $prompt===($part['prompt']??null)) $proof=stemStudioResultBlankProof($part);
    // A legacy reader checks the page after the answer. Reject a conflicting
    // key even before its source audit or when reopening a signed draft.
    if (!$proof && ($part['type']??null)==='number') {
        $proof=stemStudioIntegerBlankProof($prompt)??stemStudioInterestProof($prompt);
        if (!$proof && ($part['answerCheck']??null)==='arithmetic-fields' && !isset($part['responseLayout']))
            $proof=stemStudioDocumentValueProof($prompt);
    }
    if (!$proof && ($symbolic=stemStudioSubstitutionProof($prompt))) {
        if (($part['type']??null)==='essay')
            return !is_string($part['referenceKey']??null) || !stemStudioSubstitutionMatches($part['referenceKey'],$symbolic);
        return !stemStudioSubstitutionField($part,$symbolic);
    }
    if (!$proof) return stemStudioUnresolvedCalculation($part,$prompt);
    $type=$part['type']??null;
    $field=match ($type) {
        'number'=>'number', 'choices'=>'correct', 'essay'=>'referenceKey', default=>null
    };
    if (!$field || !is_string($part[$field]??null) || !empty($part['parts']) || !empty($part['variants']) ||
        !empty($part['units']) || !empty($part['sigfigs']) ||
        !stemStudioProofMatches($part[$field],$proof,$label)) return true;
    if ($type==='number') {
        if (!in_array($part['tolerance']??'',['','0'],true)) return true;
        $value=stemStudioExactDecimal($part['number']);
        if ($value===null || !stemStudioLosslessNumber($value)) return true;
        if (isset($part['referenceKey']) && $part['referenceKey']!=='') {
            if (!is_string($part['referenceKey'])) return true;
            if (!stemStudioProofMatches($part['referenceKey'],$proof,$label)) {
                // The short-answer importer retains checked algebra steps.
                // Revalidate every equality, including the final value.
                if ($label!=='x' || substr_count($part['referenceKey'],'=')<2 || !function_exists('stemStudioShortNumber') ||
                    stemStudioShortNumber($prompt,$part['referenceKey'])!==$part['number']) return true;
            }
        }
    }
    return $type==='choices' && stemStudioProofChoiceConflict($part,$proof,$label);
}

function stemStudioNumericConflict(array $item): bool {
    if (empty($item['worksheetImport']) || !is_string($item['prompt']??null)) return false;
    $prompt=$item['prompt'];
    if (!is_array($item['parts']??null)) return stemStudioProofFieldConflict($item,$prompt);
    $shared=trim($prompt);
    if (preg_match('/^Answer (?:both|all|the following) questions[.:]?$/iD',$shared)) $shared='';
    foreach ($item['parts'] as $part) {
        if (!is_string($part['prompt']??null)) continue;
        $body=preg_replace('/^\h*(?:\([a-z]\)|[a-z][.)]|\d{1,2}\))\h+/iu','',$part['prompt']);
        $full=trim($shared."\n".$body);
        if (($part['type']??null)==='numfunc' && stemStudioSubstitutionProof($full)) return true;
        if (stemStudioProofFieldConflict($part,$full)) return true;
        // Never silently ignore a non-neutral parent instruction.
        if ($shared!=='' && (stemStudioSolveNumericPrompt($body) || stemStudioSubstitutionProof($body) ||
            stemStudioUnsafeMathBoundaries($body))) return true;
    }
    return false;
}

// A short answer can arrive from the source as a decimal or a fraction.
// Preserve the stated choice of formats only after checking the complete
// sample, including any variable name, against the printed equation.
function stemStudioDualFormatKey(string $prompt,string $sample): ?string {
    if (!stemStudioAllowsFractionAndDecimal($prompt)) return null;
    $proof=stemStudioSolveNumericPrompt($prompt,$label);
    if (empty($proof['allowFraction']) || !stemStudioProofMatches($sample,$proof,$label)) return null;
    return stemStudioProofDecimal($proof);
}

// A document reader may represent a standalone printed exercise without
// drawing an explicit answer line. Only consider a closed calculation or a
// single equation. The original page still has to confirm the response.
function stemStudioDocumentValueProof(string $prompt): ?array {
    if (strlen($prompt)>500 || stemStudioUnsafeMathBoundaries($prompt)) return null;
    return stemStudioIntegerBlankProof($prompt,true) ?? stemStudioOneStepProof(str_replace(['−',"\r\n"],['-',"\n"],trim($prompt)));
}

// The document reader schedules its independent page check *after* key
// completion. Bind the calculation alone to this exact unkeyed draft.
// Keep the missing-answer notice until the source is compared. A missing
// or negative comparison cannot produce a verified question.
function stemStudioFillDocumentInteger(array &$item): bool {
    // Short responses with no sample do not have the missing-blank
    // warning. Require the same source comparison before assigning them.
    if ((isset($item['sourceWarning']) &&
        $item['sourceWarning']!==_('No answer was supplied. Verify the prompt and add a key or use manual grading.')) ||
        !isset($item['sourceLabel'],$item['title']) ||
        empty($item['sourcePage']) || !empty($item['verified']) || !empty($item['answerVerified']) ||
        array_diff(array_keys($item),['type','prompt','sourceWarning','points','worksheetImport','sourcePage',
            'sourceLabel','title','answerVerified','verified','verification']) ||
        !($proof=stemStudioDocumentValueProof($item['prompt']))) return false;
    $candidate=['type'=>'number','number'=>(string)$proof['numerator'],'tolerance'=>'0']+$item;
    $candidate['sourceWarning']??=_('Check the section directions against the original page.');
    stemStudioRecordCheck($candidate,'arithmetic-fields');
    if (empty($candidate['answerVerified']) || !empty($candidate['verified'])) return false;
    $item=$candidate;
    return true;
}

// Solve a blank, standalone value before scheduling a writer. Never use
// this shortcut to change a teacher's chosen type, replace an existing key,
// drop a printed answer space, or skip the normal source review.
function stemStudioFillProvenValue(array &$item): bool {
    if (($item['worksheetImport']??null)!==true || ($item['type']??null)!=='essay' ||
        !is_string($item['prompt']??null) || !empty($item['approved']) || !stemStudioPlainValueSlot($item) ||
        array_intersect(array_keys($item),['qid','parts','variants','pin','figure','diagram','rubric','sketch',
            'referenceKey','answerSeal','answerCheck','number','tolerance','units','tableCells','hintNotes'])) return false;
    if (!stemStudioProofSourceChecked($item)) return stemStudioFillDocumentInteger($item);
    if ($proof=stemStudioSolveNumericPrompt($item['prompt'])??stemStudioResultBlankProof(['type'=>'number']+$item)??
        stemStudioInterestProof($item['prompt'])) {
        if (($value=stemStudioProofDecimal($proof))===null) return false;
        $candidate=['type'=>'number','number'=>$value,'tolerance'=>'0']+$item;
        if (!stemStudioNumericProof($candidate)) return false;
    } elseif ($proof=stemStudioSubstitutionProof($item['prompt'])) {
        $candidate=['type'=>'numfunc','expression'=>$proof['expression'],'variables'=>$proof['variable']]+$item;
        if (!stemStudioSubstitutionField($candidate,$proof)) return false;
    } else return false;
    stemStudioUpdateVerification($candidate);
    if (!$candidate['verified']) return false;
    $item=$candidate;
    return true;
}
