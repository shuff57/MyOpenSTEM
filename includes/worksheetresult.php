<?php
require_once __DIR__.'/worksheetlocalfields.php';
require_once __DIR__.'/worksheetprobability.php';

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

// A column headed "Amplitude (squares)" counts squares. Only a plural word
// in brackets that is not a measurement unit names such a count.
function stemStudioColumnCount(string $heading): ?string {
    if (!preg_match('/\((\pL{3,}s)\)\h*$/u',$heading,$m) || stemStudioFieldUnit($m[1])) return null;
    return mb_strtolower($m[1]);
}

// In that column "2 squares" states 2. Remove only the column's own noun where
// it ends a claim. The number stays, so a different count still disagrees.
function stemStudioWithoutColumnCount(string $text,?string $noun): string {
    if ($noun===null) return $text;
    return preg_replace('/(?<=\d)\h+'.preg_quote(mb_substr($noun,0,-1),'/').'s?(?=\h*(?:$|[.,;:)]|\R))/iu','',$text);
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
    $parts=preg_split('~'.$declaration.'~iu',$report);
    if (count($parts)<=2) return $parts;
    // "The total is 2 + 6 = 8. Final answer: 8" states one result twice. A
    // closing final answer may repeat it. Any other second figure holds.
    preg_match_all('~'.$declaration.'~iu',$report,$labels);
    $final=end($parts);
    if (!preg_match('/\bfinal\h+answer\b/iu',end($labels[0]))) return null;
    foreach (array_slice($parts,1,-1) as $earlier)
        if (!stemStudioSameStatedNumber($earlier,$final)) return null;
    return [$parts[0],$final];
}

// The result of one sentence: its last equality, or the number it opens with.
function stemStudioSameStatedNumber(string $earlier,string $final): bool {
    $read=static function (string $text): ?array {
        $sentences=preg_split('/\R|(?<=[^\d])[.!?](?=\s|$)|(?<=\d)[.!?](?=\s+\D|\s*$)/u',trim($text),-1,PREG_SPLIT_NO_EMPTY);
        // Anything after the result could revise it.
        if (count($sentences)!==1) return null;
        $text=trim($sentences[0]);
        if (str_contains($text,'=')) $text=trim(substr($text,strrpos($text,'=')+1));
        if (!preg_match('/^([+\-−]?(?:\d{1,3}(?:,\d{3})+|\d+)(?:\.\d+)?(?:\/\d+)?)(?![\d.,\/])\h*(\D*)$/uD',
            rtrim($text,'.'),$m)) return null;
        return [str_replace([',','−','+'],['','-',''],$m[1]),trim($m[2])];
    };
    $a=$read($earlier);
    $b=$read($final);
    if (!$a || !$b || $a[0]!==$b[0]) return false;
    // A counted noun may be dropped. Two different units may not.
    return $a[1]===$b[1] || $a[1]==='' && !stemStudioFieldUnit($b[1]) || $b[1]==='' && !stemStudioFieldUnit($a[1]) ||
        !stemStudioFieldUnit($a[1]) && !stemStudioFieldUnit($b[1]) && ($a[1]==='' || $b[1]==='');
}

// Plain arithmetic only: numbers, + - × ÷ / and parentheses. null otherwise.
function stemStudioCheckArithmetic(string $text): ?float {
    $text=str_replace(['−','×','·','÷',' '],['-','*','*','/',''],$text);
    if ($text==='' || strlen($text)>120 || !preg_match('~^(?:\d+(?:\.\d+)?|[-+*/()])+$~D',$text)) return null;
    preg_match_all('~\d+(?:\.\d+)?|.~',$text,$m);
    $tokens=$m[0];
    $at=0;
    $sum=static function () use (&$tokens,&$at,&$sum): ?float {
        $factor=static function () use (&$tokens,&$at,&$sum): ?float {
            $sign=1;
            while (($tokens[$at]??'')==='-' || ($tokens[$at]??'')==='+') if ($tokens[$at++]==='-') $sign=-$sign;
            $token=$tokens[$at++]??'';
            if (is_numeric($token)) return $sign*(float)$token;
            if ($token!=='(' || ($value=$sum())===null || ($tokens[$at++]??'')!==')') return null;
            return $sign*$value;
        };
        $term=static function () use (&$tokens,&$at,$factor): ?float {
            if (($value=$factor())===null) return null;
            while (($op=$tokens[$at]??'')==='*' || $op==='/' || $op==='(') {
                if ($op!=='(') $at++;
                $next=$factor();
                if ($next===null || $op==='/' && $next==0.0) return null;
                $value=$op==='/'?$value/$next:$value*$next;
            }
            return $value;
        };
        if (($value=$term())===null) return null;
        while (($op=$tokens[$at]??'')==='+' || $op==='-') {
            $at++;
            if (($next=$term())===null) return null;
            $value=$op==='+'?$value+$next:$value-$next;
        }
        return $value;
    };
    $value=$sum();
    return $at===count($tokens)?$value:null;
}

// A reviewer often ends by checking the key: "also checks: 34 + 27 = 61" or
// a substitution giving 0. Drop that sentence only when the text before it
// already states the key, the arithmetic is true and it uses the key.
function stemStudioWithoutKeyCheck(string $report,string $answer): string {
    if (!preg_match('/^([+\-−]?(?:\d+(?:\.\d+)?))(?!\d)/u',trim($answer),$m)) return $report;
    $key=str_replace(['−','+'],['-',''],$m[1]);
    if (!preg_match('/^(.+?(?:[.;](?=\h)|,(?=\h*and\b)))\h*((?:[^.;]|\.(?=\d))*=\h*[+\-−]?\d+(?:\.\d+)?)\h*\.?$/uD',
        $report,$cut)) return $report;
    [,$before,$clause]=$cut;
    if (preg_match('/\b(?:should|must|not|no|instead|but|however|actually|answer|fails?|wrong|incorrect|so|therefore|thus|hence)\b/iu',$clause) ||
        !preg_match('/(?:^|[:]|\b(?:and|checks?|then)\b)\h*([-−(\d][-−+*\/×·÷()\d.\h]*)=\h*([+\-−]?\d+(?:\.\d+)?)$/iu',
            $clause,$eq)) return $report;
    [,$left,$right]=$eq;
    // Words leading into the arithmetic must not carry a figure of their own.
    if (preg_match('/\d/',substr($clause,0,strrpos($clause,$left)))) return $report;
    $value=stemStudioCheckArithmetic($left);
    if ($value===null || abs($value-(float)str_replace('−','-',$right))>1e-9) return $report;
    $quoted=preg_quote(ltrim($key,'-'),'/');
    $minus='[-−]';
    $used=$key[0]==='-' ? preg_match('/\(\h*'.$minus.'\h*'.$quoted.'\h*\)/u',$left)
        : preg_match('/(?<![\d.])(?<![-−])'.$quoted.'(?![\d.])/u',$left);
    $signed=$key[0]==='-' ? $minus.'\h*'.$quoted : $quoted;
    if (!$used || !preg_match('/(?:=\h*|\bis\h+|\(\h*)'.$signed.'(?![\d\/]|\.\d)|,\h*'.$signed.'\h*\)/u',$before)) return $report;
    $root=(float)$right==0.0 && preg_match('/\(\h*'.$signed.'\h*\)/u',$left) &&
        preg_match('/\(\h*(?:'.$signed.'\h*,\h*0|0\h*,\h*'.$signed.')\h*\)/u',$before);
    if (!$root && !preg_match('/\b(?:checks?|verif(?:y|ies|ied)|confirms?|satisf(?:y|ies|ied))\b/iu',$clause)) return $report;
    return rtrim($before,' ,;');
}

// "180° + 40° = 220°, using the marked ∠CED = 40°" ends by naming a given.
// Drop that clause only when the sum before it is true, reaches the key and
// uses the very number the clause names, and the name is not what was asked.
function stemStudioWithoutCitedGiven(string $report,string $answer,string $prompt): string {
    if ($prompt==='' || !preg_match('/^([+\-−]?\d+(?:\.\d+)?)(?!\d)/u',trim($answer),$m)) return $report;
    $key=(float)str_replace('−','-',$m[1]);
    if (!preg_match('/^(.+?),\h+(?:using|since|because|with|where|given(?:\h+that)?)\h+([^=,;.!?0-9]{1,40})='.
        '\h*(\d+(?:\.\d+)?)\h*[°%]?\.?$/iuD',$report,$cut)) return $report;
    [,$before,$name,$given]=$cut;
    preg_match_all('/\pL+/u',preg_replace('/\b(?:the|a|an|of|marked|given|printed|shown|labell?ed|measured|central|that|m)\b/iu',
        ' ',$name),$asked);
    foreach ($asked[0] as $word) if (preg_match('/(?<!\pL)'.preg_quote($word,'/').'(?!\pL)/iu',$prompt)) return $report;
    if (preg_match('/\b(?:answer|result|total|key|not|should|must|so|but|instead)\b/iu',$name) ||
        !preg_match('/(?:=|:)\h*([(\d][-−+*×·÷\/()\d.\h°%]*)=\h*([+\-−]?\d+(?:\.\d+)?)\h*[°%]?$/u',$before,$sum)) return $report;
    $left=trim(str_replace(['°','%'],'',$sum[1]));
    $value=stemStudioCheckArithmetic($left);
    preg_match_all('/\d+(?:\.\d+)?/',$left,$operands);
    if ($value===null || count($operands[0])<2 || abs($value-$key)>1e-9 ||
        abs((float)str_replace('−','-',$sum[2])-$key)>1e-9 || !in_array($given,$operands[0],true)) return $report;
    return $before;
}

// In "[1] Rb + [2] S8 -> [3] Rb2S" a reviewer may write "= 16 Rb" for box 1.
// The formula after the box's own value is its term, not a unit of the value.
function stemStudioWithoutBoxFormula(string $report,string $question,int $box,array $key): string {
    if (($key['type']??null)!=='number' || !preg_match('/^\d{1,4}$/D',(string)($key['answer']??'')) ||
        !preg_match('/\['.$box.'\]\h*([A-Z(][A-Za-z0-9₀-₉()]{0,59})(?=\h|$)/u',$question,$m)) return $report;
    return preg_replace('/(=\h*'.$key['answer'].')\h*'.preg_quote($m[1],'/').'(?![\p{L}\p{N}₀-₉(])/u','$1',$report);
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
        (preg_match('/\bhow\h+many\h+'.preg_quote($count[2],'/').'\b/iu',$prompt) ||
            // A sample size counts the group this question already names.
            ($target===null && preg_match('/\b(?:sample\s+size|how\s+(?:large|big)\s+(?:a\s+|should\s+(?:the\s+|a\s+)?)?sample|'.
                'how\s+many\b[^.?!]{0,80}\b(?:sample|survey)\w*)\b/iu',$prompt) &&
                preg_match('/\b'.preg_quote($count[2],'/').'\b/iu',$prompt)))) return $count[1];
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
    // "3 or fewer siblings" restates a printed condition. Only the exact
    // threshold in this question is ignored, never one in a final answer.
    $certain=$text;
    if (preg_match_all('/(?<![\d.])\d+(?:\.\d+)?\h+or\h+(?:fewer|less|more|greater|higher|lower)\b/iu',$prompt,$limits))
        $certain=str_ireplace(array_unique($limits[0]),'',$text);
    if (stemStudioUncertainQuantity($certain) &&
        ($target!==null || ($key['type']??null)!=='essay' || isset($key['options']) ||
            (!stemStudioUniformDrawEvidence($prompt,$text,$key) && !stemStudioUnionEvidence($prompt,$text)))) return false;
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
function stemStudioReviewerResultConflict(array $key,string $report,?string $target,string $prompt=''): bool {
    if (!stemStudioQuantitativeKey($key)) return false;
    $report=trim(str_replace(['**','\\ '],['',' '],$report));
    if (!preg_match('/\d/u',$report)) return false;
    if (preg_match('/\b(?:not (?:the )?(?:proposed|suggested|keyed)|'.
        '(?:key|proposed|suggested|proposal|alternative)\b[^;!?\r\n]{0,70}\b(?:incorrect|wrong|backwards|reversed|'.
        'belongs (?:under|in|to)|not correct|should (?:instead )?be))\b/iu',$report)) return true;
    $report=stemStudioWithoutCitedGiven(stemStudioWithoutKeyCheck($report,$key['answer']),$key['answer'],$prompt);
    $parts=stemStudioDeclaredResult($report);
    if (!$parts) return true;
    $claim=end($parts);
    // A diagram can ask for a count with just a noun above a blank.
    // Check the entire stated count before the narrative fallback can
    // discard a competing result such as "2 nodes or 3 nodes".
    if (count($parts)===1 && $target===null && ($key['type']??null)==='number' &&
        preg_match('/^(\pL{2,}s)\h*:?\h+_{2,}$/iuD',trim($prompt),$label) &&
        !stemStudioFieldUnit($label[1]) &&
        preg_match('/\bthere are\h+(\d+)\h+(\pL+)(.*)$/iuDs',$claim,$count)) {
        return $count[1]!==$key['answer'] || strcasecmp($label[1],$count[2])!==0 ||
            !in_array(trim($count[3]),['','.'],true);
    }
    if (count($parts)===1 && !stemStudioFieldScalar($claim)) {
        // Narrative checks can describe several inputs. Only compare a
        // stated outcome, never a term on the left of an equation.
        if (!preg_match('/(?:\b(?:should be|must be|comes to|works out to|equals|leaves|gives|yields|is|are)\h+|[:=]\h*)'.
            '([+\-−$€£.\d][^=;:!?\r\n]*)$/iuD',$report,$match)) return false;
        $claim=$match[1];
        if (!stemStudioFieldScalar($claim) && !preg_match('/\b(?:final|should be|must be|answer|result)\b/iu',$report)) return false;
    }
    if (!preg_match('/\d/u',$claim)) return false;
    // A particle count is dimensionless. Require the complete particle
    // name on both sides, including the qualifier "valence".
    if (($key['type']??null)==='number' && preg_match('/^(\d{1,3})\h+(valence electrons?)\.?$/iuD',trim($claim),$count) &&
        preg_match('/^(?:how many )?valence electrons?\b/iu',trim($prompt)))
        return $count[1]!==$key['answer'];
    // "there are 2 girls" repeats the key with the noun this part counts.
    if (($key['type']??null)==='number' && preg_match('/^(\d+)\h+(\pL{3,})\.?$/uD',trim($claim),$count) &&
        $count[1]===$key['answer'] && !stemStudioFieldUnit($count[2]) &&
        preg_match('/\bhow\h+many\b[^.?!]*\b'.preg_quote($count[2],'/').'\b/iu',$prompt)) return false;
    $value=stemStudioReportedQuantity($claim,$key['answer']);
    return $value===null || stemStudioUncertainQuantity($claim) || stemStudioFieldContradicts($key,$value,$target);
}
