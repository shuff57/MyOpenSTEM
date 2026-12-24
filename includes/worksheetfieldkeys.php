<?php
require_once __DIR__.'/worksheetresponseplan.php';
require_once __DIR__.'/worksheetanglelabels.php';
require_once __DIR__.'/worksheetanswerformats.php';
require_once __DIR__.'/worksheetcellkeys.php';
require_once __DIR__.'/worksheetdecimal.php';

// A label (a, b, 7, ...) belongs to the source. "field" is always the
// one-based position in the actual compiled question, independent of that
// label, provider order, missing keys, and the position in a request batch.
function stemStudioPendingFields(array $item): array {
    if (empty($item['worksheetImport']) || ($item['type']??'')!=='multipart' ||
        !empty($item['approved']) || empty($item['parts'])) return [];
    $pending=[];
    $labels=stemStudioLongLabelLayout($item);
    foreach (stemStudioFieldRequests($item) as $i=>$field) {
        $part=$item['parts'][$i];
        if ($labels && ($part['blankanswer']??null)==='' && ($part['blankalt1']??'')==='' &&
            ($part['blankalt2']??'')==='' && !array_diff(array_keys($part),['type','prompt','points','blankanswer','blankalt1','blankalt2']))
            $pending[]=$field;
        if (($part['type']??'')==='essay' && stemStudioNeedsReference($part) && !isset($part['rubric']))
            $pending[]=$field;
    }
    return $pending;
}

function stemStudioFieldKeySchema(array $schema): array {
    $row=&$schema['properties']['keys']['items'];
    $row['required'][]='fields';
    $row['properties']['type']['enum'][]='multipart';
    $row['properties']['fields']=['type'=>'array','items'=>[
        'type'=>'object','additionalProperties'=>false,'required'=>['field','type','answer'],
        'properties'=>['field'=>['type'=>'integer'],
            'type'=>['type'=>'string','enum'=>['number','label','essay','review']],
            'answer'=>['type'=>'string']]]];
    return $schema;
}

const STEM_STUDIO_FIELD_INSTRUCTIONS = <<<'FIELDS'

For questions with requestedFields, return type multipart, answer "", and fields containing exactly one {field,type,answer} per requested field. Copy each integer field ID verbatim. It is the ONE-based position in parts, not the printed number. Solve only those parts, using the shared question and figure. Keep the result, units and reasoning with their own field. Do not return a combined key. Use label only for a single unambiguous name, number only for an exact unitless decimal, essay for worked, written or qualified answers, and review with empty answer if unresolved. For all other questions return fields=[] and use the normal type and answer.
FIELDS;

const STEM_STUDIO_SINGLE_INSTRUCTIONS = <<<'FIELDS'

For an entry with response, solve just that response in answer. Use type label only for a single unambiguous name requested as kind label. Use type number only for an exact decimal where kind is value and the student need not write a unit, precision or explanation. For kind written or drawing use essay with the complete requested work or drawing. If you cannot resolve the response, return review with an empty answer.
FIELDS;

const STEM_STUDIO_FORMAT_INSTRUCTIONS = <<<'FIELDS'

format describes the printed requirements. A printedUnit is already on the page beside the blank. A typedUnit requires a decimal followed by exactly that unit symbol, including capitalization. Include the symbol in the answer. Honor the complete directions even when format is absent. figureOwner is the one-based part using a diagram, otherwise the figure is shared. figureBlank is the writing space [left,top,right,bottom] from 0 to 1000 in that diagram, never a measurement.
FIELDS;

// Never turn a missing key, a serialized prompt or an ambiguous marker into a
// graded answer. Keep uncertain natural language as a private written reference.
function stemStudioFieldAnswer($answer): bool {
    if (!is_string($answer) || mb_strlen($answer)>2000 || stemStudioQuestionTree($answer)) return false;
    $answer=stemStudioReportedField($answer);
    return $answer!=='' && !in_array(mb_strtolower($answer),
            ['[]','{}','[[]]','null','?','[blank]'],true) &&
        !preg_match('/^(?:_{2,}|\?+|(?:answer\h*:\h*)?(?:review|unknown|undetermined|unreadable|uncertain|unclear|illegible|ambiguous|unavailable|unresolved|missing|not\h+(?:enough\h+information|visible|legible|clear|given|provided|readable|shown)|(?:cannot|can\x27t|unable to)\h+(?:determine|tell|see|read|identify)|cannot\h+be\h+(?:determined|read|identified)|insufficient\h+(?:data|information)|no\h+answer)[.?!]*)$/iuD',trim($answer));
}

// Scale descriptions name an interval, not a requirement to explain a
// calculation. Only normalize that phrase in the grading decision. A second
// instruction such as "show your steps" still requires written review.
function stemStudioFieldDirections(string $text): string {
    return preg_replace('/\b(marked|graduated|scaled|labelled|labeled|increasing|increases|decreasing|decreases)'.
        '\h+in\h+steps\h+of\h+(?=(?:[0-9]|\.[0-9]))/iu','$1 in intervals of ',$text);
}

// Match directions to produce work, not objects in a given ("use the
// diagram shown", "use the substitution method", "find the work done").
function stemStudioRequestsWork(string $prompt): bool {
    return stemStudioPrintedCalculation($prompt) ||
        (bool)preg_match('/\b(?:show|include|write|provide)\s+(?:all\s+)?(?:your\s+)?(?:work(?:ing)?|steps|calculations?|reasoning)\b'.
        '|\bgiven\s*:\s*\|?\s*work\s*:'.
        '|\b(?:give|provide|state|write|include|describe|show|cite)\s+(?:(?:a|an|one|two|three|[1-9]|the|your|supporting|brief)\s+){0,2}'.
            '(?:reasons?|explanation|justification|evidence|method|steps)\b'.
        '|\b(?:write|show|include)\s+(?:down\s+)?(?:an?|the|your)\s+equations?\b'.
        '|\b(?:show|describe)\s+how\s+(?:you|to)\b|\bhow\s+(?:did|do|would)\s+you\b|\bwhy\h*(?:(?:or\h+why\h+)?not\h*)?\?'.
        '|\b(?:draw|sketch)\s+(?:and\s+label\s+)?(?:an?\s+|the\s+|your\s+)?(?:(?:free[\h\p{Pd}]+body|force)\s+)?(?:diagram|sketch)s?\b/iu',$prompt);
}

// A repeated direction belongs to a separate written field only when the
// next printed task says exactly that. Do not apply this to other siblings
// or infer that any written part could satisfy the requirement. The original
// prompts, solver evidence, keys and points always remain intact.
function stemStudioFieldGradingPrompt(array $item,int $index): string {
    if (($item['type']??'')!=='multipart') return $item['prompt']??'';
    $shared=$item['prompt']??'';
    $part=$item['parts'][$index]['prompt']??'';
    $prompt=$shared."\n".$part;
    $next=$item['parts'][$index+1]??null;
    if (($next['type']??null)!=='essay' || !is_string($next['prompt']??null) ||
        ($item['responseLayout']['fields'][$index+1]['kind']??null)!=='written' ||
        !in_array($item['responseLayout']['fields'][$index]['kind']??null,['value','label'],true)) return $prompt;
    $repeat=preg_replace('/^\s*(?:\((?:[a-z]|\d{1,3})\)|(?:[a-z]|\d{1,3})[.)])\s*/iu','',$next['prompt']);
    $repeat=rtrim(trim($repeat),'.!');
    if (!preg_match('/^(?:(?:explain|justify) your (?:choice|answer|result)|give a reason for your (?:choice|answer)|show your work|why\?|'.
        'explain why(?: or why not)?)$/iuD',$repeat)) return $prompt;
    $suffix='/(?:^|\s+)(?:and\s+)?'.preg_quote($repeat,'/').'[.!]?\s*$/iuD';
    $short=preg_replace($suffix,'',$part);
    if (!preg_match('/_{2,}|\p{L}{2,}/u',$short)) return $prompt;
    // A shared direction can be assigned to the next field only if there
    // is just one short task. It may otherwise apply to every part.
    // The same sentence can also sit above a figure caption or a given.
    if (count($item['parts'])===2)
        $shared=preg_replace('/(?<=^|[.!?]\h)'.preg_quote($repeat,'/').'(?:[.!](?=\s|$)|(?=\h*$))/imu','',
            preg_replace($suffix,'',$shared));
    return $shared."\n".$short;
}

// Two distinct direct requests can share a single printed blank. Inspect
// one field at a time, never a whole multipart stem or the answers. This
// can veto an automatic check but cannot split the question or assign keys.
function stemStudioExtraFieldRequest(string $text,string $next=''): bool {
    $action='(?:find|calculate|compute|determine|name|identify|describe|state|report|give|write(?:\h+down)?|solve\h+for|what\h+(?:is|was|are|were)|how\h+(?:many|much))';
    $plain=static function(string $s): string {
        $s=preg_replace('/^(?:\((?:[a-z]|\d{1,3})\)|(?:[a-z]|\d{1,3})[.)])\s*/iu','',trim($s));
        $s=preg_replace('/^(?:also|then)\h+/iu','',$s);
        return mb_strtolower(rtrim(preg_replace('/\s+/u',' ',$s)," \t.:?!_"));
    };
    $clauses=preg_split('/[.?!;]\s+|\R+|(?:,\h*|\h+)(?:and|also|then)\h+(?=(?:(?:also|then)\h+)?'.$action.'\h+)/iu',$text);
    if (count($clauses)<2) return false;
    $first=$qualifier=null;
    foreach ($clauses as $clause) {
        $task=$plain($clause);
        // Treat a follow-up asking for the distance or speed in specific
        // units as a restatement of "how far" or "how fast".
        $counted=false;
        if (preg_match('/^(?:'.$action.'\h+)?(?:how\h+many|(?:the\h+)?number\h+of)\h+(.+)$/uD',$task,$match)) {
            // "State how many boxes it carries" has a distinct count as
            // its object. Number of decimals or units can just describe
            // the preceding answer. Keep those formatting rules separate.
            if (preg_match('/^(?:decimal|significant|places?|digits?|figures?|units?|times|more|fewer|of)\b/u',$match[1])) continue;
            $object=preg_split('/\h+(?:is|are|was|were|do|does|did|can|will|would|has|have|it|they|there|we|you|the)\b/u',
                $match[1],2)[0];
            $counted=true;
        }
        elseif (preg_match('/^how\h+(far|fast)\b/u',$task,$match)) $object=$match[1]==='far'?'distance':'speed';
        elseif (preg_match('/^'.$action.'\h+(.+)$/uD',$task,$match)) $object=$match[1];
        elseif ($first===null && preg_match('/^(.{1,60}?)\h*[:=]?\h*(?:_{2,}|\[blank\])/iu',$clause,$match))
            $object=$plain($match[1]);
        else continue;
        // A repeated result, use of a given, format or unit instruction
        // does not establish another response. Require a short named target.
        $object=preg_replace('/^(?:the\h+)?value\h+of\h+([a-z])$/uD','$1',$object);
        $which=preg_match('/\h+of\h+([a-z])$/uD',$object,$m)?$m[1]:null;
        $object=preg_split('/\b(?:in|of|for|using|from|as|with|at|to|on|by|given)\b|[.?!;,:=_()]/u',$object,2)[0];
        $object=preg_replace('/^(?:the|an?|its|your|their|this|that)\h+/u','',trim($object));
        if (!preg_match('/^(?:[\p{L}-]+\h+){0,2}([\p{L}-]+)$/uD',$object,$match) ||
            preg_match('/\b(?:it|them|same|answer|result|solution|estimate|approximation|value|units?|notation|digits?|places?|decimal|fraction|percent|percentage|format|form|spelling|symbols?|following|missing|blank|above|below|rounded)\b/u',$object)) continue;
        $target=$match[1];
        // "Write" and "give" often introduce a restatement (e.g. "write
        // the full name"). Accept these only with explicit output nouns.
        if (!$counted && preg_match('/^(?:write|give|state|report)\h/u',$task) &&
            !preg_match('/\b(?:speed|velocity|acceleration|direction|force|energy|mass|time|distance|height|volume|density|pressure|temperature|area|perimeter|angle|slope|function|purpose|atomic number|[xyz])$/uD',$object)) continue;
        if (preg_match('/\b(initial|final|kinetic|potential)\h+\p{L}+$/uD',$object,$m)) $which=$m[1];
        if ($first===null) {
            $first=$target;
            $qualifier=$which;
        } elseif (($target!==$first || ($qualifier && $which && $qualifier!==$which)) &&
            ($next==='' || $task!==$plain($next))) return true;
    }
    return false;
}

// A worked calculation, or a list of steps. A bare answer is neither, and nor
// are two final answers on two lines.
function stemStudioShowsWork(string $key,bool $steps): bool {
    $operation='/(?:[0-9)]\h*[+×÷*^·]\h*[0-9a-z(]|[a-z)]\h*[+×÷*^·]\h*[0-9(]|[0-9)]\h+\/\h+[0-9(]'.
        '|[0-9)]\h+[−-]\h+[0-9(]|[0-9]\(|\blog\b|√)/iu';
    // A chain may carry on with lines that open on "=", under a first line
    // which states what is equal.
    $lines=preg_match_all('/^(?:[^\r\n]*[0-9a-zA-Z)][^\r\n]*|\h*)[=≈][^\r\n]*[0-9a-zA-Z(][^\r\n]*$/mu',$key);
    if ($lines>=2 && !preg_match('/^\s*[=≈]/u',$key) && preg_match($operation,$key)) return true;
    if (!$steps) return false;
    if (preg_match('/[=≈]/u',$key) && preg_match($operation,$key)) return true;
    // At least two listed steps, each naming a number and what it applies to.
    $items=preg_split('/\R|;\h*|,\h+|\h*(?:→|->)\h*|\h+then\h+/iu',trim($key),-1,PREG_SPLIT_NO_EMPTY);
    return count($items)>1 && count(preg_grep('/(?=.*[0-9])(?=.*(?:\p{L}|[+×÷*\/]))/u',$items))===count($items);
}

// "Show your work" is already met when students get a written box and the
// private reference holds the work itself, or when the question has its own
// "Steps:" or "Work:" box for it. A request for a reason, a proof, a drawing
// or a stated method is a different task and is never met this way.
function stemStudioWorkProvided(array $item,int $index,string $prompt): bool {
    if (preg_match('/\b(?:explain\w*|explanations?|justif\w+|prove|proof|reason\w*|evidence|why|methods?|equations?|draw|sketch|diagram)\b'.
        '|\bhow\h+(?:did|do|would)\h+you\b|\bgiven\h*:/iu',$prompt)) return false;
    $multi=($item['type']??null)==='multipart';
    $written=static fn($part)=>is_array($part) && ($part['type']??null)==='essay' &&
        is_string($part['referenceKey']??null) && trim($part['referenceKey'])!=='';
    $own=$multi?($item['parts'][$index]??null):$item;
    if ($written($own) && stemStudioShowsWork($own['referenceKey'],false)) return true;
    if (!$multi) return false;
    foreach ([$own,$item['parts'][$index-1]??null] as $slot) {
        // The box may sit under one short heading such as "Organism B": no
        // sentence, question or blank.
        if ($written($slot) && stemStudioShowsWork($slot['referenceKey'],true) && is_string($slot['prompt']??null) &&
            preg_match('/^\s*(?:[^\r\n.?!:;_\[\]]{1,40}\R\s*)?(?:\(?(?:[a-z]|\d{1,3})[.)]\h*)?(?:(?:show\h+)?your\h+)?'.
                '(?:steps|work(?:ing)?|calculations?)\h*:?\h*(?:_{2,}|\[blank\])?\s*$/iuD',$slot['prompt'])) return true;
    }
    return false;
}

// A solver can agree with a short key and still miss the second task.
// Prevent assigning a past signed short-answer field as well as accepting
// a bare result retained as a private essay sample on a new import.
function stemStudioFieldWorkWarning(array $item,string $shared=''): string {
    if (stemStudioUnorderedAngleSlots($item))
        return _('Check each pair of distinct equal angles together. Use written responses to accept either order, or specify the required order before grading each label separately.');
    if (!empty($item['rubric']) || isset($item['tableCells'])) return '';
    $multi=($item['type']??null)==='multipart';
    foreach ($multi?($item['parts']??[]):[$item] as $i=>$part) {
        $type=$part['type']??null;
        if (!in_array($type,['number','string','essay'],true) || !empty($part['rubric']) ||
            !is_int($i) || !is_string($part['prompt']??null)) continue;
        $prompt=$shared."\n".stemStudioFieldGradingPrompt($item,$i);
        // An ambiguous typed suffix can leave a prose reference instead of
        // a native number. Hold both forms, including a prior field seal.
        if (!empty($item['worksheetImport']) && empty($item['approved']) &&
            ($item['responseLayout']['fields'][$i]['kind']??null)==='value' &&
            ($type==='essay' || !empty($part['exactUnit']))) {
            $symbol=stemStudioRequestedSymbol($prompt,$conflict,is_string($part['number']??null)?$part['number']:null);
            if ($conflict || (!empty($part['exactUnit']) && $symbol!==($part['units']??null))) {
                $warning=_('Check the printed measurement and the answer. Clarify the unit students should type and remove any duplicate unit beside the field.');
                return $multi ? sprintf(_('Part %d. %s'),$i+1,$warning) : $warning;
            }
        }
        if ($type==='essay') {
            if (!is_string($part['referenceKey']??null) || trim($part['referenceKey'])==='') continue;
            $kind=$item['responseLayout']['fields'][$i]['kind']??null;
            // A printed short slot with extra work needs review regardless
            // of how wordy the supplied label is. A separate written field
            // must do more than repeat the short answer verbatim.
            if (!in_array($kind,['value','label'],true)) {
                if (!$multi && $kind===null && !str_contains($part['prompt'],'___')) {
                    // A legacy essay with no field map or blank needs an
                    // additional directive, not just an open-ended prompt.
                    $prompt=preg_split('/[?!.;]\s+|\R|\s+and\s+/iu',trim($prompt),2)[1]??'';
                }
                $key=trim($part['referenceKey']);
                $previous=$item['parts'][$i-1]??[];
                $short=$previous['blankanswer']??$previous['number']??null;
                $same=is_string($short) && mb_strtolower(rtrim($key,'.!'))===mb_strtolower(trim($short));
                if (!$same && !preg_match('/^(?:(?:\([a-z0-9]+\)|[a-z0-9]+[.)])\h+)?(?:[\p{L}\p{M}\x27’-]+'.
                    '|[+−-]?(?:\d+(?:\.\d*)?|\.\d+)(?:e[+-]?\d+)?(?:\h*[\p{L}°%µ\/²³]+)?)\.?$/iuD',$key)) continue;
            }
        }
        $next=$multi?($item['parts'][$i+1]['prompt']??''):'';
        if (!empty($item['worksheetImport']) && stemStudioExtraFieldRequest($part['prompt'],is_string($next)?$next:'')) {
            $warning=_('Two requests share one short answer. Check that each has its own response and key before approving.');
            return $multi ? sprintf(_('Part %d. %s'),$i+1,$warning) : $warning;
        }
        if ((stemStudioRequestsWork($prompt) || preg_match('/\b(?:explain|justify|prove)\b/iu',$prompt)) &&
            !stemStudioWorkProvided($item,$i,$prompt)) {
            $warning=_('The worksheet asks for more than a short answer. Check that students can show their work and add it to the reference before approving.');
            return $multi ? sprintf(_('Part %d. %s'),$i+1,$warning) : $warning;
        }
    }
    return '';
}

// A numeric equivalence check accepts a raw decimal and discards trailing
// zeroes. It cannot enforce a printed representation, an explanation or
// writing the unit. Apply the rule to the shared prompt plus this part only.
function stemStudioBareNumberAllowed(string $text): bool {
    $text=stemStudioFieldDirections($text);
    if (stemStudioFractionDirection($text)) return false;
    if (!in_array(stemStudioUnitInstruction($text,$remaining,false),['','bare'],true)) return false;
    $format=stemStudioPrintedRequirements($remaining);
    unset($format['printedUnit']);
    if ($format || preg_match('/\bin\h+(?:SI|metric|appropriate|correct|proper|standard)\h+units?\b|\b(?:tolerance|uncertainty|margin of error|accept\h+(?:answers?\h+)?within)\b|±/iu',$text)) return false;
    return !stemStudioNumberNeedsNotation($text) && !stemStudioRequestsWork($text) && !stemStudioRequiresLetter($text) &&
        !preg_match('/\b(?:nearest|round(?:ed|ing)?|approximate(?:ly)?|estimate|decimal\h+places?|scientific\h+notation|explain|justify|proof|prove|steps|reasoning)\b|\b\d+\s*d\.?\s*p\b\.?/iu',$text) &&
        !preg_match('/\bdegree\h+(?:sign|symbol)s?\b|\b(?:write|include|use|enter)\h+(?:the\h+)?°/iu',$remaining);
}

// "Round to the nearest tenth" can ask for a value, while "write one
// decimal place" also constrains its spelling. Accept only a complete
// instruction with one explicit decimal, directly or in a stated reading.
// Never remove a rounding clause to make a different task look numerical.
function stemStudioRoundedValuePlaces(string $prompt,string $answer): ?int {
    if (!stemStudioLosslessNumber($answer)) return null;
    require_once __DIR__.'/worksheetrounding.php';
    if (($places=stemStudioStatedRoundingPlaces($prompt,$answer))!==null) return $places;
    if (str_contains($prompt,'|')) {
        $chart=stemStudioRoundedChart(stemStudioReadingSentences($prompt),$prompt,$answer);
        return $chart['places']??null;
    }
    $text=trim(preg_replace('/\s+/u',' ',str_replace('−','-',$prompt)));
    $number='[+-]?(?:[0-9]{1,9}(?:\.[0-9]{1,16})?|\.[0-9]{1,16})';
    $command='(?:(?:\((?:[a-z]|[0-9]{1,3})\)|(?:[a-z]|[0-9]{1,3})[.)]) )?round ';
    $place=' to (?:the )?nearest (integer|whole number|tenth|hundredth|thousandth)'.
        '(?: only)?[.:]?(?: (?:_{2,}|\[blank\]))?$';
    $literal='(?:complete each part\. )?'.$command.'(?:the (?:number|value) )?('.$number.')';
    $reading='(?:(?:[a-z-]+ ){1,4}(?:reads|shows|reports|displays|records)|'.
        '(?:the |a )?(?:reading|value|number) (?:is|was|equals)) ('.$number.')'.
        '(?: on (?:a|the) scale (?:that starts|starting) at '.$number.')?\. '.
        $command.'(?:the|this) (?:reading|value|number)';
    if (!preg_match('~^'.$literal.$place.'~iD',$text,$m) &&
        (preg_match('/\b(?:no|not|never|if|or|optional(?:ly)?|round|rounding)\b.*\bround\b/iu',$text) ||
        !preg_match('~^'.$reading.$place.'~iD',$text,$m))) return null;
    $places=['integer'=>0,'whole number'=>0,'tenth'=>1,'hundredth'=>2,'thousandth'=>3][strtolower($m[2])];
    return stemStudioRoundedDecimalMatches($m[1],$places,$answer)?$places:null;
}

// This marker is created only on a newly keyed value field and is part
// of the answer seal. An older number or previously signed essay cannot
// acquire permission merely because the current reader knows this format.
function stemStudioRoundedField(array $q,int $index,array $part,string $prompt): bool {
    return is_int($part['sourceRoundPlaces']??null) && stemStudioAuditedValue($q,$index) &&
        ($part['tolerance']??null)==='0' &&
        is_string($part['number']??null) &&
        $part['sourceRoundPlaces']===stemStudioRoundedValuePlaces($prompt,$part['number']);
}

// A printed fill-in is literal by default. Numeric-looking labels, codes,
// leading zeroes and supplied alternatives are not permission to broaden a
// key. Require an explicit number-only direction AND a unit beside this slot.
function stemStudioBlankGrading(array $field,string $shared): string {
    if (($field['type']??null)!=='string' || !is_string($field['prompt']??null) || !empty($field['casesensitive'])) return 'literal';
    $answers=[];
    foreach (['blankanswer','blankalt1','blankalt2'] as $name) {
        $answer=$field[$name]??'';
        if (!is_string($answer)) return 'literal';
        if (trim($answer)!=='') $answers[]=trim($answer);
    }
    $numbers=array_filter($answers,'is_numeric');
    if (!$numbers) return 'literal';
    $text=trim($shared."\n".$field['prompt']);
    $units=stemStudioUnitInstruction($text,$remaining,false);
    $format=stemStudioPrintedRequirements($text);
    if (!empty($format['work']) || stemStudioRequestsWork($text) || in_array($units,['conflict','required'],true) ||
        ($units==='optional' && count($numbers)===count($answers))) return 'written';
    if (preg_grep('/^[+-]?0\d/',$numbers) ||
        preg_match('/\b(?:ID|identifiers?|codes?|serial|PIN|postal|ZIP|leading zero(?:e?s)?|digits? only|exact spelling|verbatim|copy exactly)\b/iu',$text))
        return 'literal';
    if (count($answers)!==1) return 'literal';
    if ($units!=='bare' || !stemStudioLosslessNumber($answers[0]) || !stemStudioBareNumberAllowed($text) ||
        !isset(stemStudioPrintedRequirements($field['prompt'])['printedUnit']) ||
        preg_match('/\b(?:exactly as|notation|decimal places?|significant|digits?|fixed format)\b/iu',$text))
        return 'literal';
    return 'number';
}

// A numeric sample is useful private evidence, even when the printed task
// needs the student to write more than a number. Older saved drafts may
// already have numeric controls. Flag those for review without rewriting
// existing answers, point weights, or a teacher's choice of grading rules.
function stemStudioNumberDirectionsWarning(array $item, string $shared=''): string {
    if (($work=stemStudioFieldWorkWarning($item,$shared))!=='') return $work;
    if (($format=stemStudioResponseFormatWarning($item,$shared))!=='') return $format;
    $multipart=($item['type']??'')==='multipart';
    $warning='';
    foreach ($multipart ? ($item['parts']??[]) : [$item] as $i=>$part) {
        $type=$part['type']??'';
        if ($type==='string') {
            $grading=stemStudioBlankGrading($part,$shared."\n".($multipart?($item['prompt']??''):''));
            if ($grading==='written' || ($grading==='number' && $shared==='')) {
                $warning=_('This field checks exact text. Review the numeric answer, units and required work before approving.');
            }
            continue;
        }
        if (!in_array($type,['number','essay'],true) || !is_numeric($part[$type==='number'?'number':'referenceKey']??null) ||
            !empty($part['units']) || !empty($part['sigfigs']) || !empty($part['rubric'])) continue;
        $text=$shared."\n".stemStudioFieldGradingPrompt($item,$i);
        $units=stemStudioUnitInstruction($text,$remaining,false);
        if ($units==='conflict') return _('The unit instructions conflict. Clarify whether students should include units before approving.');
        // A historical whole-answer check could accept a bare value even
        // when the worksheet required a particular format or explanation.
        if ($type==='number' && isset($item['answerCheck'],$item['answerSeal'])) {
            if ($item['answerCheck']==='fields' && stemStudioRoundedField($item,$i,$part,$text)) continue;
            $format=stemStudioPrintedRequirements($text);
            if (array_key_exists('sourceRoundPlaces',$part) ||
                array_intersect_key($format,array_flip(['significantFigures','decimalPlaces','notation','work'])) ||
                preg_match('/\bround\b[^.?!\r\n]{0,45}\bto (?:the )?nearest\b/iu',$text))
                return _('A number field grades only the value. Check the requested precision, notation or written work before approving.');
        }
        if (!in_array($units,['optional','required'],true) && !stemStudioRequestsWork($text)) continue;
        if ($type==='number') {
            $warning=_('A number field grades only the value and rejects units. Check the directions and grading before approving.');
        } elseif ($warning==='') {
            $warning=$units==='optional' ? _('Units are optional. Accept written answers with or without units.') :
                _('Check the teacher reference for the required units or work. A number alone may be incomplete.');
        }
    }
    return $warning;
}

// A writer may omit the zero before a decimal point or use a printed sign.
// Only use this for a new audited value. Do not relax the saved-number
// grammar or strip precision, extra leading zeroes, units or explanations.
function stemStudioWriterDecimal(string $value,string $text): string {
    if (!preg_match('/^([+−-]?)(0|[1-9][0-9]{0,8})?(\.[0-9]{1,8})$/uD',$value,$m) ||
        preg_match('/\b(?:ID|identifiers?|codes?|serial|PIN|postal|ZIP|digits?|verbatim|spelling|exact format|copy exactly|leading|trailing|padding|plus|minus|signs?|signed|charges?)\b|[±⁺⁻]/iu',$text)) return $value;
    $number=(in_array($m[1],['-','−'],true)?'-':'').($m[2]===''?'0':$m[2]).$m[3];
    return stemStudioLosslessNumber($number) && stemStudioExactDecimal($value)===stemStudioExactDecimal($number) ? $number : $value;
}

function stemStudioKeyedPart(array $part,string $kind,string $type,string $answer,array $q,?int $index=null): array {
    $text=stemStudioFieldDirections($index===null?$q['prompt']."\n".$part['prompt']:stemStudioFieldGradingPrompt($q,$index));
    if (!in_array($kind,['written','drawing'],true) && !stemStudioRequestsWork($text) &&
        !stemStudioRequiresLetter($text) && !preg_match('/\b(?:explain|justify|proof|prove|steps|reasoning)\b/iu',$text)) {
        if (in_array($type,['number','essay'],true) && $kind!=='label' && count($q['parts']??[])<=8) {
            $fresh=$kind==='value' && stemStudioAuditedValue($q,$index??0) &&
                !isset($q['qid']) && empty($q['approved']) && !isset($q['answerCheck']) && !isset($q['answerSeal']);
            if ($fresh && ($symbol=stemStudioRequestedSymbol($text))!==null &&
                ($value=stemStudioSymbolNumber($answer,$symbol))!==null) {
                if ($type==='number') $value=stemStudioWriterDecimal($value,$text);
                if (!stemStudioLosslessNumber($value)) {
                    $part['referenceKey']=$answer;
                    return $part;
                }
                $part['type']='number';
                $part['units']=$symbol;
                $part['exactUnit']=true;
                $part['number']=$value;
                $part['tolerance']='0';
                return $part;
            }
            if ($fresh && $type==='number' && !stemStudioLosslessNumber($answer) && stemStudioBareNumberAllowed($text))
                $answer=stemStudioWriterDecimal($answer,$text);
            // The writer returns a written key for a unit or precision
            // requirement. Preserve prose, including worked solutions.
            if (!stemStudioLosslessNumber($answer) || ($type==='essay' && (!$fresh || stemStudioBareNumberAllowed($text)))) {
                $part['referenceKey']=$answer;
                return $part;
            }
            if (!stemStudioBareNumberAllowed($text)) {
                $places=$fresh ? stemStudioRoundedValuePlaces($text,$answer) : null;
                if ($places===null) {
                    $part['referenceKey']=$answer;
                    return $part;
                }
                $part['sourceRoundPlaces']=$places;
            }
            $part['type']='number';
            $part['number']=$answer;
            $part['tolerance']='0';
            return $part;
        }
        if ($kind==='label' && $index!==null && ($part['type']??null)==='essay' &&
            isset(stemStudioUnorderedAngleSlots($q)[$index])) {
            $part['referenceKey']=$answer;
            return $part;
        }
        if ($type==='label' && $kind==='label' && !stemStudioFractionDirection($text) &&
            in_array(stemStudioUnitInstruction($text,$remaining),['','bare'],true) &&
            empty(stemStudioPrintedRequirements($remaining)['supplyUnits']) &&
            preg_match('/^\p{L}[\p{L}\p{M} \x27’-]{0,79}$/uD',$answer) &&
            !preg_match('/\b(?:or|and|either|possibly|unknown|varies|unclear|ambiguous)\b/iu',$answer)) {
            $prompt=stemStudioWorksheetLabelPrompt($part['prompt']);
            if (mb_strlen($prompt)<=2000 && substr_count(stemStudioWorksheetLiteralText($prompt),'___')===1) {
                $part['type']='string';
                $part['prompt']=$prompt;
                $part['blankanswer']=$answer;
                $part['blankalt1']=$part['blankalt2']='';
                stemStudioImportedChemicalBlank($part,$q['prompt']);
                stemStudioSetLabelCase($part,$q['prompt'],$q['parts']??[]);
                if (($other=stemStudioTriangleShortName($q,$index??0,$part))!==null) $part['blankalt1']=$other;
                return $part;
            }
        }
    }
    $part['referenceKey']=$answer;
    return $part;
}

// A one-blank inventory row follows the same type and placement rules as a
// multipart row. Do not turn a request for prose, a name or a drawing into a
// numeric grade because the provider returned a number.
function stemStudioApplySingleResponse(array &$item,string $type,string $answer): void {
    $field=$item['responseLayout']['fields'][0]??null;
    if (($item['type']??null)!=='essay' || !empty($item['approved']) || !is_array($field) ||
        count($item['responseLayout']['fields'])!==1 || !stemStudioFieldAnswer($answer) ||
        array_intersect(array_keys($item),['qid','variants','rubric','parts','pin','figure','tableCells','sigfigs','tolerance'])) return;
    $kind=$field['kind']??'written';
    $source=['prompt'=>$item['prompt'],'type'=>'essay'];
    $part=stemStudioKeyedPart($source,$kind,$type,trim($answer),['prompt'=>'']+$item);
    unset($item['answerCheck'],$item['answerSeal']);
    $item=$part+$item;
    if ($item['type']==='essay' && !empty($field['box'])) {
        stemStudioHoldResponseLayout($item,_('Check this written response and its answer space in the figure.'));
    } else {
        stemStudioPlaceResponseFields($item);
    }
    stemStudioUpdateVerification($item);
}

// Never overwrite a supplied key. Unexpected IDs reject the entire response;
// a duplicate invalidates that field even when both values happen to agree.
function stemStudioApplyFieldKeys(array &$q,array $key,array $requested): void {
    if (($key['type']??null)!=='multipart' || ($key['answer']??null)!=='' ||
        !is_array($key['fields']??null) || !array_is_list($key['fields']) ||
        count($key['fields'])>2*count($requested)) return;
    $valid=array_column($requested,'kind','field');
    $byId=[];
    foreach ($key['fields'] as $entry) {
        $id=$entry['field']??null;
        if (!is_array($entry) || !is_int($id) || !isset($valid[$id]) || array_diff(array_keys($entry),['field','type','answer'])) return;
        $byId[$id]=array_key_exists($id,$byId)?null:$entry;
    }
    $changed=[];
    foreach (stemStudioPendingFields($q) as $field) {
        $id=$field['field'];
        $entry=$byId[$id]??null;
        if (!in_array($entry['type']??null,['number','label','essay'],true) ||
            !stemStudioFieldAnswer($entry['answer']??null)) continue;
        $part=$q['parts'][$id-1];
        $next=stemStudioKeyedPart($part,$valid[$id],$entry['type'],trim($entry['answer']),$q,$id-1);
        // Do not downgrade an oversized diagram to an unrenderable mixture
        // of labels and prose. Keep this address empty for the next pass.
        if ($part['type']==='string' && ($next['blankanswer']??'')==='') {
            // Keep a fuller written answer beside the card, for the teacher
            // to read if no plain name ever arrives for this label.
            if ($entry['type']==='essay') $q['writerDrafts'][$id-1]=trim($entry['answer']);
            continue;
        }
        unset($q['writerDrafts'][$id-1]);
        if (empty($q['writerDrafts'])) unset($q['writerDrafts']);
        $q['parts'][$id-1]=$next;
        $changed[]=$id-1;
    }
    if (!$changed) return;
    // Only now are the case-distinct keys of this writer batch all visible.
    foreach ($changed as $i) stemStudioSetLabelCase($q['parts'][$i],$q['prompt'],$q['parts']);
    unset($q['answerCheck'],$q['answerSeal']);
    if (!stemStudioPendingFields($q)) stemStudioPlaceResponseFields($q);
    stemStudioUpdateVerification($q);
}

// One prompt per parent, one image per distinct figure. Retry batches receive
// fresh lists of *missing* fields. No supplied answer appears in the request.
function stemStudioKeyRequest(array $item,int $index): array {
    $entry=['index'=>$index,'label'=>$item['title']??'','prompt'=>$item['prompt'],
        'parts'=>array_column($item['parts']??[],'prompt'),'figureRequired'=>isset($item['diagram'])];
    $fields=stemStudioPendingFields($item);
    if ($fields) $entry['requestedFields']=$fields;
    if ($owner=stemStudioResponseOwner($item)) $entry['figureOwner']=$owner;
    if ($item['type']==='essay') {
        $plan=stemStudioFieldRequests($item);
        if (($plan[0]['kind']??'')==='cell') {
            $entry['prompt']=stemStudioSourceResponseTable($item['prompt'])['requestPrompt']??$item['prompt'];
            $entry['tableBlanks']=count($plan);
            $entry['cellOrder']=array_map(static fn($f)=>[$f['row'],$f['column']],$plan);
        } elseif (isset($item['responseLayout']['fields'][0]) && count($item['responseLayout']['fields'])===1) {
            $entry['response']=$plan[0];
        }
    }
    // stemStudioKeyImages attaches the actual student figure. Raw geometry
    // can include invisible node names, unused points and private metadata.
    return $entry;
}
