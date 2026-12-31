<?php
// The other ways a student correctly writes one imported number: an intercept
// as its point, the name this field asks for, the degree mark on an angle, a
// slope as rise over run, a small count as a word, a count with the noun the
// question counts and a ratio as n:1. The field's own printed request decides which of
// these apply. When in doubt none do, and only the bare number is graded.

// Grading reads this from $answerformat, so it cannot contain a comma, a space
// or a word the number formats look for, such as "set", "list" or "units".
const STEM_STUDIO_NUMBER_FORM='studioform=';

// Both headings and individual blanks can use inline math for a single
// letter. Keep expressions, escaped dollars and display math intact.
function stemStudioNumberFormLetters(string $text): string {
    return preg_replace('/\\\\\(\s*([a-zA-Z])\s*\\\\\)|(?<![\\\\$\w])\$([a-zA-Z])\$(?![\w$])/u','$1$2',$text);
}

// Some PDF readers put the equals sign inside the math delimiters. Only
// accept one complete named blank. Use the same match for the printed
// label and its grading name, without rewriting the stored transcription.
function stemStudioInlineMathBlank(string $text,bool $forDisplay=false): ?string {
    if (preg_match('/^(\d{1,3}[.)]\h+)?(?:\$([^$]+)\$|\\\\\(([^()]+)\\\\\))\h*(=?)\h*(_{2,})$/uD',trim($text),$math) &&
        preg_match('/^([a-z]|\\\\angle\h+[A-Z])\h*(=?)$/uD',trim($math[2]!==''?$math[2]:$math[3]),$symbol) &&
        $symbol[2].$math[4]==='=') {
        $name=strlen($symbol[1])===1?$symbol[1]:'∠'.substr($symbol[1],-1);
        return $forDisplay?$math[1].$name.' = '.$math[5]:$name;
    }
    return null;
}

// The printed request on one line, without its list label or a leading note of
// where on the page it is. Every empty writing space becomes a single underscore.
function stemStudioNumberFormLine(string $text): string {
    $text=stemStudioNumberFormLetters($text);
    $text=trim(preg_replace('/\s+/u',' ',str_replace(['−','–','‐','‑'],'-',$text)));
    $text=preg_replace('/^(?:\((?:[a-z]|\d{1,3})\)|(?:[a-z]|\d{1,3})[.)])(?= )\s*/iu','',$text);
    if (($symbol=stemStudioInlineMathBlank($text))!==null) return $symbol.' = _';
    // "Top left graph.", "Graph 2:" or "Bottom right graph (purple line)."
    $place='(?:top|bottom|upper|lower|left|right|middle|cent(?:er|re)|first|second|third|fourth|fifth|sixth|last|'.
        'next|red|blue|green|purple|orange|black|yellow|pink|brown|gr[ae]y)';
    $thing='(?:graph|figure|diagram|table|picture|image|line|panel|plot|chart|grid)';
    $note='(?: \([^()]{0,40}\))?';
    while (preg_match('/^(?:the )?(?:(?:'.$place.'\b[ -]?)+(?:'.$thing.'(?: (?:[a-z]|\d{1,2}))?'.$note.')?|'.
            $thing.' (?:[a-z]|\d{1,2})'.$note.') ?[.:,—-] (?=\S)/iu',$text,$m) &&
        !preg_match('/slope|intercept/iu',$m[0])) $text=substr($text,strlen($m[0]));
    return preg_replace('/_{2,}|\[blank\]/iu','_',$text);
}

// The same two boxes sometimes ask for a side length and an angle. Only
// infer a pair here when the directions explicitly name the same variable.
function stemStudioTrianglePair(string $shared,string $own,string $other): bool {
    $shared=stemStudioNumberFormLetters($shared);
    if (!preg_match('/^(?:(?:Triangles?\h*[-–:]\h*Interior Angles?|Interior Angles? of Triangles?)\R'.
        '(?:[A-Z]{1,4}\d{1,3}\R)?)?(?:Find|Determine|Calculate) the value of ([a-z]) and (?:the )?(?:unknown|missing) '.
        '(?:interior )?angle (?:for|in|of) (?:each|the) triangle\.?$/uD',trim($shared),$m)) return false;
    if (str_starts_with($own,'∠')) [$own,$other]=[$other,$own];
    return preg_match('/^'.$m[1].' *= *_$/D',$own) && preg_match('/^∠[A-Z]{1,3} *= *_$/uD',$other);
}

// One request only. A second verb or question word can turn the named quantity
// into a step toward a different answer.
function stemStudioNumberFormAsk(string $text): string {
    $text=preg_replace('/\buse (?:the|this) (?:graph|figure|table|diagram|picture)(?: (?:shown|above|below))?(?:[.,]| to)? /iu','',$text);
    $text=preg_replace('/(?<=[.?!] )round (?:your answer |it )?to (?:the )?nearest [a-z ]+[.!]?$/iu','',$text);
    $text=trim($text);
    // Count a verb only where a request can start, so "in the graph" and "the
    // line which passes" are not second requests.
    return preg_match_all('/(?:^|[.?!:;,] ?|\b(?:and|then|also|or|to) )(?:find|determine|calculate|compute|identify|give|state|name|'.
        'report|write|record|solve|evaluate|predict|estimate|use|tell|show|explain|graph|draw|convert|simplify|add|subtract|'.
        'multiply|divide|double|triple|halve|round|what|how|which)\b/iu',$text)===1 ? $text : '';
}

// Which quantity of a line the field asks for: yint, xint, slope or none. A
// quantity given in the question is not the one requested.
function stemStudioNumberFormQuantity(string $label,string $ask): string {
    $word='(y[- ]?intercept|x[- ]?intercept|slope)';
    $end='(?:[ :=?.]|_)*$';
    if (preg_match('/^(?:the )?'.$word.'(?: of (?:the|this) (?:line|graph))?(?:[:,]? ?\(?([mbxy])\)?)?'.$end.'/iuD',$label,$m)) {
        $found=$m[1];
        $letter=strtolower($m[2]??'');
    } else {
        if ($ask==='' || !preg_match('/(?:^|[.?!:,] )(?:find|determine|identify|give|state|calculate|report|write|what is|what\x27s|what’s) '.
                '(?:the |its )?'.$word.'(?=$|[.?!:,=_]| [_=]| (?:of|for|on|in|from) )/iu',$ask,$m,PREG_OFFSET_CAPTURE)) return '';
        $after=substr($ask,$m[1][1]+strlen($m[1][0]));
        // "... and its y-intercept" asks for two things, unless that second
        // quantity is given with its value. A doubled or shifted quantity is
        // not the quantity itself.
        if (preg_match('/(?:,|&|\/|\band|\bor) ?(?:the |its )?(?:slope|[xy][- ]?intercept|equation)\b'.
            // A value, not the first coefficient of an equation.
            '(?! ?(?:of |is |= ?)?[-+]?\(?\.?\d[\d.\/]*(?![\d.\/]*(?:[a-zA-Z(^]| ?[-+*=×·])))|'.
            '\b(?:then|twice|double[ds]?|triple[ds]?|half|times|plus|added|subtract\w*|multipl\w*|divid\w*)\b/iu',$after)) return '';
        $found=$m[1][0];
        $letter='';
    }
    if (preg_match('/coordinate/iu',$label)) return '';
    $kind=stripos($found,'y')===0 ? 'yint' : (stripos($found,'x')===0 ? 'xint' : 'slope');
    return $letter==='' || str_contains(['yint'=>'by','xint'=>'x','slope'=>'m'][$kind],$letter) ? $kind : '';
}

// The one letter this blank stands for, such as w in "w°" or x in "Solve for x".
function stemStudioNumberFormLetter(string $label,string $line,string $ask): string {
    $unit='(?: ?(?:cm|mm|km|m|in|ft|yd|mi|kg|g|mL|L|s)(?:\^?[23]|[²³])?)?';
    if (preg_match('/^([a-zA-Z])(?= ?[°=:_])(?: ?°)?(?: ?[=:])?(?: ?_)?(?: ?°|'.$unit.')[ .?]*$/uD',$label,$m)) return $m[1];
    if (preg_match('/[.?!:;,] ([a-zA-Z]) ?= ?_(?: ?°|'.$unit.')[ .]*$/uD',$line,$m)) return $m[1];
    if ($ask!=='' && preg_match('/(?:^|[.?!:,] )(?i:solve for|find|determine|calculate|what is|what\x27s|what’s) '.
        '(?i:(?:the )?value of )?([a-zA-Z])(?=$|[.?!:]| [=_]| (?:in|if|when|given) |, (?!(?:[a-zA-Z]\b|and\b)))/u',$ask,$m)) return $m[1];
    return '';
}

// The letter a figure gives its one unknown side: "c = ?", or a bare x among
// numbers. The question must ask for that side, and the key must fit it.
function stemStudioNumberFormFigureLetter(array $diagram,string $text,string $label,string $key): string {
    if (($diagram['source']??null)!=='geometry-diagram' || !is_string($diagram['params']['diagram']??null)) return '';
    $drawing=json_decode($diagram['params']['diagram'],true,40);
    if (!is_array($drawing['labels']??null)) return '';
    $letters=$numbers=[];
    // A redraw may split "c = ?" into c and "= ?", or into three labels.
    // Consume only one complete marker. Extra question marks are ambiguous.
    $marks=array_map(static fn($m)=>is_string($m['text']??null) ? trim($m['text']) : '',$drawing['labels']);
    $marks=preg_replace('/^=\h+\?$/uD','=?',$marks);
    $symbols=array_intersect($marks,['=','?','=?']);
    sort($symbols);
    $split=$symbols===['=','?'] || $symbols===['=?'];
    foreach ($split ? array_diff($marks,$symbols) : $marks as $mark) {
        if (preg_match('/^([a-z])(\h*=\h*\?)?$/uD',$mark,$m)) $letters[]=[$m[1],isset($m[2])];
        elseif (preg_match('/^(\d+(?:\.\d+)?)(?:\h*(?:units?|cm|mm|km|m|in\.?|ft|yd|mi))?$/uD',$mark,$m)) $numbers[]=(float)$m[1];
        else return '';
    }
    if (count($letters)!==1 || !$numbers) return '';
    [$letter,$marked]=$letters[0];
    if ($marked && $split) return '';
    $marked=$marked || $split;
    // A lone m, g, s or l can be a unit printed apart from its number.
    if (!$marked && in_array($letter,['m','g','s','l'],true)) return '';
    if (preg_match('/(?<![a-z])'.$letter.'\h*=\h*-?\.?\d/iu',$text)) return '';
    // The last thing asked. Directions about its form ask for nothing else.
    $label=preg_replace('/(?<=[.?!])\h*(?:simplify (?:all )?(?:radicals|your answer)|leave [^.?!]{0,40}\bradical form)[.!]?$/iu',
        '',trim($label));
    $sides='side length|length|side|leg|hypotenuse|value';
    // A bare letter is only known to be the unknown when the question says one
    // is missing.
    if (!preg_match('/(?:^|[.?!:] )(?:find|determine|calculate|what is|what\x27s|what’s|solve for) (?:the )?'.
            '(?:(?:length|value|measure) of (?:the )?)?'.($marked ? '(?:(?:missing|unknown|third) )?' : '(?:missing|unknown|third) ').
            '('.$sides.')[.?!]*$/iu',$label,$m)) return '';
    $asked=strtolower($m[1]);
    if ($asked==='hypotenuse' && (float)$key<=max($numbers)) return '';
    if ($asked==='leg' && (float)$key>=max($numbers)) return '';
    return $letter;
}

function stemStudioNumberFormAngle(string $label,string $ask,string $shared,string $text): bool {
    if (preg_match('/\b(?:radians?|temperatures?|thermometers?|celsius|fahrenheit|kelvin|latitude|longitude)\b|°\h*[CFK]\b|'.
        '\b(?:without|omit|no|not|leave (?:off|out))\b[^.?!\n]{0,40}(?:°|degree (?:sign|symbol|mark))/iu',$text)) return false;
    // Directions can name the angle while the item is only its number.
    $find='/\b(?:find|determine|calculate) (?:(?:the )?measures? of (?:each|the|every) (?:(?:unknown|missing|indicated|'.
        'numbered|marked) )?angles?|(?:each|the) (?:(?:unknown|missing|indicated|marked) )?angle(?: measure)?|'.
        '(?:(?:the )?measures? of )(?:(?:each|the|every) )?(?:(?:minor|major|indicated) )?arcs?)\b'.
        '(?! (?:sum|bisector|lengths?))/iu';
    if ((preg_match('/^(?:\(?(?:\d{1,3}|[a-z])[.)])?$/iD',$label) || preg_match($find,$label)) && preg_match($find,$text) &&
        !preg_match('/\b(?:sides?|lengths?|perimeter|area|segments?|distance|how many|value of [a-z]|solve for|'.
            'find [b-hj-z])\b/iu',$text)) return true;
    // The angle's own name, or a letter printed with a degree mark.
    if (preg_match('/^[a-zA-Z] ?(?:= ?_? ?)?°/u',$label) ||
        preg_match('/^(?:(?:[a-zA-Z] ?= ?)?m ?)?∠ ?[A-Z0-9]{1,4}[ =:_°]*$/uD',$label) ||
        preg_match('/^(?:measure of )?angle [A-Z0-9a-z]{1,3}(?: \((?:in )?degrees\))?[ =:_°]*$/iuD',$label)) return true;
    if ($ask!=='' && !preg_match('/\b(?:number of|how many (?!degrees\b))/iu',$ask) &&
        (preg_match('/(?:^|[.?!:,] )(?:find|determine|calculate|give|state|what is|what\x27s|what’s) (?:the )?'.
            '(?:(?:measure|size|value) of (?:the )?)?(?:(?:missing|unknown|third|other|remaining|indicated) ){0,2}'.
            '(?:angle\b(?! (?:sum|bisector))|m ?∠)/iu',$ask) ||
        preg_match('/\bangle\b[^.?!]{0,60}\bin degrees\b/iu',$ask) ||
        // An arc is measured in degrees. Its length is not.
        preg_match('/(?:^|[.?!:,] )(?:find|determine|calculate|give|state|what is|what\x27s|what’s) (?:the )?'.
            'measure of (?:the )?(?:(?:minor|major) )?(?:arc(?! lengths?)\b|⌢)/iu',$ask))) return true;
    // Degrees also measure heat, so "how many degrees" and a bare printed
    // mark need something in the question that is about turning or angles.
    if ((preg_match('/_ ?°/u',$label) || preg_match('/\bhow many degrees\b/iu',$ask)) &&
        preg_match('/∠|\b(?:angles?|triangles?|quadrilaterals?|parallelograms?|polygons?|pentagons?|hexagons?|octagons?|'.
            'trapezoids?|rhombus|vertex|vertices|protractor|rotat\w+|clockwise|counterclockwise|(?:quarter|half|full) turn)\b/iu',$text))
        return true;
    // "Determine the measures of the unknown angles" covers a bare letter,
    // but not a worksheet that also asks for lengths.
    return preg_match('/^[a-zA-Z](?= ?[=:_])(?: ?[=:])?(?: ?_)?[ .?]*$/uD',$label) &&
        preg_match('/\bmeasures? of (?:the |each |all )?(?:(?:unknown|missing|indicated|numbered|following) ){0,2}angles?\b|'.
            '\bfind (?:the )?(?:unknown|missing) angles?\b/iu',$shared) &&
        !preg_match('/\b(?:sides?|lengths?|perimeter|area|segments?|distance)\b/iu',$shared);
}

// The zero to twenty a student may spell out for a small count.
const STEM_STUDIO_NUMBER_WORDS=['zero','one','two','three','four','five','six','seven','eight','nine','ten','eleven',
    'twelve','thirteen','fourteen','fifteen','sixteen','seventeen','eighteen','nineteen','twenty'];

function stemStudioNumberFormPlural(string $word): bool {
    return in_array($word,['people','children','men','women','mice','teeth','feet','geese'],true) ||
        (preg_match('/[^su i]s$|[^aiu]es$|ies$/u',$word) && !preg_match('/(?:ss|us|is)$/',$word) &&
            !in_array($word,['does','has','was','is','as','this','its','his','goes','likes','says'],true));
}

// What "How many in row 9?" counts: the one thing the question has already
// counted at least twice, as in "18 seats" and "4 more seats". A measure is
// never it.
function stemStudioNumberFormCounted(string $text): ?string {
    require_once __DIR__.'/worksheetprintedunit.php';
    require_once __DIR__.'/worksheetlocalfields.php';
    preg_match_all('/(?<![\p{L}\d.,\/])(?:\d{1,3}(?:,\d{3})+|\d+)(?:\.\d+)? (?:(?:more|extra|additional|other) )?(\p{L}+)/u',
        $text,$m);
    $found=[];
    foreach ($m[1] as $word) {
        $word=mb_strtolower($word);
        if (stemStudioNumberFormPlural($word) && !stemStudioUnitSpellings($word) && !stemStudioFieldUnit($word))
            $found[$word]=($found[$word]??0)+1;
    }
    return count($found)===1 && reset($found)>=2 ? (string)array_key_first($found) : null;
}

// The one thing a "how many" field counts. The result lists the spellings of
// that noun, empty when the question names none ("How many have it?"). null
// when the field does not ask for a plain count.
function stemStudioNumberFormCount(string $own,string $shared,int $key): ?array {
    $own=trim(preg_replace('/\s+/u',' ',str_replace('’',"'",$own)));
    if (preg_match_all('/\bhow many\b/iu',$own)!==1 || preg_match('/\b(?:in words?|numerals?|digits?|as an? '.
            '(?:number|numeral|digit|decimal|fraction|percent\w*)|percent\w*|spell\w*)\b|%/iu',$shared."\n".$own))
        return null;
    // The count is the last thing asked. Only empty writing space follows it.
    if (!preg_match('/\bhow many\b([^.?!]*)[.?]?(.*)$/iuD',$own,$m) ||
        !preg_match('/^(?:\s|_|=|:|\[blank\])*$/iD',$m[2])) return null;
    $rest=$m[1];
    if (preg_match('/(?:,|\b(?:and|then)\b) ?(?:what|which|why|how|who|where|name|list|explain|describe|give|find|state)\b/iu',
        $rest)) return null;
    // A multiplier or a compound unit means a bare number or noun is not the count.
    if (preg_match('/^ (?:(?:more|fewer|other) )?(?:degrees?|hundred(?:th)?s?|thousand(?:th)?s?|millions?|billions?|'.
            'dozens?|tens|tenths|ones|square|cubic|percent)\b|\bper\b/iu',$rest)) return null;
    preg_match_all('/\G (\p{L}+(?:-\p{L}+)*)(?![\p{L}\x27-])/u',
        preg_replace('/^(?: (?:more|fewer|of|the|these|those|his|her|their|its|different|additional|total)\b)+/iu','',$rest),$w);
    $words=array_map('mb_strtolower',$w[1]);
    $head=stemStudioNumberFormHead($words);
    // "How many female are there?" counts the word before the verb.
    if ($head===null && isset($words[1]) && !preg_match(stemStudioNumberFormStop(),$words[0]) &&
        preg_match('/^(?:are|were|is|was|do|does|did|have)$/',$words[1])) $head=0;
    // "How many in row 9?" leaves the noun to the sentences before it.
    // "How many are needed?" counts something else, so a verb of use ends it.
    if ($head===null && preg_match('/^ (?:in|are in|left|are left|are there|now|altogether|will there be)\b/iu',$rest) &&
        !preg_match('/\b(?:need(?:ed)?|require[ds]?|use[ds]?|must|can|could|should)\b/iu',$rest) &&
        ($counted=stemStudioNumberFormCounted($shared."\n".$own))!==null) [$words,$head]=[[$counted],0];
    return $head===null ? [] : stemStudioNumberFormNouns($words,$head,$key);
}

// Words that end the noun after "how many" or "number of".
function stemStudioNumberFormStop(): string {
    return '/^(?:is|are|was|were|am|be|do|does|did|has|have|had|will|would|can|could|of|in|on|at|to|for|from|'.
        'with|by|there|that|who|which|and|or|than|over|under|a|an|the|each|them|these|those|it|they|you|we|he|she)$/';
}

function stemStudioNumberFormIrregular(): array {
    return ['people'=>'person','children'=>'child','men'=>'man','women'=>'woman','mice'=>'mouse','teeth'=>'tooth',
        'feet'=>'foot','geese'=>'goose','fish'=>'fish','sheep'=>'sheep','deer'=>'deer','species'=>'species'];
}

// Where the counted noun ends among the words after "how many" or "number of".
function stemStudioNumberFormHead(array $words): ?int {
    $plural=static fn(string $word): bool => isset(stemStudioNumberFormIrregular()[$word]) || stemStudioNumberFormPlural($word);
    foreach (array_slice($words,0,3) as $i=>$word) {
        if (preg_match(stemStudioNumberFormStop(),$word)) return null;
        if (!$plural($word)) continue;
        // "sports teams": the last of a run of plurals is the thing counted.
        while (isset($words[$i+1]) && !preg_match(stemStudioNumberFormStop(),$words[$i+1]) && $plural($words[$i+1])) ++$i;
        return $i;
    }
    return null;
}

// The head noun and its whole phrase, singular too for a count of one.
function stemStudioNumberFormNouns(array $words,int $head,int $key): array {
    $nouns=[];
    foreach (array_unique([$words[$head],implode(' ',array_slice($words,0,$head+1))]) as $phrase) {
        $nouns[]=$phrase;
        $last=substr($phrase,(int)strrpos(' '.$phrase,' '));
        $stem=substr($phrase,0,strlen($phrase)-strlen($last));
        if (!isset(stemStudioNumberFormIrregular()[$last]) && !stemStudioNumberFormPlural($last)) $nouns[]=$phrase.'s';
        elseif ($key===1) $nouns[]=$stem.(stemStudioNumberFormIrregular()[$last]??
            preg_replace(['/ies$/','/(ch|sh|x|ss)es$/','/s$/'],['y','$1',''],$last));
    }
    // Longest first, so "3 sports teams" drops the whole noun.
    $nouns=array_values(array_unique($nouns));
    usort($nouns,static fn($a,$b)=>strlen($b)<=>strlen($a));
    return $nouns;
}

// The words and noun of "number of X" or "# of X" in $text, once only, when it
// is what $text asks for and names one thing: "protons and neutrons" names
// two, and "if the number of protons is 11" gives one away.
function stemStudioNumberFormOf(string $text,int $key): ?array {
    if (preg_match_all('/(?:\b(?:number|no\.)\h+of\b|#\h*of\b)/iu',$text,$found,PREG_OFFSET_CAPTURE)!==1) return null;
    // It starts the label or heading, or follows "write", "find" and the like.
    if (!preg_match('/(?:^\h*(?:\(?(?:[a-z]|\d{1,3})[.)]\h+)?|\b(?:what(?:\h+is|\x27s|’s)|find|write|give|state|determine|'.
            'enter|record|list|count)\h+)(?:(?:the|a)\h+)?(?:total\h+)?$/iuD',substr($text,0,$found[0][0][1]))) return null;
    $rest=substr($text,$found[0][0][1]+strlen($found[0][0][0]));
    $rest=preg_replace('/^(?:\h+(?:the|these|those|its|their|total)\b)+/iu','',$rest);
    if (preg_match('/^\h*(?:degrees?|hundred(?:th)?s?|thousand(?:th)?s?|millions?|billions?|dozens?|tens|tenths|ones|square|'.
            'cubic|percent)\b|\bper\b/iu',$rest)) return null;
    preg_match_all('/\G\h+(\p{L}+(?:-\p{L}+)*)(?![\p{L}\x27-])/u',$rest,$w);
    $words=array_map('mb_strtolower',$w[1]);
    if (($head=stemStudioNumberFormHead($words))===null) return null;
    $after=preg_replace('/^(?:\h+\p{L}+(?:-\p{L}+)*){'.($head+1).'}/u','',$rest);
    if (preg_match('~^\h*(?:,|/|&|\+|-|−|–|×|\*|and\b|or\b|plus\b|minus\b|times\b)~iu',$after) ||
        preg_match('~^\h*(?:is|are|=|equals?)\h*\S*\d~iu',$after)) return null;
    return stemStudioNumberFormNouns($words,$head,$key);
}

// The sentence a box's blank sits in, and it without the blank or item label.
function stemStudioNumberFormBox(string $own): array {
    require_once __DIR__.'/worksheetroundingrules.php';
    $line=stemStudioBlankSentence($own);
    return [$line,trim(preg_replace(['/_{2,}|\[blank\]/iu','/^\h*\(?(?:[a-z]|\d{1,3})[.)](?=\h|$)/iu'],' ',$line)," \t:=?.")];
}

// Whether a box says nothing of what it counts.
function stemStudioNumberFormUnnamed(string $own): bool {
    return preg_match('/^(?:#|number|count)?$/iD',stemStudioNumberFormBox($own)[1])===1;
}

// What a count box counts when it does not ask "how many": "Number of
// electrons", a bare "# e" under directions that ask for that number, or
// "Protons" under directions that ask for numbers. Null when no one thing is
// named. $alone says an unnamed box is the only one the directions can mean.
function stemStudioNumberFormNamed(string $own,string $shared,int $key,bool $alone=false): ?array {
    if (preg_match('/\bhow many\b/iu',$own) || preg_match('/\b(?:in words?|numerals?|digits?|percent\w*|spell\w*)\b|%/iu',
            $shared."\n".$own)) return null;
    [$line,$label]=stemStudioNumberFormBox($own);
    // The count must be what the blank after it asks for.
    $before=preg_split('/_{2,}|\[blank\]/iu',$line)[0];
    if (preg_match('/(?:\b(?:number|no\.)\h+of\b|#\h*of\b)/iu',$label))
        return stemStudioNumberFormOf(trim($before)===''?$line:$before,$key);
    if ($label==='' || preg_match('/^(?:#|number\b|count\b)\h*(.*)$/iuD',$label,$m)) {
        if (!($nouns=stemStudioNumberFormOf($shared,$key))) return null;
        // "e⁻", "e^-" and "e^{-}" are one symbol.
        $symbol=mb_strtolower(str_replace(['^','{','}','\\(','\\)','$'],'',trim($m[1]??''," \t:=?.")));
        // The shortest form is the head noun: "e⁻" stands for "electrons".
        $head=$nouns[count($nouns)-1];
        return ($symbol==='' && $alone) || in_array($symbol,$nouns,true) ||
            preg_match('/^'.preg_quote(mb_substr($head,0,1),'/').'[⁻⁺⁰+\-−0]?$/uD',$symbol) ? $nouns : null;
    }
    // Only particles: "Coins" may be money, and other headings may not count.
    if (preg_match('/^(?:protons|neutrons|electrons)$/iD',$label) &&
        preg_match('/\b(?:number\h+of|how\h+many|count)\b/iu',$shared))
        return stemStudioNumberFormNouns([mb_strtolower($label)],0,$key);
    return null;
}

// Whether the field itself asks for a ratio. A ratio given in the question,
// or one written as a fraction or decimal, is not such a request.
function stemStudioNumberFormRatioAsked(string $own,string $shared): bool {
    if (preg_match('/\b(?:common ratio|as an? (?:decimal|fraction|number|percent\w*))\b/iu',$shared."\n".$own)) return false;
    $word='(?:(?!(?:if|of|with|using|when|for|from|and|given|the|a|an|by|to)\b)[\p{L}-]+ ){0,3}?';
    foreach (preg_split('/\R/u',$own) as $line)
        if (preg_match('/(?:^|[.?!:,] )(?:\(?(?:[a-z]|\d{1,3})[.)] )?(?:what(?:\x27s|’s| is| was)|find|determine|calculate|'.
            'give|state|write) (?:the )?'.$word.'(?:ratio|mechanical advantage)\b/iu',trim($line))) return true;
    return false;
}

// The forms one imported number field accepts, or an empty string for the
// bare number alone. Only compiled worksheet questions receive them.
function stemStudioNumberFormToken(array $item,int $index,array $part): string {
    require_once __DIR__.'/worksheetfieldkeys.php';
    require_once __DIR__.'/stemstudiooptional.php';
    if (empty($item['worksheetImport']) || ($part['type']??'')!=='number' || !is_numeric($part['number']??null) ||
        !empty($item['variants']) || !empty($part['variants']) || isset($item['bestOf']) ||
        trim((string)($part['units']??''))!=='' || !empty($part['exactUnit']) ||
        (string)($part['sigfigs']??'')!=='' || stemStudioScientificInput($item,$part)) return '';
    $multipart=($item['type']??'')==='multipart';
    $shared=$multipart ? (string)($item['prompt']??'') : '';
    $own=(string)($part['prompt']??'');
    if ($multipart && $index===0 && !isset($part['pin']) && stripos($shared,'spinner')!==false) {
        require_once __DIR__.'/worksheetchanceguide.php';
        if (StemStudioChanceGuide::exactSpinnerField($shared,$part)) return STEM_STUDIO_NUMBER_FORM.'exactfrac;name:x';
    }
    // This field is labelled as a percentage. Accept a single explicit
    // sign too, on the same scale (45.2 or 45.2%, never 0.452).
    if (!$multipart && !isset($part['pin']) && !isset($item['diagram'])) {
        require_once __DIR__.'/worksheetconversions.php';
        if (!empty(stemStudioRoundedPercentKey(preg_replace('/\s+/u',' ',trim($own)))['percent']))
            return STEM_STUDIO_NUMBER_FORM.'percent';
    }
    $text=$shared."\n".$own;
    $grading=$multipart ? stemStudioFieldGradingPrompt($item,$index) : $own;
    // "e⁻" in "# e⁻" names a particle; it asks for no charge notation.
    if (!isset($part['sourceRoundPlaces']) &&
        !stemStudioBareNumberAllowed(preg_replace('/(?<!\p{L})(?:e⁻|p⁺|n⁰)/u','particles',$grading))) return '';
    if (!in_array(stemStudioUnitInstruction($text,$remaining,false),['','optional'],true) ||
        preg_match('/\b(?:(?:only|just) (?:the |a )?(?:number|numeral|digits?|value)|(?:number|numeral|digits?) only)\b/iu',$text))
        return '';

    $lines=preg_split('/\R/u',trim($own));
    $label=stemStudioNumberFormLine((string)end($lines));
    $line=stemStudioNumberFormLine($own);
    $ask=stemStudioNumberFormAsk($line);
    $forms=[];
    $quantity=stemStudioNumberFormQuantity($label,$ask);
    if ($quantity!=='') {
        $forms[]=$quantity;
        // In y = a + bx the letter b is the slope, not the intercept.
        if ($quantity==='yint' && preg_match('/(?<![a-zA-Z])b ?x(?![a-zA-Z])/u',$text)) $forms[]='nob';
        if ($quantity==='slope' && !preg_match('/\b(?:simplif\w*|simplest|reduc\w*|lowest|decimals?|integers?|whole numbers?|mixed|percent\w*|round\w*|nearest)\b/iu',$text))
            $forms[]='frac';
    } else {
        $letter=stemStudioNumberFormLetter($label,$line,$ask);
        // A figure shared by several boxes cannot say which one its letter names.
        $diagram=$multipart ? ($part['diagram']??null) : ($item['diagram']??null);
        if ($letter==='' && is_array($diagram))
            $letter=stemStudioNumberFormFigureLetter($diagram,$text,$label,(string)$part['number']);
        if ($letter!=='') $forms[]='name:'.$letter;
        if (stemStudioNumberFormAngle($label,$ask,$shared,$text)) {
            $forms[]='angle';
            if (preg_match('/^(?:m ?)?∠ ?([A-Z]{1,3}) *= *_$/uD',$label,$m)) $forms[]='vertex:'.$m[1];
        } elseif ($letter!=='' && $multipart && isset($item['diagram']['id']) && ($index===0 || $index===1) &&
            is_array($item['parts']??null) && count($item['parts'])===2 && is_string($item['parts'][1-$index]['prompt']??null) &&
            stemStudioTrianglePair($shared,$line,stemStudioNumberFormLine($item['parts'][1-$index]['prompt']))) {
            $forms[]='angle';
        }
    }
    $key=(string)$part['number'];
    if (preg_match('/^(?:0|[1-9]\d{0,8})$/D',$key)) {
        $nouns=stemStudioNumberFormCount($own,$shared,(int)$key);
        // In an age survey "how many were for ..." elides the people
        // named by the preceding count. Do not inherit units between fields.
        if ($nouns===[] && $multipart && preg_match('/\bsurvey\b/iu',$shared) &&
            preg_match('/\bfrequency table\b/iu',$shared) &&
            preg_match('/\bages?\b/iu',$shared) &&
            preg_match('/\bhow many (?:were|are) (?:for|against)\b/iu',$own) &&
            preg_match('/\bhow many people\b/iu',$item['parts'][$index-1]['prompt']??''))
            $nouns=stemStudioNumberFormNouns(['people'],0,(int)$key);
        if ($nouns!==null && (int)$key<count(STEM_STUDIO_NUMBER_WORDS)) $forms[]='words';
        if ($nouns===null) {
            // Only one box can be the number the directions name.
            $unnamed=$multipart ? count(array_filter($item['parts']??[],static fn($p)=>($p['type']??null)==='number' &&
                stemStudioNumberFormUnnamed((string)($p['prompt']??'')))) : 1;
            $nouns=stemStudioNumberFormNamed($own,$multipart?$shared:$own,(int)$key,$unnamed<=1)??[];
        }
        // Encoded, so no noun can read as a number format such as "set".
        foreach ($nouns as $noun) $forms[]='noun:'.bin2hex($noun);
    }
    if ((float)$key>0 && stemStudioNumberFormRatioAsked($own,$shared)) $forms[]='ratio';
    return $forms ? STEM_STUDIO_NUMBER_FORM.implode(';',$forms) : '';
}

// p/q as an exact decimal, only in lowest terms and only when it terminates.
function stemStudioNumberFormRatio(string $sign,string $top,string $bottom): ?string {
    $p=(int)$top;
    $q=(int)$bottom;
    if ($q<1) return null;
    for ($a=$p,$b=$q; $b;) [$a,$b]=[$b,$a%$b];
    if ($a!==1 && !($p===0 && $q===1)) return null;
    for ($places=0,$scale=1; $places<=9; ++$places,$scale*=10) {
        if ($scale%$q) continue;
        $digits=str_pad((string)($p*intdiv($scale,$q)),$places+1,'0',STR_PAD_LEFT);
        if ($places) $digits=substr($digits,0,-$places).'.'.substr($digits,-$places);
        return ($sign==='-' && $p ? '-' : '').$digits;
    }
    return null;
}

// Reduce a response to its bare number when the whole of it is one of the
// forms this field accepts. Anything else is returned exactly as typed, so it
// is graded as before. The reduced number still has to match the key.
function stemStudioReduceNumberForm(string $given,string $token): string {
    if (!str_starts_with($token,STEM_STUDIO_NUMBER_FORM)) return $given;
    $forms=explode(';',substr($token,strlen(STEM_STUDIO_NUMBER_FORM)));
    $has=static fn(string $form): bool => in_array($form,$forms,true);
    $plain='(?:[+-] ?)?(?:\d+(?:\.\d*)?|\.\d+)';
    $text=trim($given);
    if ($has('percent') && preg_match('/^('.$plain.')\h*%$/uD',$text,$m)) return $m[1];
    // "five:1" or "1:5" is not the ratio of five to one.
    if ($has('ratio') && preg_match('/^((?:\d+(?:\.\d*)?|\.\d+)) ?(?::|to) ?1$/D',$text,$m)) return $m[1];
    // The question's own noun, then a spelled-out small count.
    $count=rtrim($text,'.');
    foreach ($forms as $form)
        if (preg_match('/^noun:((?:[0-9a-f]{2})+)$/D',$form,$m) &&
            preg_match('/^(.+?)\h+'.preg_quote(hex2bin($m[1]),'/').'$/iuD',$count,$n)) {
            $count=$n[1];
            break;
        }
    if ($has('words') && ($value=array_search(strtolower($count),STEM_STUDIO_NUMBER_WORDS,true))!==false)
        return (string)$value;
    if ($count!==rtrim($text,'.') && preg_match('/^(?:\d{1,3}(?:,\d{3})+|\d+)$/D',$count)) return $count;
    if ($has('yint') || $has('xint')) {
        // The other coordinate is exactly zero, whatever the tolerance.
        $zero='(?:[+-] ?)?(?:0+(?:\.0*)?|\.0+)';
        $pair=$has('yint') ? '/^\( ?'.$zero.' ?, ?('.$plain.') ?\)$/D' : '/^\( ?('.$plain.') ?, ?'.$zero.' ?\)$/D';
        if (preg_match($pair,$text,$m)) return str_replace(' ','',$m[1]);
    }
    $names=[];
    if ($has('yint')) $names=array_merge(['(?i:y)','(?i:y[- ]?int(?:ercept)?)'],$has('nob')?[]:['(?i:b)']);
    elseif ($has('xint')) $names=['(?i:x)','(?i:x[- ]?int(?:ercept)?)'];
    elseif ($has('slope')) $names=['(?i:m)','(?i:slope)'];
    foreach ($forms as $form) {
        if (preg_match('/^name:([a-zA-Z])$/D',$form,$m)) $names[]=$m[1];
        if ($has('angle') && preg_match('/^vertex:([A-Z]{1,3})$/D',$form,$m))
            $names[]='(?:m ?)?∠ ?'.$m[1];
    }
    $rest=$text;
    if ($names && preg_match('/^(?:'.implode('|',$names).') ?= ?(.+)$/D',$text,$m)) $rest=$m[1];
    // The browser sends the degree sign as the word "degree".
    if ($has('angle') && preg_match('/^(.+?) ?(?:degrees?|deg\.?|°|º|˚)$/uD',$rest,$m)) $rest=$m[1];
    if ($has('frac') && preg_match('~^([+-]?) ?(\d{1,6}) ?/ ?(\d{1,6})$~D',$rest,$m) &&
        ($ratio=stemStudioNumberFormRatio($m[1],$m[2],$m[3]))!==null) return $ratio;
    if ($rest===$text || !preg_match('/^(?:[+-] ?)?(?:(?:\d{1,3}(?:,\d{3})+|\d+)(?:\.\d*)?|\.\d+)$/D',$rest)) return $given;
    return str_replace(' ','',$rest);
}
