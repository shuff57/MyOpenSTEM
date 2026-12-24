<?php
require_once __DIR__.'/worksheetresponseplan.php';
require_once __DIR__.'/worksheettable.php';

// A reader and a page audit can both count a short list as one answer.
// Require a complete request in every entry. A list of options, data
// or intermediate steps is insufficient. Gaps and duplicate labels can
// signal a need for review, but cannot establish safe field boundaries.
function stemStudioEnumeratedRequests(string $text,?array &$groups=null,bool $strictOrder=true): bool {
    $groups=null;
    if (!strpbrk($text,').:')) return false;
    // A period after a number in ordinary prose can end a sentence. Read
    // numbered periods only at line starts and never inside a decimal.
    $label='(?:[a-z]|[ivx]{2,4}|[1-9]\d?)';
    if (preg_match_all('~(?:(?<!\S)(?:\('.$label.'\)|'.$label.'\)|part\h+'.$label.':)|^\h*'.$label.'\.)(?=\h+\S)~imu',
            $text,$hits,PREG_OFFSET_CAPTURE)<2 || count($hits[0])>26) return false;
    $marks=$hits[0];
    $intro=trim(substr($text,0,$marks[0][1]));
    if (preg_match('~\b(?:which|choose|select|pick|circle (?:the|one|all)|match|options?|choices?|bank|examples?|steps?|procedure|either|'.
        '(?:one|single|final)\h+(?:question|problem|answer|response|value|result|comparison))\b~iu',$intro)) return false;
    // An expression is a request only under an explicit calculation heading.
    $arithmetic=preg_match('~(?:^|[.!?\n]\h*)(?:calculate|evaluate|compute|solve|simplify|work out|find)'.
        '(?:\h+(?:each|all|both|the following)(?:\h+(?:answers?|values?|results?|expressions?|calculations?|problems?))?)?[.:!]?$~iuD',$intro);
    $operand='[+−-]?(?:\d+(?:\.\d+)?|\.\d+)';
    $roman=['i','ii','iii','iv','v','vi','vii','viii','ix','x'];
    $previous=$style=null;
    $sequence=null;
    $parts=[];
    foreach ($marks as $i=>[$marker,$start]) {
        $mark=strtolower(trim($marker));
        $form=$mark[0]==='('?'()':substr($mark,-1);
        $number=trim(preg_replace('/^part\h+/u','',$mark),'().:');
        if ($i && $strictOrder) {
            $r=array_search($previous,$roman,true);
            $next=ctype_digit($previous)?(string)((int)$previous+1):
                (strlen($previous)===1?chr(ord($previous)+1):null);
            $kind=$number===$next?'ordered':($r!==false && $number===($roman[$r+1]??'')?'roman':null);
            if ($form!==$style || $kind===null || ($sequence!==null && $sequence!==$kind)) return false;
            $sequence=$kind;
        }
        $previous=$number;
        $style=$form;
        $from=$start+strlen($marker);
        $to=$marks[$i+1][1]??strlen($text);
        $body=trim(substr($text,$from,$to-$from));
        $parts[]=trim(substr($text,$start,$to-$start));
        // A printed answer line and its unit after a question mark do not
        // turn a labelled question into prose. Use this only for the review
        // veto. The blank already has an owner in the field planner.
        if (!$strictOrder && preg_match(STEM_STUDIO_BLANK,$body)) {
            $body=preg_replace('~(?<=\?)\s*(?:_{2,}|\[blank\])\h*(?:'.stemStudioUnitSymbols().
                '|[\pL]{2,20}(?:\h+per\h+[\pL]{2,20})?)?\.?$~iuD','',$body);
        }
        if (preg_match('/\b(?:(?:your|that|this|previous|prior|first)\h+(?:result|answer)|(?:part|step)\h+\w|'.
            'only|then|finally)\b/iu',$body)) return false;
        if (preg_match('/^(?:what|how|why|when|where|which|is|are|does|do|can)\b[^?]+\?$/iuD',$body)) continue;
        if (preg_match('/^(?:calculate|compute|evaluate|determine|find|give|state|name|identify|report|record|list|describe|explain)\h+'.
            '[^?!\r\n]+[?!]?$/iuD',$body)) continue;
        if ($arithmetic && preg_match('~^'.$operand.'(?:\h*[-+*/×÷−]\h*'.$operand.')+[.=]?$~uD',$body)) continue;
        return false;
    }
    $groups=['prompt'=>$intro,'parts'=>$parts];
    return true;
}

// A conjunction alone is not evidence for two fields. Require two
// independent questions, or a command directly requesting two distinct
// measurements. Keep a sum, ratio, conversion or final step as one answer.
function stemStudioPairedRequests(string $prompt): bool {
    $text=trim(preg_replace('/\s+/u',' ',$prompt));
    // The question can itself be a labelled child. A leading identifier
    // must not mask two requests within that child.
    $text=preg_replace('/^(?:\((?:[a-z]|[ivx]{2,4}|\d{1,2})\)|(?:[a-z]|[ivx]{2,4}|\d{1,2})[.)]|part (?:[a-z]|\d{1,2}):) /i','',$text);
    if (preg_match('~\b(?:choose|select|pick|either|options?|choices?|examples?|steps?|'.
        '(?:one|single|final) (?:question|problem|answer|response|value|result))\b~iu',$text)) return false;
    $how='how (?:many|much|long|far|wide|high|fast|tall|deep)';
    // A repeated question within one sentence can require two numbers
    // even with one question mark and no blanks. Require a direct ask so
    // "the difference between how many ... and how many ..." stays intact.
    if (preg_match('~(?:^|[.!?] )'.$how.' [^?!;]{1,180}\band '.$how.' [^?!;]{1,180}\??$~iuD',$text)) return true;
    $ask='(?:what (?:is|are|was|were)|'.$how.') [^?!]{1,180}';
    if (preg_match('~(?:^|[.!?] )('.$ask.')\? ('.$ask.')\?$~iuD',$text,$questions) &&
        strcasecmp($questions[1],$questions[2])!==0) return true;

    $command='(?:find|calculate|compute|determine|state|give|report|record|what (?:is|are)) ';
    $quantity='(?:length|width|height|depth|radius|diameter|circumference|perimeter|area|surface area|volume|'.
        'mass|density|temperature|pressure|distance|time|speed|velocity|acceleration|momentum|force|energy|power|'.
        'current|voltage|resistance|frequency|wavelength|concentration|mean|median|mode|range|minimum|maximum|slope|percentage|[xy]-intercept)';
    // One verb can request a result for each of several groups. An
    // aggregate across groups, a rate per unit or a list of givens does
    // not imply an additional response.
    $start='(?:^|[.!?;] )';
    $measure=$start.$command.'(?:(?:the|its|their|average|mean|initial|final|pass|yield|relative|percent) ){0,3}'.$quantity;
    if (preg_match('~'.$measure.' for (?:[^.?!;]{1,75} and for |each [^.?!;]{1,70}\b'.
            '(?:separately|respectively|in (?:the )?(?:order|sequence)|in turn)\b)~iu',$text) &&
        !preg_match('/\b(?:combined|together|overall|pooled|in total|altogether)\b/iu',$text)) return true;
    if (preg_match('~'.$start.'(?:list|state|report|give|find|write down|identify) (?:all|both) (?:of )?(?:the )?'.
        '(?:modes|roots|solutions|zeros|intercepts|values of [a-z]|possible values)\b~iu',$text)) return true;

    // Printed lines and drawings can be requests in their own right,
    // even without a blank or a second question mark. Optional scratch
    // work and directions to use a supplied drawing are not submissions.
    $slot='(?:answer |response )?(?:line|box|space|field)';
    if (preg_match('~\b(?:first|1st) ('.$slot.')[^.?!;]{1,120}\b(?:second|2nd) \1\b~iu',$text)) return true;
    $draw='(?:draw|sketch|plot|construct|graph) ';
    $join='(?:,? and (?:then )?|[.;] (?:then )?|, then )';
    if (preg_match('~'.$start.'(?:'.$draw.'[^?!;]{1,160}'.$join.$command.'|'.$command.'[^?!;]{1,160}'.$join.$draw.')~iu',$text) &&
        !preg_match('/\b(?:optional|if (?:needed|useful|helpful)|as (?:needed|a check))\b/iu',$text)) return true;
    $unit='(?:'.stemStudioUnitSymbols().'|(?:square |cubic |degrees )?[a-z]{2,18}(?: per [a-z]{2,18})?)';
    $target='(?:(?:the|its|their) )?(?:[\pL]+[’\x27]s )?('.$quantity.')(?: in '.$unit.'| \('.$unit.'\))?';
    $pattern='~(?:^|[.!?] )'.$command.$target.'(?: and (?:'.$command.')?|\. '.$command.')'.$target.
        '(?: of (?:the |this |a |an )?[\pL\d-]+(?: [\pL\d-]+)?)?[.?!]?$~iuD';
    return preg_match($pattern,$text,$m) && strcasecmp($m[1],$m[2])!==0;
}

// Compare opposing directions only within a single field, never across
// siblings. "Mean with the outlier, median without it" is a different task.
function stemStudioOpposedDirections(string $prompt): bool {
    $text=trim(preg_replace('/\s+/u',' ',$prompt));
    $object='(?:outliers?|extremes?|zeros?|endpoints?|repeated values?|duplicates?|first (?:row|reading|value)|last (?:row|reading|value))';
    $quantity='(?:mean|median|mode|average|sum|total|range|standard deviation|calculation|result)';
    if (!preg_match('~\b('.$quantity.') (?:with|including|without|excluding) (?:the )?('.$object.')[.;,] '.
        '(?:then )?(?:include|exclude|omit) (?:the )?\2 (?:in|from|when (?:finding|computing|calculating)) '.
        '(?:(?:the|that|this|same) ){0,2}\1\b~iu',$text,$m)) return false;
    return (bool)preg_match('/\b(?:with|including)\b/iu',$m[0]) !== (bool)preg_match('/\binclude\b/iu',$m[0]);
}

function stemStudioDemandIssue(array $item): ?string {
    if (empty($item['worksheetImport']) || !empty($item['tableCells'])) return null;
    $parts=($item['type']??null)==='multipart'?($item['parts']??[]):[$item];
    if (!is_array($parts)) return null;
    $issue=null;
    foreach ($parts as $i=>$part) {
        if (!in_array($part['type']??null,['essay','number','numfunc','string'],true) ||
            !is_string($part['prompt']??null) ||
            ($item['responseLayout']['fields'][$i]['kind']??null)==='drawing') continue;
        [, $prompt]=stemStudioWorksheetSlotText($part['prompt']);
        if (str_contains($prompt,'|')) continue;
        if (stemStudioOpposedDirections($prompt)) return 'conflict';
        if (stemStudioEnumeratedRequests($prompt,strictOrder:false) || stemStudioPairedRequests($prompt)) $issue='several';
    }
    return $issue;
}

function stemStudioMultipleDemands(array $item): bool {
    return stemStudioDemandIssue($item)!==null;
}

// Only fresh, blank-free lists with complete and consecutive labels can
// supply their own part boundaries. Preserve every label and instruction.
// The independent page reader must still see and count all of the fields.
// No saved question, key, signed check or completed checkpoint is rewritten.
function stemStudioPlanInventoryRequests(array $row): array {
    if (($row['parts']??null)!==[] || ($row['owner']??null)!==0 ||
        !in_array($row['kind']??null,['none','grid','triangle','circle','schematic'],true) ||
        !is_string($row['directions']??null) || mb_strlen($row['directions'])>3000 ||
        !is_string($row['prompt']??null) || mb_strlen($row['prompt'])>3000 ||
        !is_array($row['responses']??null) || !array_is_list($row['responses']) ||
        count($row['responses'])!==1) return $row;
    $field=$row['responses'][0];
    if (!is_array($field) || array_diff(array_keys($field),['kind','box']) ||
        !in_array($field['kind']??null,['value','written'],true) || ($field['box']??null)!==[]) return $row;
    $text=trim($row['directions']."\n".$row['prompt']);
    $groups=stemStudioRequestGroups($text,$field['kind']);
    if (!$groups || !str_starts_with($groups['prompt'],trim($row['directions']))) return $row;
    $row['prompt']=trim(substr($groups['prompt'],strlen(trim($row['directions']))));
    $row['parts']=$groups['parts'];
    $row['responses']=array_fill(0,count($row['parts']),$field);
    return $row;
}

// Reuse the same conservative boundaries for an explicit teacher preview.
// A question in the heading or a compound instruction inside an entry
// would still leave one of the requested responses unaccounted for.
function stemStudioRequestGroups(string $text,string $kind): ?array {
    require_once __DIR__.'/worksheetblanks.php';
    require_once __DIR__.'/worksheetfieldkeys.php';
    if (mb_strlen($text)>3000 || str_contains($text,'|') || preg_match(STEM_STUDIO_BLANK,$text) ||
        preg_match('/\b(?:optional|bonus|extra credit|choose|select|pick|either|multiple[- ]choice|'.
            '(?:any|answer|complete|attempt|solve|do|only|at least|a minimum of)\s+'.
                '(?:one|two|three|four|five|six|seven|eight|nine|ten|eleven|twelve|\d+(?!\)|[.,]\d))\b|'.
            'for reference only|one of (?:these|the following)|'.
            'draw|plot|sketch|construct|illustrate|label (?:the|each))\b/iu',$text) ||
        !stemStudioEnumeratedRequests($text,$groups) ||
        str_contains($groups['prompt'],'?') || stemStudioPairedRequests($groups['prompt']) ||
        mb_strlen($groups['prompt'])>2000 || count($groups['parts'])>($kind==='value'?8:12)) return null;
    if ($kind==='value' && (stemStudioRequestsWork($text) ||
        preg_match('/\b(?:explain|why|justify|describe|discuss|prove|show how)\b/iu',$text))) return null;
    foreach ($groups['parts'] as $part) {
        if (mb_strlen($part)>1800 || stemStudioPairedRequests($part) ||
            preg_match('/^\((?:\d+|[a-z])\)\h+[+−.\d-]|(?:\band|\S{2,}[.])\h+'.
                '(?:find|calculate|compute|explain|give|determine|state)\b/iu',$part)) return null;
    }
    return $groups;
}

function stemStudioDemandNotice(): string {
    return _('Several requests may share one answer field. Check each request and split the field or approve a combined response.');
}

// This preview receives only printed text and the desired total. No answer,
// diagram, model call or draft write is involved. A teacher decides whether
// to replace the combined response and how to grade each part.
function stemStudioRequestPreview(array $body): array {
    $points=$body['points']??null;
    $text=$body['prompt']??null;
    if (!is_int($points) || $points<1 || $points>9998 ||
        !is_string($text) || mb_strlen($text)>3000 || trim($text)==='')
        throw new InvalidArgumentException(_('Check the prompt and enter a whole-number question total.'));
    $groups=stemStudioRequestGroups(trim($text),'written');
    if (!$groups) throw new InvalidArgumentException(
        _('Keep one written response or give each request its own label and complete question.'));
    return ['prompt'=>$groups['prompt'],'parts'=>stemStudioPlanWrittenParts($groups['parts'],$points),
        'notice'=>stemStudioDemandNotice()];
}

function stemStudioReviewDemands(array &$item): void {
    if (empty($item['worksheetImport'])) return;
    $issue=stemStudioDemandIssue($item);
    foreach (['several'=>stemStudioDemandNotice(),
        'conflict'=>_('One calculation both includes and excludes the same data. Clarify which values to use and check the key.')] as $kind=>$notice) {
        if ($issue===$kind) {
            if (!str_contains($item['sourceWarning']??'',$notice))
                $item['sourceWarning']=trim(($item['sourceWarning']??'').' '.$notice);
        } elseif (is_string($item['sourceWarning']??null) && str_contains($item['sourceWarning'],$notice)) {
            $item['sourceWarning']=trim(str_replace($notice,'',$item['sourceWarning']));
            if ($item['sourceWarning']==='') unset($item['sourceWarning']);
        }
    }
}
