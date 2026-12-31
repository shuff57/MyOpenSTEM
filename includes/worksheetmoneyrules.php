<?php
// A number box drops a "$" before grading, so "$5" would pass for a key of 5
// cents, 5 cm, 5% or just 5. A wrong unit is wrong: the dollar sign is taken
// only where the question, the heading or the key is about money.
require_once __DIR__.'/worksheetprintedunit.php';

const STEM_STUDIO_DOLLARS='(?:us )?dollars?\b(?!\h+(?:bills?|coins?|stores?))';
const STEM_STUDIO_UNIT_SYMBOLS_LONG='cm|mm|km|kg|mg|mL|ft|mi|yd|lbs?|oz';

// "square centimeters", "cubic units", "sq ft".
const STEM_STUDIO_AREA_UNIT='(?:(?:square|cubic|sq\.?|cu\.?)\h?(?:units?|inch(?:es)?|feet|foot|yards?|miles?|'.
    '(?:centi|milli|kilo)?met(?:er|re)s?|in|ft|yd|mi|cm|mm|km|m)\b|(?:cm|mm|km|m|in|ft|yd|mi)(?:[²³]|\^[23]))';

// A heading or question about money. Words about something nearby, such as a
// length in the row label or in the directions, then say nothing about it.
const STEM_STUDIO_MONEY_ASKED='/\b(?:costs?|prices?|priced|pays?|paid|payment|spends?|spent|earns?|earned|earnings|'.
    'profits?|tax(?:es)?|fees?|money|wages?|salary|revenue|income|savings|owes?|sales?|budget|how much change)\b/iu';

// A unit found away from the heading or question itself. About money, only
// another kind of money still counts: "Give each cost in cents."
function stemStudioElsewhereUnit(?string $unit,string $asked): ?string {
    return $unit===null || !preg_match(STEM_STUDIO_MONEY_ASKED,$asked) ||
        preg_match('/^(?:cents?|¢|€|£|¥|euros?)$/iu',$unit)?$unit:null;
}

// Words that make a question about money, for accepting "$". Wider than the
// list above, without words that also belong to science, such as charge.
const STEM_STUDIO_MONEY_TOPIC='/\$\h?(?:\.?\d|_|\[blank\])|\(\h*\$|\b(?:dollars?|usd|costs?|prices?|priced|'.
    'pay(?!\h+attention)|pays(?!\h+attention)|paid|payment|paycheck|spends?|spent|earns?|earned|earnings|profits?|'.
    'tax(?:es)?|fees?|money|cash|wages?|salary|revenue|income|savings|saves?|saved|owes?|owed|sales?|buys?|bought|'.
    'purchases?|sells?|sold|budget|discounts?|tips?(?!\h+of\b)|interest(?!\h+(?:in|point)\b)|deposits?|withdraw\w*|'.
    'loan|debt|allowance|rent|fares?|bank|account(?!s?\h+for\b)|invest\w*|donat\w+|prize|coins?|dimes?|nickels?|'.
    'pennies|penny|worth(?!\h+(?:\d+\h+)?points?\b)|how much change|change back|count(?:ing)? the change|amount due|'.
    '(?:the|a|her|his|their|your|my)\h+bill)\b/iu';

// Asked for by name, these are no sum of money, whatever the story around them.
const STEM_STUDIO_NOT_MONEY='length|area|perimeter|circumference|volume|mass|weight|height|width|depth|distance|'.
    'radius|diameter|speed|velocity|acceleration|force|energy|time|temperature|angle|measure|probability|ratio|age|'.
    'density|wavelength|frequency|period|amplitude|number';

// Whether "$" may be written in a box no unit is named for. $asked is the
// question being asked, $context the whole card around it. A story that only
// mentions money, such as a survey about wages, does not make its counts money.
function stemStudioAboutMoney(string $asked,string $context): bool {
    $all=$asked."\n".$context;
    // Money in another currency takes no dollar sign.
    if (preg_match('/[€£¥]|\beuros?\b/iu',$all) && !preg_match('/\$|\bdollars?\b/iu',$all)) return false;
    if (preg_match('/\bhow (?:long|far|tall|old|heavy|fast|wide|high|deep|big|large|hot|cold|often)\b/iu',$asked) ||
        preg_match('/\bhow much (?:more |less )?(?:time|water|energy|heat|work|force|mass|weight|space|volume|distance|'.
            'length|paint|fabric|fuel|flour|sugar|milk|juice|food)\b/iu',$asked) ||
        preg_match('/\b(?:what is|what\'s|what are|find|calculate|determine|give|estimate|measure) '.
            '(?:the |its |his |her |their |this )?(?:total |new |average |missing )?(?:'.STEM_STUDIO_NOT_MONEY.')\b/iu',
            $asked)) return false;
    if (preg_match(STEM_STUDIO_MONEY_TOPIC,$asked)) return true;
    // A sum of money is printed somewhere.
    if (preg_match('/\$\h?(?:\.?\d|_|\[blank\])|\(\h*\$|\bdollars?\b|\d\h?cents?\b/iu',$all)) return true;
    // Or a heading, a direction or a question speaks of money.
    foreach (stemStudioSentences($context) as $sentence) {
        if (!preg_match(STEM_STUDIO_MONEY_TOPIC,$sentence)) continue;
        if (preg_match('/^(?:give|answer|write|express|enter|report|state|record|round|convert|change|show|find|'.
            'calculate|compute|determine|complete|fill|solve|figure|count|what|how)\b|\?$/iu',$sentence) ||
            (!str_ends_with($sentence,'.') && count(preg_split('/\s+/u',$sentence))<=6)) return true;
    }
    // Or the story does, and the question asks for an amount of it.
    return preg_match('/\b(?:how much|total|amount|sum|altogether|in all|left)\b/iu',$asked) &&
        preg_match(STEM_STUDIO_MONEY_TOPIC,$context);
}

// The same for a table cell, whose heading or row label says what it holds.
function stemStudioCellAboutMoney(string $header,string $label,string $context): bool {
    foreach ([$header,$label] as $name) {
        if (preg_match(STEM_STUDIO_MONEY_TOPIC,$name)) return true;
        if (preg_match('/\b(?:(?:quantit|frequenc)(?:y|ies)|(?:qty|count|score|point|fraction|vote|people|student|'.
            'response|percent\w*|'.STEM_STUDIO_NOT_MONEY.')s?)\b/iu',$name))
            return false;
    }
    return stemStudioAboutMoney('',$header."\n".$label."\n".$context);
}

// Unit names long enough to be read as a unit and nothing else.
function stemStudioUnitWords(bool $plural): string {
    $words=$plural
        ? ['cents','percent(?:age)?s?','degrees','days','weeks','months','years','decades','feet','inches','hertz']
        : ['cents?','percent(?:age)?s?','degrees?','days?','weeks?','months?','years?','decades?','feet','foot',
            'inch(?:es)?','hertz'];
    foreach (STEM_STUDIO_UNIT_NAMES as $names) foreach ($names as $name)
        if (strlen($name)>3 && preg_match('/^[a-z]+$/D',$name) && (!$plural || str_ends_with($name,'s')))
            $words[]=$name;
    return implode('|',array_unique($words));
}

// "in cents", "in cm", "(in %)": the unit the answer is to be written in.
function stemStudioInUnit(string $text): ?string {
    if (preg_match('/\bin (?:whole |thousands of |millions of )?(?:'.STEM_STUDIO_DOLLARS.')/iu',$text)) return '$';
    // "as a percent", "to a percentage".
    if (preg_match('/\b(?:as|to|into) (?:an? )?percent(?:age)?s?\b/iu',$text)) return '%';
    if (preg_match('/\bin (?:'.STEM_STUDIO_AREA_UNIT.')/iu',$text)) return 'area';
    if (!preg_match('/\b(?i:in) (?i:whole )?(%|¢|°[CF]?|(?:'.STEM_STUDIO_UNIT_SYMBOLS_LONG.'|m|g|s|L|min)\b|'.
        '(?i:'.stemStudioUnitWords(true).')\b)(?![\pL\d(])/u',$text,$m)) return null;
    return preg_match('/^(?:%|percent)/i',$m[1])?'%':$m[1];
}

// The unit a column heading or an answer label names: "$" for dollars, "%" for
// percent, another unit or "count", or null when it names none.
function stemStudioHeadingUnit(string $heading,string $directions=''): ?string {
    $h=trim(preg_replace('/(?:[\h:=?]|_{2,}|\[blank\])+$/iu','',trim($heading))??'');
    if ($h==='' || mb_strlen($h)>80) return null;
    // A count is not money.
    if (preg_match('/^(?:total\h+)?(?:#|(?:number|num\.?|no\.)\h+of\b|how\h+many\b)\h*(.*)$/iu',$h,$m))
        return preg_match('/^'.STEM_STUDIO_DOLLARS.'/iu',$m[1])?'$':'count';
    if (preg_match('/\bper\h+(?:us )?dollar\b|\/\h*\$/iu',$h)) return 'rate';
    // "Squares" where the directions say to count the squares. Money is
    // counted too, so it keeps its sign.
    if (preg_match('/^\pL+(?: \pL+)?$/u',$h) && !preg_match(STEM_STUDIO_MONEY_ASKED,$h) &&
        !preg_match('/\b(?:cash|change|coins?|bills?|amounts?|totals?)\b/iu',$h) &&
        preg_match('/\bcount (?:the |all (?:the )?)?'.preg_quote($h,'/').'\b/iu',$directions)) return 'count';
    if (preg_match_all('/\(\h*([^()]{1,30}?)\h*\)/u',$h,$m)) foreach ($m[1] as $unit) {
        if (preg_match('/\$|\b(?:dollars?|USD)\b/iu',$unit)) return '$';
        if (preg_match('/^(?:%|percent)$/iu',$unit)) return '%';
        if (preg_match('/^(?:'.STEM_STUDIO_AREA_UNIT.')$/iu',$unit)) return 'area';
        if (preg_match('/^(?:¢|°|€|£|¥|euros?|cents?|degrees|days|weeks|months|years)$/iu',$unit) ||
            (strlen($unit)>1 && stemStudioUnitSpellings($unit))) return $unit;
    }
    // Single letters and counted nouns, read as the printed-unit rule does.
    if (($unit=stemStudioColumnUnit($h,$directions))!==null) return $unit;
    // "Percent", "% of total", "Rate %", but not "Price after 20%".
    if (preg_match('/^(?:percent(?:age)?s?\b|%)|(?<![\d.])(?<![\d.]\h)(?:\bpercent(?:age)?s?|%)$/iu',$h)) return '%';
    if (preg_match('/^¢|(?<![\d.])(?<![\d.]\h)¢$/u',$h)) return '¢';
    if (($unit=stemStudioInUnit($h))!==null) return $unit;
    if (preg_match('/\$|\b(?:dollars?|USD)\b/iu',$h)) return '$';
    if (preg_match('/^(?:'.stemStudioUnitWords(true).'|'.STEM_STUDIO_UNIT_SYMBOLS_LONG.')$/iu',$h)) return $h;
    if (preg_match('/^'.STEM_STUDIO_AREA_UNIT.'$/iu',$h)) return 'area';
    return preg_match('/^count\b|\bcount$/iu',$h)?'count':null;
}

function stemStudioSentences(string $text): array {
    return array_values(array_filter(array_map('trim',preg_split('/(?<=[.?!])\s+|\R/u',$text)?:[]),'strlen'));
}

// What a sentence that asks or directs says about the answer's unit.
function stemStudioSentenceUnit(string $sentence): ?string {
    if (($unit=stemStudioInUnit($sentence))!==null) return $unit;
    if (preg_match('/\(\h*(?:in )?(%|¢|'.STEM_STUDIO_UNIT_SYMBOLS_LONG.'|m|g|s|L)\h*\)/u',$sentence,$m)) return $m[1];
    if (preg_match('/\b(?:convert|change)\b.*\b(?:to|into) (?:'.STEM_STUDIO_DOLLARS.')/iu',$sentence)) return '$';
    if (preg_match('/\b(?:convert|change)\b.*\b(?:to|into) ('.stemStudioUnitWords(true).'|'.STEM_STUDIO_AREA_UNIT.'|'.
        STEM_STUDIO_UNIT_SYMBOLS_LONG.')\b/iu',$sentence,$m)) return $m[1];
    return null;
}

function stemStudioNearestUnit(string $sentence): ?string {
    if (!preg_match('/\bnearest (?:whole |(?:tenth|hundredth|thousandth) of an? )?(cent|penny|dollar|'.
        STEM_STUDIO_UNIT_SYMBOLS_LONG.'|'.stemStudioUnitWords(false).')\b/iu',$sentence,$m)) return null;
    // Money rounded to the nearest cent is still written in dollars.
    if (preg_match('/^(?:cent|penny|dollar)$/i',$m[1])) return '$';
    return strcasecmp($m[1],'percent')===0?'%':$m[1];
}

// Directions that fix the unit of every answer: "Give each cost in cents."
function stemStudioDirectedUnit(string $text): ?string {
    foreach (stemStudioSentences($text) as $sentence) {
        if (!preg_match('/^(?:give|answer|write|express|enter|report|state|record|round|convert|change|show|measure|'.
            'find|calculate|compute|determine)\b/iu',$sentence)) continue;
        if (($unit=stemStudioSentenceUnit($sentence) ?? stemStudioNearestUnit($sentence))!==null) return $unit;
    }
    return null;
}

// The sentence that owns the blank, or else the question being asked.
function stemStudioAskSentence(string $text): string {
    $blank='(?:_{2,}|\[blank\])';
    $sentences=stemStudioSentences($text);
    foreach ($sentences as $i=>$sentence) if (preg_match('/'.$blank.'/iu',$sentence)) {
        $rest=preg_replace('/'.$blank.'|[^\pL\s]/iu','',$sentence);
        return $i && count(preg_split('/\s+/u',$rest,-1,PREG_SPLIT_NO_EMPTY))<2 ? $sentences[$i-1] : $sentence;
    }
    $questions=preg_grep('/\?\h*$/u',$sentences);
    return (string)($questions ? end($questions) : end($sentences));
}

// The unit one answer's own question names.
function stemStudioAskedUnit(string $text,string $context): ?string {
    $text=trim(preg_replace('/[\h\x{a0}]+/u',' ',$text)??'');
    if ($text==='' || mb_strlen($text)>2000) return null;
    $blank='(?:_{2,}|\[blank\])';
    if (preg_match('/^(.*?)'.$blank.'(.*)$/isu',$text,$m)) {
        [,$before,$after]=$m;
        if (preg_match('/\$\h*$/u',$before)) return '$';
        if (preg_match('/([€£¢])\h*$/u',$before,$m)) return $m[1];
        if (preg_match('/^\h*(?:'.STEM_STUDIO_DOLLARS.')/iu',$after)) return '$';
        if (preg_match('/^\h*(%|¢|°[CF]?)/u',$after,$m)) return $m[1];
        if (preg_match('/^\h*(?:'.STEM_STUDIO_AREA_UNIT.')/iu',$after))
            return 'area';
        if (preg_match('/^\h*((?i:'.stemStudioUnitWords(false).')|times|'.STEM_STUDIO_UNIT_SYMBOLS_LONG.')(?![\pL\d])/u',
            $after,$m)) return preg_match('/^percent/i',$m[1])?'%':$m[1];
        if (preg_match('/^\h*(m|g|s|L|h)(?=\h*(?:[.,;)]|$)|\h+(?:long|wide|tall|high|deep|apart|of)\b)/u',$after,$m))
            return $m[1];
        // "She has 3 apples. Now she has ___ apples."
        if (preg_match('/^\h*(\pL{3,}s)\b/u',$after,$m) &&
            preg_match('/\b'.preg_quote($m[1],'/').'\b/iu',$before) &&
            !preg_match('/^(?:dollars|sales|savings|earnings|profits|wages|taxes|fees|costs|prices|tips|expenses|'.
                'thousands|millions|billions|hundreds|pennies)$/iu',$m[1])) return 'count';
        // "Cost (cents): ___"
        $lines=preg_split('/(?<=[.?!])\s+|\R/u',$before);
        if (preg_match('/^\h*([^:=]{1,60}?)\h*[:=]\h*$/u',(string)end($lines),$m) &&
            ($unit=stemStudioHeadingUnit($m[1],$context))!==null) return $unit;
    }
    $ask=stemStudioAskSentence($text);
    if (($unit=stemStudioSentenceUnit($ask))!==null) return $unit;
    if (!preg_match('/\bhow much\b/iu',$ask)) {
        if (preg_match('/\bhow many(?:\h+\pL+){0,2}?\h+'.STEM_STUDIO_DOLLARS.'/iu',$ask)) return '$';
        if (preg_match('/\bhow many\b\h*(\pL*)/iu',$ask,$m)) {
            // "How many are left?" counts whatever the sentences before it do.
            if (!preg_match('/^(?:|are|is|was|were|do|does|did|will|can|could|would|should|must|more|fewer|less|in|of|'.
                'left|have|has|altogether|now)$/iu',$m[1]) || !preg_match('/\$|\bdollars?\b/iu',$context)) return 'count';
        }
    }
    if (preg_match('/\bwhat percent(?:age)?\b|\b(?:what is|what\'s|find|calculate|determine|give) the percent(?:age)?\b/iu',
        $ask)) return '%';
    if (preg_match('/\b(?:what is|what\'s|find|give|calculate|determine|enter|write|record) the (?:total )?number of '.
        '(?!'.STEM_STUDIO_DOLLARS.')/iu',$ask)) return 'count';
    return stemStudioNearestUnit($ask) ?? stemStudioElsewhereUnit(stemStudioDirectedUnit($text),$ask);
}

// Adds the refusal to the finished control code, after every rule that gives
// credit, so none of them can put the "$" answer back.
function stemStudioMoneyRules(array $item,array &$compiled): void {
    $type=$item['type']??null;
    $boxes=[];
    if ($type==='number') $boxes['']=['',$item];
    elseif ($type==='multipart') {
        foreach ($item['parts']??[] as $i=>$part)
            if (($part['type']??null)==='number') $boxes["[$i]"]=[",$i",$part];
    } elseif ($type==='table') {
        require_once __DIR__.'/worksheettable.php';
        foreach (stemStudioTableAnswerCells($item) as $i=>$cell) {
            if ($cell['options']) continue;
            $kind=stemStudioTableCellKind($cell);
            if (($cell['grading']??null)!=='number' && $kind['kind']!=='number') continue;
            $cell['printed']=$kind['unit']??'';
            $boxes["[$i]"]=[",$i,0",$cell];
        }
    }
    $control=&$compiled['control'];
    $context=(string)($item['prompt']??'');
    $title=is_string($item['title']??null)?$item['title']:'';
    // Everything the card says, for whether it is about money.
    $card=$title."\n".$context;
    foreach ($item['parts']??[] as $part) if (is_string($part['prompt']??null)) $card.="\n".$part['prompt'];
    foreach ($item['table']['rows']??[] as $row) foreach ($row as $value) {
        if (is_string($value)) $card.="\n".$value;
        elseif (is_string($value['directions']??null)) $card.="\n".$value['directions'];
    }
    foreach ($boxes as $index=>[$slot,$box]) {
        $name=preg_quote($index,'/');
        // A key in dollars takes them.
        $keys=implode("\n",array_filter(array_merge([$box['number']??'',$box['units']??'',$box['answer']??''],
            is_array($box['accept']??null)?$box['accept']:[]),'is_string'));
        if (preg_match('/\$|\bdollars?\b/iu',$keys)) continue;
        // What the compiler already settled, before reading any words.
        if (preg_match('/^\$stemunit'.$name.' = "((?:[^"\\\\]|\\\\.)*)"$/m',$control,$m)) $unit=stripcslashes($m[1]);
        elseif (($box['printed']??'')!=='') $unit=$box['printed'];
        elseif (preg_match('/^\$answerformat'.$name.' = "studioform=([^"\n]*)"$/m',$control,$m) &&
            preg_match('/(?:^|;)(angle|noun:(?:[0-9a-f]{2})+)(?:;|$)/D',$m[1],$f))
            $unit=$f[1]==='angle'?'°':(string)hex2bin(substr($f[1],5));
        elseif ($type==='table') {
            // The first cell may be an answer box of its own.
            $label=$item['table']['rows'][$box['row']][0]??'';
            $label=is_string($label)?$label:'';
            $directed=stemStudioDirectedUnit($context."\n".($box['directions']??''));
            // Directions that name a percent column of its own speak of that one.
            if ($directed==='%') foreach ($item['table']['rows'][0]??[] as $other)
                if (is_string($other) && stemStudioHeadingUnit($other)==='%') $directed=null;
            $unit=stemStudioHeadingUnit((string)$box['header'],$context)
                ?? stemStudioElsewhereUnit(stemStudioHeadingUnit($label) ?? $directed,$box['header'].' '.$label);
        } elseif ($type==='multipart') {
            $unit=stemStudioAskedUnit((string)($box['prompt']??''),$context."\n".($box['prompt']??''))
                ?? stemStudioElsewhereUnit(stemStudioDirectedUnit($context),(string)($box['prompt']??''));
        } else $unit=stemStudioAskedUnit($context,$context);
        if ($unit!==null) {
            if (preg_match('/\$|\bdollars?$/iu',$unit)) continue;
        } elseif ($type==='table') {
            if (stemStudioCellAboutMoney((string)$box['header'],$label,$card)) continue;
        } elseif (stemStudioAboutMoney(stemStudioAskSentence((string)(($type==='multipart'?$box:$item)['prompt']??'')),
            $card)) continue;
        if (!str_contains($control,'loadlibrary("stemstudioquantity")'))
            $control.="\n".'loadlibrary("stemstudioquantity")';
        $control.="\n".'if (stemstudiodollarsign(getstuans($stuanswers,$thisq'.$slot.'))) {'."\n".
            '    $overridescore'.$index.' = 0'."\n".'}';
    }
}
