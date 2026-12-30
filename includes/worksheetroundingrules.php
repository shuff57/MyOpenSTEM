<?php
// A rounding rule the worksheet states for one answer of an imported card.
// When the key has more digits than the rule asks for, the correctly rounded
// value is accepted beside the key, as one more exact value and never as a
// margin. Anything Studio cannot settle holds the card for the teacher. The
// compiler, the approval panel and the hold all read the same decision.

const STEM_STUDIO_ROUNDING_UNITS=['millimet(?:er|re)s?|mm'=>'mm','centimet(?:er|re)s?|cm'=>'cm',
    'kilomet(?:er|re)s?|km'=>'km','met(?:er|re)s?|m'=>'m','milligrams?|mg'=>'mg','kilograms?|kg'=>'kg',
    'grams?|g'=>'g','millilit(?:er|re)s?|ml'=>'ml','lit(?:er|re)s?|l'=>'l','seconds?|s'=>'s','minutes?|min'=>'min',
    'hours?|h'=>'h','inch(?:es)?|in'=>'in','foot|feet|ft'=>'ft','yards?|yd'=>'yd','miles?|mi'=>'mi',
    'pounds?|lb'=>'lb'];

// Lowercase with one spelling of "decimal places" and "significant figures".
function stemStudioRoundingText(string $text): string {
    $text=mb_strtolower(str_replace(['’','−'],["'",'-'],$text));
    $text=preg_replace('/[ \t\x{a0}]+/u',' ',$text)??'';
    $text=preg_replace('/(?<![a-z])d\.\h?p\.|(?<=\d)\h?dp\b|(?<![a-z])d\.\h?p\b/u',' decimal places',$text);
    $text=preg_replace('/(?<![a-z])s\.\h?f\.|(?<=\d)\h?sf\b|(?<![a-z])s\.\h?f\b|\bsig(?:\.|nificant)?\h?fig(?:ure)?s?\b\.?(?=\h*[a-z0-9(,)]|\h*$)|'.
        '\bsig(?:\.|nificant)?\h?fig(?:ure)?s?\b|\bsig\.\h?digits?\b/u',' significant figures',$text);
    $words=['one'=>1,'two'=>2,'three'=>3,'four'=>4,'five'=>5,'six'=>6];
    $text=preg_replace_callback('/\b(one|two|three|four|five|six)(?=[ -](?:decimal|significant|(?:digits?|places?) after))/u',
        static fn($m)=>(string)$words[$m[1]],$text);
    $text=preg_replace('/(?<=\d)-(?=decimal|significant)/u',' ',$text);
    $text=preg_replace('/\bround to the (ten[ -]thousandth|thousandth|hundredth|tenth)s? place\b/u',
        'round to the nearest $1',$text);
    $text=preg_replace('/(?<!\d\.)\b(\d{1,2}) (?:decimals\b|decimal digits?\b|(?:digits?|places?) after (?:the )?decimal(?: point)?)/u',
        '$1 decimal places',$text);
    return trim(preg_replace('/ {2,}/',' ',$text)??'');
}

function stemStudioRoundingPattern(): string {
    $units=implode('|',array_keys(STEM_STUDIO_ROUNDING_UNITS));
    return '(?:(?:the )?nearest (?<word>whole[ -]number|integer|whole|ten[ -]thousandth|tenth|hundredth|thousandth|'.
        'thousand|hundred|ten|unit|cent|dollar|degree|percent|'.$units.')\b(?![ -]?thousand)|'.
        '(?<n>\d{1,2}) (?<kind>decimal places?|significant (?:figures?|digits?)))';
}

function stemStudioRoundingMentioned(string $text): bool {
    return (bool)preg_match('/\bround(?:ed|ing)?(?: off)? (?:your|the|each|all|these|every|final|to|it|them|answers?)\b|'.
        '\bround(?:ing|ed)\b|\bdecimal places?\b|\bsignificant (?:figures?|digits?)\b|'.
        preg_replace('/\?<(?:word|n|kind)>/','?:',stemStudioRoundingPattern()).'/u',$text);
}

// ['places'=>n] or ['figures'=>n] with a label, or null when the words name
// a unit the answer is not measured in.
function stemStudioRoundingTarget(array $m,string $unit): ?array {
    if (($m['n']??'')!=='') {
        $n=(int)$m['n'];
        if (str_starts_with($m['kind'],'decimal'))
            return $n<=10?['places'=>$n,'label'=>sprintf($n===1?_('%d decimal place'):_('%d decimal places'),$n)]:null;
        return $n>=1 && $n<=12?['figures'=>$n,'label'=>sprintf($n===1?_('%d significant figure'):_('%d significant figures'),$n)]:null;
    }
    $word=str_replace('-',' ',$m['word']??'');
    $places=['whole number'=>0,'integer'=>0,'whole'=>0,'unit'=>0,'ten'=>-1,'hundred'=>-2,'thousand'=>-3,'tenth'=>1,
        'hundredth'=>2,'thousandth'=>3,'ten thousandth'=>4,'dollar'=>0,'degree'=>0,'percent'=>0,
        'cent'=>preg_match('/^(?:¢|cents?)$/iu',$unit)?0:2][$word]??null;
    if ($places===null) {
        $unit=mb_strtolower(trim($unit));
        foreach (STEM_STUDIO_ROUNDING_UNITS as $names=>$symbol)
            if (preg_match('/^(?:'.$names.')$/u',$word) && preg_match('/^(?:'.$names.')$/u',$unit)) $places=0;
    }
    return $places===null?null:['places'=>$places,'label'=>sprintf(_('the nearest %s'),$word)];
}

// Rounding the atomic weight a student starts from says nothing about how the
// answer is rounded.
const STEM_STUDIO_ROUNDED_GIVEN='/\bround (?:each |the |its |the element\'s )?(?:standard )?atomic '.
    '(?:mass(?:es)?|weights?) to the nearest whole number to estimate\b[^.?!\n]*/u';

// Reads one piece of text. $scope says how far a sentence can reach: 'own'
// is the answer's own prompt, 'heading' a column or row heading and 'shared'
// the directions over several answers. Only the listed wordings count.
// Returns null when rounding is not mentioned, ['unclear'=>true] when it is
// mentioned in any other way, or the one rule every mention agrees on.
function stemStudioRoundingRead(string $text,string $scope,string $unit): ?array {
    $text=preg_replace(STEM_STUDIO_ROUNDED_GIVEN,'',stemStudioRoundingText($text))??'';
    if (!stemStudioRoundingMentioned($text)) return null;
    // Every rounding the words name, to see whether any could change a key.
    $named=[];
    if (preg_match_all('/'.stemStudioRoundingPattern().'/u',$text,$all,PREG_SET_ORDER))
        foreach ($all as $match) $named[]=stemStudioRoundingTarget($match,$unit);
    $unclear=['unclear'=>true,'named'=>in_array(null,$named,true)?[]:$named];
    // Directions that name a part, or letter their own parts, are not general.
    if ($scope==='shared' && preg_match('/\b(?:part|question)s? \(?(?:[a-z]|\d+)\b|(?<!numbers? )\bonly\b|(?:^|\R) ?\(?[a-h][).] /u',
        preg_replace('/\bnumbers? only\b/u','',$text))) return $unclear;
    $target=stemStudioRoundingPattern();
    $answers='(?: (?:your|the|each|all|every|these|it|them)(?: of (?:your|the))?(?: final)?)?(?: (?:answers?|results?|values?))?';
    $when='(?: (?:where|if|when) (?:necessary|needed|appropriate|possible))?';
    $forms=[
        '/^\(?(?:please )?(?:and )?(?:round(?: off)?|give|write|state|express|report|leave|record|find|solve|calculate|use)'.
            $answers.'(?: each)?(?: (?:correct|rounded(?: off)?))?,?(?: (?:to|with|correct to|in))? '.$target.$when.'\)?$/u',
        '/^\(?(?:all )?(?:your )?(?:final )?(?:answers?|results?) (?:should|must|are to|need to) be '.
            '(?:given |rounded(?: off)? |written |stated |expressed )?(?:correct )?(?:to |with |in )?'.$target.$when.'\)?$/u',
        '/^\(?(?:(?:final )?answers? )?(?:correct |rounded(?: off)? |accurate )?(?:to )?'.$target.$when.'\)?$/u',
    ];
    $rule=null;
    foreach (preg_split('/(?<=[.!?;])(?!\d) ?|\R+/u',$text) as $sentence) {
        if (!stemStudioRoundingMentioned($sentence)) continue;
        $sentence=preg_replace('/_{2,}|\[blank\]/u',' ',$sentence);
        $sentence=trim(preg_replace('/ {2,}/',' ',$sentence)," .!?;:=");
        $found=null;
        foreach ($forms as $form) if (preg_match($form,$sentence,$m)) { $found=$m; break; }
        if ($found===null && $scope!=='shared') {
            $body=preg_replace('/ (?:where|if|when) (?:necessary|needed|appropriate|possible)\b/u','',$sentence);
            // "(to the nearest tenth)" or ", 2 decimal places" after this answer.
            // "(to the nearest tenth)" or ", 2 decimal places" after this answer.
            $tail=preg_match('/\((?:(?:correct|rounded|accurate|answer) )?(?:to )?'.$target.'\)$/u',$body,$m,
                PREG_OFFSET_CAPTURE) ||
                preg_match('/(?:,| correct| accurate|, rounded(?: off)?|, correct| rounded)? to '.$target.'$/u',$body,$m,
                PREG_OFFSET_CAPTURE);
            if ($tail) {
                $before=trim(substr($body,0,$m[0][1])," ,:=");
                // A request, or a short name for the answer. A sentence that
                // states a given value says how that value was rounded.
                $start=$scope==='heading' || str_starts_with($m[0][0],'(') ||
                    preg_match('/^(?:(?:using|use|assume|assuming|take|taking|given)\b[^,]{0,60}, )?'.
                        '(?:find|calculate|compute|determine|work out|what|how|solve|evaluate|give|write|state|measure|convert|use|using)\b/u',$before) ||
                    (preg_match('/^(?:\(?[a-h][).] )?(?:[a-z]+(?: [a-z]+){0,3})?$/u',$before) &&
                        !preg_match('/\b(?:is|are|was|were|has|have|measured|measures)\b/u',$before));
                if ($start && !preg_match('/\b(?:round\w*|before|first|then|intermediate|each step|after|while|without|unless|not|never|estimat\w*|check|show|explain)\b|n\'t\b/u',$before))
                    $found=array_map(static fn($group)=>$group[0],$m);
            } elseif (preg_match('/^to '.$target.', (?:what|how|find|calculate|determine)\b/u',$body,$m)) $found=$m;
        }
        if ($found===null || preg_match_all('/'.preg_replace('/\?<(?:word|n|kind)>/','?:',$target).'/u',$sentence)!==1)
            return $unclear;
        $next=stemStudioRoundingTarget($found,$unit);
        if ($next===null || ($rule!==null && $rule!==$next)) return $unclear;
        $rule=$next;
    }
    return $rule??$unclear;
}

// The answer's own words decide when they mention rounding. Otherwise only
// directions that speak of every answer apply.
function stemStudioRoundingInstruction(string $own,string $shared,string $unit='',string $heading=''): ?array {
    return stemStudioRoundingRead($own,'own',$unit) ?? stemStudioRoundingRead($heading,'heading',$unit) ??
        stemStudioRoundingRead($shared,'shared',$unit);
}

// Rounds the written digits of a decimal key. 'same': the key already has
// this rounding. 'coarse': it has too few digits to tell. 'tie': it sits
// exactly halfway, so its true value could round either way. $exact is a
// value known completely, which cannot be too coarse.
function stemStudioRoundDecimal(string $key,array $rule,bool $exact=false): array {
    $text=str_replace([',','−'],['','-'],trim($key));
    if (!preg_match('/^([+-]?)(\d*)(?:\.(\d*))?(?:[eE]([+-]?\d{1,3}))?$/D',$text,$m) || $m[2].($m[3]??'')==='')
        return ['state'=>'unsupported'];
    $sign=$m[1]==='-'?'-':'';
    $digits=$m[2].($m[3]??'');
    $point=strlen($m[2])+(int)($m[4]??0);
    if (strlen($digits)>40) return ['state'=>'unsupported'];
    $lead=strlen($digits)-strlen(ltrim($digits,'0'));
    if (ltrim($digits,'0')==='') return ['state'=>'same'];
    if (isset($rule['figures'])) {
        $significant=substr($digits,$lead);
        if (!str_contains($text,'.') && !isset($m[4])) $significant=rtrim($significant,'0');
        if (strlen($significant)<$rule['figures']) return ['state'=>$exact?'same':'coarse'];
        $keep=$lead+$rule['figures'];
    } else {
        if (!$exact && $rule['places']>=0 && strlen($digits)-$point<$rule['places']) return ['state'=>'coarse'];
        $keep=$point+$rule['places'];
    }
    if ($keep>=strlen($digits)) return ['state'=>'same'];
    $drop=$keep<0?str_repeat('0',-$keep).$digits:substr($digits,$keep);
    if (trim($drop,'0')==='') return ['state'=>'same'];
    if (preg_match('/^50*$/D',$drop)) return ['state'=>'tie'];
    $kept=$keep>0?substr($digits,0,$keep):'';
    if ($drop[0]>='5') {
        $i=strlen($kept)-1;
        for (;$i>=0 && $kept[$i]==='9';--$i) $kept[$i]='0';
        if ($i<0) $kept='1'.$kept;
        else $kept[$i]=(string)((int)$kept[$i]+1);
    }
    if (ltrim($kept,'0')==='') return ['state'=>'zero'];
    // The last kept digit stands at this power of ten.
    $shown=null;
    $power=$point-max(0,$keep);
    if (abs($power)>15) {
        $kept=ltrim($kept,'0');
        $exponent=$power+strlen($kept)-1;
        $value=$kept[0].(strlen($kept)>1?'.'.substr($kept,1):'').'e'.$exponent;
    } elseif ($power>=0) $value=ltrim($kept,'0').str_repeat('0',$power);
    else {
        $kept=str_pad($kept,1-$power,'0',STR_PAD_LEFT);
        $shown=substr($kept,0,$power).'.'.substr($kept,$power);
        $shown=preg_replace('/^0+(?=\d)/','',$shown);
        if ($shown[0]==='.') $shown='0'.$shown;
        $value=rtrim(rtrim($shown,'0'),'.');
    }
    // 'shown' keeps the zeros a person would write, as in 12.50.
    return ['state'=>'accept','value'=>$sign.$value,'shown'=>$sign.($shown??$value)];
}

// Fixed wording, so an earlier notice can be found and replaced after an edit.
function stemStudioRoundingReasons(): array {
    return [
        'coarse'=>_('The worksheet asks for rounding, but the key has too few digits to round safely. Only the key is accepted. Check the key.'),
        'tie'=>_('The key is exactly halfway for the rounding the worksheet asks for, so it could round either way. Only the key is accepted. Enter more digits or the rounded value.'),
        'unclear'=>_('The worksheet mentions rounding, but Studio cannot tell how it applies to this answer. Only the key is accepted. Check the key, or state the rounding beside this answer.'),
        'given'=>_('The question already prints this key and asks for rounding. Only the key is accepted. Check that the key is the rounded result.'),
        'zero'=>_('Rounding this key as the worksheet asks gives zero. Only the key is accepted. Check the rounding directions.'),
        'tolerance'=>_('The tolerance and the rounding rule for this answer disagree. Only the tolerance is used. Check which one applies.'),
        'unsupported'=>_('Studio cannot add the rounded value to this kind of answer. Only the key is accepted. Check the key.'),
    ];
}

// $printed is the text in front of the student and $tolerance the margin that
// already applies. Returns null when nothing changes.
function stemStudioRoundingDecision(string $key,?array $rule,string $printed,string $tolerance,bool $exact=false): ?array {
    if ($rule===null) return null;
    $hold=static fn(string $why)=>['state'=>'hold','why'=>$why,'reason'=>stemStudioRoundingReasons()[$why]];
    if (isset($rule['unclear'])) {
        // A short whole number, such as a count, has nothing to round away.
        $count=(bool)preg_match('/^[+\-−]?\d{1,2}$/uD',trim($key));
        if (!($rule['named']??[])) return $count?null:$hold('unclear');
        // A key with exactly a rounding that is named has nothing to round.
        // A coarser one is held whatever the wording.
        foreach ($rule['named'] as $named) {
            $state=stemStudioRoundDecimal($key,$named,$exact)['state'];
            if ($state==='same' || ($state==='coarse' && $count)) continue;
            return $hold($state==='coarse'?'coarse':'unclear');
        }
        return null;
    }
    $rounded=stemStudioRoundDecimal($key,$rule,$exact);
    if ($rounded['state']==='same') return null;
    if ($rounded['state']!=='accept') return $hold($rounded['state']);
    if (is_numeric($tolerance) && (float)$tolerance!=0.0)
        return abs((float)str_replace(',','',$key)-(float)$rounded['value'])<=(float)$tolerance+1e-12?null:$hold('tolerance');
    $number=preg_quote(ltrim(str_replace('−','-',trim($key)),'+-'),'/');
    if (preg_match('/(?<![\d.])'.$number.'(?!\d|\.\d)/',str_replace('−','-',$printed))) return $hold('given');
    $shown=$rounded['shown'];
    if (str_contains($key,',')) $shown=preg_replace_callback('/^-?\d+/',
        static fn($m)=>preg_replace('/\B(?=(\d{3})+$)/',',',$m[0]),$shown);
    return ['state'=>'accept','value'=>$rounded['value'],'shown'=>$shown,'label'=>$rule['label']];
}

// A number and whatever follows it, as ['3.33','cm',' ',''] or
// ['12.346','','','$'].
function stemStudioRoundingSplit(string $key): ?array {
    return preg_match('/^([$€£]\h?)?([+\-−]?(?:\d{1,3}(?:,\d{3})+|\d*)(?:\.\d+)?(?:[eE][+-]?\d+)?)(?<=\d)(\h*)(\D.*)?$/uD',
        trim($key),$m) ? [$m[2],trim($m[4]??''),$m[3],$m[1]] : null;
}

// Whether the text after a number is a unit of measure, and not more of the
// answer as in "33/4", "12:30" or "3.4 × 10^5".
function stemStudioRoundingUnit(string $text): bool {
    require_once __DIR__.'/worksheetresponseplan.php';
    require_once __DIR__.'/worksheetprintedunit.php';
    return $text==='' || preg_match('~^(?:'.stemStudioUnitSymbols().')$~uD',$text)===1 ||
        stemStudioUnitSpellings($text)!==[];
}

// The value of an expression key without variables, to twelve digits.
function stemStudioRoundingConstant(string $expression): ?string {
    $bare=preg_replace('/sqrt|root|abs|arcsin|arccos|arctan|sin|cos|tan|log|ln|exp|pi|e(?![a-z])/i','',$expression);
    if ($bare===null || preg_match('/\pL|_/u',$bare)) return null;
    require_once __DIR__.'/worksheetexpressionexact.php';
    $parsed=parseMathQuiet(numfuncPrepForEval(normalizemathunicode($expression),[]),'x');
    if ($parsed===false) return null;
    $value=$parsed->evaluateQuiet(['x'=>0]);
    if (!is_numeric($value) || !is_finite((float)$value)) return null;
    return sprintf('%.12G',(float)$value);
}

// One decision for each answer box of an imported card, by box number. Each
// entry is null or ['state'=>'accept'|'hold', 'key'=>, ...].
function stemStudioRoundingAnswers(array $item): array {
    if (empty($item['worksheetImport']) || !empty($item['variants']) || !empty($item['linePractice']) ||
        !empty($item['numericPractice'])) return [];
    $prompt=is_string($item['prompt']??null)?$item['prompt']:'';
    if (($item['type']??null)==='table') return stemStudioRoundingCells($item,$prompt);
    $multi=($item['type']??null)==='multipart';
    $rows=$multi?($item['parts']??[]):[$item];
    if (!is_array($rows)) return [];
    $out=[];
    foreach ($rows as $i=>$part) {
        if (!is_array($part)) continue;
        $type=$part['type']??($item['type']??null);
        if (!in_array($type,['number','numfunc','string'],true)) continue;
        $own=is_string($part['prompt']??null)?$part['prompt']:'';
        $shared=$multi?$prompt:'';
        if (!stemStudioRoundingMentioned(stemStudioRoundingText($own."\n".$shared))) continue;
        $key=$part[['number'=>'number','numfunc'=>'expression','string'=>'blankanswer'][$type]]??null;
        if (!is_scalar($key) || ($key=trim((string)$key))==='' || (string)($part['sigfigs']??'')!=='') continue;
        $suffix=$prefix='';
        $exact=$more=false;
        $number=$key;
        $unit=(string)($part['units']??'');
        if ($type==='numfunc') {
            if (($number=stemStudioRoundingConstant($key))===null) continue;
            // A decimal typed as the key is as rounded as any other decimal.
            if (preg_match('/^[+-]?\d*\.\d+$/D',$key)) $number=$key;
            else $exact=true;
        } elseif ($type==='string') {
            if (!($split=stemStudioRoundingSplit($key))) continue;
            [$number,$unit,$gap,$prefix]=$split;
            $suffix=$unit===''?'':$gap.$unit;
            $more=!stemStudioRoundingUnit($unit);
            if ($unit==='') $unit=trim($prefix);
        }
        if ($unit==='' && preg_match('~(?:_{2,}|\[blank\])\h*(\pL{1,12}\b|°)~u',$own,$found)) $unit=$found[1];
        if ($unit==='' && preg_match('~ Enter the number in ([a-z/]+)\.$~u',$own,$found)) $unit=$found[1];
        require_once __DIR__.'/worksheetprecision.php';
        $tolerance=$type==='string'?'0':(string)stemStudioImportTolerance($item,$part,$multi);
        // Directions that only say what to type are not an instruction here.
        $rule=stemStudioRoundingInstruction($own,$shared,$unit);
        if (!$multi && $type==='number' && $unit==='' && ($item['worksheetImport']??null)===true) {
            require_once __DIR__.'/worksheetconversions.php';
            if (!empty(stemStudioRoundedPercentKey(preg_replace('/\s+/u',' ',trim($own)))['percent']))
                $rule=['places'=>1,'label'=>_('nearest tenth of a percent')];
        }
        $decision=stemStudioRoundingDecision($number,$rule,
            $own."\n".$shared,$tolerance,$exact);
        if ($decision===null) continue;
        if ($more || ($decision['state']==='accept' && (array_key_exists('bestOf',$item) ||
            ($type==='string' && isset($part['quantityAnswer']) &&
                !in_array($part['quantityAnswer'],['measure','duration','angle'],true)))))
            $decision=['state'=>'hold','why'=>'unsupported','reason'=>stemStudioRoundingReasons()['unsupported']];
        $out[$i]=$decision+['key'=>$key,'suffix'=>$suffix,'prefix'=>$prefix,'kind'=>$type];
    }
    return $out;
}

// Table cells: the heading belongs to its own column, the directions to all.
// Cells are read as the compiler grades them, so only a number box or a short
// typed answer can gain a value. A teacher's or suggested rule stands.
function stemStudioRoundingCells(array $item,string $directions): array {
    $rows=$item['table']['rows']??null;
    if (!is_array($rows)) return [];
    $printed=$directions;
    foreach ($rows as $row) if (is_array($row)) $printed.="\n".implode("\n",array_filter($row,'is_string'));
    if (!stemStudioRoundingMentioned(stemStudioRoundingText($printed))) return [];
    require_once __DIR__.'/worksheettable.php';
    // A table that cannot be compiled reports its own problem.
    try { $cells=stemStudioTableAnswerCells($item); }
    catch (InvalidArgumentException $e) { return []; }
    $out=[];
    foreach ($cells as $i=>$cell) {
        if (isset($cell['grading']) || !empty($cell['options'])) continue;
        $row=$rows[$cell['row']];
        $header=is_string($cell['header'])?$cell['header']:'';
        $label=is_string($row[0]??null)?$row[0]:'';
        if (!stemStudioRoundingMentioned(stemStudioRoundingText($directions."\n".$header."\n".$label))) continue;
        $kind=stemStudioTableCellKind($cell);
        if (!in_array($kind['kind'],['number','text'],true) || !($split=stemStudioRoundingSplit($cell['answer']))) continue;
        [$number,$unit,$gap,$prefix]=$split;
        $suffix=$unit===''?'':$gap.$unit;
        // A number box compares numbers only, whatever is printed beside it.
        $more=$kind['kind']==='text' && !stemStudioRoundingUnit($unit);
        if ($unit==='') $unit=trim($prefix);
        if ($unit==='' && preg_match('~(?:\(|\[|\bin )\h*(\pL{1,12}|°)\h*(?:\)|\]|$)~u',$header,$found)) $unit=$found[1];
        $decision=stemStudioRoundingDecision($number,
            stemStudioRoundingInstruction('',$directions,$unit,$header."\n".$label),
            $directions."\n".implode("\n",array_filter($row,'is_string')),'0');
        if ($decision===null) continue;
        if ($more) $decision=['state'=>'hold','why'=>'unsupported','reason'=>stemStudioRoundingReasons()['unsupported']];
        $out[$i]=$decision+['key'=>$cell['answer'],'suffix'=>$suffix,'prefix'=>$prefix,'kind'=>'cell',
            'row'=>$cell['row'],'column'=>$cell['col']+1];
    }
    return $out;
}

// The reasons a card waits for the teacher, each naming its box.
function stemStudioRoundingHold(array $item): string {
    $notes=[];
    foreach (stemStudioRoundingAnswers($item) as $i=>$decision) {
        if ($decision['state']!=='hold') continue;
        $where=($item['type']??null)==='multipart'?sprintf(_('Part %d. '),$i+1):
            (($item['type']??null)==='table'?sprintf(_('Row %1$d, column %2$d. '),$decision['row'],$decision['column']):'');
        $notes[]=$where.$decision['reason'];
    }
    return implode(' ',$notes);
}

// Keeps the card's notice in step with its current key and directions.
function stemStudioRoundingNotice(array &$item): void {
    $old=is_string($item['sourceWarning']??null)?$item['sourceWarning']:'';
    $text=$old;
    foreach (stemStudioRoundingReasons() as $reason)
        $text=preg_replace('/(?:\bPart \d+\. |\bRow \d+, column \d+\. )?'.preg_quote($reason,'/').'/u','',$text)??$text;
    $text=trim(preg_replace('/ {2,}/',' ',$text)??$text);
    $text=trim($text.' '.stemStudioRoundingHold($item));
    if ($text===trim($old)) return;
    if ($text==='') unset($item['sourceWarning']);
    else $item['sourceWarning']=$text;
}

// The condition that holds while a key stands as it was built. A key edited in
// the question editor then takes nothing added for the old one.
function stemStudioKeyUnchanged(string $control,string $index): ?string {
    $name='$answer'.$index;
    if (!preg_match_all('/^'.preg_quote($name,'/').' = (.+)$/m',$control,$lines)) return null;
    $value=null;
    foreach ($lines[1] as $line) {
        // An added wording replaces the key it was written for.
        if (preg_match('/^("(?:[^"\\\\]|\\\\.)*") if \('.preg_quote($name,'/').' === (.*)\)$/',$line,$m)) {
            if ($m[2]===$value) $value=$m[1];
        } elseif (str_contains($line,' if (')) continue;
        elseif (str_starts_with($line,$name.' . ')) $value.=' . '.substr($line,strlen($name.' . '));
        else $value=$line;
    }
    return $value===null?null:$name.' === '.$value;
}

// Adds the rounded value to the finished control code, as one more exact key.
function stemStudioRoundingRules(array $item,array &$compiled): void {
    $loaded=str_contains($compiled['control'],'loadlibrary("stemstudioquantity")');
    $multi=($compiled['type']??'')==='multipart';
    foreach (stemStudioRoundingAnswers($item) as $i=>$decision) {
        if ($decision['state']!=='accept') continue;
        $index=$multi?"[$i]":'';
        $name=preg_quote($index,'/');
        $given='getstuans($stuanswers,$thisq'.($multi?",$i":'').')';
        // A word box compares the writing, unit and all. A number box keeps
        // its unit in a separate rule or format.
        $words=(bool)preg_match('/^\$strflags'.$name.' = /m',$compiled['control']);
        $other=$words?$decision['prefix'].$decision['value'].$decision['suffix']:$decision['value'];
        $written=$decision['prefix'].$decision['value'].$decision['suffix'];
        $part=($item['type']??null)==='multipart'?$item['parts'][$i]:$item;
        $control=&$compiled['control'];
        $same=stemStudioKeyUnchanged($control,$index);
        $and=$same===null?'':$same.' && ';
        $when=$same===null?'':' if ('.$same.')';
        // Printed units are part of the same list of keys in that rule.
        $control=preg_replace_callback('/(\bstemstudiowithunit\(getstuans\(\$stuanswers,\$thisq'.($multi?",$i(?:,0)?":'(?:,0)?').
            '\),")((?:[^"\\\\]|\\\\.)*)(")/',
            static fn($m)=>$m[1].$m[2].' or '.$decision['value'].$m[3],$control);
        if (preg_match('/^\$overridescore'.$name.' = stemstudiowrittenquantity\('.preg_quote($given,'/').',(.*)\)$/m',$control,$m)) {
            $arguments=preg_replace('/^"(?:[^"\\\\]|\\\\.)*"/',quoteQuickQuestionString($written),$m[1]);
            $control.="\n".'if ('.$and.'stemstudiowrittenquantity('.$given.','.$arguments.')) {'."\n".
                '    $overridescore'.$index.' = 1'."\n".'}';
        } elseif (preg_match('/^\$overridescore'.$name.' = stemstudioquantityscore\('.preg_quote($given,'/').
            ',"(?:[^"\\\\]|\\\\.)*",(.*)\)$/m',$control,$m)) {
            $control.="\n".'if ('.$and.'stemstudioquantityscore('.$given.','.quoteQuickQuestionString($other).','.$m[1].')) {'."\n".
                '    $overridescore'.$index.' = 1'."\n".'}';
        } elseif (preg_match('/^(\$answer'.$name.' = )("(?:[^"\\\\]|\\\\.)*"|\'(?:[^\'\\\\]|\\\\.)*\'|[^\n]+)$/m',$control,$m)) {
            if (!preg_match('/^\$showanswer'.$name.' = /m',$control))
                $control.="\n".'$showanswer'.$index.' = '.($decision['kind']==='numfunc'?$m[2]:'$answer'.$index);
            if ($decision['kind']==='numfunc') {
                $literal=substr($m[2],0,-1).' or '.$other.substr($m[2],-1);
                $control=str_replace([$m[1].$m[2],$given.','.$m[2].','],[$m[1].$literal,$given.','.$literal.','],$control);
                // A form rule compares writing, which a rounded value cannot match.
                continue;
            }
            $units=trim((string)($part['units']??''));
            if ($units!=='') $control.="\n".'$answer'.$index.' = $answer'.$index.' . '.
                quoteQuickQuestionString(' or '.$other.' '.$units).$when;
            elseif (preg_match('/^\$answerformat'.$name.' = "[^"\n]*studioform=/m',$control)) {
                // The number forms read one key, so choose the one typed.
                if (!$loaded) $control.="\n".'loadlibrary("stemstudioquantity")';
                $loaded=true;
                $control.="\n".'$answer'.$index.' = stemstudioroundedkey('.$given.',$answer'.$index.','.
                    quoteQuickQuestionString($other).')'.$when;
            } elseif (preg_match('/^\$strflags'.$name.' = /m',$control)) {
                $shown=$decision['prefix'].$decision['shown'].$decision['suffix'];
                $control.="\n".'$answer'.$index.' = $answer'.$index.' . '.
                    quoteQuickQuestionString(' *or* '.$other.($shown===$other?'':' *or* '.$shown)).$when;
            } else $control.="\n".'$answer'.$index.' = $answer'.$index.' . '.quoteQuickQuestionString(' or '.$other).$when;
        }
        unset($control);
    }
}

// An element may be answered with its name and symbol together, such as
// "Xenon (Xe)", when the key is either one of them.
function stemStudioElementPairRules(array $item,array &$compiled): void {
    require_once __DIR__.'/worksheetisotope.php';
    $type=$item['type']??null;
    $boxes=[];
    if ($type==='string') $boxes['']=['',$item['blankanswer']??null,(string)($item['prompt']??'')];
    elseif ($type==='multipart') {
        foreach ($item['parts']??[] as $i=>$part) if (($part['type']??null)==='string')
            $boxes["[$i]"]=[",$i",$part['blankanswer']??null,($item['prompt']??'')."\n".($part['prompt']??'')];
    } elseif ($type==='table') {
        require_once __DIR__.'/worksheettable.php';
        foreach (stemStudioTableAnswerCells($item) as $i=>$cell) if (!$cell['options'])
            $boxes["[$i]"]=[",$i,0",$cell['answer'],($item['prompt']??'')."\n".$cell['header']."\n".
                implode("\n",array_filter($item['table']['rows'][0]??[],'is_string'))];
    }
    $control=&$compiled['control'];
    foreach ($boxes as $index=>[$slot,$key,$words]) {
        $key=is_string($key)?trim($key):'';
        if (!($element=$key===''?null:stemStudioLetteredElement($key))) continue;
        $words.="\n".(is_string($item['title']??null)?$item['title']:'');
        // "He" is a word and Mercury is a planet, so the question has to be about elements.
        if ($key!==$element['symbol'] && strcasecmp($key,$element['name'])!==0) continue;
        if (!preg_match('/\b(?:elements?|atoms?|atomic|protons?|periodic|chemical|chemistry|symbols?|isotopes?|'.
            'ions?|noble gas)\b/iu',$words)) continue;
        // A unit's or a variable's letter is not an element. "Unit 5" is a heading.
        if (preg_match('/\b(?:units?|variables?)\b(?!\h*\d)/iu',$words) &&
            !preg_match('/\b(?:elements?|atoms?|periodic)\b/iu',$words)) continue;
        if (preg_match('/\b(?:only the (?:symbol|name)|(?:symbol|name) only)\b/iu',$words) ||
            ($same=stemStudioKeyUnchanged($control,$index))===null) continue;
        if (!str_contains($control,'loadlibrary("stemstudioquantity")'))
            $control.="\n".'loadlibrary("stemstudioquantity")';
        $control.="\n".'if ('.$same.' && stemstudioelementpair(getstuans($stuanswers,$thisq'.$slot.'),'.
            quoteQuickQuestionString($element['name']).','.quoteQuickQuestionString($element['symbol']).')) {'."\n".
            '    $overridescore'.$index.' = 1'."\n".'}';
    }
}

// A margin the teacher may turn on for a key that states no rounding. The
// setting is saved beside the key as
//   roundMatch: {key, places?: n, also?: [values]}
// and counts only while the key is unchanged and the box still qualifies.
// 'places' accepts any number that rounds to the key at its last decimal
// place. 'also' accepts the listed values and nothing near them.

// Rounds a written decimal half away from zero.
function stemStudioHalfUp(string $number,int $places): ?string {
    if (!preg_match('/^(-?)(\d{0,12})(?:\.(\d*))?$/D',str_replace([',','−','+'],['','-',''],trim($number)),$m) ||
        $m[2].($m[3]??'')==='' || $places<0 || $places>8 || strlen(ltrim($m[2],'0'))+$places+1>18) return null;
    $scaled=(int)($m[2].substr(str_pad($m[3]??'',$places+1,'0'),0,$places+1));
    $digits=str_pad((string)intdiv($scaled+5,10),$places+1,'0',STR_PAD_LEFT);
    $value=$places?substr($digits,0,-$places).'.'.substr($digits,-$places):$digits;
    return (trim($digits,'0')===''?'':$m[1]).$value;
}

// Whether the whole response is one number, with a unit from $units or none,
// that the margin accepts.
function stemStudioMarginMatch($response,int $places,string $rounded,array $also,array $units,bool $required): bool {
    if (!is_string($response)) return false;
    $text=trim(str_replace('−','-',$response));
    if (!preg_match('/^([+-]?(?:\d{1,3}(?:,\d{3})+|\d*)(?:\.\d*)?)(?<=[\d.])\h*(\D.*)?$/uD',$text,$m) ||
        !preg_match('/\d/',$m[1])) return false;
    $unit=trim($m[2]??'');
    if ($unit===''?$required:!in_array($unit,$units,true)) return false;
    $number=str_replace([',','+'],'',$m[1]);
    if ($rounded!=='' && stemStudioHalfUp($number,$places)===$rounded) return true;
    $plain=static fn(string $v)=>preg_replace(['/^(-?)0+(?=\d)/','/(\.\d*?)0+$/','/\.$/','/^(-?)\./'],
        ['$1','$1','','${1}0.'],$v);
    foreach ($also as $value) if ($plain($number)===$plain($value)) return true;
    return false;
}

// The text around one box: its own words, what is shared and what is printed
// beside it.
function stemStudioMarginRefused(string $key,string $own,string $shared,string $subject): bool {
    $all=$own."\n".$shared."\n".$subject;
    if (stemStudioRoundingMentioned(stemStudioRoundingText($all))) return true;
    if (preg_match('/±|[$€£¢]|\b(?:exact(?:ly)?|unrounded|toleran\w*|uncertaint\w*|fractions?|simplif\w*|simplest|'.
        'in terms of|radical|surd|dollars?|cents?|costs?|prices?|money|paid|pay|wages?|salary|budget|profit|'.
        'ids?|identifiers?|codes?|serial numbers?|versions?)\b/iu',$all)) return true;
    require_once __DIR__.'/worksheetprecision.php';
    $subject=trim($own."\n".$subject);
    // A value taken off a scale is read, not calculated.
    if (stemStudioReadsScale($shared,$subject) || (!stemStudioDerivedQuantity($subject) && preg_match(
        '/\b(?:graph|grid|ruler|number line|thermometer|meniscus|graduated|protractor|gauge|dial|coordinates?|'.
        'plotted|tick marks?|read(?:ing)?s?)\b/iu',$all))) return true;
    // A key the worksheet already prints was copied, not worked out.
    $number=preg_quote(ltrim(str_replace('−','-',$key),'+-'),'/');
    return (bool)preg_match('/(?<![\d.])'.$number.'(?!\d|\.\d)/',str_replace('−','-',$all));
}

// Whether the card's own picture is a scale or graph the value is read from.
function stemStudioMarginReadsFigure(array $item,string $words): bool {
    foreach (['diagram','figure'] as $name) {
        $figure=$item[$name]??null;
        if (!is_array($figure)) continue;
        $source=(string)($figure['source']??'').' '.(string)($figure['id']??'');
        if (preg_match('/thermometer|cylinder-scale|graduated|ruler|burette|gauge|protractor|caliper|balance|grid|graph|plot/i',$source))
            return true;
        $raw=$figure['params']['diagram']??null;
        $drawing=is_string($raw)?json_decode($raw,true):null;
        if (!empty($drawing['scales'])) return true;
        // A picture and a request for what it shows.
        if (preg_match('/\b(?:temperature|reading|level|shown|indicated|displayed|liquid)\b/iu',$words)) return true;
    }
    return false;
}

// The choices for one box, or null. $key is the number to round and
// $printed the numbers the worksheet gives for it.
function stemStudioMarginChoices(string $key,string $type,string $own,string $shared,string $subject): ?array {
    $choices=[];
    $number=str_replace('−','-',trim($key));
    if ($type==='numfunc' && !preg_match('/^[+-]?\d*\.\d+$/D',$number)) {
        // The value is known, so only its own correct roundings are added.
        $value=stemStudioRoundingConstant($key);
        if ($value===null || !is_numeric($value) || abs((float)$value)>=1e9 ||
            abs((float)$value-round((float)$value))<1e-9) return null;
        if (stemStudioMarginRefused($key,$own,$shared,$subject)) return null;
        $full=sprintf('%.12F',(float)$value);
        $places=2;
        while ($places<6 && strlen(ltrim(str_replace(['-','.'],'',stemStudioHalfUp($full,$places)??''),'0'))<2) ++$places;
        $also=[];
        foreach ([$places,$places+1,$places+2] as $n) {
            $rounded=stemStudioHalfUp($full,$n);
            if ($rounded!==null && abs((float)$rounded-(float)$value)>1e-10*max(1,abs((float)$value))) $also[]=$rounded;
        }
        return $also?['also'=>$also]:null;
    }
    $number=str_replace(',','',ltrim($number,'+'));
    if (!preg_match('/^-?\d{0,9}\.(\d{1,8})$/D',$number,$m) || abs((float)$number-round((float)$number))<1e-12) return null;
    if (stemStudioMarginRefused($key,$own,$shared,$subject)) return null;
    require_once __DIR__.'/worksheetprecision.php';
    // The printed numbers already give this value exactly.
    if (stemStudioKeyPrecision($number,stemStudioPrintedNumbers($own."\n".$subject),[],
        stemStudioPrintedNumbers($shared),$own."\n".$shared,$own."\n".$subject)==='exact') return null;
    $places=strlen($m[1]);
    $choices['places']=$places;
    if ($places>=3) {
        $coarse=stemStudioHalfUp($number,$places-1);
        // Never zero, or so few figures that it is a different answer.
        if ($coarse!==null && (float)$coarse!=(float)$number && strlen(ltrim(str_replace(['-','.'],'',$coarse),'0'))>=3)
            $choices['also']=[$coarse];
    }
    return $choices;
}

// Every box of an imported card that may take a margin, by box number:
// ['key','type','choices','match'=>the saved setting that applies or null].
function stemStudioMarginBoxes(array $item): array {
    if (empty($item['worksheetImport']) || array_key_exists('bestOf',$item) || !empty($item['variants']) ||
        !empty($item['linePractice']) || !empty($item['numericPractice'])) return [];
    $prompt=is_string($item['prompt']??null)?$item['prompt']:'';
    $rows=[];
    if (($item['type']??null)==='table') {
        $table=$item['table']['rows']??null;
        if (!is_array($table)) return [];
        require_once __DIR__.'/worksheettable.php';
        try { $cells=stemStudioTableAnswerCells($item); }
        catch (InvalidArgumentException $e) { return []; }
        foreach ($cells as $i=>$cell) {
            if (isset($cell['grading']) || !empty($cell['options'])) continue;
            $kind=stemStudioTableCellKind($cell);
            if ($kind['kind']!=='number') continue;
            $row=$table[$cell['row']];
            $rows[$i]=['key'=>$cell['answer'],'value'=>$kind['value'],'type'=>'number','own'=>'',
                'shared'=>$prompt,'subject'=>$cell['header']."\n".implode("\n",array_filter($row,'is_string')),
                'saved'=>$row[$cell['col']]['roundMatch']??null];
        }
    } else {
        $multi=($item['type']??null)==='multipart';
        $parts=$multi?($item['parts']??[]):[$item];
        if (!is_array($parts)) return [];
        foreach ($parts as $i=>$part) {
            if (!is_array($part)) continue;
            $type=$part['type']??($item['type']??null);
            if (!in_array($type,['number','numfunc'],true) || (string)($part['sigfigs']??'')!=='' ||
                !empty($part['variants'])) continue;
            $key=$part[$type==='number'?'number':'expression']??null;
            if (!is_scalar($key) || ($key=trim((string)$key))==='') continue;
            require_once __DIR__.'/worksheetprecision.php';
            // A tolerance of 0 is what the import writes for an exact key.
            $tolerance=stemStudioImportTolerance($item,$part,$multi);
            if (!is_numeric($tolerance) || (float)$tolerance!=0.0) continue;
            $rows[$i]=['key'=>$key,'value'=>$key,'type'=>$type,
                'own'=>is_string($part['prompt']??null)?$part['prompt']:'','shared'=>$multi?$prompt:'',
                'subject'=>'','unit'=>trim((string)($part['units']??'')),'saved'=>$part['roundMatch']??null];
        }
    }
    $out=[];
    if (!$rows) return $out;
    require_once __DIR__.'/worksheetchartreadings.php';
    // Values looked up in a printed table are copied, not calculated.
    $readings=stemStudioChartReadings($item);
    foreach ($rows as $i=>$box) {
        if (isset($readings[$i]) || stemStudioMarginReadsFigure($item,$box['own']."\n".$box['shared']."\n".$box['subject']))
            continue;
        $choices=stemStudioMarginChoices($box['value'],$box['type'],$box['own'],$box['shared'],$box['subject']);
        if ($choices===null) continue;
        $saved=is_array($box['saved'])?$box['saved']:[];
        $match=[];
        if (($saved['key']??null)===$box['key']) {
            if (isset($choices['places']) && ($saved['places']??null)===$choices['places'])
                $match['places']=$choices['places'];
            $also=array_values(array_intersect($choices['also']??[],is_array($saved['also']??null)?$saved['also']:[]));
            if ($also) $match['also']=$also;
        }
        $out[$i]=['key'=>$box['key'],'value'=>str_replace([',','−','+'],['','-',''],$box['value']),
            'type'=>$box['type'],'choices'=>$choices,'match'=>$match?['key'=>$box['key']]+$match:null,
            'unit'=>$box['unit']??''];
    }
    return $out;
}

// What the approval card says about one box: each choice, what it would newly
// accept and what stays wrong. 'examples' are tried against the real scorer.
function stemStudioMarginOffer(array $box): array {
    $key=$box['key'];
    $match=$box['match']??[];
    $choices=$examples=$rules=[];
    $list=static fn(array $values)=>count($values)<2?implode('',$values):
        sprintf(_('%1$s and %2$s'),implode(', ',array_slice($values,0,-1)),end($values));
    $tail=$box['unit']!==''?' '.sprintf(_('Each still needs the unit %s.'),$box['unit']):'';
    if (isset($box['choices']['places'])) {
        $places=$box['choices']['places'];
        $rounded=stemStudioHalfUp($box['value'],$places);
        $sign=$rounded[0]==='-'?'-':'';
        $n=(int)str_replace(['-','.'],'',$rounded);
        $write=static function (int $value,int $at) use ($sign): string {
            $digits=str_pad((string)$value,$at+1,'0',STR_PAD_LEFT);
            return ($value?$sign:'').($at?substr($digits,0,-$at).'.'.substr($digits,-$at):$digits);
        };
        [$from,$to,$inside]=[$write($n*10-5,$places+1),$write($n*10+5,$places+1),$write($n*10+3,$places+1)];
        $near=[$write($n-1,$places),$write($n+1,$places),$to];
        $range=sprintf(_('%1$s up to, but not including, %2$s'),$from,$to);
        $on=isset($match['places']);
        $choices[]=['set'=>['places'=>$places],'on'=>$on,
            'button'=>sprintf(_('Also accept answers that round to %1$s (such as %2$s)'),$rounded,$inside),
            'text'=>sprintf($on?_('Accepted too: %1$s. Still wrong: %2$s.'):_('Newly accepted: %1$s. Still wrong: %2$s.'),
                $range,$list($near)).$tail];
        if ($on) $rules[]=sprintf(_('Answers that round to %1$s also count: %2$s.'),$rounded,$range);
        array_push($examples,$inside,$from,...$near);
    }
    if (isset($box['choices']['also'])) {
        $also=$box['choices']['also'];
        $first=$also[0];
        $point=strpos($first,'.');
        $at=$point===false?0:strlen($first)-$point-1;
        // Neighbours that are not on the list.
        if (isset($box['choices']['places'])) {
            $fine=$box['choices']['places'];
            $near=[number_format((float)$box['value']+10**-$fine,$fine,'.',''),
                number_format((float)$first+4*10**-$fine,$fine,'.','')];
        } else $near=[number_format((float)$first,$at-1,'.',''),number_format((float)$first+4*10**-($at+1),$at+1,'.','')];
        $near=array_values(array_filter(array_unique($near),static fn($v)=>!stemStudioMarginMatch($v,0,'',$also,[],false) &&
            (float)$v!=(float)$box['value']));
        $on=isset($match['also']);
        $shown=$list($also);
        $choices[]=['set'=>['also'=>$also],'on'=>$on,'button'=>sprintf(_('Also accept %s'),$shown),
            'text'=>sprintf($on?_('Accepted too: exactly %1$s. Still wrong: %2$s.'):
                _('Newly accepted: exactly %1$s. Still wrong: %2$s.'),$shown,$list($near)).$tail];
        if ($on) $rules[]=count($also)>1?sprintf(_('%s also count.'),$shown):sprintf(_('%s also counts.'),$shown);
        array_push($examples,...$also,...$near);
    }
    return ['key'=>$key,'choices'=>$choices,'rules'=>$rules,'examples'=>$examples,
        'summary'=>$match?sprintf(_('A margin is on for the key %s.'),$key):sprintf(_('Only %s counts.'),$key)];
}

// Removes a setting whose key has changed or whose box no longer qualifies.
function stemStudioMarginClean(array &$item): void {
    $found=array_key_exists('roundMatch',$item);
    foreach (is_array($item['parts']??null)?$item['parts']:[] as $part)
        $found=$found || (is_array($part) && array_key_exists('roundMatch',$part));
    foreach (is_array($item['table']['rows']??null)?$item['table']['rows']:[] as $row)
        foreach (is_array($row)?$row:[] as $cell) $found=$found || (is_array($cell) && array_key_exists('roundMatch',$cell));
    if (!$found) return;
    $boxes=stemStudioMarginBoxes($item);
    $keep=static function (array &$holder,?int $i) use ($boxes): void {
        if (!array_key_exists('roundMatch',$holder)) return;
        $match=$i===null?null:($boxes[$i]['match']??null);
        if ($match===null) unset($holder['roundMatch']);
        elseif ($holder['roundMatch']!=$match) $holder['roundMatch']=$match;
    };
    $type=$item['type']??null;
    $keep($item,$type==='multipart' || $type==='table'?null:0);
    if (isset($item['parts']) && is_array($item['parts'])) foreach ($item['parts'] as $i=>&$part)
        if (is_array($part)) $keep($part,$type==='multipart'?$i:null);
    unset($part);
    if (isset($item['table']['rows']) && is_array($item['table']['rows'])) {
        $i=-1;
        foreach ($item['table']['rows'] as $r=>&$row) {
            if (!$r || !is_array($row)) continue;
            foreach ($row as &$cell) if (is_array($cell)) $keep($cell,$type==='table'?++$i:null);
            unset($cell);
        }
        unset($row);
    }
}

// Adds the margin the teacher turned on to the finished control code.
function stemStudioMarginRules(array $item,array &$compiled): void {
    $multi=($compiled['type']??'')==='multipart';
    $loaded=str_contains($compiled['control'],'loadlibrary("stemstudioquantity")');
    foreach (stemStudioMarginBoxes($item) as $i=>$box) {
        $match=$box['match'];
        if ($match===null) continue;
        $index=$multi?"[$i]":'';
        $name=preg_quote($index,'/');
        $control=&$compiled['control'];
        $units=[];
        $required=false;
        if (preg_match('/^\$answerformat'.$name.' = "units"$/m',$control)) {
            $part=($item['type']??null)==='multipart'?$item['parts'][$i]:$item;
            $unit=trim((string)($part['units']??''));
            require_once __DIR__.'/worksheetprintedunit.php';
            $units=!empty($part['exactUnit'])?[$unit]:(stemStudioUnitSpellings($unit)?:[$unit]);
            $required=true;
        } elseif (preg_match('/^\$stemunit'.$name.' = "((?:[^"\\\\]|\\\\.)*)"$/m',$control,$m)) {
            $unit=stripcslashes($m[1]);
            require_once __DIR__.'/worksheetprintedunit.php';
            $units=stemStudioUnitSpellings($unit)?:[$unit];
        } elseif (preg_match('/^\$answerformat'.$name.' = "studioform=(?:[^"\n]*;)?angle[;"]/m',$control)) {
            $units=['°','degree','degrees','deg'];
        }
        $places=$match['places']??0;
        $rounded=isset($match['places'])?(stemStudioHalfUp($box['value'],$places)??''):'';
        $list=static fn(array $values)=>'array('.implode(',',array_map('quoteQuickQuestionString',$values)).')';
        if (!$loaded) $control.="\n".'loadlibrary("stemstudioquantity")';
        $loaded=true;
        $same=stemStudioKeyUnchanged($control,$index);
        if ($same===null) continue;
        $control.="\n".'if ('.$same.' && stemstudiomargin(getstuans($stuanswers,$thisq'.($multi?",$i":'').'),'.$places.','.
            quoteQuickQuestionString($rounded).','.$list($match['also']??[]).','.$list($units).','.
            ($required?'true':'false').')) {'."\n".'    $overridescore'.$index.' = 1'."\n".'}';
        unset($control);
    }
}

// Words a student may end with a period or begin with an article.
const STEM_STUDIO_QUANTITY_WORDS=['few','little','lot','bit','number','couple','many','most','more','less','one'];

// Whether one spelling is an ordinary word or name. Symbols, formulas,
// genotypes and anything with capitals inside a word are not.
function stemStudioPlainWord(string $text): bool {
    $words=preg_split('/[ -]/u',$text);
    foreach ($words as $word) if (!preg_match('/^\p{Lu}?\p{Ll}+(?:[\'’]\p{Ll}+)?$|^\p{Ll}[\'’]\p{Lu}?\p{Ll}+$/u',$word))
        return false;
    return mb_strlen(preg_replace('/[^\p{L}]/u','',$text))>=3 &&
        !in_array(mb_strtolower($words[0]),['a','an','the'],true) &&
        !in_array(mb_strtolower($text),STEM_STUDIO_QUANTITY_WORDS,true);
}

// "semi-circle" is "semicircle". Only these words: a hyphen can change others,
// as "un-ionized" is not "unionized".
function stemStudioHyphenKeys(array $accepted): array {
    $both=[];
    foreach ($accepted as $key)
        if (preg_match('/^semi-?(circles?|circular|conductors?|permeable)$/iD',trim($key),$m))
            array_push($both,'semi'.$m[1],'semi-'.$m[1]);
    return $both;
}

// The accepted spellings of one imported word answer that may take a period
// or an article. $heading names what the box asks for.
function stemStudioWordKeys(array $accepted,string $key,string $directions,string $heading=''): array {
    if (!stemStudioPlainWord(trim($key)) ||
        preg_match('/\b(?:articles?|punctuat\w*|abbreviat\w*|spell\w*|translat\w*|grammar\w*)\b/iu',$directions."\n".$heading) ||
        preg_match('/\b(?:symbols?|formulas?|genotypes?|alleles?|units?)\b/iu',$heading)) return [];
    return array_values(array_unique(array_merge(
        array_filter(array_map('trim',$accepted),'stemStudioPlainWord'),stemStudioHyphenKeys($accepted))));
}

// Words that "a" or "an" in front of them would turn into their opposites,
// as "an aerobic" reads like "anaerobic" and "a sexual" like "asexual".
const STEM_STUDIO_NEGATABLE='/^(?:aerob|biotic|sexual|symmetr|typical|cellular|vascular|septic|periodic|hydrous|'.
    'morphous|polar|cyclic|chiral|chromatic|synchron|isotrop|oxic|photic|mitot|nucleat|tonic|phasic|social|moral|theis|'.
    'pathogenic|metabolic|systematic)/u';

function stemStudioWordControl(string $control,string $index,string $response,array $keys): string {
    $same=stemStudioKeyUnchanged($control,$index);
    if ($same===null) return '';
    $articles=!preg_grep(STEM_STUDIO_NEGATABLE,array_map('mb_strtolower',$keys));
    return 'if ('.$same.' && stemstudiowordform('.$response.',array('.
        implode(',',array_map('quoteQuickQuestionString',$keys)).'),'.($articles?'true':'false').')) {'."\n".
        '    $overridescore'.$index.' = 1'."\n".'}';
}

// The same for the blanks of a card or its parts.
function stemStudioWordRules(array $item,array &$compiled): void {
    $multi=($item['type']??null)==='multipart';
    if (($item['type']??null)==='table') return;
    $loaded=str_contains($compiled['control'],'loadlibrary("stemstudioquantity")');
    $prompt=is_string($item['prompt']??null)?$item['prompt']:'';
    foreach ($multi?($item['parts']??[]):[$item] as $i=>$part) {
        if (($part['type']??($item['type']??null))!=='string' || isset($part['quantityAnswer']) ||
            !empty($part['casesensitive']) || !is_string($part['blankanswer']??null)) continue;
        $index=$multi?"[$i]":'';
        if (!preg_match('/^\$strflags'.preg_quote($index,'/').' = "([^"\n]*)"$/m',$compiled['control'],$m) ||
            preg_match('/ignore_case=0/',$m[1])) continue;
        // Figure and space-blind boxes take the hyphen spellings and no more.
        $narrow=isset($item['diagram']) || preg_match('/remove_whitespace|figurelabelwords/',$m[1]);
        $own=is_string($part['prompt']??null)?$part['prompt']:'';
        $accepted=array_filter([$part['blankanswer'],$part['blankalt1']??'',$part['blankalt2']??''],'is_string');
        $keys=$narrow?stemStudioHyphenKeys($accepted):
            stemStudioWordKeys($accepted,$part['blankanswer'],$multi?$prompt."\n".$own:$own);
        if (!$keys) continue;
        if (!$loaded) $compiled['control'].="\n".'loadlibrary("stemstudioquantity")';
        $loaded=true;
        $compiled['control'].="\n".stemStudioWordControl($compiled['control'],$index,
            'getstuans($stuanswers,$thisq'.($multi?",$i":'').')',$keys);
    }
}

// ---- Signs, particle symbols and formula digits. Some other writings of a key
// are the same answer; some bare numbers are not.

function stemStudioIonWords(): string {
    return '/\b(?:electrons?|protons?|neutrons?|ions?|ionic|cations?|anions?|atoms?|nucleus|oxidation|'.
        'elements?|periodic|electric\w*|electrostatic\w*)\b/iu';
}

// The sentence a blank sits in, with the one before when the blank stands alone.
function stemStudioBlankSentence(string $text): string {
    $sentences=preg_split('/(?<=[.?!:])\h+|\R+/u',trim($text),-1,PREG_SPLIT_NO_EMPTY);
    if (!$sentences) return '';
    $at=count($sentences)-1;
    foreach ($sentences as $i=>$sentence) if (preg_match('/_{2,}|\[blank\]/u',$sentence)) { $at=$i; break; }
    $own=trim(preg_replace('/_{2,}|\[blank\]/u','',$sentences[$at]));
    return !preg_match('/\p{L}{3}/u',$own) && $at ? $sentences[$at-1].' '.$sentences[$at] : $sentences[$at];
}

// Whether a question asks for an oxidation number or an ion's charge.
// $card is everything the card says.
function stemStudioSignContext(string $asked,string $card): ?string {
    if (preg_match('/\boxidation\h*(?:numbers?\b|states?\b|no\.|#)/iu',$asked)) return 'oxidation';
    if (preg_match('/\bcharges?\b/iu',$asked) && preg_match(stemStudioIonWords(),$card) &&
        !preg_match('/\b(?:nuclear|effective|magnitude|coulombs?|capacit\w+|how much)\b/iu',$asked)) return 'charge';
    return null;
}

// The same, over everything that directs a box. "a. Na ___" says nothing
// itself, so any sentence of the directions counts.
function stemStudioDirectedContext(string $text,string $card): ?string {
    $found=null;
    foreach (preg_split('/(?<=[.?!:])\h+|\R+/u',$text,-1,PREG_SPLIT_NO_EMPTY) as $sentence) {
        $context=stemStudioSignContext($sentence,$card);
        if ($context==='oxidation') return $context;
        $found=$found??$context;
    }
    return $found;
}

// Whether an unsigned key in this box looks like a charge or oxidation number
// with its sign left off. "Protons ___" names a quantity of its own.
function stemStudioUnsignedContext(array $box,string $card): ?string {
    if ($box['type']==='cell' && preg_match('/\boxidation\b/iu',$box['header'])) return 'oxidation';
    if ($context=stemStudioSignContext($box['asked'],$card)) return $context;
    if (preg_match('/\b(?:protons?|neutrons?|electrons?|nucleons?|mass|atomic|how many|number of|name|symbol|'.
        'formula|shells?|levels?|period)\b/iu',$box['asked'])) return null;
    return stemStudioDirectedContext($box['full'],$card);
}

// Every answer box of an imported card: index, getstuans slot, its keys, what
// it asks, its printed unit words and its grading type.
function stemStudioSignBoxes(array $item): array {
    $type=$item['type']??null;
    $strings=static fn(array $values)=>array_values(array_filter(array_map(
        static fn($v)=>is_string($v)?trim($v):'',$values),'strlen'));
    // "full" adds the shared and earlier directions, for refusals and holds.
    $box=static fn(array $part,string $asked,string $type,string $full)=>['type'=>$type,'asked'=>$asked,'full'=>$full,
        'units'=>is_string($part['units']??null)?$part['units']:'',
        'keys'=>$strings($type==='number'?[$part['number']??'']:
            [$part['blankanswer']??'',$part['blankalt1']??'',$part['blankalt2']??''])];
    $out=[];
    $prompt=is_string($item['prompt']??null)?$item['prompt']:'';
    if ($type==='number' || $type==='string')
        $out['']=['slot'=>'']+$box($item,stemStudioBlankSentence($prompt),$type,$prompt);
    elseif ($type==='multipart') {
        $directions=$prompt;
        foreach ($item['parts']??[] as $i=>$part) {
            $own=$part['type']??null;
            $asks=is_string($part['prompt']??null)?$part['prompt']:'';
            $directions.="\n".$asks;
            if ($own!=='number' && $own!=='string') continue;
            $out["[$i]"]=['slot'=>",$i"]+$box($part,stemStudioBlankSentence($asks),$own,$directions);
        }
    } elseif ($type==='table') {
        require_once __DIR__.'/worksheettable.php';
        foreach (stemStudioTableAnswerCells($item) as $i=>$cell) {
            if ($cell['options']) continue;
            $label=$item['table']['rows'][$cell['row']][0]??'';
            $asked=$cell['header'].' — '.(is_string($label)?$label:'');
            $out["[$i]"]=['slot'=>",$i,0",'type'=>'cell','units'=>'','asked'=>$asked,'full'=>$asked,
                'header'=>(string)$cell['header'],'kind'=>stemStudioTableCellKind($cell)['kind'],
                'keys'=>$strings(array_merge([$cell['answer']],$cell['accept']))];
        }
    }
    return $out;
}

function stemStudioSignCard(array $item): string {
    $card=(is_string($item['title']??null)?$item['title']:'')."\n".(is_string($item['prompt']??null)?$item['prompt']:'');
    foreach ($item['parts']??[] as $part) if (is_string($part['prompt']??null)) $card.="\n".$part['prompt'];
    foreach ($item['table']['rows']??[] as $row) foreach ($row as $value) if (is_string($value)) $card.="\n".$value;
    return $card;
}

// Appends one guarded line. Nothing is added where the key has been edited.
function stemStudioSignLine(array &$compiled,string $index,string $condition,int $score): void {
    if (($same=stemStudioKeyUnchanged($compiled['control'],$index))===null) return;
    if (!str_contains($compiled['control'],'loadlibrary("stemstudioquantity")'))
        $compiled['control'].="\n".'loadlibrary("stemstudioquantity")';
    $compiled['control'].="\n".'if ('.$same.' && '.$condition.') {'."\n".
        '    $overridescore'.$index.' = '.$score."\n".'}';
}

// "-" for "negative" on a charge, "e-" for "electrons", and a formula typed
// with plain or subscript digits. Case and order stay as keyed.
function stemStudioWrittenFormRules(array $item,array &$compiled): void {
    require_once __DIR__.'/worksheettable.php';
    $card=stemStudioSignCard($item);
    foreach (stemStudioSignBoxes($item) as $index=>$box) {
        if ($box['type']==='number' || !$box['keys']) continue;
        $response='getstuans($stuanswers,$thisq'.$box['slot'].')';
        $words=preg_match('/\b(?:in words|write the word|full (?:name|word)|spell\w*)\b/iu',$box['asked']);
        $keys=array_map('mb_strtolower',$box['keys']);
        foreach (['negative'=>'-','positive'=>'+'] as $word=>$sign) {
            if ($words || $keys[0]!==$word || stemStudioSignContext($box['asked'],$card)!=='charge') continue;
            stemStudioSignLine($compiled,$index,'stemstudiosignword('.$response.',"'.$sign.'")',1);
        }
        if (!$words && array_intersect($keys,['electron','electrons']) && preg_match('/\b(?:atoms?|atomic|ions?|ionic|covalent|chemical|chemistry|'.
            'protons?|neutrons?|nucleus|elements?|bonds?|orbitals?|shells?|compounds?|valence)\b/iu',$card))
            stemStudioSignLine($compiled,$index,'stemstudioelectron('.$response.')',1);
        // A table cell lists both digit spellings among its own answers.
        if ($box['type']!=='string') continue;
        $formulas=array_values(array_filter($box['keys'],static function (string $key): bool {
            $plain=stemStudioDigitSpellings($key)[0];
            return preg_match('/\d/',$plain) && preg_match('/[A-Z]/',$plain) &&
                stemStudioFormulaComposition($plain)!==null;
        }));
        // In a charged formula only the listed digit spellings count.
        $neutral=$charged=[];
        foreach ($formulas as $key) {
            $plain=stemStudioDigitSpellings($key)[0];
            if (stemStudioFormulaComposition($plain)['charge']) array_push($charged,$key,$plain);
            else $neutral[]=$key;
        }
        $quoted=static fn(array $keys)=>'array('.implode(',',array_map('quoteQuickQuestionString',$keys)).')';
        if ($formulas) stemStudioSignLine($compiled,$index,'stemstudiosamedigits('.$response.','.
            $quoted($neutral).','.$quoted($charged).')',1);
    }
}

// The two items of a key that writes a pair, where the card asks for one: it
// prints "( , )", or its legend says what each sign means. Order is kept.
function stemStudioPairKey(string $key,string $card): ?array {
    $plain=static fn(string $v)=>strtr($v,['−'=>'-','–'=>'-']);
    $text=trim($plain($key));
    if (preg_match('/^\((.*)\)$/uD',$text,$m)) $text=trim($m[1]);
    if (preg_match('~^([^,/()]{1,30}?)\h*([,/])\h*([^,/()]{1,30})$~uD',$text,$m)) [,$a,$between,$b]=$m;
    elseif (preg_match('/^([+\-N0])\h*([+\-N0])$/D',$text,$m)) [$a,$between,$b]=[$m[1],'',$m[2]];
    else return null;
    preg_match_all('/(?<![\p{L}\p{N}])([+\-−–]|N|0)\h*=\h*\p{L}{2,}/u',$card,$found);
    $legend=array_map($plain,$found[1]);
    if (array_intersect(['+','-'],$legend) && in_array($a,$legend,true) && in_array($b,$legend,true)) return [$a,$b];
    if (!preg_match('/\(\h*_*\h*,\h*_*\h*\)/u',$card)) return null;
    $signs=in_array($a,['+','-','N','0'],true) && in_array($b,['+','-','N','0'],true) && array_intersect(['+','-'],[$a,$b]);
    // "m/s" is one unit, and "1,000" one number.
    return $signs || ($between===',' && !is_numeric($a) && !is_numeric($b)) ? [$a,$b] : null;
}

// "+,+" and "(+, +)" for "+ / +". A case-sensitive box stays so.
function stemStudioPairRules(array $item,array &$compiled): void {
    require_once __DIR__.'/worksheettable.php';
    $card=stemStudioSignCard($item);
    foreach (stemStudioSignBoxes($item) as $index=>$box) {
        if ($box['type']==='number' || !$box['keys'] || !($pair=stemStudioPairKey($box['keys'][0],$card))) continue;
        $exact=preg_match('/^\$strflags'.preg_quote($index,'/').' = "[^"\n]*ignore_case=0/m',$compiled['control']) ||
            !empty($item['casesensitive']) || ($index!=='' && !empty($item['parts'][(int)trim($index,'[]')]['casesensitive']));
        stemStudioSignLine($compiled,$index,'stemstudiopair(getstuans($stuanswers,$thisq'.$box['slot'].'),'.
            implode(',',array_map('quoteQuickQuestionString',$pair)).($exact?',true':',false').')',1);
    }
}

// Runs after every rule that gives credit. A bare number is not "+1" where the
// sign is the point, and a signed number is not a count gained or lost.
function stemStudioSignRules(array $item,array &$compiled): void {
    require_once __DIR__.'/worksheettable.php';
    $card=stemStudioSignCard($item);
    foreach (stemStudioSignBoxes($item) as $index=>$box) {
        if (!$box['keys']) continue;
        $response='getstuans($stuanswers,$thisq'.$box['slot'].')';
        // A table's charge cells already take a charge's spellings.
        if ($box['type']==='cell') {
            $context=$box['kind']!=='charge' || preg_match('/\b(?:nuclear|effective)\b/iu',$box['header'])?null:
                (preg_match('/\boxidation\b/iu',$box['header'])?'oxidation':'charge');
        // The key is signed, so any direction to give a sign is enough.
        } else $context=stemStudioDirectedContext($box['full'],$card);
        // An unsigned spelling the card lists itself is the teacher's choice.
        if ($context && stemStudioChargeOnlyVariants($box['keys'][0])!==null && !preg_grep('/^\d+$/D',$box['keys']))
            stemStudioSignLine($compiled,$index,'!stemstudiosigned('.$response.','.
                ($context==='oxidation'?'true':'false').')',0);
        $stated=implode(' ',array_merge($box['keys'],[$box['units']]));
        if (preg_match('/\b(?:gain(?:s|ed)?|lose[sd]?|lost|loss)\b/iu',$stated)) {
            $electrons=preg_match(stemStudioIonWords(),$box['asked'].' '.$card);
            $loss=preg_match('/\b(?:lose[sd]?|lost|loss)\b/iu',$stated);
            if ($electrons || $loss) stemStudioSignLine($compiled,$index,
                'stemstudiohassign('.$response.','.($electrons?'"+-"':'"+"').',array('.
                implode(',',array_map('quoteQuickQuestionString',$box['keys'])).'))',0);
        }
    }
}

// An oxidation number or ion charge keyed without its sign cannot be told from
// a magnitude. Such a card waits for the teacher.
function stemStudioUnsignedKeyNotice(array $item): string {
    $card=stemStudioSignCard($item);
    foreach (stemStudioSignBoxes($item) as $box) {
        // A bare number listed beside a signed key may be the importer's.
        if (!preg_grep('/^0*[1-9]\d*$/D',$box['keys']) || !stemStudioUnsignedContext($box,$card)) continue;
        return _('An oxidation number or charge is keyed without a sign. Add + or − to the key, or grade it manually.');
    }
    return '';
}
