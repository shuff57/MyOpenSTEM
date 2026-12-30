<?php
// Other ways to write an imported worksheet's word answers. Everything here
// is for worksheet imports only. Accepting a wrong answer is far worse than
// rejecting a right one: each rule needs evidence that it names the same thing
// in this blank, and the vetoes below overrule the grading model.

function stemStudioWordingFold(string $text): string {
    return mb_strtolower(trim(preg_replace('/\s+/u', ' ', $text) ?? ''));
}

// Words of an answer without articles or a regular plural ending.
function stemStudioWordingTokens(string $text): array {
    preg_match_all('/[\p{L}\p{N}]+/u', mb_strtolower($text), $found);
    $out = [];
    foreach ($found[0] as $word) {
        if (in_array($word, ['a', 'an', 'the'], true)) continue;
        $out[] = preg_match('/[^siu]s$/u', $word) && mb_strlen($word) > 3 ? mb_substr($word, 0, -1) : $word;
    }
    return $out;
}

function stemStudioWordingSame(string $a, string $b): bool {
    $x = stemStudioWordingTokens($a);
    return $x !== [] && implode(' ', $x) === implode(' ', stemStudioWordingTokens($b));
}

// Chemical names and formulas are graded exactly: no model judges them. A
// word that might be one counts, which only ever keeps grading stricter.
function stemStudioChemicalName(string $answer): bool {
    // Greek prefixes, elided before a vowel: monoxide, tetroxide, dinitrogen.
    static $prefix = '(?:mono|mon|di|tri|tetra|tetr|penta|pent|hexa|hex|hepta|hept|octa|oct|nona|non|deca|dec)?';
    static $names = 'hydrogen|helium|lithium|beryllium|boron|carbon|nitrogen|oxygen|fluorine|neon|sodium|magnesium|'.
        'alumin(?:um|ium)|silicon|phosphorus|sul(?:f|ph)ur|chlorine|argon|potassium|calcium|scandium|titanium|vanadium|'.
        'chromium|manganese|iron|cobalt|nickel|copper|zinc|gallium|germanium|arsenic|selenium|bromine|krypton|rubidium|'.
        'strontium|yttrium|zirconium|niobium|molybdenum|technetium|ruthenium|rhodium|palladium|silver|cadmium|indium|tin|'.
        'antimony|tellurium|iodine|xenon|c(?:ae|e)sium|barium|lanthanum|cerium|tungsten|platinum|gold|mercury|thallium|'.
        'lead|bismuth|polonium|astatine|radon|francium|radium|thorium|uranium|neptunium|plutonium|'.
        'ferric|ferrous|cupric|cuprous|stannic|stannous|plumbic|plumbous|'.
        '(?:ox|flu(?:or)?|chlor|brom|iod|sul(?:f|ph)|nitr|phosph|carb|hydr|arsen|selen|tellur)ide|'.
        '(?:bi|thio|per|hypo)?(?:sul(?:f|ph)|nitr|phosph|chlor|chrom|carbon|acet|oxal|silic|bor|mangan|permangan|dichrom|cyan)(?:ate|ite)|'.
        'ammonium|ammonia|hydronium|hydroxide|peroxide|cyanide|acid|'.
        '(?:meth|eth|prop|but|pent|hex|hept|oct|non|dec)(?:ane|ene|yne|anol|anal|anone|anoic|yl)|'.
        'glucose|fructose|sucrose|lactose|maltose|galactose|ribose|deoxyribose|glycerol|urea|benzene|'.
        'adenine|thymine|guanine|cytosine|uracil|cysteine|thiamine|cytidine|adenosine';
    return preg_match('/(?<![\p{L}])'.$prefix.'(?:'.$names.')s?(?![\p{L}])/iu', $answer) === 1;
}

// A metal with only one charge can be written with or without its numeral.
// The numeral must be that charge, and a variable metal never drops its own.
function stemStudioFixedChargeVariants(string $answer): array {
    $anion = '(?:fluoride|chloride|bromide|iodide|oxide|peroxide|sul(?:f|ph)ide|nitride|phosphide|carbide|hydride|arsenide|'.
        'selenide|telluride|sul(?:f|ph)ate|sul(?:f|ph)ite|thiosul(?:f|ph)ate|hydrogen sul(?:f|ph)ate|nitrate|nitrite|'.
        'carbonate|bicarbonate|hydrogen carbonate|phosphate|phosphite|hydroxide|acetate|cyanide|chlorate|chlorite|'.
        'perchlorate|hypochlorite|permanganate|chromate|dichromate|oxalate|silicate|borate)';
    $metal = '(lithium|sodium|potassium|rubidium|c(?:ae|e)sium|silver)|'.
        '(beryllium|magnesium|calcium|strontium|barium|zinc|cadmium)|(alumin(?:um|ium))';
    if (!preg_match('/^(?:'.$metal.')(?:\h*\(\h*(I{1,3})\h*\)|\h+(I{1,3}))?\h+('.$anion.')$/iuD', trim($answer), $m)) return [];
    $charge = $m[1] !== '' ? 'I' : (($m[2] ?? '') !== '' ? 'II' : 'III');
    $given = strtoupper(($m[4] ?? '') . ($m[5] ?? ''));
    if ($given !== '' && $given !== $charge) return [];
    $name = $m[1] !== '' ? $m[1] : (($m[2] ?? '') !== '' ? $m[2] : $m[3]);
    $forms = ["$name $m[6]", "$name($charge) $m[6]", "$name ($charge) $m[6]", "$name $charge $m[6]"];
    return array_values(array_diff($forms, [trim($answer)]));
}

// "kinetic energy (KE), potential energy (PE) or both (B)": directions that
// put each code after the words it stands for. Returns the other ways this code
// may be written, or nothing.
function stemStudioNamedCodes(string $directions, string $key): array {
    $key = trim($key);
    if (!preg_match('/^[A-Z]{1,3}$/D', $key) || preg_match('/\b(?:symbols?|variables?|elements?|compounds?|formulas?|'.
        'alleles?|genotypes?|phenotypes?|punnett|equations?|dominant|recessive|abbreviat\w*|units|(?:which|what)\h+letters?)\b|'.
        // A course heading such as "Unit 5" asks for no unit.
        '\bunit\b(?!\h*(?:\d|[IVX]+\b|:|review\b|test\b))/iu',$directions)) return [];
    $codes = [];
    foreach (preg_split('/(?<=[.!?])\h+|\R/u', $directions) as $sentence) {
        if (!preg_match('/\b(?:identify|write|use|label|classify|enter|put|mark|choose|answer|record|place|print|circle|'.
                'decide|indicate|sort|state|tell)\b/iu', $sentence) ||
            !preg_match_all('/((?:\p{L}[\p{L}\'’-]*\h+){0,3}\p{L}[\p{L}\'’-]*)\h*\(\h*([A-Z]{1,3})\h*\)/u',
                $sentence, $found, PREG_SET_ORDER)) continue;
        foreach ($found as $m) {
            // One word for each letter, so "kinetic energy" is KE.
            $words = array_slice(preg_split('/\h+/u', $m[1]), -strlen($m[2]));
            if (count($words) !== strlen($m[2]) ||
                mb_strtoupper(implode('', array_map(static fn($w) => mb_substr($w, 0, 1), $words))) !== $m[2]) continue;
            $phrase = mb_strtolower(implode(' ', $words));
            if ((isset($codes[$m[2]]) && $codes[$m[2]] !== $phrase) || stemStudioChemicalName($phrase)) return [];
            $codes[$m[2]] = $phrase;
        }
    }
    if (count($codes) < 2 || !isset($codes[$key])) return [];
    // "A" and "a" mean different things where both are printed.
    foreach (array_keys($codes) as $code)
        if (preg_match('/\(\h*'.strtolower($code).'\h*\)|(?<![\p{L}\p{N}])'.strtolower($code).'\h*(?:=|(?i:for|if)\b)/u',
            $directions)) return [];
    $forms = [$codes[$key]];
    if (strlen($key) > 1) array_push($forms, implode('.', str_split($key)).'.', implode('.', str_split($key)));
    // "Kinetic" beside "potential energy": the word that tells them apart.
    $telling = static function (string $phrase): array {
        $words = explode(' ', $phrase);
        $last = array_pop($words);
        return [implode(' ', $words), $last];
    };
    [$head, $noun] = $telling($codes[$key]);
    if ($head !== '') {
        $heads = [];
        foreach ($codes as $code => $phrase) {
            [$other, $of] = $telling($phrase);
            if ($code !== $key && $of === $noun && $other !== '') $heads[] = $other;
        }
        if ($heads && !in_array($head, $heads, true)) $forms[] = $head;
    }
    if ($codes[$key] === 'both' && count($codes) === 3) {
        [$one, $two] = array_values(array_diff(array_keys($codes), [$key]));
        array_push($forms, "$one and $two", "both $one and $two");
    }
    return $forms;
}

// Whether an alternate is the key's own words in another form: a plural, "gain"
// for "gains", or the number moved from one end to the other. Anything else,
// synonyms included, needs a second reader.
function stemStudioSameWording(string $key, string $alternate): bool {
    $read = static function (string $text): array {
        $text = mb_strtolower(trim(str_replace('’', "'", preg_replace('/(?<=\p{L})-(?=\p{L})/u', ' ', $text))));
        $text = preg_replace('/^the\h+/u', '', rtrim($text, '.'));
        return array_map(static function (string $word): string {
            static $verbs = ['gains' => 'gain', 'gained' => 'gain', 'loses' => 'lose', 'lost' => 'lose'];
            if (isset($verbs[$word])) return $verbs[$word];
            if (mb_strlen($word) <= 3 || str_ends_with($word, 'ss')) return $word;
            return preg_replace(['/(ch|sh|x|ss)es$/u', '/s$/u'], ['$1', ''], $word, 1);
        }, preg_split('/\s+/u', $text, -1, PREG_SPLIT_NO_EMPTY));
    };
    $a = $read($key);
    $b = $read($alternate);
    if (!$a || !$b) return false;
    if ($a === $b) return true;
    // The number moves only in "1 gained": "2 groups" is not "Group 2".
    if (!array_intersect($a, ['gain', 'lose'])) return false;
    $without = static function (array $words): ?array {
        $numbers = preg_grep('/^\d+$/', $words);
        if (count($numbers) !== 1) return null;
        $at = array_key_first($numbers);
        if ($at !== 0 && $at !== count($words) - 1) return null;
        $number = $words[$at];
        unset($words[$at]);
        return [$number, array_values($words)];
    };
    return ($x = $without($a)) !== null && $x === $without($b);
}

// "Use D for distance, T for time": the printed code and the printed word are
// the same answer. Only an explicit key with two or more entries counts.
function stemStudioLegendWords(string $shared, string $own, string $key): array {
    $key = trim($key);
    if (!preg_match('/^[A-Z]{1,3}$/D', $key)) return [];
    $text = $shared . "\n" . $own;
    if (preg_match('/\b(?:symbols?|variables?|abbreviat\w*|alleles?|genotypes?|punnett|equations?|(?:which|what)\h+letters?)\b/iu', $text)) return [];
    $entry = '/(?<![\p{L}\p{N}])\(?([A-Z]{1,3})\)?\h*(?:(?i:\bfor\b|\bif\b(?:\h+(?:the\h+)?(?:statement|answer|sentence|it)\h+is\b)?)|=)'.
        '\h*(?:(?i:a|an|the)\h+)?(\p{L}[\p{L}\'’ -]{1,40}?)'.
        '(?=\h*(?:[,;.!?:)(\[_]|$)|\h+(?i:or|and)\h+\(?[A-Z]{1,3}\)?\h*(?:(?i:for|if)(?!\p{L})|=))/u';
    $legend = [];
    $lines = [];
    foreach (preg_split('/(?<=[.!?])\h+|\R/u', $text) as $sentence) {
        if (!preg_match('/\b(?:use|write|enter|put|mark|label|type|choose|answer|record|place|print|circle)\b|^\h*(?:key|legend)\h*:/iu', $sentence) ||
            preg_match_all($entry, $sentence, $found, PREG_SET_ORDER) < 2) continue;
        foreach ($found as $m) {
            $word = stemStudioWordingFold($m[2]);
            if (count(explode(' ', $word)) > 4 || mb_substr($word, 0, 1) !== mb_strtolower(mb_substr($m[1], 0, 1))) continue;
            // Two meanings for one code, or two codes for one word, is no key.
            if ((isset($legend[$m[1]]) && $legend[$m[1]] !== $word) ||
                (($other = array_search($word, $legend, true)) !== false && $other !== $m[1])) return [];
            $legend[$m[1]] = $word;
        }
        $lines[] = $sentence;
    }
    if (count($legend) < 2 || !isset($legend[$key])) return [];
    // "T for tall, t for short": capital and small codes mean different things.
    foreach (array_keys($legend) as $code) {
        if (preg_match('/(?<![\p{L}\p{N}])'.strtolower($code).'(?![\p{L}\p{N}])\)?\h*(?:(?i:for|if)\b|=)/u', $text)) return [];
    }
    // A blank whose own line already prints the word cannot be answered with it.
    foreach (preg_split('/\R/u', str_replace($lines, ' ', $own)) as $line) {
        if (preg_match('/_{2,}|\[blank\]/iu', $line) &&
            preg_match('/(?<![\p{L}])'.preg_quote($legend[$key], '/').'(?![\p{L}])/iu', $line)) return [];
    }
    return [$legend[$key]];
}

// The words of a printed word bank, up to the next blank line.
function stemStudioWordBankEntries(string $text): array {
    if (!preg_match('/\bword\h+(?:bank|box|list)\b\h*:?\s*(.+?)(?:\R\h*\R|\z)/isu', $text, $m)) return [];
    $out = [];
    foreach (preg_split('/[,;|•·]|\R|\h{2,}/u', $m[1]) as $word) {
        $word = trim($word, " \t\n\r.");
        if ($word !== '' && mb_strlen($word) <= 60 && count(preg_split('/\s+/u', $word)) <= 4) $out[] = $word;
    }
    return array_slice($out, 0, 60);
}

// "(is the same, adds up to)" beside a blank keyed to one of those choices.
// 'short' is the key without its linking words; 'other' are the wrong choices.
function stemStudioPrintedChoices(string $text, string $key): array {
    $trim = static fn(string $v) => trim(preg_replace(['/^(?:(?:is|are|it|the|a|an)\h+)+/u', '/(?:\h+(?:to|the|a|an))+$/u'], '', $v));
    $key = stemStudioWordingFold($key);
    // A list of three single-word choices can follow a colon directly.
    // Require the whole list, the question mark and the one answer line.
    if (preg_match_all('/_{2,}|\[blank\]/iu', $text) === 1 &&
        preg_match('/:\h*([\pL-]{2,40}),\h+([\pL-]{2,40}),?\h+or\h+([\pL-]{2,40})\?\h*(?:\R\h*)?(?:___|\[blank\])\s*$/iuD',
            $text, $list)) {
        $items = array_map('stemStudioWordingFold', array_slice($list, 1));
        if (count(array_unique($items)) === 3 && in_array($key, $items, true))
            return ['short'=>null, 'other'=>array_values(array_diff($items, [$key]))];
    }
    preg_match_all('/\(([^()]{2,120})\)/u', $text, $groups);
    foreach ($groups[1] as $group) {
        $items = array_values(array_filter(array_map('stemStudioWordingFold',
            preg_split('~\h*(?:,|/|;|\bor\b)\h*~iu', $group)), 'strlen'));
        if (count($items) < 2 || count($items) > 6 || !in_array($key, $items, true) ||
            array_filter($items, static fn($v) => count(explode(' ', $v)) > 5)) continue;
        $other = array_values(array_diff($items, [$key]));
        $short = $trim($key);
        $other = array_values(array_unique(array_filter(array_merge($other, array_map($trim, $other)), 'strlen')));
        if ($short === $key || mb_strlen($short) < 3 || preg_match('/^(?:not|never|none)$/', $short) || in_array($short, $other, true)) $short = null;
        return ['short' => $short, 'other' => array_values(array_diff($other, [$key]))];
    }
    return ['short' => null, 'other' => []];
}

// The answer is one of the words or choices the page prints for the student.
function stemStudioClosedChoice(string $text, array $words): bool {
    foreach ($words as $word) {
        foreach (stemStudioWordBankEntries($text) as $entry) if (stemStudioWordingSame($entry, (string)$word)) return true;
        if (stemStudioPrintedChoices($text, (string)$word)['other']) return true;
    }
    return false;
}

// A one-gene genotype with the letters in brackets, or after the word for it.
// The letters keep their case, and the word must agree with them.
function stemStudioGenotypeForms(string $answer): array {
    if (!preg_match('/^([A-Za-z])([A-Za-z])$/D', trim($answer), $m) || strcasecmp($m[1], $m[2]) !== 0) return [];
    $pair = $m[1].$m[2];
    $names = $m[1] !== $m[2] ? ['heterozygous'] :
        ['homozygous', ctype_upper($m[1]) ? 'homozygous dominant' : 'homozygous recessive'];
    $forms = ["($pair)"];
    foreach ($names as $name) foreach ([$name, ucfirst($name)] as $word) array_push($forms, "$word ($pair)", "$word $pair");
    return $forms;
}

// Names that mean the same thing. A short form often means something else in
// another subject, "Ser" being serine and not the smooth ER. So such a group
// applies only where the question's own wording puts it in that subject, and a
// short key counts only when it is written in capitals.
function stemStudioSynonymGroups(string $key, string $wording, bool $cellLabel = false): array {
    $short = in_array(stemStudioWordingFold($key), ['er', 'rer', 'ser', 'dna', 'rna', 'atp'], true);
    if ($short && trim($key) !== mb_strtoupper(trim($key))) return [];
    $groups = [['golgi apparatus', 'golgi body', 'golgi complex', 'golgi'],
        ['mitochondria', 'mitochondrion'], ['nucleus', 'nuclei'], ['nucleolus', 'nucleoli'], ['bacteria', 'bacterium']];
    // A diagram's labels can include the context given in its heading.
    // Never drop a qualifier such as nuclear or rough.
    if ($cellLabel) {
        $groups[] = ['cell membrane', 'plasma membrane', 'cytoplasmic membrane', 'cellular membrane'];
        foreach (['vacuole', 'cytoplasm', 'nucleus'] as $name) $groups[] = [$name, 'cell '.$name];
    } else $groups[] = ['cell membrane', 'plasma membrane'];
    if (!$short || preg_match('/\b(?:cells?|cellular|genes?|genetics?|genom\w+|chromosomes?|nucle\w+|proteins?|organisms?|'.
            'virus\w*|viral|molecules?|macromolecules?|mitochondri\w+|respiration|photosynthesis|replication|transcription|'.
            'translation|codons?|biolog\w+|energy|phosphates?|heredit\w+|traits?|enzymes?)\b/iu', $wording))
        array_push($groups, ['deoxyribonucleic acid', 'dna'], ['ribonucleic acid', 'rna'], ['adenosine triphosphate', 'atp']);
    // A bare "SER" needs words about organelles themselves: "protein" or "cell"
    // alone also heads a codon exercise, where it is serine.
    if (preg_match($short ? '/\b(?:organelles?|reticul(?:um|a)|cytoplasm|cell\h+(?:parts?|structures?)|'.
                '(?:parts?|structures?)\h+of\h+(?:the\h+|an?\h+)?(?:(?:animal|plant)\h+)?cells?)\b/iu' :
            '/\b(?:cells?|cellular|organelles?|membranes?|ribosomes?|reticul(?:um|a)|cytoplasm|proteins?|lipids?)\b/iu', $wording) &&
        !($short && preg_match('/\b(?:codons?|anticodons?|amino\h+acids?|genetic\h+code|mrna|trna|peptides?|polypeptides?|'.
            'respiratory\h+exchange)\b/iu', $wording)))
        array_push($groups, ['endoplasmic reticulum', 'endoplasmic reticula', 'er'],
            ['rough endoplasmic reticulum', 'rough endoplasmic reticula', 'rough er', 'rer'],
            ['smooth endoplasmic reticulum', 'smooth endoplasmic reticula', 'smooth er', 'ser']);
    if (preg_match('/\b(?:reactions?|reactants?|chemical\h+equations?)\b/iu', $wording))
        array_push($groups, ['single replacement', 'single displacement', 'single replacement reaction', 'single displacement reaction'],
            ['double replacement', 'double displacement', 'double replacement reaction', 'double displacement reaction'],
            ['synthesis', 'combination', 'synthesis reaction', 'combination reaction'], ['decomposition', 'decomposition reaction'],
            ['combustion', 'combustion reaction']);
    return $groups;
}

// A single letter can also be a point, a symbol or a choice index.
// Expand it only with an explicit true/false pair on the same task.
function stemStudioShortResponseForms(string $prompt, string $key): array {
    if (preg_match('/\b(?:exactly|only(?!\h+(?:when|if)\b)|full (?:name|word)s?|no abbreviations?|do not abbreviate|'.
        'symbols?|variables?|coordinates?|alleles?|genotypes?|word bank)\b/iu', $prompt)) return [];
    $pair = preg_match('~(?:^|\R)\h*(?:T\h+(?:or\h+)?F|T\h*/\h*F|T\h*\R\h*F)(?:\h+_{2,})?\h*(?=\R|$)|'.
        '\btrue(?:\s+(?:or\s+)?|\h*/\h*)false\b~iu', $prompt);
    // Some scans place the two verdicts in front of the statement on
    // the same line. Require the capital pair and one complete statement
    // ending at the answer line. Avoid labels, letter banks and tables.
    if (!$pair && !preg_match('/\b(?:letters?|initials?|abbreviations?|points?|labels?|columns?)\b/iu',$prompt) &&
        preg_match('~(?:^|\R)\h*T(?:\h{2,}|\h*/\h*|\h+or\h+)F\h+\p{Lu}[^?_|:\r\n]{7,}\.\h+_{2,}\h*$~uD',$prompt))
        $pair=1;
    $answer = stemStudioWordingFold($key);
    if ($pair && in_array($answer, ['t', 'f'], true)) return [$answer === 't' ? 'true' : 'false'];
    // Some printed statements have a leading line for the verdict.
    if (in_array($answer, ['true', 'false'], true) && ($pair ||
        preg_match('/(?:^|\R)\h*_{2,}\h+\pL[^?\r\n]{8,}[.]\h*$/uD', $prompt))) return [strtoupper($answer[0])];
    if (preg_match('/^Class ([A-Z])$/D', $key, $m) &&
        preg_match('/\bwhich class\b[^?]{1,126}\?\h*_{2,}\h*$/iuD', $prompt)) return [$m[1]];
    return [];
}

// Extra exact spellings for one imported string blank. $siblings are the
// other blanks' keys: nothing that names one of them is ever added.
function stemStudioPartAccepts(array $part, string $intro, array $siblings, bool $label): array {
    if (($part['type'] ?? '') !== 'string' || isset($part['quantityAnswer'])) return [];
    $prompt = is_string($part['prompt'] ?? null) ? $part['prompt'] : '';
    $keys = [];
    foreach (['blankanswer', 'blankalt1', 'blankalt2'] as $field) {
        $value = $part[$field] ?? '';
        if (is_string($value) && trim($value) !== '') $keys[] = trim($value);
    }
    if (!$keys) return [];
    $cased = !empty($part['casesensitive']);
    $extra = [];
    foreach (stemStudioLegendWords($intro, $prompt, $keys[0]) as $word) {
        $extra[] = $word;
        if ($cased) array_push($extra, mb_strtoupper(mb_substr($word, 0, 1)).mb_substr($word, 1), mb_strtoupper($word));
    }
    // A case-sensitive key is a symbol or a genotype, not a name.
    if (!$cased) {
        if (!preg_match('/\b(?:only|exactly|full (?:name|word)s?|no abbreviations?|do not abbreviate|word bank)\b/iu',$intro))
            array_push($extra, ...stemStudioShortResponseForms($prompt, $keys[0]));
        if (preg_match('/\bfood (?:chain|web)s?\b/iu', $prompt) &&
            !preg_match('/\b(?:exactly|only|as (?:printed|shown)|word bank)\b/iu', $prompt)) {
            if (preg_match('/^(?:the |a )?(?:ladybirds?|ladybugs?)$/iD', $keys[0]))
                array_push($extra, 'ladybird', 'ladybirds', 'ladybug', 'ladybugs');
            if (preg_match('/^(?:the )?sun$/iD', $keys[0]) &&
                preg_match('/\b(?:ultimate|original|primary) source of energy\b/iu', $prompt))
                array_push($extra, 'sun', 'the sun', 'sunlight');
        }
        $bank = stemStudioWordBankEntries($intro);
        $all = stemStudioWordingFold(implode(' | ', array_merge($siblings, $bank)));
        // A complete chemical name may repeat the noun printed after
        // the gap. Expand only the student's existing approved terms.
        if (!$bank && preg_match('/\bfunctional group\b/iu',$intro) &&
            !preg_match('/\b(?:only|exactly|word bank|single word|one word|omit|do not include|without)\b/iu',$intro)) {
            if (preg_match('/^The (?:molecule|compound)(?: shown)? is ___ acid\.$/iuD',$prompt))
                foreach ($keys as $key) if (preg_match('/^[a-z]+ic$/iD',$key)) $extra[]=$key.' acid';
            if (preg_match('/^(?:Its|The) functional group is (?:the )?___ group\.$/iuD',$prompt))
                foreach ($keys as $key) if (preg_match('/^(?:carboxyl|hydroxyl|carbonyl|amino|phosphate)$/iD',$key))
                    $extra[]=$key.' group';
        }
        if ($label && !$bank && preg_match('/^ocean(?:ic)? trench$/iD',$keys[0]) &&
            preg_match('/\boceanic plate\b/iu',$intro) && preg_match('/\bplate boundar(?:y|ies)\b/iu',$intro) &&
            preg_match('/\bfeature \d+ ___$/iuD',$prompt) &&
            !preg_match('/\b(?:only|full names?|word bank|specific|exactly)\b/iu',$intro) &&
            !preg_match('/\btrench(?:es)?\b/iu',$all)) $extra[]='trench';
        $cellLabel = $label && isset($part['pin']) && preg_match('/\b(?:plant|animal)\h+cell\b/iu', $intro);
        foreach ($keys as $key) {
            $fold = stemStudioWordingFold($key);
            foreach (stemStudioSynonymGroups($key, $intro."\n".$prompt, $cellLabel) as $group)
                if (in_array($fold, $group, true)) array_push($extra, ...$group);
            if (stemStudioChemicalName($key)) {
                array_push($extra, ...stemStudioFixedChargeVariants($key));
                if (preg_match('/^(.+?)\h*\(?\h*\b([IV]{1,4}|VI{1,3})\b\h*\)?\h+(.+)$/uD', $key, $m))
                    array_push($extra, "$m[1]($m[2]) $m[3]", "$m[1] ($m[2]) $m[3]", "$m[1] $m[2] $m[3]");
                foreach ([['aluminum', 'aluminium'], ['sulf', 'sulph'], ['cesium', 'caesium']] as [$a, $b]) {
                    foreach ([[$a, $b], [$b, $a]] as [$from, $to]) {
                        if (!str_contains($fold, $from)) continue;
                        $spelled = str_replace($from, $to, $fold);
                        array_push($extra, $spelled, ...stemStudioFixedChargeVariants($spelled));
                    }
                }
            } elseif ($label && preg_match('/^(?:\p{L}+ )*\p{L}{2,}(?:[bdgklmnprt]e|[dklpt])$/u', $fold)) {
                $extra[] = $fold.'s';
            }
            // Ribosomes on its surface make this particular reticulum rough.
            if (preg_match('/^(?:endoplasmic reticulum|er)$/D', $fold) && !preg_match('/\b(?:rough|smooth)\b/', $all) &&
                preg_match('/\b(?:laced|studded|covered|lined|dotted|coated|embedded|attached)\b[^.;]{0,30}\bribosom|'.
                    '\bribosom\w*[^.;]{0,30}\b(?:attached|embedded|studded|on\h+(?:it|its))\b/iu', $prompt) &&
                !preg_match('/\b(?:no|not|without|lacks?|lacking|free\h+(?:of|from)|devoid)\b[^.;]{0,40}\bribosom/iu', $prompt))
                array_push($extra, 'rough endoplasmic reticulum', 'rough er', 'rer');
            // A plant cell's one labelled vacuole is its central vacuole.
            if (preg_match('/^vacuoles?$/D', $fold) && preg_match('/\bplant/iu', $intro.' '.$prompt) &&
                !preg_match('/\banimal/iu', $intro.' '.$prompt) && !preg_match('/\w\h+vacuole/', $all))
                array_push($extra, 'central vacuole', 'large central vacuole');
        }
        $short = stemStudioPrintedChoices($intro."\n".$prompt, $keys[0])['short'];
        if ($short !== null) $extra[] = $short;
    }
    $out = [];
    $seen = array_map('stemStudioWordingFold', $keys);
    $blocked = array_merge($siblings, array_values(array_filter($bank ?? [],
        static fn($w) => !array_filter($keys, static fn($k) => stemStudioWordingSame($w, $k)))));
    foreach ($extra as $value) {
        $value = trim($value);
        $fold = $cased ? $value : stemStudioWordingFold($value);
        if ($value === '' || mb_strlen($value) > 120 || in_array($fold, $seen, true) || stripos($value, '*or*') !== false ||
            array_filter($blocked, static fn($w) => stemStudioWordingSame($value, (string)$w))) continue;
        $seen[] = $fold;
        $out[] = $value;
    }
    return $out;
}

// The other blanks' keys and proposed wordings.
function stemStudioSiblingKeys(array $parts, int $skip): array {
    $out = [];
    foreach ($parts as $j => $part) {
        if ($j === $skip || !is_array($part)) continue;
        foreach (['blankanswer', 'blankalt1', 'blankalt2', 'number', 'referenceKey'] as $field)
            if (is_scalar($part[$field] ?? null) && trim((string)$part[$field]) !== '') $out[] = (string)$part[$field];
    }
    return $out;
}

// Control lines that widen the compiled keys of an imported worksheet. They
// come after the builder's own assignment and change nothing else. Each one
// applies only while that assignment is unchanged, so a key edited in the
// question editor replaces every wording written for the old one.
function stemStudioWordingControl(array $item,string $control): string {
    if (($item['worksheetImport'] ?? null) !== true || array_intersect(array_keys($item), ['bestOf', 'variants'])) return '';
    $multi = ($item['type'] ?? '') === 'multipart';
    $parts = $multi ? ($item['parts'] ?? null) : (($item['type'] ?? '') === 'string' ? [$item] : null);
    if (!is_array($parts) || !array_is_list($parts)) return '';
    $label = isset($item['diagram']);
    $intro = $multi && is_string($item['prompt'] ?? null) ? $item['prompt'] : '';
    $lines = '';
    foreach ($parts as $i => $part) {
        if (!is_array($part)) continue;
        $extra = stemStudioPartAccepts($part, $intro, $multi ? stemStudioSiblingKeys($parts, $i) : [], $label);
        if (!$extra) continue;
        require_once __DIR__.'/../assess2/questions/answerboxhelpers.php';
        $accepted = [];
        foreach (array_merge([$part['blankanswer'] ?? '', $part['blankalt1'] ?? '', $part['blankalt2'] ?? ''], $extra) as $value) {
            // Match the spelling the string builder stores.
            $spelling = $label ? figureLabelInput(trim((string)$value)) : trim((string)$value);
            $normal = trim(preg_replace('/\s+/u', ' ', normalizemathunicode($spelling, $label)) ?? '');
            if ($normal !== '' && !in_array($normal, $accepted, true)) $accepted[] = $normal;
        }
        $name = '$answer'.($multi ? "[$i]" : '');
        // Quoted keys never hold a line break, so the assignment is one line.
        if (!preg_match_all('/^'.preg_quote($name, '/').' = (".*")$/m', $control, $built)) continue;
        $lines .= "\n".$name.' = '.quoteQuickQuestionString(implode(' *or* ', $accepted)).
            ' if ('.$name.' === '.end($built[1]).')';
    }
    return $lines;
}

// Word blanks in sentences and lists, which have no diagram label beside them.
function stemStudioWordBlankParts(array $item): array {
    if (($item['worksheetImport'] ?? null) !== true || ($item['type'] ?? null) !== 'multipart' ||
        array_intersect(array_keys($item), ['bestOf', 'variants']) || !is_array($item['parts'] ?? null) ||
        !array_is_list($item['parts']) || !is_string($item['prompt'] ?? '')) return [];
    $labels = function_exists('stemStudioWordLabelParts') ? stemStudioWordLabelParts($item) : [];
    $out = [];
    foreach ($item['parts'] as $i => $part) {
        // A diagram label is decided by the label rules alone, including
        // the ones they keep exact.
        if (isset($labels[$i]) || !is_array($part) || (!empty($item['diagram']) &&
            (isset($part['pin']) || ($item['responseLayout']['fields'][$i]['kind'] ?? null) === 'label'))) continue;
        $words = stemStudioWordBlankWords($part, $item['prompt'] ?? '');
        if ($words) $out[$i] = $words;
    }
    return $out;
}

// The accepted wordings of one blank whose answer is a word or short phrase,
// or nothing when its spelling or form is what the blank asks for.
function stemStudioWordBlankWords(array $part, string $intro): array {
    if (($part['type'] ?? null) !== 'string' || !empty($part['casesensitive']) || isset($part['quantityAnswer']) ||
        !is_string($part['prompt'] ?? null) || !str_contains($part['prompt'], '___') ||
        preg_match('/\b(?:symbols?|formula\w*|abbreviat\w*|letters?|codes?|spell\w*|exact\w*|conjugat\w*|translat\w*|'.
            'tenses?|grammar|rhym\w*|prefix\w*|suffix\w*|root\h+words?|in\h+(?:spanish|french|german|latin)|'.
            // Capital and small letters are different alleles.
            'genotyp\w*|alleles?|punnett)\b/iu',
            $intro.' '.$part['prompt'])) return [];
    $words = [];
    foreach (['blankanswer', 'blankalt1', 'blankalt2'] as $field) {
        $value = $part[$field] ?? '';
        if (!is_string($value)) return [];
        $value = trim(preg_replace('/\s+/u', ' ', $value) ?? '');
        if ($value === '' && $field !== 'blankanswer') continue;
        if (mb_strlen($value) < 3 || mb_strlen($value) > 120 || preg_match('/\p{Lu}{2}/u', $value) ||
            !preg_match("~^[\p{Lu}\p{Ll}]\p{Ll}*(?:[ '’-][\p{Lu}\p{Ll}]\p{Ll}*){0,7}$~uD", $value) || !preg_match('/\p{L}{3}/u', $value)) return [];
        $words[] = $value;
    }
    return $words;
}

// The wordings of an imported word blank that is its own question. Chemical
// names stay as keyed.
function stemStudioStandaloneWords(array $item): array {
    if (($item['type'] ?? '') !== 'string' || ($item['worksheetImport'] ?? null) !== true ||
        array_intersect(array_keys($item), ['bestOf', 'variants'])) return [];
    $words = stemStudioWordBlankWords($item, '');
    return array_filter($words, 'stemStudioChemicalName') ? [] : $words;
}

// Words that change no meaning on their own when counting what a term says.
function stemStudioWordingContent(string $text): array {
    return array_values(array_diff(stemStudioWordingTokens($text),
        // As the tokens spell them: "does" has lost its "s".
        ['of', 'to', 'is', 'are', 'be', 'it', 'its', 'their', 'in', 'on', 'at', 'as', 'for', 'with', 'by', 'from',
            'will', 'would', 'can', 'do', 'doe', 'get', 'become', 'has', 'have']));
}

// One word, allowing the slips its length leaves room for. $loose is for a
// blank whose choices are printed, where nothing else is judged.
function stemStudioWordingNear(string $given, string $word, bool $loose = false): bool {
    if ($given === $word) return true;
    $n = strlen($word);
    $slips = $n <= 3 ? 0 : ($n <= ($loose ? 5 : 7) ? 1 : ($n <= 10 ? 2 : 3));
    // Two letters typed in the wrong order are one slip.
    if ($slips && strlen($given) === $n) for ($i = 1; $i < $n; ++$i)
        if (substr_replace($given, $given[$i].$given[$i-1], $i-1, 2) === $word) return true;
    return $slips > 0 && levenshtein(substr($given, 0, 255), substr($word, 0, 255)) <= $slips;
}

// Every word of one of the accepted wordings is in the response, slips and
// run-together spelling included.
function stemStudioWordingCovers(array $accepted, string $response, bool $loose = false): bool {
    $given = stemStudioWordingContent($response);
    if (!$given) return false;
    foreach ($accepted as $key) {
        $words = stemStudioWordingContent((string)$key);
        if (!$words) continue;
        // Run together. A longer difference would be a whole short word.
        $joined = implode('', $words);
        // Also as typed: "Nuclues" is not a plural of anything.
        foreach ([[implode('', $given), $joined], [stemStudioWordingFold($response), stemStudioWordingFold((string)$key)]] as [$a, $b])
            if (abs(strlen($a) - strlen($b)) <= 1 && stemStudioWordingNear($a, $b, $loose)) return true;
        $left = $given;
        foreach ($words as $word) {
            $at = array_search($word, $left, true);
            if ($at === false) foreach ($left as $i => $other) if (stemStudioWordingNear($other, $word, $loose)) { $at = $i; break; }
            if ($at === false) continue 2;
            unset($left[$at]);
        }
        return true;
    }
    return false;
}

// "Membrane" for "cell membrane" and "organelle" for "nucleus" name something
// broader than the key. A student's answer may not leave out any word. A short
// name proposed at import ("objective" for "objective lens") may keep the
// telling words, never only the general noun.
function stemStudioBroaderWording(array $accepted, string $response, bool $proposed = false): bool {
    $given = stemStudioWordingContent($response);
    if (!$given || stemStudioWordingCovers($accepted, $response)) return false;
    static $general = ['organelle', 'organism', 'organ', 'tissue', 'system', 'structure', 'part', 'thing', 'substance',
        'material', 'matter', 'object', 'particle', 'molecule', 'atom', 'compound', 'element', 'mixture', 'chemical',
        'process', 'reaction', 'change', 'energy', 'force', 'wave', 'bond', 'cell', 'membrane', 'wall', 'layer', 'body',
        'unit', 'protein', 'gas', 'liquid', 'solid', 'metal', 'nonmetal', 'acid', 'base', 'salt', 'vessel', 'bone',
        'muscle', 'gland', 'nerve', 'animal', 'plant', 'property', 'quantity', 'value', 'measurement', 'type', 'kind', 'group'];
    // One general noun, or a phrase built on one that names no kind at all.
    // "Body cell" or "chemical reaction" can still be another name.
    if (!array_diff($given, $general) && (count($given) === 1 ||
        in_array(end($given), ['organelle', 'structure', 'part', 'thing', 'substance', 'material', 'object', 'organ'], true))) return true;
    if ($proposed) {
        foreach ($accepted as $key) {
            $words = stemStudioWordingContent((string)$key);
            if (count($words) > count($given) && in_array(end($words), $given, true) && !array_diff($given, $words)) return true;
        }
        return false;
    }
    // Nothing but words lifted out of a longer wording.
    $words = [];
    foreach ($accepted as $key) array_push($words, ...stemStudioWordingContent((string)$key));
    foreach ($given as $word) {
        if (!array_filter($words, static fn($w) => stemStudioWordingNear($word, $w))) return false;
    }
    return true;
}

// Answers that are certainly a different thing, however a model reads them.
// $accepted are this blank's wordings, $others the other blanks' keys and
// $blocked the printed choices and word bank entries that are wrong here.
function stemStudioMeaningVeto(array $accepted, string $response, array $blocked, array $others, bool $proposed = false): bool {
    $given = stemStudioWordingTokens($response);
    $keys = array_values(array_filter(array_map('stemStudioWordingTokens', $accepted)));
    if (!$given || !$keys) return true;
    $own = array_merge(...$keys);
    foreach ($blocked as $word) {
        if (stemStudioWordingSame($response, $word) && !array_filter($accepted, static fn($k) => stemStudioWordingSame($k, $word))) return true;
    }
    if (stemStudioBroaderWording($accepted, $response, $proposed)) return true;
    // Numbers, numerals and negations change which thing is named.
    $marks = static function (array $words): array {
        $out = [];
        foreach ($words as $w) {
            if (preg_match('/^(?:i{1,3}|iv|vi{0,3}|ix|x)$|\d/', $w)) $out[] = $w;
            elseif (preg_match('/^(?:not|no|non|never|none|without|neither|nor)$/', $w)) $out[] = 'not';
        }
        sort($out);
        return $out;
    };
    if (!array_filter($keys, static fn($k) => $marks($k) === $marks($given))) return true;
    static $pairs = [['increase', 'decrease'], ['increasing', 'decreasing'], ['increas', 'decreas'], ['same', 'different'],
        ['add', 'subtract'], ['multiply', 'divide'], ['series', 'parallel'], ['higher', 'lower'], ['high', 'low'],
        ['more', 'less'], ['most', 'least'], ['greater', 'smaller'], ['larger', 'smaller'], ['positive', 'negative'],
        ['attract', 'repel'], ['direct', 'inverse'], ['directly', 'inversely'], ['up', 'down'], ['rise', 'fall'],
        ['gain', 'lose'], ['gain', 'loss'], ['left', 'right'], ['top', 'bottom'], ['upper', 'lower'], ['before', 'after'],
        ['ileum', 'ilium'], ['mitosis', 'meiosis'], ['ureter', 'urethra'], ['artery', 'vein'], ['afferent', 'efferent'],
        ['absorption', 'adsorption'], ['absorb', 'adsorb'], ['anion', 'cation'], ['proton', 'neutron'],
        ['proton', 'electron'], ['neutron', 'electron'], ['nucleus', 'nucleolus'], ['nuclei', 'nucleoli'],
        ['chloroplast', 'chromoplast'], ['chloroplast', 'chlorophyll'], ['glucagon', 'glycogen'],
        ['transcription', 'translation'], ['diffusion', 'effusion'], ['fusion', 'fission'], ['inhale', 'exhale'],
        ['phenotype', 'genotype'], ['xylem', 'phloem'], ['sister', 'homologous'], ['vertebra', 'vertebrate'],
        ['mucus', 'mucous'], ['humerus', 'humorous'], ['perineum', 'peritoneum'], ['malleus', 'malleolus'],
        ['abduction', 'adduction'], ['abductor', 'adductor'], ['anterior', 'posterior'], ['systole', 'diastole'],
        ['systolic', 'diastolic'], ['smooth', 'rough'], ['latitude', 'longitude'], ['weather', 'climate'],
        ['major', 'minor'], ['dominant', 'recessive'], ['true', 'false']];
    foreach ($pairs as $pair) {
        // The same plural folding as the words compared ("series").
        [$a, $b] = array_map(static fn($w) => stemStudioWordingTokens($w)[0], $pair);
        foreach ([[$a, $b], [$b, $a]] as [$x, $y]) {
            if (in_array($x, $given, true) && !in_array($x, $own, true) && in_array($y, $own, true)) return true;
        }
    }
    // hyper/hypo, endo/exo, -ase/-ose: one changed affix on the same stem.
    static $prefixes = [['hyper', 'hypo'], ['endo', 'exo'], ['endo', 'ecto'], ['inter', 'intra'], ['pro', 'eu'],
        ['mono', 'di'], ['mono', 'tri'], ['mono', 'poly'], ['di', 'tri'], ['di', 'poly'], ['ana', 'cata'], ['pre', 'post'],
        ['macro', 'micro'], ['auto', 'hetero'], ['homo', 'hetero'], ['ab', 'ad'], ['in', 'ex'], ['im', 'ex'], ['in', 'de']];
    foreach ($given as $word) {
        foreach ($own as $key) {
            if ($word === $key) continue;
            foreach ($prefixes as [$a, $b]) {
                foreach ([[$a, $b], [$b, $a]] as [$x, $y]) {
                    if (str_starts_with($word, $x) && strlen($word) > strlen($x) + 2 && $key === $y.substr($word, strlen($x))) return true;
                }
            }
            foreach ([['ase', 'ose'], ['ide', 'ite'], ['ide', 'ate'], ['ate', 'ite'], ['ine', 'ene']] as [$a, $b]) {
                foreach ([[$a, $b], [$b, $a]] as [$x, $y]) {
                    if (str_ends_with($word, $x) && strlen($word) > strlen($x) + 2 && $key === substr($word, 0, -strlen($x)).$y) return true;
                }
            }
        }
    }
    // A slip nearer to another blank's or choice's word is that word.
    $distance = static function (array $words) use ($given): int {
        $best = PHP_INT_MAX;
        foreach ($words as $word) {
            $tokens = stemStudioWordingTokens((string)$word);
            if ($tokens) $best = min($best, levenshtein(substr(implode(' ', $given), 0, 255), substr(implode(' ', $tokens), 0, 255)));
        }
        return $best;
    };
    $wrong = array_filter(array_merge($others, $blocked),
        static fn($w) => !array_filter($accepted, static fn($k) => stemStudioWordingSame($k, (string)$w)));
    $near = $distance($wrong);
    return $near <= 2 && $near <= $distance($accepted);
}
