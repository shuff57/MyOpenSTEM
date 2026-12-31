<?php
require_once __DIR__.'/worksheetresult.php';
require_once __DIR__.'/worksheetanglepairs.php';

// Only a shared, editable question diagram with its original source crop
// can enter the visual choice check. Options themselves remain text.
function stemStudioChoiceDrawing(array $item): bool {
    $diagram=$item['diagram']??null;
    return ($item['type']??null)==='choices' && ($item['worksheetImport']??null)===true &&
        empty($item['approved']) && !isset($item['qid']) && empty($item['missingImage']) &&
        in_array($diagram['source']??null,['geometry-diagram','box-plot'],true) &&
        is_array($diagram['params']??null) && $diagram['params'] &&
        is_string($diagram['id']??null) && preg_match('/^studio-[a-f0-9]{64}$/D',$diagram['id']) &&
        is_string($diagram['originalCrop']['id']??null) &&
        preg_match('/^studio-[a-f0-9]{64}$/D',$diagram['originalCrop']['id']);
}

function stemStudioChoiceDrawingNotice(): string {
    return _('Check the figure and answer choices against the original page.');
}

// A choice needs a complete page-audited crop or a printed plot whose
// marks were checked against that crop. Never accept an edited figure.
function stemStudioPrintedChoiceFigure(array $item): bool {
    return stemStudioPageConfirmed($item) &&
        !array_diff(array_keys($item['sourceCheck']),['version','pageHash']) &&
        stemStudioChoiceFigureLayout($item);
}

// Printed labels for a list of alternatives: A. (a) Ⓐ (1) ①. A bare "1."
// or "1)" is far more often the number of a task, so it is not one.
const STEM_STUDIO_OPTION_LABEL='(?:(?:\([a-z1-9]\)|[a-z][.)])\h+|[Ⓐ-Ⓩⓐ-ⓩ①-⑨]\h*)(?=\S)';

// A two-column scan may leave only a single space at the gutter. Split
// only two complete rows in reading order. Do not guess a column order
// or join wrapped text. The caller checks style, key and shuffle safety.
function stemStudioOptionRows(array $lines): ?array {
    if (count($lines)<3) return null;
    $rows=array_splice($lines,-2);
    foreach ($rows as $row) {
        $cells=preg_split('/\h+(?='.STEM_STUDIO_OPTION_LABEL.')/iu',trim($row));
        if (count($cells)!==2 || !preg_match('/^'.STEM_STUDIO_OPTION_LABEL.'/iu',$cells[0])) return null;
        array_push($lines,...$cells);
    }
    return $lines;
}

// A numbered lesson can have an "Explain and apply" section containing
// both written tasks and a single selection. Keep the heading on the card.
// Only the work check for an explicit one-answer selection can disregard
// that subtitle. Check every other line, including the shared directions.
function stemStudioChoiceWorkText(string $stem): string {
    if (!preg_match('/\RWhich\h+[^.?!\r\n]+\?\h+(?:circle|select|choose)\h+one\h+(?:answer|option)\.$/iuD',$stem))
        return $stem;
    return preg_replace('/^(\d{1,3}(?:\.\d{1,3}){1,2}\h+[\pL\h-]{3,100}\R)'.
        'Explain and apply (?:the|a) (?:model|concept|rule|method)\R(?=(?:Use|Round|Assume)\h)/iu','$1',$stem);
}

// Give one complete closing list of circled or numbered alternatives the
// lettered form that the order and key checks read. The card itself keeps
// its printed text. Any gap, mixture or second list leaves it unchanged.
function stemStudioLetteredOptions(array $lines,?string &$style=null): array {
    $style='letter';
    $position=static function (string $line): ?array {
        if (!preg_match('/^\h*(?:\(([1-9])\)\h+|([Ⓐ-Ⓩⓐ-ⓩ①-⑨])\h*)(\S.*)$/uD',$line,$m)) return null;
        if ($m[1]!=='') return ['digit',(int)$m[1],$m[3]];
        $code=mb_ord($m[2]);
        foreach (['circled digit'=>0x2460,'circled capital'=>0x24B6,'circled small'=>0x24D0] as $style=>$start)
            if ($code>=$start && $code<$start+26) return [$style,$code-$start+1,$m[3]];
        return null;
    };
    // A short list can be printed across a single line.
    $last=end($lines);
    if (is_string($last) && preg_match('/^\h*\(?[aA][.)]\h+\S.*?\h{2,}\(?[bB][.)]\h+\S.*?\h{2,}\(?[cC][.)]\h+\S/u',$last))
        array_splice($lines,-1,1,preg_split('/\h{2,}(?=\(?[b-gB-G][.)]\h+\S)/u',trim($last)));
    if (is_string($last) && ($first=$position($last)) && $first[1]===1) {
        $split=preg_split($first[0]==='digit'?'/\h+(?=\([2-9]\)\h+\S)/u':'/\h+(?=[Ⓐ-Ⓩⓐ-ⓩ②-⑨]\h*\S)/u',trim($last));
        if (count($split)>=3) array_splice($lines,-1,1,$split);
    }
    $tail=[];
    for ($i=count($lines)-1;$i>=0 && ($option=$position($lines[$i]));$i--) array_unshift($tail,$option);
    if (count($tail)<3 || count($tail)>7 || count(array_unique(array_column($tail,0)))!==1 ||
        array_column($tail,1)!==range(1,count($tail))) return $lines;
    $style=$tail[0][0];
    foreach ($tail as $k=>$option) $lines[$i+1+$k]='('.chr(97+$k).') '.$option[2];
    return $lines;
}

// "1 and 3" or "both (1) and (2)" can name printed positions, which are
// lost when the alternatives are shuffled. So can a lone digit.
function stemStudioNumberedReference(string $value,int $count): bool {
    if (preg_match('/(?:^|\h)\([1-9]\)(?=$|[\h,.;])|\b(?:options?|choices?|answers?|statements?)\h+[1-9]\b/iu',$value)) return true;
    $digits=preg_split('/\h*,\h*(?:(?:and|or)\h+)?|\h*&\h*|\h+(?:and|or)\h+/iu',
        preg_replace('/^(?:both|either|only)\h+|\h*,?\h*only$/iuD','',trim($value,". \t")));
    return count($digits)>=2 && !array_filter($digits,static fn($d)=>!preg_match('/^[1-9]$/D',$d) || (int)$d>$count);
}

// The alternatives themselves are drawings. Their positions belong to the
// picture, so a text list beside it must not be shuffled.
function stemStudioPicturedOptions(string $stem): bool {
    return (bool)preg_match('/\bwhich (?:[\pL-]+ ){0,3}(?:graphs?|diagrams?|figures?|cross[- ]sections?|pictures?|drawings?|maps?|models?|'.
        'images?|sketch(?:es)?|curves?|tables?|structures?|formulas?|symbols?) (?:below )?(?:(?:best|correctly|most accurately|accurately) )?'.
        '(?:represents?|shows?|illustrates?|depicts?|models?|describes?|completes?|matches)\b/iu',$stem);
}

// "Which two ...?" can ask for a single printed pair. Every alternative
// must name two things, and the answer must still match one whole option.
// Explicit instructions to select more than one are checked separately.
function stemStudioPairedAlternatives(string $stem,array $values): bool {
    if (count($values)<3 || substr_count($stem,'?')!==1 ||
        !preg_match('/\bwhich\s+two\s+(?!of\b)([\pL-]+[^.?!]*)\?$/iuD',$stem,$m) ||
        preg_match('/\b(?:pairs?|sets?|groups?|choices?|options?|statements?|answers?|responses?|which)\b/iu',$m[1])) return false;
    $seen=[];
    foreach ($values as $value) {
        $pair=preg_split('/\h+and\h+/u',mb_strtolower(preg_replace('/\h+/u',' ',$value)));
        if (count($pair)!==2 || $pair[0]===$pair[1]) return false;
        foreach ($pair as $name)
            if (!preg_match('/^\pL[\pL-]+(?: \pL[\pL-]+){0,3}$/uD',$name) || preg_match('/\b(?:or|and)\b/u',$name)) return false;
        sort($pair,SORT_STRING);
        $key=implode('|',$pair);
        if (isset($seen[$key])) return false;
        $seen[$key]=true;
    }
    return true;
}

// The end of the stem asks for one answer or is a sentence that one of the
// alternatives completes. "Estimate the speed." is a task of its own.
function stemStudioAsksForChoice(string $stem): bool {
    $end=trim(preg_replace('/(?:\s*(?:\[[^\[\]]{3,120}\]|\([^()]{3,120}\))|(?:\R[^\r\n|]*\|[^\r\n]*)+)\s*$/uD','',$stem));
    if (preg_match('/\?$/D',$end)) return true;
    $last=trim(preg_replace('/^.*(?:\R|[?!]\h+|\pL{3,}\.\h+)/su','',$end));
    return !preg_match('/[.!;]$/D',$last) && preg_match_all('/[\pL\pN][^\s]*/u',$last)>=5 &&
        !preg_match('/^(?:find|calculate|compute|solve|evaluate|simplify|estimate|list|order|arrange|write|name|convert|graph|plot|draw|'.
            'sketch|measure|describe|complete|fill|balance|classify|directions?)\b/iu',$last);
}

// The stem has to point at the picture it was printed with. A caption
// alone, or a request to draw on the picture, is not a choice about it.
function stemStudioPictureStem(string $prompt): bool {
    if (preg_match('/(?:^|[.!?:]\h+|\R)\h*(?:draw|sketch|construct|shade|label|trace|complete)\b/iu',$prompt)) return false;
    return (bool)preg_match('/\b(?:histograms?|box plots?|graphs?|(?:pie|bar) charts?|dot plots?|orbital diagrams?|photographs?|'.
        'Lewis (?:structure|diagram)s?|how many more|what proportion|shown|pictured|illustrated|depicted|'.
        'labell?ed|marked|shaded|plotted|graphed|coordinate (?:plane|grid))\b|'.
        '\b(?:above|below)\b(?!\h+(?:the|an?|its|their|zero|freezing|average|normal|sea|ground|[−-]?\d))|'.
        '\b(?:this|these|the|each) (?:[\pL-]+ ){0,2}(?:diagram|figure|picture|image|drawing|illustration|photo|chart|plot|map|table|'.
        'model|circuit|curve|spectrum)s?\b/iu',$prompt);
}

// This only describes the printed layout. A blind solve can use this
// image, but the actual choice conversion still needs the page receipt.
function stemStudioChoiceFigureLayout(array $item): bool {
    $d=$item['diagram']??null;
    $plot=in_array($d['source']??null,['dot-plot','stem-and-leaf'],true) &&
        !array_diff(array_keys($d),['id','alt','source','params','originalCrop']) &&
        is_string($d['id']??null) && preg_match('/^studio-[a-f0-9]{64}$/D',$d['id']) &&
        is_string($d['originalCrop']['id']??null) &&
        preg_match('/^studio-[a-f0-9]{64}$/D',$d['originalCrop']['id']) &&
        ($d['params']['show_answers']??null)===true && is_string($d['params']['data']??null) &&
        !empty($d['params']['data']) && !isset($item['responseLayout']['cropId']);
    // The page reader compared the redrawn figure with its own crop.
    $redrawn=in_array($d['source']??null,['geometry-diagram','box-plot'],true) &&
        !array_diff(array_keys($d),['id','alt','source','params','originalCrop']) &&
        is_array($d['params']??null) && $d['params'] && ($d['params']['show_answers']??true)===true &&
        is_string($d['id']??null) && preg_match('/^studio-[a-f0-9]{64}$/D',$d['id']) &&
        is_string($d['originalCrop']['id']??null) && preg_match('/^studio-[a-f0-9]{64}$/D',$d['originalCrop']['id']) &&
        !isset($item['responseLayout']['cropId']);
    return ($item['worksheetImport']??null)===true && empty($item['approved']) &&
        !array_intersect(array_keys($item),['qid','missingImage','figure','variants','pin']) &&
        empty($item['sourceWarning']) &&
        // pdfObjects only records what a PDF redraw could use.
        ($plot || $redrawn || (is_array($d) && !array_diff(array_keys($d),['id','alt','pdfObjects']) &&
            ($id=stemStudioResponseCropId($item))!==null && ($item['responseLayout']['cropId']??$id)===$id)) &&
        is_string($item['prompt']??null) &&
        stemStudioPictureStem($item['prompt']);
}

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
    // "Or" can list examples in the explanation of a binary claim.
    // Keep the full explanation for checks against both printed choices.
    if (count($parts)===1 && count($options)===2 && !array_diff(['true','false'],array_map('strtolower',$options)) &&
        preg_match('/^(.+)[.!]\h+(?:The|This) statement is (True|False)\.?$/iuD',$report,$m))
        return [$m[1],$m[2]];
    // A counterexample can negate a universal statement immediately
    // before a positive conclusion. Keep the entire argument for the
    // contradiction check, but do not extend "not" across that conclusion.
    if (count($parts)===1 && count($options)>=3 &&
        !array_diff(array_map('strtolower',$options),['always true','sometimes true','never true','false']) &&
        preg_match('/^(.+), (?:so|therefore|thus) (?:it|the statement) is ((?:always|sometimes|never) true|false)\.?$/iuD',$report,$m) &&
        in_array(strtolower($m[2]),array_map('strtolower',$options),true))
        return [$m[1],$m[2]];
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
        '(?:label|option|choice)\h+#?\d+\h+or\h+(?:(?:label|option|choice)\h+)?#?\d+|'.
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
        if (!$key) return false;
        if (preg_match('~\bor\b~iu',$word)) {
            // In a corroborating reason, "With X, ... has no heat or
            // light to ..." describes two absent factors. The either/or
            // guard still applies to the selection, any other "or", and
            // every competing option mentioned anywhere in the report.
            if ($required || !$ordinary || !preg_match('~^(?i:With) '.$name.', [^,;.!?]{2,130}'.
                '\b(?:has|have) no \p{Ll}{3,} or \p{Ll}{3,} to \p{Ll}{3,}\b~u',$word) ||
                preg_match_all('~\bor\b~iu',$word)!==1) return false;
        }
        $selected=$selected || $positive;
    }
    return !$required || $selected;
}

// A reviewer may repeat the noun printed after a numeric blank, e.g.
// "3 × 4 = 12 beads". Strip only that literal suffix. Keep the number,
// calculation and every earlier claim for the usual conflict checks.
function stemStudioCountConclusion(string $report,string $prompt): string {
    if (preg_match_all('/(?:_{2,}|\[blank\])\h+(\pL{3,})\b/u',$prompt,$matches)!==1 ||
        stemStudioFieldUnit($matches[1][0])) return $report;
    $noun=preg_quote($matches[1][0],'/');
    return preg_replace('/(?<=\d)\h+'.$noun.'(?=\.?\s*$)/uD','',$report);
}

// A chemistry reviewer can state that bond dipoles do not cancel and
// then repeat the selected molecule, or contrast it with all the others.
// Require a complete reason. Never discard an intervening selection.
function stemStudioDipoleComparison(string $prompt,array $options,string $answer,string $reason): bool {
    $task=preg_replace('/^(?:[A-Z]{2,}\h+){0,4}(?:PRACTICE|QUIZ|REVIEW)\R\R/u','',trim($prompt));
    if (count($options)<3 || count($options)>4) return false;
    $digits=['₀'=>'0','₁'=>'1','₂'=>'2','₃'=>'3','₄'=>'4','₅'=>'5','₆'=>'6','₇'=>'7','₈'=>'8','₉'=>'9'];
    $rest=[];
    foreach ($options as $v) {
        $plain=strtr($v,$digits);
        if (!preg_match('/^(?:[A-Z][a-z]?[0-9]*){2,}$/D',$plain)) return false;
        if ($v!==$answer) $rest[]=$plain;
    }
    $key=strtr($answer,$digits);
    if (count($rest)!==count($options)-1 || count(array_unique([...$rest,$key]))!==count($options)) return false;
    if (preg_match('/(?:^|\R)Which molecule is polar\?$/iD',$task)) {
        $formula=preg_quote($key,'/');
        return (bool)preg_match('/^'.$formula.' (?:is (?:bent|trigonal pyramidal)|has a (?:bent|trigonal pyramidal) shape'.
            '(?: around [A-Z][a-z]?)?), so (?:its |the )?(?:(?:two|three) )?(?:polar )?(?:[A-Z][a-z]?[-–][A-Z][a-z]? )?'.
            '(?:bond )?dipoles do not cancel, (?:giving|producing) a net dipole:\h*'.$formula.'\.?$/uD',strtr($reason,$digits));
    }
    if (!preg_match('/^Which (?:formula represents a non[- ]?polar molecule|molecule is non[- ]?polar)\?$/iD',$task)) return false;
    if (!preg_match('/^'.preg_quote($key,'/').' is (?:linear|tetrahedral|trigonal planar|octahedral|square planar|symmetric|symmetrical)'.
        '(?: with (?:two|three|four|six) (?:identical|equivalent) bonds)?,? (?:so|and) (?:the |its )?(?:bond )?dipoles cancel\. '.
        '([A-Za-z0-9, ]+?) (?:all |both )?(?:have (?:net |permanent )dipoles|are polar)\.?$/D',strtr($reason,$digits),$match))
        return false;
    $others=preg_split('/,? and |, /',$match[1]);
    sort($others,SORT_STRING);
    sort($rest,SORT_STRING);
    return $others===$rest;
}

// "Work is the product of force and displacement: work" uses another option
// as an ordinary word. The solver already selected this exact option alone.
// The reason must also end with it, with no contrast, doubt or second pick.
function stemStudioReasonEndsWithChoice(string $reason,array $options,string $answer): bool {
    $text=rtrim(stemStudioChoiceWords($reason),'. ');
    if (mb_strlen($answer)<4 || stemStudioChoiceDoubt($text) ||
        preg_match('/\b(?:not|never|no|nor|none|neither|without|cannot|except|unlike|or|some|would|might|could|may|but|although|though|however|'.
            'answers?|choices?|options?|select(?:ed|s)?|correct|right|best|wrong|incorrect|fits?)\b|n[\x27’]t\b/iu',$text)) return false;
    $end='~(?<![\pL\pM\pN_+-])'.preg_quote(rtrim(stemStudioChoiceWords($answer),'. '),'~').'$~iuD';
    $parts=preg_split('/[.:;,]\h+/u',$text);
    $last=preg_replace($end,'',end($parts),1,$found);
    if (!$found) return false;
    $lead='~^(?:(?:so|therefore|thus|hence|then|and|only)\h+)*(?:(?:it|this|that)\h+(?:is|was)\h+)?(?:(?:the|an?)\h+)?';
    foreach ($options as $option) {
        if ($option===$answer) continue;
        $name=preg_quote(rtrim(preg_replace('/^(?:the|an?)\h+/iu','',stemStudioChoiceWords($option)),'. '),'~').'(?![\pL\pM\pN_+-])';
        if (preg_match('~(?<![\pL\pM\pN_+-])'.$name.'~iu',$last)) return false;
        // A clause that opens with another option argues for that option.
        foreach (array_slice($parts,0,-1) as $part) if (preg_match($lead.$name.'~iu',$part)) return false;
    }
    return true;
}

function stemStudioChoiceNeedsReview(array $item,?string $solution,?string $review): bool {
    $answer=trim($item['correct']??'');
    $options=stemStudioChoiceOptions($item);
    if (!$options || $answer==='' || $solution===null || trim($solution)==='') return true;
    if (isset($item['diagram']['originalCrop']['id']) && ($pair=stemStudioPairEvidence($item))) {
        // An estimate is not evidence. An explicit final selection can
        // follow a negative statement about unrelated alternatives.
        if (($pair['answer']??null)!==$answer || !isset($pair['options']) ||
            preg_match('/(?:\b(?:approximately|roughly|about|estimated?|looks? like)|[≈~])\h*\d+(?:\.\d+)?\h*(?:°|degrees?\b)/iu',
                $solution.' '.$review)) return true;
        if ($review!==null && $solution===$answer &&
            preg_match('/^(.+), so (?:only (\pL+) applies|they are (\pL+))\.(?: No other option fits\.)?$/iuD',
                $review,$m) && mb_strtolower($m[2]!==''?$m[2]:$m[3])===$answer)
            $review=$m[1].". Final answer: ".$answer;
    }
    $first=stemStudioChoiceConclusion($solution,$options);
    $second=stemStudioChoiceConclusion($review??'',$options);
    if (!$first || !$second) return true;
    [$work,$claim]=$first;
    [$reason,$checked]=$second;
    // "Which ... cannot be determined?" asks about a limit of the
    // information. A reason ending with that same predicate and the
    // exact selection is a conclusion, not an inability to read the page.
    if ($checked==='' && $solution===$answer && strlen($answer)>3 &&
        preg_match('/\bwhich\b[^?!]*\bcan\h*not be (determined|inferred|obtained)\b/iu',$item['prompt']??'',$asked) &&
        preg_match('/^(.+), (?:so|therefore) (?:'.preg_quote($answer,'/').'|(?:the )?\pL+ \('.
            preg_quote($answer,'/').'\)) can\h*not be '.preg_quote($asked[1],'/').'\.?$/iuD',$reason,$m)) {
        $reason=$m[1];
        $checked=$answer;
    }
    $key=['type'=>'essay','answer'=>$answer,'options'=>$options];
    if (!stemStudioQuantitativeKey($key)) {
        $names=stemStudioChoiceNames($options,$answer);
        // In "do not cancel, giving a net dipole: X", the negation
        // applies to the dipoles. It never rejects the final molecule.
        // Require the exact same formula at both ends of this explanation.
        if (preg_match('/\b(?:giving|producing) a net dipole\h*:/iu',$reason) &&
            ($solution!==$answer || $checked!=='' ||
                !stemStudioDipoleComparison($item['prompt']??'',$options,$answer,$reason))) return true;
        // When a reader explicitly confirms the selected answer, a
        // distractor used only as a distance reference is no second vote.
        if ($solution===$answer && $checked!=='' && stemStudioChoiceTextMatches($checked,$names,true) &&
            !stemStudioChoiceDoubt($reason) && !preg_match('/\b(?:not|never|wrong|incorrect|or)\b/iu',$reason)) {
            foreach ($names as [$name,$selected,$ordinary]) {
                if ($ordinary && !$selected)
                    $reason=preg_replace('~\bfrom the (?:base|top|edge|bottom) of the '.$name.
                        ' to (?:about )?[\d,]+(?:\.\d+)? (?:km|cm|m)\b~u','from the boundary to the stated distance',$reason);
            }
        }
        return !stemStudioChoiceTextMatches($work,$names,$claim==='') ||
            ($claim!=='' && !stemStudioChoiceTextMatches($claim,$names,true)) ||
            (!stemStudioChoiceTextMatches($reason,$names,false) &&
                !($solution===$answer && $checked==='' &&
                    (stemStudioDipoleComparison($item['prompt']??'',$options,$answer,$reason) ||
                        stemStudioReasonEndsWithChoice($reason,$options,$answer)))) ||
            ($checked!=='' && !stemStudioChoiceTextMatches($checked,$names,true));
    }
    $prompt=$item['prompt'];
    $target=stemStudioPrintedUnit($prompt)??stemStudioDestinationUnit($prompt);
    if ($target===null && preg_match('/^\d+$/D',$answer)) {
        $key['type']='number';
        if ($review!==null) $review=stemStudioCountConclusion($review,$prompt);
        // A reference to a numbered label is evidence even if the reviewer
        // never calls it the answer. A different label warrants review.
        if ($review!==null && preg_match('/^(?:the )?label\h+#?(\d+)\b/iu',$review,$label) &&
            stemStudioPrintedChoiceFigure($item) && !preg_grep('/\D/u',$options)) {
            if ($label[1]!==$answer || preg_match('/\b(?:or|not|never|wrong|incorrect)\b/iu',$review)) return true;
            // "Of either sex" describes the subject, not two alternatives.
            // Require the same single label at both ends of the explanation.
            if ($solution===$answer && preg_match('/^Label '.$answer.' (?:points to|marks|identifies|shows) '.
                '[^\d.:;!?\r\n]+: '.$answer.'\.?$/iuD',$review))
                $review=preg_replace('/\bof either sex\b/iu','',$review);
        }
    }
    if (stemStudioChoiceDoubt($solution)) return true;
    if ($review!==null && (stemStudioChoiceDoubt($review) || stemStudioReviewerResultConflict($key,$review,$target,$prompt) ||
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
