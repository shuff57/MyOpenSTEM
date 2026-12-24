<?php
require_once __DIR__.'/worksheetresult.php';

function stemStudioChoiceWords(string $text): string {
    return trim(preg_replace('/\s+/u',' ',stemStudioReportedField($text)));
}

// A reader may explain the choice before naming it. Keep the explanation:
// an earlier selection or explicit conflict cannot be erased by a final line.
function stemStudioChoiceConclusion(string $report,array $options): ?array {
    $report=trim(str_replace('**','',$report));
    if (in_array($report,$options,true)) return ['',$report];
    $words='(?:(?:the|my|our)\h+)?(?:(?:final|correct|selected|best|right)\h+)?(?:answer|choice|option|selection|result)';
    $declaration=$words.'(?:\h*[:=]\h*|\h+(?:is|should\h+be|must\h+be)\h+)|'.
        '(?:(?:I|we)\h+(?:would\h+)?)?(?:choose|pick|select)\h+';
    $parts=preg_split('~(?:^|[.,!]\h+|[\r\n;]\h*)(?:so\h+|therefore,?\h+)?(?:'.$declaration.')~iu',$report,3);
    if (count($parts)>2 || (count($parts)===2 && trim($parts[1])==='')) return null;
    // Inverted declarations are still selections. An unprinted letter
    // cannot certify an answer simply because the comparison says agree.
    if (count($parts)===1 && preg_match('~^(?:(?:the\h+)?(?:choice|option)\h+)?'.
        '(\(?[a-z]\)?|[+−$€£.\d-][^;!?\r\n]{0,80}?)\h+(?:fits|is\h+(?:(?:the|my|our)\h+)?'.
        '(?:(?:correct|right|best|final)\h+)?(?:answer|choice|option)|is\h+(?:correct|right|best))[.]?$~iuD',
        $report,$m)) return ['',trim($m[1])];
    return count($parts)===2 ? [trim($parts[0]),trim($parts[1])] : [$report,''];
}

// A literal letter or an explicit label printed on a choice survives
// shuffling. Never assign a letter from the order of the sorted options.
function stemStudioChoiceNames(array $options,string $answer): array {
    $names=[];
    $yesNo=count($options)===2 && !array_diff(['yes','no'],array_map('strtolower',$options));
    foreach ($options as $option) {
        $name=stemStudioChoiceWords($option);
        $aliases=[$name];
        if (preg_match('/^(?:\(([a-z])\)|([a-z])[.)])\h+(.+)$/iuD',$name,$m)) {
            $label=$m[1]!==''?$m[1]:$m[2];
            $aliases=[$m[3],$label,'('.$label.')',$label.'. '.$m[3],$label.') '.$m[3],'('.$label.') '.$m[3]];
        }
        foreach ($aliases as $alias) {
            // Ordinary words can start a sentence. Case matters for an
            // element, a formula, a diagram label, or a one-letter variable.
            $ordinary=$yesNo || preg_match('/^\p{Lu}?\p{Ll}{2,}(?: \p{Ll}{2,})*$/uD',$alias);
            $literal=preg_quote($alias,'~');
            $names[]=[$ordinary?'(?i:'.$literal.')':$literal,$option===$answer,$ordinary];
        }
    }
    return $names;
}

// A comparison may supply a reason without restating the option. Explicit
// uncertainty, rejection or more than one defensible answer still veto it.
function stemStudioChoiceDoubt(string $text): bool {
    $count='(?:both|neither|all|multiple|several|two|more than one)';
    $options='(?:options?|answers?|choices?|alternatives?|candidates?)';
    $quality='(?:correct|valid|possible|acceptable|defensible)';
    return (bool)preg_match('~[?]|\b(?:maybe|possibly|probably|perhaps|unlikely|unsure|uncertain|instead|'.
        'either|unless|rather than|might be|could be|cannot be|guess|guessing|I suspect|decline to answer|'.
        '(?:first|second|third|fourth|last) (?:option|choice) (?:is|fits)|'.
        '(?:no|neither|none of the|more than one) (?:(?:'.$quality.'|single|unique) )?'.$options.'|'.
        $count.' (?:(?:of )?the )?(?:two |three |four |[2-4] )?(?:'.$quality.' '.$options.'|'.
        '(?:'.$options.' )?(?:are |is |could |can |might )?(?:'.$quality.'|fit|work|satisfy))|'.
        '(?:both|neither) [^;!?]{1,40} (?:and|nor) [^;!?]{1,40} (?:are |is )?'.$quality.'|'.
        '(?:both|multiple|several) \pL+ are (?:possible|defensible)|'.
        '(?:answer|choice|option|value) (?:isn[\x27’]t|has no support|(?:is |was )?(?:not|wrong|invalid|incorrect))|'.
        '(?:wrong|incorrect|invalid) (?:option|choice|answer)|is only one option|'.
        '(?:another|other) (?:option|choice|answer) (?:is better|works|fits|could work))\b~iu',$text);
}

// Resolve an exact answer before testing prose: "False", "No", and even
// a printed negative statement can be the requested option. A mere mention
// ('I think so' for iodine, for example) is never a positive selection.
function stemStudioChoiceTextMatches(string $text,array $names,bool $required): bool {
    $word=stemStudioChoiceWords($text);
    if ($word==='') return !$required;
    $direct=false;
    foreach ($names as [$name,$key]) {
        if (preg_match('~^(?:(?i:option|choice) )?'.$name.'\.?$~uD',$word)) {
            if (!$key) return false;
            $direct=true;
        }
    }
    if ($direct) return true;
    if (stemStudioChoiceDoubt($word)) return false;
    $selected=false;
    foreach ($names as [$name,$key,$ordinary]) {
        $token='(?<![\pL\pM\pN_+-])'.$name.'(?![\pL\pM\pN_+-])';
        if (!preg_match('~'.$token.'~u',$word)) continue;
        $positive=preg_match('~(?:^|[.,;!] (?i:so|therefore|hence|thus),? )(?:(?i:only) )?'.$name.
            '(?:,? (?i:because|since)\b.+| (?i:is (?:the )?(?:(?:correct|right|best|only valid) )?(?:option|choice|answer)|'.
            'is (?:correct|right|best)|fits))?\.?$~uD',$word) ||
            preg_match('~[.,;!] (?i:so|therefore|hence|thus),? '.$name.' (?i:is the) \pL+\.?$~uD',$word) ||
            preg_match('~^(?i:(?:(?:this|that|the) (?:statement|claim|assertion|symbol)|this|that|it) is) '.$name.'\.?$~uD',$word) ||
            (preg_match('~^(?:yes|no|true|false), ~iu',$word) && preg_match('~^'.$name.', ~u',$word));
        // A clearly rejected distractor may precede a correct final answer.
        // Do not apply its negation to another choice or to a later reason.
        $negative=preg_match('~(?i:\b(?:not|never|except|neither|anything but|reject(?:ed)?|eliminate[ds]?|'.
            'exclude[ds]?|rule[ds]? out|cannot|can not)\b|n[\x27’]t\b)[^;.!?]{0,40}'.$token.
            '|'.$token.' (?i:(?:is |was |would be )?(?:\pL+ly )?(?:the )?(?:not|wrong|incorrect|invalid|impossible|unlikely|excluded|'.
            'eliminated|rejected|ruled out|a distractor|a poor choice|fails|cannot)|isn[\x27’]t)\b'.
            '|(?i:\brule[ds]?) '.$token.' (?i:out)\b~u',$word);
        if ($negative) {
            if ($key || $positive) return false;
            continue;
        }
        // A short symbol in running prose might be an article or pronoun.
        if (!$ordinary && !$positive && !preg_match('~'.$token.'(?:[.,;]| (?i:is|fits|must|would|should)\b)~u',$word)) continue;
        if (!$key || preg_match('~\bor\b~iu',$word)) return false;
        $selected=$selected || $positive;
    }
    return !$required || $selected;
}

function stemStudioChoiceNeedsReview(array $item,?string $solution,?string $review): bool {
    $answer=trim($item['correct']??'');
    $options=stemStudioChoiceOptions($item);
    if (!$options || $answer==='' || $solution===null || trim($solution)==='') return true;
    $first=stemStudioChoiceConclusion($solution,$options);
    $second=stemStudioChoiceConclusion($review??'',$options);
    if (!$first || !$second) return true;
    [$work,$claim]=$first;
    [$reason,$checked]=$second;
    $key=['type'=>'essay','answer'=>$answer,'options'=>$options];
    if (!stemStudioQuantitativeKey($key)) {
        $names=stemStudioChoiceNames($options,$answer);
        return !stemStudioChoiceTextMatches($work,$names,$claim==='') ||
            ($claim!=='' && !stemStudioChoiceTextMatches($claim,$names,true)) ||
            !stemStudioChoiceTextMatches($reason,$names,false) ||
            ($checked!=='' && !stemStudioChoiceTextMatches($checked,$names,true));
    }
    $prompt=$item['prompt'];
    $target=stemStudioPrintedUnit($prompt)??stemStudioDestinationUnit($prompt);
    if (stemStudioChoiceDoubt($solution)) return true;
    if ($review!==null && (stemStudioChoiceDoubt($review) || stemStudioReviewerResultConflict($key,$review,$target) ||
        ($checked!=='' && !stemStudioNumericReportMatches($key,$checked,$prompt,$target)))) return true;
    // Keep earlier calculations in the same exact quantity comparison.
    if ($claim!=='') $solution=$work."\nFinal answer: ".$claim;
    return !stemStudioNumericReportMatches($key,$solution,$prompt,$target);
}

// These tests can veto a proposed choice before invoking a reviewer.
// Preserve rational results and units. A local match alone never approves.
function stemStudioLocalChoiceConflict(array $item,string $plain): bool {
    $answer=trim($item['correct']??'');
    $key=['type'=>'number','answer'=>$answer,'options'=>stemStudioChoiceOptions($item)];
    $numeric=stemStudioQuantitativeKey(['type'=>'essay','answer'=>$answer]);
    $target=stemStudioPrintedUnit($item['prompt'])??stemStudioDestinationUnit($item['prompt']);
    if ($numeric && !stemStudioDistinctQuantity($key,$target)) return true;
    $fraction=stemStudioFractionProblem($plain);
    $rule=stemStudioIndependentNumber($plain);
    if (!$fraction && !$rule) return false;
    if (!$numeric || preg_match('/[₀-₉]/u',$item['prompt'])) return true;
    if ($fraction) return stemStudioFieldContradicts($key,$fraction[0].'/'.$fraction[1],$target);
    $v=(float)$rule[0];
    if (!is_finite($v) || abs($v)>1e12 || $v!==round($v,8)) return true;
    $unit=($rule[2]??'')!==''?$rule[2]:$target;
    return stemStudioFieldContradicts($key,number_format($v,8,'.',''),$unit);
}
